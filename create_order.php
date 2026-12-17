<?php
/**
 * One endpoint, three channels, chosen from the SESSION ROLE and validated mode:
 *   student onsite -> remote_web order (OTP/QR required; no daily limit or preorder slot)
 *   student preorder -> preorder (one per day, admin slot, policy acceptance, service fee)
 *   staff / admin  -> counter order (no limit, no OTP, never touches daily_order_usage)
 * Lock order: usage/user -> settings -> otp -> menu_items(asc id) -> slot -> token_sequences.
 */
require_once __DIR__ . '/../includes/functions.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'POST required'], 405);
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$requestedMode = (string)($in['order_mode'] ?? '');
if (in_array($requestedMode, ['onsite', 'preorder'], true)) {
    // Public student ordering uses the browser-bound guest identity rather
    // than requiring a signed-in account role.
    $u = public_student();
    $student = db()->prepare("SELECT id FROM users WHERE id = ? AND role = 'student' AND is_active = 1");
    $student->execute([(int)($u['id'] ?? 0)]);
    if (($u['role'] ?? '') !== 'student' || !$student->fetchColumn()) {
        json_out(['ok' => false, 'error' => 'Student ordering is unavailable in this session. Refresh the page and try again.'], 403);
    }
} else {
    // Counter orders remain restricted to active staff/admin accounts.
    $u = require_role(['staff', 'admin'], true);
}
csrf_check(true);
$studentOrder = $u['role'] === 'student';
$mode = $studentOrder ? (string)($in['order_mode'] ?? 'onsite') : 'counter';
if ($studentOrder && !in_array($mode, ['onsite', 'preorder'], true)) {
    json_out(['ok' => false, 'error' => 'Choose an onsite OTP order or a preorder.'], 422);
}
$preorder = $studentOrder && $mode === 'preorder';
$remote = $studentOrder && !$preorder;

// ---- sanitize cart: id => qty (prices are NEVER read from the request) ----
$want = [];
foreach ((array)($in['items'] ?? []) as $r) {
    $id = (int)($r['id'] ?? 0); $qty = (int)($r['qty'] ?? 0);
    if ($id > 0 && $qty > 0) $want[$id] = min(20, ($want[$id] ?? 0) + $qty);
}
if (!$want || count($want) > 15) json_out(['ok' => false, 'error' => 'Your cart is empty or too large.'], 422);
ksort($want);

