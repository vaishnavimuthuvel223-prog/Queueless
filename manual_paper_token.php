<?php
require_once __DIR__ . '/../includes/functions.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'POST required'], 405);
csrf_check(true);
$input = json_decode(file_get_contents('php://input'), true) ?: [];
$payment = (string)($input['payment_method'] ?? '');
if (!in_array($payment, ['cash', 'demo'], true)) {
    json_out(['ok' => false, 'error' => 'Choose offline cash or online demo payment.'], 422);
}
$want = [];
foreach ((array)($input['items'] ?? []) as $row) {
    $id = filter_var($row['id'] ?? null, FILTER_VALIDATE_INT);
    $qty = filter_var($row['qty'] ?? null, FILTER_VALIDATE_INT);
    if ($id && $id > 0 && $qty && $qty > 0) $want[$id] = min(20, ($want[$id] ?? 0) + $qty);
}
if (!$want || count($want) > 15) json_out(['ok' => false, 'error' => 'Select at least one menu item.'], 422);
ksort($want);

$pdo = db();
try {
    $pdo->beginTransaction();
    $today = local_today();
    $now = date('Y-m-d H:i:s');
    $operator = current_user();
    if (!$operator || !in_array($operator['role'] ?? '', ['staff', 'admin'], true)) $operator = null;
    $operatorId = $operator ? (int)$operator['id'] : null;
    $cfg = $pdo->query('SELECT * FROM canteen_settings WHERE id = 1 FOR UPDATE')->fetch();
    $placeholders = implode(',', array_fill(0, count($want), '?'));
    $query = $pdo->prepare("SELECT * FROM menu_items WHERE id IN ($placeholders) ORDER BY id FOR UPDATE");
    $query->execute(array_keys($want));
    $menuItems = $query->fetchAll();
    if (count($menuItems) !== count($want)) throw new OrderError('A selected menu item no longer exists.');
    $offers = active_offers();
    $lines = [];
    $subtotal = 0.0;
    $discount = 0.0;
    $maxPrep = 0;
    foreach ($menuItems as $menuItem) {
        $quantity = $want[(int)$menuItem['id']];
        if (!(int)$menuItem['is_available']) throw new OrderError($menuItem['name'] . ' is unavailable.');
        if ((int)$menuItem['stock_quantity'] < $quantity) throw new OrderError('Only ' . (int)$menuItem['stock_quantity'] . ' of ' . $menuItem['name'] . ' remain.');
        [$lineDiscount] = line_discount($menuItem, $quantity, $offers);
        $lineSubtotal = round((float)$menuItem['price'] * $quantity, 2);
        $lineTotal = round($lineSubtotal - $lineDiscount, 2);
        $lines[] = ['menu' => $menuItem, 'quantity' => $quantity, 'discount' => $lineDiscount, 'total' => $lineTotal];
        $subtotal += $lineSubtotal;
        $discount += $lineDiscount;
        $maxPrep = max($maxPrep, (int)$menuItem['preparation_time_minutes']);
    }
    $subtotal = round($subtotal, 2);
    $discount = round($discount, 2);
    $total = round($subtotal - $discount, 2);
    $deadline = date('Y-m-d H:i:s', time() + 60 * ($maxPrep + (int)$cfg['pickup_window_minutes']));

    $pdo->prepare('INSERT INTO token_sequences (token_date, last_number) VALUES (?,0) ON DUPLICATE KEY UPDATE id = id')->execute([$today]);
    $sequence = $pdo->prepare('SELECT id, last_number FROM token_sequences WHERE token_date = ? FOR UPDATE');
    $sequence->execute([$today]);
    $tokenSequence = $sequence->fetch();
    $token = (int)$tokenSequence['last_number'] + 1;
    $pdo->prepare('UPDATE token_sequences SET last_number = ? WHERE id = ?')->execute([$token, $tokenSequence['id']]);

    $paymentStatus = $payment === 'cash' ? 'paid' : 'demo_paid';
    $pdo->prepare("INSERT INTO orders (token_number, token_date, created_by_staff_id, order_type, ordering_channel, verification_method,
        verification_status, subtotal, discount_amount, total_amount, payment_method, payment_status, order_status, pickup_deadline,
        pickup_grace_minutes, notes, accepted_at, ready_at)
        VALUES (?,?,?,'counter','counter','staff_verification','not_required',?,?,?,?,?,'ready',?,?,?,NOW(),NOW())")
        ->execute([$token, $today, $operatorId, $subtotal, $discount, $total, $payment, $paymentStatus, $deadline,
            $cfg['pickup_grace_period_minutes'], 'MANUAL PAPER TOKEN']);
    $orderId = (int)$pdo->lastInsertId();

    $insertItem = $pdo->prepare('INSERT INTO order_items (order_id, menu_item_id, item_name_snapshot, unit_price, unit_cost_at_order, quantity, discount_amount, line_total) VALUES (?,?,?,?,?,?,?,?)');
    $deductStock = $pdo->prepare('UPDATE menu_items SET stock_quantity = stock_quantity - ? WHERE id = ? AND stock_quantity >= ?');
    $inventory = $pdo->prepare("INSERT INTO inventory_movements (menu_item_id, order_id, changed_by_user_id, movement_type, quantity_change, quantity_after, reason) VALUES (?,?,?,'sale',?,?,?)");
    foreach ($lines as $line) {
        $menuItem = $line['menu'];
        $insertItem->execute([$orderId, $menuItem['id'], $menuItem['name'], $menuItem['price'], $menuItem['unit_cost'], $line['quantity'], $line['discount'], $line['total']]);
        $deductStock->execute([$line['quantity'], $menuItem['id'], $line['quantity']]);
        if ($deductStock->rowCount() !== 1) throw new OrderError('Stock changed for ' . $menuItem['name'] . '. Please retry.');
        $inventory->execute([$menuItem['id'], $orderId, $operatorId, -$line['quantity'], (int)$menuItem['stock_quantity'] - $line['quantity'], 'Manual paper token #' . $token]);
    }
    $pdo->prepare('INSERT INTO order_status_history (order_id, changed_by_user_id, previous_status, new_status, reason) VALUES (?,?,NULL,?,?)')
        ->execute([$orderId, $operatorId, 'ready', 'Manual paper token created; food marked ready for collection.']);
    $reference = $payment === 'demo' ? 'MANUAL-DEMO-' . $orderId : null;
    $pdo->prepare('INSERT INTO payments (order_id, payment_method, amount, transaction_reference, payment_status, paid_at) VALUES (?,?,?,?,?,?)')
        ->execute([$orderId, $payment, $total, $reference, $paymentStatus, $now]);
    $pdo->commit();
    json_out([
        'ok' => true,
        'order_id' => $orderId,
        'token' => $token,
        'total' => $total,
        'payment_mode' => $payment === 'cash' ? 'Offline · Cash' : 'Online · Demo',
        'items' => array_map(static fn(array $line): array => [
            'name' => $line['menu']['name'],
            'quantity' => $line['quantity'],
            'line_total' => $line['total'],
        ], $lines),
        'message' => 'Paper token #' . $token . ' created and added to the live display.',
    ]);
} catch (OrderError $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_out(['ok' => false, 'error' => $e->getMessage()], 422);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('manual_paper_token: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Could not create the paper token. No order was saved.'], 500);
}
