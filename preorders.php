<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/header.php';

$today = local_today();
$from = date('Y-m-d', strtotime($today . ' -7 days'));
$q = db()->prepare("SELECT o.id, o.token_number, o.token_date, o.created_at, o.order_status, o.payment_status,
        o.subtotal, o.discount_amount, o.service_fee, o.total_amount, u.name student_name,
        ps.slot_name, ps.start_time, ps.end_time,
        GROUP_CONCAT(CONCAT(oi.quantity, ' × ', oi.item_name_snapshot) ORDER BY oi.id SEPARATOR ', ') items
    FROM orders o
    LEFT JOIN users u ON u.id = o.user_id
    LEFT JOIN pickup_slots ps ON ps.id = o.pickup_slot_id
    JOIN order_items oi ON oi.order_id = o.id
    WHERE o.ordering_channel = 'preorder' AND o.token_date >= ?
    GROUP BY o.id
    ORDER BY o.token_date, ps.start_time, o.token_number");
$q->execute([$from]);
$orders = $q->fetchAll();

page_header('Student preorders'); ?>
<style>
.preorder-hero{padding:26px;border-radius:22px;color:#fff;background:linear-gradient(115deg,#431407,#c2410c 60%,#f97316)}
.preorder-hero p{color:#ffedd5}.preorder-table{border:1px solid #f0e5db;border-radius:18px;overflow:hidden}
.preorder-table th{white-space:nowrap;background:#fff7ed;color:#7c2d12;font-size:.8rem;text-transform:uppercase}
.preorder-total{font-weight:800;color:#9a3412}
</style>
<main class="container py-4">
 <section class="preorder-hero mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
   <div><span class="small fw-bold text-uppercase">Off-site bookings</span><h1 class="h3 mt-1 mb-1">Student preorders</h1>
    <p class="mb-0">Review pickup slots, item details, amounts and payment state. Preorders enter the live token queue on their pickup date.</p></div>
   <a class="btn btn-light fw-bold" href="dashboard.php"><i class="bi bi-calendar2-week me-1"></i>Manage pickup slots</a>
  </div>
 </section>
 <section class="card border-0 shadow-sm p-3 p-md-4">
  <div class="d-flex justify-content-between align-items-center mb-3"><div><h2 class="h5 mb-1">Bookings</h2>
   <div class="small text-muted">Upcoming pickups and the last seven days · <?= count($orders) ?> preorder(s)</div></div>
   <a class="btn btn-outline-dark btn-sm" href="calls.php">Token calls</a></div>
  <?php if (!$orders): ?><div class="text-center text-muted py-5"><i class="bi bi-calendar2-x fs-1"></i><div class="mt-2">No preorders in this period.</div></div>
  <?php else: ?><div class="table-responsive preorder-table"><table class="table table-hover align-middle mb-0">
   <thead><tr><th>Pickup</th><th>Student</th><th>Token</th><th>Food</th><th>Amount</th><th>Payment</th><th>Status</th><th>Bill</th></tr></thead><tbody>
   <?php foreach ($orders as $order): ?><tr>
    <td><strong><?= e(date('D, M j', strtotime($order['token_date']))) ?></strong><div class="small text-muted"><?= e($order['slot_name'] ?? 'Pickup slot unavailable') ?><?= $order['start_time'] ? ' · ' . e(date('g:i A', strtotime($order['start_time']))) . '–' . e(date('g:i A', strtotime($order['end_time']))) : '' ?></div></td>
    <td><?= e($order['student_name'] ?? 'Student account unavailable') ?><div class="small text-muted">Placed <?= e(date('M j, g:i A', strtotime($order['created_at']))) ?></div></td>
    <td><strong class="token-big">#<?= (int)$order['token_number'] ?></strong></td>
    <td><?= e($order['items']) ?></td>
    <td><span class="preorder-total">₹<?= number_format((float)$order['total_amount'], 2) ?></span><div class="small text-muted">₹<?= number_format((float)$order['service_fee'], 2) ?> preorder fee</div></td>
    <td><span class="badge <?= $order['payment_status'] === 'paid' ? 'text-bg-success' : 'text-bg-warning' ?>"><?= $order['payment_status'] === 'demo_paid' ? 'Demo paid' : e(ucwords(str_replace('_', ' ', $order['payment_status']))) ?></span></td>
    <td><span class="badge text-bg-light"><?= e(ucfirst($order['order_status'])) ?></span></td>
    <td><a class="btn btn-sm btn-outline-dark" href="bill.php?id=<?= (int)$order['id'] ?>" target="_blank" rel="noopener"><i class="bi bi-receipt me-1"></i>Digital bill</a></td>
   </tr><?php endforeach; ?>
   </tbody></table></div><?php endif; ?>
  <p class="small text-muted mt-3 mb-0">Online payment is demo-only until a payment gateway is configured; “Demo paid” does not mean money was received.</p>
 </section>
</main>
<?php require __DIR__ . '/../includes/footer.php';
