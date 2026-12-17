<?php
require_once __DIR__ . '/../includes/functions.php';
$pdo = db();
$q = $pdo->prepare("SELECT o.id, o.token_number, o.total_amount, o.payment_method, o.payment_status,
        (SELECT MAX(a.created_at) FROM display_token_announcements a WHERE a.order_id=o.id) last_called_at
    FROM orders o
    WHERE o.token_date=? AND o.order_status='ready'
    ORDER BY o.ready_at DESC, o.id DESC");
$q->execute([local_today()]);
$orders = $q->fetchAll();
$itemQuery = $pdo->prepare('SELECT menu_item_id, quantity, item_name_snapshot, unit_price, discount_amount, line_total FROM order_items WHERE order_id = ? ORDER BY id');
foreach ($orders as &$order) {
    $itemQuery->execute([(int)$order['id']]);
    $order['items'] = array_map(static function (array $item): array {
        return [
            'name' => $item['item_name_snapshot'],
            'quantity' => (int)$item['quantity'],
            'unit_price' => (float)$item['unit_price'],
            'line_total' => (float)$item['line_total'],
        ];
    }, $itemQuery->fetchAll());
    $order['id'] = (int)$order['id'];
    $order['token_number'] = (int)$order['token_number'];
    $order['total_amount'] = (float)$order['total_amount'];
    $order['payment_mode'] = match ($order['payment_method']) {
        'cash' => 'Offline · Cash',
        'upi' => 'Offline · UPI',
        'demo' => 'Online · Demo',
        'online_gateway' => 'Online',
        default => 'Not recorded',
    };
    $order['payment_label'] = match ($order['payment_status']) {
        'paid' => 'Paid',
        'demo_paid' => 'Demo paid',
        'pending' => 'Payment pending',
        'refunded' => 'Refunded',
        default => ucfirst((string)$order['payment_status']),
    };
}
unset($order);
$activeQuery = $pdo->prepare("SELECT o.id, o.token_number, o.ordering_channel, o.order_status, o.total_amount, o.payment_status,
        GROUP_CONCAT(CONCAT(oi.quantity, 'x ', oi.item_name_snapshot) ORDER BY oi.id SEPARATOR ', ') items
    FROM orders o JOIN order_items oi ON oi.order_id = o.id
    WHERE o.token_date = ? AND o.order_status IN ('pending','accepted','preparing','delayed')
    GROUP BY o.id ORDER BY COALESCE(o.requeued_at, o.created_at), o.id");
$activeQuery->execute([local_today()]);
$activeOrders = array_map(static function (array $order): array {
    $order['id'] = (int)$order['id'];
    $order['token_number'] = (int)$order['token_number'];
    $order['total_amount'] = (float)$order['total_amount'];
    return $order;
}, $activeQuery->fetchAll());
json_out(['ok' => true, 'orders' => $orders, 'active_orders' => $activeOrders]);
