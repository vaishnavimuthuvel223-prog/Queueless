<?php
require_once __DIR__ . '/../includes/functions.php';
$u = public_student();
$orderId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$orderId || $orderId < 1) {
    http_response_code(400);
    exit('A valid order is required.');
}
$pdo = db();
$query = $pdo->prepare('SELECT id, token_number, token_date, ordering_channel, subtotal, discount_amount, service_fee, total_amount,
    payment_method, payment_status, order_status, created_at
    FROM orders WHERE id = ? AND user_id = ?');
$query->execute([$orderId, $u['id']]);
$order = $query->fetch();
if (!$order) {
    http_response_code(404);
    exit('Order not found.');
}
$itemsQuery = $pdo->prepare('SELECT item_name_snapshot, quantity, unit_price, discount_amount, line_total
    FROM order_items WHERE order_id = ? ORDER BY id');
$itemsQuery->execute([$orderId]);
$items = $itemsQuery->fetchAll();
$paymentMode = ['demo' => 'Online · Demo', 'online_gateway' => 'Online payment', 'cash' => 'Offline · Cash', 'upi' => 'Offline · UPI'][$order['payment_method']] ?? 'Not recorded';
$paymentStatus = ['demo_paid' => 'Demo paid · no real charge', 'paid' => 'Paid', 'pending' => 'Payment pending', 'failed' => 'Payment failed', 'refunded' => 'Refunded'][$order['payment_status']] ?? ucfirst($order['payment_status']);
$referenceQuery = $pdo->prepare('SELECT transaction_reference FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1');
$referenceQuery->execute([$orderId]);
$paymentReference = $referenceQuery->fetchColumn();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Digital bill · Token #<?= (int)$order['token_number'] ?> · QueueLess</title>
<style>
body{background:#f5f5f4;color:#292524;font:16px Arial,sans-serif;margin:0;padding:24px}.bill{background:white;border:1px solid #e7e5e4;border-radius:16px;margin:0 auto;max-width:620px;padding:28px}.bill-head{text-align:center;border-bottom:1px dashed #a8a29e;padding-bottom:18px}.bill-head h1{font-size:1.4rem;margin:0 0 6px}.bill-head p,.muted{color:#78716c}.token{font-size:2rem;font-weight:800;color:#166534;margin:8px 0}.meta,.totals,.item{display:flex;justify-content:space-between;gap:16px;padding:8px 0}.items{border-block:1px solid #e7e5e4;margin:18px 0;padding:8px 0}.totals.grand{border-top:1px solid #a8a29e;font-size:1.15rem;font-weight:800}.actions{display:flex;gap:10px;justify-content:center;margin:18px auto}.actions a,.actions button{border:0;border-radius:8px;padding:10px 16px;text-decoration:none;background:#166534;color:white;font-weight:bold}.actions a{background:#57534e}.note{text-align:center;font-size:.85rem;color:#78716c}@media print{body{background:white;padding:0}.bill{border:0;border-radius:0}.actions{display:none}}
</style>
</head>
<body>
<main class="bill">
<header class="bill-head">
<h1>QUEUELESS CANTEEN</h1>
<p>Digital bill · <?= e($order['ordering_channel'] === 'preorder' ? 'Preorder' : 'On-campus order') ?></p>
<div class="token">TOKEN #<?= (int)$order['token_number'] ?></div>
<p><?= e(date('d M Y, g:i A', strtotime($order['created_at']))) ?></p>
</header>
<section class="items" aria-label="Order items">
<?php foreach ($items as $item): ?>
<div class="item"><span><?= (int)$item['quantity'] ?> × <?= e($item['item_name_snapshot']) ?><small class="muted d-block">₹<?= number_format((float)$item['unit_price'], 2) ?> each<?= (float)$item['discount_amount'] > 0 ? ' · discount ₹' . number_format((float)$item['discount_amount'], 2) : '' ?></small></span><strong>₹<?= number_format((float)$item['line_total'], 2) ?></strong></div>
<?php endforeach; ?>
</section>
<div class="totals"><span>Subtotal</span><span>₹<?= number_format((float)$order['subtotal'], 2) ?></span></div>
<?php if ((float)$order['discount_amount'] > 0): ?><div class="totals"><span>Discount</span><span>−₹<?= number_format((float)$order['discount_amount'], 2) ?></span></div><?php endif; ?>
<?php if ((float)$order['service_fee'] > 0): ?><div class="totals"><span>Service fee</span><span>₹<?= number_format((float)$order['service_fee'], 2) ?></span></div><?php endif; ?>
<div class="totals grand"><span>Total</span><span>₹<?= number_format((float)$order['total_amount'], 2) ?></span></div>
<div class="meta"><span>Payment</span><span><?= e($paymentMode) ?> · <?= e($paymentStatus) ?></span></div>
<?php if ($paymentReference): ?><div class="meta"><span>Payment reference</span><span><?= e($paymentReference) ?></span></div><?php endif; ?>
<div class="meta"><span>Order status</span><span><?= e(ucfirst($order['order_status'])) ?></span></div>
<p class="note">Keep this bill and show token #<?= (int)$order['token_number'] ?> when collecting. Online payments in this demo are not real charges.</p>
</main>
<div class="actions"><a href="my_orders.php">Back to my orders</a><button type="button" onclick="window.print()">Print / Save as PDF</button></div>
</body>
</html>
