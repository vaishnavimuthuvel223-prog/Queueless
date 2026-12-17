<?php
// Student's OWN orders only (identified by session, never by a posted user id).
require_once __DIR__ . '/../includes/functions.php';
$u = public_student();
$q = db()->prepare("SELECT o.id, o.token_number, o.token_date, o.ordering_channel, o.subtotal, o.discount_amount, o.service_fee, o.order_status, o.payment_method, o.payment_status, o.total_amount, o.pickup_deadline, o.created_at,
   (SELECT COUNT(*) FROM orders x WHERE x.token_date = o.token_date AND x.order_status IN ('pending','accepted','preparing','delayed')
      AND (COALESCE(x.requeued_at,x.created_at), x.id) < (COALESCE(o.requeued_at,o.created_at), o.id)) ahead,
   (SELECT GROUP_CONCAT(CONCAT(quantity,'x ',item_name_snapshot) SEPARATOR ', ') FROM order_items WHERE order_id = o.id) items
   FROM orders o WHERE o.user_id = ? ORDER BY o.id DESC LIMIT 30");
$q->execute([$u['id']]);
$rows = $q->fetchAll(); $st = queue_stats();
foreach ($rows as &$r) $r['est_wait_minutes'] = in_array($r['order_status'], ['pending','accepted','delayed','preparing']) ? (int)ceil(($r['ahead'] + 1) / max(1, settings()['parallel_preparation_capacity'])) * (int)settings()['default_preparation_time_minutes'] : 0;
json_out(['ok' => true, 'orders' => $rows, 'crowd' => $st['crowd']] );
