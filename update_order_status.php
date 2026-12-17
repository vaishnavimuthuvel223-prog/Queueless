<?php
require_once __DIR__ . '/../includes/functions.php';
$u = require_role(['staff', 'admin'], true);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'POST required'], 405);
csrf_check(true);
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$oid = (int)($in['order_id'] ?? 0); $new = (string)($in['new_status'] ?? '');
$reason = mb_substr(trim((string)($in['reason'] ?? '')), 0, 250) ?: null;
$allowed = ['pending' => ['accepted', 'cancelled'], 'accepted' => ['preparing', 'cancelled'], 'preparing' => ['ready', 'delayed'],
            'delayed' => ['preparing', 'ready'], 'ready' => ['collected']];
$pdo = db();
try {
    $pdo->beginTransaction();
    $q = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE'); $q->execute([$oid]); $o = $q->fetch();
    if (!$o) throw new OrderError('Order not found.');
    $old = $o['order_status'];
    if ($new === 'missed') {
        if ($old !== 'ready' || !$o['pickup_deadline'] ||
            strtotime($o['pickup_deadline']) + 60 * (int)$o['pickup_grace_minutes'] >= time()) {
            throw new OrderError('This order can be marked missed only after its pickup deadline and grace period.');
        }
    } elseif (!in_array($new, $allowed[$old] ?? [], true)) {
        throw new OrderError("Cannot change an order from $old to $new.");
    }
    $col = ['accepted' => 'accepted_at', 'preparing' => 'preparing_started_at', 'ready' => 'ready_at', 'collected' => 'collected_at', 'missed' => 'missed_at'][$new] ?? null;
    $pdo->prepare('UPDATE orders SET order_status = ?' . ($col ? ", $col = NOW()" : '') . ' WHERE id = ?')->execute([$new, $oid]);

    if ($new === 'collected' && $o['payment_status'] === 'pending') {      // cash/UPI taken at the counter
        $pdo->prepare("UPDATE orders SET payment_status = 'paid' WHERE id = ?")->execute([$oid]);
        $pdo->prepare("UPDATE payments SET payment_status = 'paid', paid_at = NOW() WHERE order_id = ? AND payment_status = 'pending'")->execute([$oid]);
    }
    if ($new === 'cancelled') {   // only possible before cooking starts, so stock can safely go back
        $it = $pdo->prepare('SELECT menu_item_id, quantity FROM order_items WHERE order_id = ? ORDER BY menu_item_id'); $it->execute([$oid]);
        foreach ($it->fetchAll() as $r) {
            $m = $pdo->prepare('SELECT stock_quantity FROM menu_items WHERE id = ? FOR UPDATE'); $m->execute([$r['menu_item_id']]);
            $after = (int)$m->fetchColumn() + (int)$r['quantity'];
            $pdo->prepare('UPDATE menu_items SET stock_quantity = ? WHERE id = ?')->execute([$after, $r['menu_item_id']]);
            $pdo->prepare("INSERT INTO inventory_movements (menu_item_id, order_id, changed_by_user_id, movement_type, quantity_change, quantity_after, reason) VALUES (?,?,?,'cancellation_reversal',?,?,?)")
                ->execute([$r['menu_item_id'], $oid, $u['id'], $r['quantity'], $after, 'Cancelled before preparation']);
        }
        if ($o['ordering_channel'] === 'remote_web' && !settings()['cancelled_orders_consume_allowance'])
            $pdo->prepare('UPDATE daily_order_usage SET remote_orders_count = GREATEST(remote_orders_count - 1, 0) WHERE user_id = ? AND usage_date = ?')->execute([$o['user_id'], $o['usage_date']]);
    }
    $pdo->prepare('INSERT INTO order_status_history (order_id, changed_by_user_id, previous_status, new_status, reason) VALUES (?,?,?,?,?)')->execute([$oid, $u['id'], $old, $new, $reason]);
    $pdo->commit();
    json_out(['ok' => true]);
} catch (OrderError $e) { if ($pdo->inTransaction()) $pdo->rollBack(); json_out(['ok' => false, 'error' => $e->getMessage()], 422); }
catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log($e->getMessage()); json_out(['ok' => false, 'error' => 'Update failed.'], 500); }
