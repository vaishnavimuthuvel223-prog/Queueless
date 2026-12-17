<?php
require_once __DIR__ . '/../includes/functions.php'; require_once __DIR__ . '/../includes/header.php';
$from = trim((string)($_GET['from'] ?? local_today()));
$to = trim((string)($_GET['to'] ?? local_today()));
$validDate = fn($v) => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false && date('Y-m-d', strtotime($v)) === $v;
if (!$validDate($from) || !$validDate($to) || $from > $to || (strtotime($to) - strtotime($from)) > 366 * 86400) {
    $from = $to = local_today();
    $rangeError = 'Select valid dates with a range of no more than one year.';
} else {
    $rangeError = '';
}
$pdo = db(); $fromTime = $from . ' 00:00:00'; $toTime = date('Y-m-d H:i:s', strtotime($to . ' +1 day'));
$q = $pdo->prepare("SELECT COUNT(*) order_count,
    COALESCE(SUM(CASE WHEN ordering_channel IN ('remote_web','preorder') THEN 1 ELSE 0 END),0) online_count,
    COALESCE(SUM(CASE WHEN order_status='collected' THEN 1 ELSE 0 END),0) collected_count,
    COALESCE(SUM(CASE WHEN order_status='missed' THEN 1 ELSE 0 END),0) missed_count
    FROM orders WHERE created_at >= ? AND created_at < ? AND order_status <> 'cancelled'
      AND (notes IS NULL OR notes NOT LIKE 'TEST TOKEN CALL%')");
$q->execute([$fromTime, $toTime]); $orders = $q->fetch();
$q = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN p.payment_status='paid' THEN p.amount ELSE 0 END),0) received,
    COALESCE(SUM(CASE WHEN p.payment_status='demo_paid' THEN p.amount ELSE 0 END),0) demo_value
    FROM payments p JOIN orders o ON o.id=p.order_id
    WHERE o.created_at >= ? AND o.created_at < ? AND p.payment_status IN ('paid','demo_paid')
      AND (o.notes IS NULL OR o.notes NOT LIKE 'TEST TOKEN CALL%')");
$q->execute([$fromTime, $toTime]); $revenue = $q->fetch();
$q = $pdo->prepare("SELECT COALESCE(SUM(oi.quantity),0) sold_units,
    COALESCE(SUM(CASE WHEN oi.unit_cost_at_order IS NOT NULL THEN oi.quantity ELSE 0 END),0) costed_units,
    COALESCE(SUM(CASE WHEN oi.unit_cost_at_order IS NOT NULL THEN oi.line_total - (oi.unit_cost_at_order * oi.quantity) ELSE 0 END),0) tracked_profit
    FROM order_items oi JOIN orders o ON o.id=oi.order_id
    WHERE o.created_at >= ? AND o.created_at < ? AND o.order_status <> 'cancelled' AND o.payment_status IN ('paid','demo_paid')
      AND (o.notes IS NULL OR o.notes NOT LIKE 'TEST TOKEN CALL%')");
$q->execute([$fromTime, $toTime]); $sales = $q->fetch();
$q = $pdo->prepare("SELECT oi.item_name_snapshot, SUM(oi.quantity) units, SUM(oi.line_total) sales,
    SUM(CASE WHEN oi.unit_cost_at_order IS NOT NULL THEN oi.line_total-(oi.unit_cost_at_order*oi.quantity) ELSE 0 END) tracked_profit,
    SUM(CASE WHEN oi.unit_cost_at_order IS NOT NULL THEN oi.quantity ELSE 0 END) costed_units
    FROM order_items oi JOIN orders o ON o.id=oi.order_id
    WHERE o.created_at >= ? AND o.created_at < ? AND o.order_status <> 'cancelled' AND o.payment_status IN ('paid','demo_paid')
      AND (o.notes IS NULL OR o.notes NOT LIKE 'TEST TOKEN CALL%')
    GROUP BY oi.menu_item_id, oi.item_name_snapshot ORDER BY units DESC, sales DESC LIMIT 20");
$q->execute([$fromTime, $toTime]); $topItems = $q->fetchAll();
page_header('Sales & profit'); ?>
<div class="admin-hero mb-4"><div><span class="hero-kicker">BUSINESS OVERVIEW</span><h2 class="mb-1">Sales & performance</h2><p class="mb-0 text-muted">Collected totals and item sales from confirmed payments.</p></div><a class="btn btn-light" href="menu.php"><i class="bi bi-pencil-square me-1"></i>Manage menu</a></div>
<?php if ($rangeError): ?><div class="alert alert-warning"><?= e($rangeError) ?></div><?php endif; ?>
<form class="ql-card card p-3 mb-4 d-flex flex-row align-items-end gap-3 flex-wrap"><div><label class="form-label">From</label><input class="form-control" type="date" name="from" value="<?= e($from) ?>"></div><div><label class="form-label">To</label><input class="form-control" type="date" name="to" value="<?= e($to) ?>"></div><button class="btn btn-teal">Update report</button><a class="btn btn-outline-secondary" href="reports.php">Today</a></form>
<div class="row g-3 mb-4">
 <div class="col-6 col-xl-3"><div class="metric-card"><span>Online orders</span><strong><?= (int)$orders['online_count'] ?></strong><small>Not cancelled</small></div></div>
 <div class="col-6 col-xl-3"><div class="metric-card"><span>Payments actually received</span><strong>₹<?= number_format((float)$revenue['received'],2) ?></strong><small>Paid transactions only; demo excluded</small></div></div>
 <div class="col-6 col-xl-3"><div class="metric-card"><span>Demo online sales value</span><strong>₹<?= number_format((float)$revenue['demo_value'],2) ?></strong><small>Recorded for testing; not real money</small></div></div>
 <div class="col-6 col-xl-3"><div class="metric-card"><span>Food units in confirmed orders</span><strong><?= (int)$sales['sold_units'] ?></strong><small>Includes paid and demo-paid orders</small></div></div>
 <div class="col-6 col-xl-3"><div class="metric-card"><span>Tracked gross margin</span><strong>₹<?= number_format((float)$sales['tracked_profit'],2) ?></strong><small>Estimated from <?= (int)$sales['costed_units'] ?> / <?= (int)$sales['sold_units'] ?> costed units</small></div></div>
</div>
<div class="ql-card card p-4"><div class="d-flex justify-content-between align-items-center mb-3"><div><h4 class="mb-1">Best sellers</h4><p class="text-muted small mb-0">Margin is estimated only for order lines with cost captured at checkout; demo payments are not cash received.</p></div><span class="badge text-bg-danger"><?= (int)$orders['missed_count'] ?> missed pickups</span></div>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>#</th><th>Food</th><th>Units sold</th><th>Sales</th><th>Tracked profit</th><th>Cost coverage</th></tr></thead><tbody>
<?php foreach ($topItems as $index => $item): ?><tr><td><?= $index+1 ?></td><td class="fw-semibold"><?= e($item['item_name_snapshot']) ?></td><td><?= (int)$item['units'] ?></td><td>₹<?= number_format((float)$item['sales'],2) ?></td><td>₹<?= number_format((float)$item['tracked_profit'],2) ?></td><td><?= (int)$item['costed_units'] ?> / <?= (int)$item['units'] ?></td></tr><?php endforeach; ?>
<?php if (!$topItems): ?><tr><td colspan="6" class="text-center text-muted py-4">No paid sales in this date range.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php require __DIR__ . '/../includes/footer.php';