$pdo = db();
// InnoDB can pick a deadlock victim when two requests first-insert the same usage/token row: retry the WHOLE transaction (nothing was committed).
for ($attempt = 1; ; $attempt++) try {
    $pdo->beginTransaction();
    $today = local_today(); $now = date('Y-m-d H:i:s'); $uid = $u['id'];
    $usage = null; $otp = null; $policy = null; $slot = null;
    $cfg = settings();

    if ($remote) {
        // Preserve legacy usage statistics; this counter no longer limits OTP orders.
        $pdo->prepare('INSERT INTO daily_order_usage (user_id, usage_date, remote_orders_count, daily_limit_snapshot) VALUES (?,?,0,?) ON DUPLICATE KEY UPDATE id = id')
            ->execute([$uid, $today, $cfg['default_daily_remote_order_limit']]);
        $q = $pdo->prepare('SELECT * FROM daily_order_usage WHERE user_id = ? AND usage_date = ? FOR UPDATE');
        $q->execute([$uid, $today]); $usage = $q->fetch();
    }
    if ($preorder) {
        // Serialize this student's preorder attempts so concurrent requests cannot exceed one per day.
        $q = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'student' AND is_active = 1 FOR UPDATE");
        $q->execute([$uid]);
        if (!$q->fetchColumn()) throw new OrderError('Your student account is not active.');
        $q = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id = ? AND ordering_channel = 'preorder' AND created_at >= ? AND created_at < ?");
        $q->execute([$uid, $today . ' 00:00:00', date('Y-m-d H:i:s', strtotime($today . ' +1 day'))]);
        if ((int)$q->fetchColumn() > 0) throw new OrderError('You have already used your one preorder for today.');
    }
    // Fresh settings under lock (portable to XAMPP's MariaDB).
    $cfg = $pdo->query('SELECT * FROM canteen_settings WHERE id = 1 FOR UPDATE')->fetch();
    if ($preorder && empty($cfg['preorders_enabled'])) throw new OrderError('Preorders are currently closed by the canteen.');
    if ($remote) {
        if (!canteen_open($cfg)) throw new OrderError('The canteen is closed right now. Remote orders are not available.');
    }
    if ($studentOrder) {
        $q = $pdo->prepare('SELECT * FROM policy_versions WHERE policy_key = ? AND is_active = 1');
        $q->execute([$cfg['required_policy_key']]); $policy = $q->fetch();
        if ($preorder && !$policy) throw new OrderError('The preorder refund policy is unavailable. Please contact the canteen.');
        if ($policy && empty($in['accept_policy'])) throw new OrderError('Please accept the missed-pickup policy to continue.');
    }
    if ($remote) {
        // 3) OTP/QR challenge revalidated on the server  [lock #3]
        $cid = $_SESSION['otp_challenge_id'] ?? '';
        $q = $pdo->prepare('SELECT * FROM otp_challenges WHERE challenge_id = ? AND user_id = ? AND ordering_session_hash = ? FOR UPDATE');
        $q->execute([$cid, $uid, hash('sha256', session_id())]); $otp = $q->fetch();
        if (!$otp || $otp['verification_status'] !== 'verified' || $otp['used_at'] !== null || $otp['order_id'] !== null)
            throw new OrderError('Canteen verification is required (or this code was already used). Please verify again.');
        $vExpiry = strtotime($otp['verified_at']) + 60 * (int)$cfg['onsite_verification_valid_minutes'];
        if ($vExpiry < time()) throw new OrderError('Your verification has expired. Please verify again.');
    }

    // 4) menu rows, ascending id  [lock #4]
    $ph = implode(',', array_fill(0, count($want), '?'));
    $q = $pdo->prepare("SELECT * FROM menu_items WHERE id IN ($ph) ORDER BY id FOR UPDATE");
    $q->execute(array_keys($want)); $menu = $q->fetchAll();
    if (count($menu) !== count($want)) throw new OrderError('An item in your cart no longer exists.');
    $offers = active_offers(); $lines = []; $subtotal = 0.0; $discount = 0.0; $maxPrep = 0;
    foreach ($menu as $m) {
        $qty = $want[$m['id']];
        if (!$m['is_available']) throw new OrderError($m['name'] . ' is currently unavailable.');
        if ($m['stock_quantity'] < $qty) throw new OrderError('Only ' . (int)$m['stock_quantity'] . ' of ' . $m['name'] . ' left.');
        [$d] = line_discount($m, $qty, $offers);
        $gross = round($m['price'] * $qty, 2);
        $lines[] = ['m' => $m, 'qty' => $qty, 'disc' => $d, 'total' => round($gross - $d, 2)];
        $subtotal += $gross; $discount += $d; $maxPrep = max($maxPrep, (int)$m['preparation_time_minutes']);
    }
    $subtotal = round($subtotal, 2); $discount = round($discount, 2); $total = round($subtotal - $discount, 2);

    $serviceFee = $preorder ? 10.00 : 0.00;
    // Only off-site preorders reserve one of the admin-published pickup slots.
    if ($preorder) {
        $q = $pdo->prepare('SELECT * FROM pickup_slots WHERE id = ? AND is_active = 1 FOR UPDATE');
        $q->execute([(int)($in['pickup_slot_id'] ?? 0)]); $slot = $q->fetch();
        if (!$slot || $slot['slot_date'] < $today || ($slot['slot_date'] === $today && $slot['end_time'] <= date('H:i:s')))
            throw new OrderError('Please choose an active preorder slot that has not ended.');
        $q = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE pickup_slot_id = ? AND ordering_channel = 'preorder' AND order_status NOT IN ('cancelled','missed')");
        $q->execute([$slot['id']]);
        if ($q->fetchColumn() >= $slot['max_capacity']) throw new OrderError('That pickup slot is full. Choose another.');
        $deadline = $slot['slot_date'] . ' ' . $slot['end_time'];
    } else {
        $deadline = date('Y-m-d H:i:s', time() + 60 * ($maxPrep + (int)$cfg['pickup_window_minutes']));
    }
    $total = round($total + $serviceFee, 2);

    $tokenDate = $preorder ? $slot['slot_date'] : $today;
    // Reserve future preorders in the token sequence for their pickup date.
    $pdo->prepare('INSERT INTO token_sequences (token_date, last_number) VALUES (?,0) ON DUPLICATE KEY UPDATE id = id')->execute([$tokenDate]);
    $q = $pdo->prepare('SELECT id, last_number FROM token_sequences WHERE token_date = ? FOR UPDATE');
    $q->execute([$tokenDate]); $seq = $q->fetch(); $token = (int)$seq['last_number'] + 1;
    $pdo->prepare('UPDATE token_sequences SET last_number = ? WHERE id = ?')->execute([$token, $seq['id']]);

    // 7) order row
    if ($remote) {
        $pdo->prepare("INSERT INTO orders (token_number, token_date, user_id, order_type, ordering_channel, verification_method, verification_status, verified_at,
            verification_expires_at, policy_version_id, usage_date, pickup_slot_id, subtotal, discount_amount, service_fee, total_amount, payment_method, payment_status,
            order_status, pickup_deadline, pickup_grace_minutes)
            VALUES (?,?,?,'online','remote_web',?,'verified',?,?,?,?,NULL,?,?,0,?,'demo','demo_paid','pending',?,?)")
            ->execute([$token, $tokenDate, $uid, $otp['challenge_method'], $otp['verified_at'], date('Y-m-d H:i:s', $vExpiry), $policy['id'] ?? null, $today,
                $subtotal, $discount, $total, $deadline, $cfg['pickup_grace_period_minutes']]);
    } elseif ($preorder) {
        $pdo->prepare("INSERT INTO orders (token_number, token_date, user_id, order_type, ordering_channel, verification_method, verification_status,
            policy_version_id, pickup_slot_id, subtotal, discount_amount, service_fee, total_amount, payment_method, payment_status,
            order_status, pickup_deadline, pickup_grace_minutes, notes)
            VALUES (?,?,?,'online','preorder','not_applicable','not_required',?,?,?,?,?,?,'demo','demo_paid','pending',?,?,?)")
            ->execute([$token, $tokenDate, $uid, $policy['id'], $slot['id'], $subtotal, $discount, $serviceFee, $total, $deadline,
                $cfg['pickup_grace_period_minutes'], 'PREORDER']);
    } else {
        $pdo->prepare("INSERT INTO orders (token_number, token_date, created_by_staff_id, order_type, ordering_channel, verification_method, verification_status,
            subtotal, discount_amount, service_fee, total_amount, payment_method, payment_status, order_status, pickup_deadline, pickup_grace_minutes, notes, accepted_at)
            VALUES (?,?,?,'counter','counter','staff_verification','not_required',?,?,0,?,'cash','pending','accepted',?,?,?,NOW())")
            ->execute([$token, $today, $uid, $subtotal, $discount, $total, $deadline, $cfg['pickup_grace_period_minutes'], mb_substr(trim((string)($in['notes'] ?? '')), 0, 200) ?: null]);
    }
    $oid = (int)$pdo->lastInsertId();

    // 8) items + stock deduction + inventory trail
    $ins = $pdo->prepare('INSERT INTO order_items (order_id, menu_item_id, item_name_snapshot, unit_price, unit_cost_at_order, quantity, discount_amount, line_total) VALUES (?,?,?,?,?,?,?,?)');
    $dec = $pdo->prepare('UPDATE menu_items SET stock_quantity = stock_quantity - ? WHERE id = ? AND stock_quantity >= ?');
    $mov = $pdo->prepare("INSERT INTO inventory_movements (menu_item_id, order_id, changed_by_user_id, movement_type, quantity_change, quantity_after, reason) VALUES (?,?,?,'sale',?,?,?)");
    foreach ($lines as $l) {
        $m = $l['m'];
        $ins->execute([$oid, $m['id'], $m['name'], $m['price'], $m['unit_cost'], $l['qty'], $l['disc'], $l['total']]);
        $dec->execute([$l['qty'], $m['id'], $l['qty']]);
        if ($dec->rowCount() !== 1) throw new OrderError('Stock changed for ' . $m['name'] . '. Please try again.');
        $mov->execute([$m['id'], $oid, $uid, -$l['qty'], $m['stock_quantity'] - $l['qty'], 'Order token #' . $token]);
    }
    $pdo->prepare('INSERT INTO order_status_history (order_id, changed_by_user_id, previous_status, new_status, reason) VALUES (?,?,NULL,?,?)')
        ->execute([$oid, $uid, $studentOrder ? 'pending' : 'accepted', $preorder ? 'Off-site preorder placed' : ($remote ? 'OTP-verified order placed' : 'Counter order created')]);
    $pdo->prepare('INSERT INTO payments (order_id, payment_method, amount, transaction_reference, payment_status, paid_at) VALUES (?,?,?,?,?,?)')
        ->execute([$oid, $studentOrder ? 'demo' : 'cash', $total, $studentOrder ? 'DEMO-' . $oid : null, $studentOrder ? 'demo_paid' : 'pending', $studentOrder ? $now : null]);

    if ($remote) {
        $pdo->prepare('UPDATE otp_challenges SET used_at = NOW(), order_id = ? WHERE id = ?')->execute([$oid, $otp['id']]);
        $pdo->prepare('UPDATE daily_order_usage SET remote_orders_count = remote_orders_count + 1, daily_limit_snapshot = ?, last_remote_order_at = NOW() WHERE id = ?')
            ->execute([$cfg['default_daily_remote_order_limit'], $usage['id']]);
        unset($_SESSION['otp_challenge_id']);
    }
    if ($studentOrder && $policy) $pdo->prepare('INSERT INTO order_policy_acceptances (user_id, order_id, policy_version_id, accepted_policy_version, acceptance_source, audit_metadata) VALUES (?,?,?,?,?,?)')
        ->execute([$uid, $oid, $policy['id'], $policy['version_number'], 'mobile_web', json_encode(['ua' => mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 120)])]);
    $pdo->commit();
    json_out(['ok' => true, 'order_id' => $oid, 'token' => $token, 'total' => $total, 'service_fee' => $serviceFee,
        'order_mode' => $preorder ? 'preorder' : ($remote ? 'onsite' : 'counter'), 'message' => 'Order placed. Your token is #' . $token . '.']);
} catch (OrderError $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_out(['ok' => false, 'error' => $e->getMessage()], 422);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($e instanceof PDOException && in_array((int)($e->errorInfo[1] ?? 0), [1213, 1205], true) && $attempt < 5) { usleep(random_int(20000, 120000)); continue; }
    error_log('create_order: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Could not place the order. Nothing was charged or counted. Please try again.'], 500);
}
