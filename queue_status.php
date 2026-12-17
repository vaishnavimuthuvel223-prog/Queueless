<?php
// Public board data (tokens only: no names, notes, payment refs or hashes).
// ?detail=1 (staff/admin only) adds the working queue incl. overdue flags.
require_once __DIR__ . '/../includes/functions.php';
$pdo = db(); $s = settings(); $today = local_today();
$tok = function (string $status, string $order, int $lim = 12) use ($pdo, $today) {
    $q = $pdo->prepare("SELECT token_number FROM orders WHERE token_date = ? AND order_status = ? ORDER BY $order LIMIT $lim");
    $q->execute([$today, $status]); return array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
};
$q = $pdo->prepare("SELECT token_number FROM orders WHERE token_date = ? AND order_status IN ('pending','accepted','delayed') ORDER BY COALESCE(requeued_at, created_at), id LIMIT 8");
$q->execute([$today]); $next = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
$allReady = $tok('ready', 'ready_at DESC, id DESC');
$q = $pdo->prepare("SELECT o.token_number FROM orders o
    WHERE o.token_date = ? AND o.order_status = 'ready'
      AND EXISTS (SELECT 1 FROM display_token_announcements a WHERE a.order_id = o.id)
    ORDER BY o.ready_at DESC, o.id DESC");
$q->execute([$today]); $called = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
$ready = array_values(array_diff($allReady, $called));
$q = $pdo->prepare("SELECT token_number FROM orders WHERE token_date = ? AND order_status = 'missed' ORDER BY missed_at DESC, id DESC");
$q->execute([$today]); $missed = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
$q = $pdo->prepare('SELECT id, token_number, created_at FROM display_token_announcements WHERE token_date = ? ORDER BY id DESC LIMIT 50');
$q->execute([$today]); $announcements = $q->fetchAll();
foreach ($announcements as &$announcement) {
    $announcement['id'] = (int)$announcement['id'];
    $announcement['token_number'] = (int)$announcement['token_number'];
}
$announcements = array_reverse($announcements);
$st = queue_stats();
$lastCall = $announcements ? (int)$announcements[count($announcements) - 1]['token_number'] : null;
$out = ['ok' => true, 'canteen' => $s['canteen_name'], 'open' => canteen_open($s), 'closure_message' => $s['closure_message'], 'time' => date('h:i:s A'),
    'date' => $today, 'now_serving' => $lastCall ?? ($ready[0] ?? null), 'last_called' => $lastCall, 'preparing' => $tok('preparing', 'preparing_started_at, id'), 'ready' => $ready, 'called' => $called, 'missed' => $missed, 'next' => $next, 'announcements' => $announcements,
    'crowd' => $st['crowd'], 'wait_minutes' => $st['wait_minutes'], 'active' => $st['active']];
if (!empty($_GET['detail'])) {
    require_role(['staff', 'admin'], true);
    $q = $pdo->prepare("SELECT o.id, o.token_number, o.order_type, o.order_status, o.payment_status, o.pickup_deadline, o.pickup_grace_minutes, o.total_amount, o.created_at,
        COALESCE(o.requeued_at, o.created_at) qa, GROUP_CONCAT(CONCAT(oi.quantity,'x ',oi.item_name_snapshot) SEPARATOR ', ') items
        FROM orders o JOIN order_items oi ON oi.order_id = o.id
        WHERE o.token_date = ? AND o.order_status IN ('pending','accepted','preparing','ready','delayed')
        GROUP BY o.id ORDER BY qa, o.id");
    $q->execute([$today]); $rows = $q->fetchAll();
    foreach ($rows as &$r) {
        $r['overdue'] = $r['pickup_deadline'] && strtotime($r['pickup_deadline']) < time();
        $r['can_mark_missed'] = $r['order_status'] === 'ready' && $r['pickup_deadline'] &&
            strtotime($r['pickup_deadline']) + 60 * (int)$r['pickup_grace_minutes'] < time();
    }
    $out['orders'] = $rows;
    $out['low_stock'] = $pdo->query('SELECT name, stock_quantity FROM menu_items WHERE stock_quantity <= low_stock_threshold ORDER BY stock_quantity')->fetchAll();
}
json_out($out);
