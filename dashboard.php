<?php
require_once __DIR__ . '/../includes/functions.php'; require_once __DIR__ . '/../includes/header.php';
$u = current_user(); $pdo = db(); $s = settings(); $queue = queue_stats(); $msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'create_slot') {
        $slotName = trim((string)($_POST['slot_name'] ?? ''));
        $slotDate = trim((string)($_POST['slot_date'] ?? ''));
        $startTime = trim((string)($_POST['start_time'] ?? ''));
        $endTime = trim((string)($_POST['end_time'] ?? ''));
        $capacity = filter_var($_POST['max_capacity'] ?? null, FILTER_VALIDATE_INT);
        $validDate = DateTime::createFromFormat('!Y-m-d', $slotDate);
        if (!$slotName || strlen($slotName) > 60 || !$validDate || $validDate->format('Y-m-d') !== $slotDate ||
            $slotDate < local_today() || !preg_match('/^\d{2}:\d{2}$/', $startTime) || !preg_match('/^\d{2}:\d{2}$/', $endTime) ||
            $startTime >= $endTime || $capacity === false || $capacity < 1 || $capacity > 1000) {
            $err = 'Enter a slot name, future date, valid time range and capacity from 1 to 1000.';
        } elseif ($slotDate === local_today() && $endTime . ':00' <= date('H:i:s')) {
            $err = 'A slot for today must end later than the current time.';
        } else {
            if (isset($_POST['is_active'])) {
                $activeCount = $pdo->prepare('SELECT COUNT(*) FROM pickup_slots WHERE is_active = 1 AND (slot_date > ? OR (slot_date = ? AND end_time > ?))');
                $activeCount->execute([local_today(), local_today(), date('H:i:s')]);
                if ((int)$activeCount->fetchColumn() >= 2) $err = 'Only two pickup slots can be enabled at a time. Disable another slot first.';
            }
            if (!$err) {
                try {
                    $insert = $pdo->prepare('INSERT INTO pickup_slots (slot_name,slot_date,start_time,end_time,max_capacity,is_active) VALUES (?,?,?,?,?,?)');
                    $insert->execute([$slotName, $slotDate, $startTime . ':00', $endTime . ':00', $capacity, isset($_POST['is_active']) ? 1 : 0]);
                    $msg = 'Preorder pickup slot created.';
                } catch (PDOException $e) {
                    if ((int)($e->errorInfo[1] ?? 0) === 1062) $err = 'A slot with that date and time already exists.';
                    else throw $e;
                }
            }
        }
    } elseif (($_POST['action'] ?? '') === 'set_preorders') {
        $enabled = isset($_POST['preorders_enabled']) ? 1 : 0;
        $pdo->prepare('UPDATE canteen_settings SET preorders_enabled = ?, updated_by_user_id = ? WHERE id = 1')
            ->execute([$enabled, $u['id'] ?? null]);
        $s['preorders_enabled'] = $enabled;
        $msg = $enabled ? 'Preorders are open.' : 'Preorders are closed.';
    } else {
    $slotId = filter_var($_POST['slot_id'] ?? null, FILTER_VALIDATE_INT);
    $capacity = filter_var($_POST['max_capacity'] ?? null, FILTER_VALIDATE_INT);
    if (!$slotId || $capacity === false || $capacity < 1 || $capacity > 1000) {
        $err = 'Choose a pickup slot and capacity from 1 to 1000.';
    } else {
        $q = $pdo->prepare("SELECT slot_date, max_capacity, is_active, (SELECT COUNT(*) FROM orders o WHERE o.pickup_slot_id = ps.id AND o.ordering_channel='preorder' AND o.order_status NOT IN ('cancelled','missed')) booked FROM pickup_slots ps WHERE id = ?");
        $q->execute([$slotId]); $slotState = $q->fetch();
        if (!$slotState) {
            $err = 'That pickup slot no longer exists.';
        } elseif (isset($_POST['is_active'])) {
            $activeCount = $pdo->prepare('SELECT COUNT(*) FROM pickup_slots WHERE is_active = 1 AND id <> ? AND (slot_date > ? OR (slot_date = ? AND end_time > ?))');
            $activeCount->execute([$slotId, local_today(), local_today(), date('H:i:s')]);
            if ((int)$activeCount->fetchColumn() >= 2) $err = 'Only two pickup slots can be enabled at a time. Disable another slot first.';
        }
        if (!$err && $slotState && $capacity < (int)$slotState['booked']) {
            $err = 'Capacity cannot be lower than existing bookings.';
        } elseif (!$err && $slotState) {
            $q = $pdo->prepare('UPDATE pickup_slots SET max_capacity = ?, is_active = ? WHERE id = ?');
            $q->execute([$capacity, isset($_POST['is_active']) ? 1 : 0, $slotId]);
            $msg = 'Pickup slot updated.';
        }
    }
    }
}

$today = local_today();
$dayStart = $today . ' 00:00:00';
$tomorrow = date('Y-m-d H:i:s', strtotime($today . ' +1 day'));
$weekStart = date('Y-m-d 00:00:00', strtotime($today . ' -6 days'));
$q = $pdo->prepare("SELECT DATE(created_at) day, COUNT(*) orders_count,
    COALESCE(SUM(CASE WHEN payment_status='paid' THEN total_amount ELSE 0 END),0) revenue
    FROM orders WHERE created_at >= ? AND created_at < ? AND order_status <> 'cancelled'
      AND (notes IS NULL OR notes NOT LIKE 'TEST TOKEN CALL%')
    GROUP BY DATE(created_at) ORDER BY day");
$q->execute([$weekStart, $tomorrow]); $weekRows = $q->fetchAll(); $weekByDay = [];
foreach ($weekRows as $row) $weekByDay[$row['day']] = $row;
$week = [];
for ($i = 6; $i >= 0; $i--) {
    $day = date('Y-m-d', strtotime($today . " -$i days"));
    $week[] = ['label' => date('D', strtotime($day)), 'orders' => (int)($weekByDay[$day]['orders_count'] ?? 0), 'revenue' => (float)($weekByDay[$day]['revenue'] ?? 0)];
}
$maxOrders = max(1, ...array_column($week, 'orders'));
$q = $pdo->prepare("SELECT COUNT(*) total_orders,
    COALESCE(SUM(CASE WHEN ordering_channel IN ('remote_web','preorder') THEN 1 ELSE 0 END),0) online_orders,
    COALESCE(SUM(CASE WHEN order_status='collected' THEN 1 ELSE 0 END),0) collected_orders,
    COALESCE(SUM(CASE WHEN order_status='missed' THEN 1 ELSE 0 END),0) missed_orders
    FROM orders WHERE created_at >= ? AND created_at < ? AND order_status <> 'cancelled'
      AND (notes IS NULL OR notes NOT LIKE 'TEST TOKEN CALL%')");
$q->execute([$dayStart, $tomorrow]); $todayOrders = $q->fetch();
$q = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN p.payment_status='paid' THEN p.amount ELSE 0 END),0) received,
    COALESCE(SUM(CASE WHEN p.payment_status='demo_paid' THEN p.amount ELSE 0 END),0) demo_value
    FROM payments p JOIN orders o ON o.id=p.order_id WHERE o.created_at >= ? AND o.created_at < ?
      AND (o.notes IS NULL OR o.notes NOT LIKE 'TEST TOKEN CALL%')");
$q->execute([$dayStart, $tomorrow]); $todayPayment = $q->fetch();
$q = $pdo->prepare("SELECT COALESCE(SUM(oi.quantity),0) units
    FROM order_items oi JOIN orders o ON o.id=oi.order_id
    WHERE o.created_at >= ? AND o.created_at < ? AND o.order_status <> 'cancelled'
      AND (o.notes IS NULL OR o.notes NOT LIKE 'TEST TOKEN CALL%')");
$q->execute([$dayStart, $tomorrow]); $unitsSold = (int)$q->fetchColumn();
$q = $pdo->prepare("SELECT ps.id, ps.slot_name, ps.slot_date, ps.start_time, ps.end_time, ps.max_capacity, ps.is_active,
    (SELECT COUNT(*) FROM orders o WHERE o.pickup_slot_id=ps.id AND o.ordering_channel='preorder' AND o.order_status NOT IN ('cancelled','missed')) booked
    FROM pickup_slots ps WHERE ps.slot_date >= ? ORDER BY ps.slot_date, ps.start_time LIMIT 100");
$q->execute([$today]); $slots = $q->fetchAll();
$upcomingSlots = array_values(array_filter($slots, static fn(array $slot): bool =>
    $slot['slot_date'] > $today || $slot['end_time'] > date('H:i:s')
));
$enabledSlots = array_values(array_filter($upcomingSlots, static fn(array $slot): bool => (bool)$slot['is_active']));
$pausedSlots = array_values(array_filter($upcomingSlots, static fn(array $slot): bool => !(bool)$slot['is_active']));
$hasAvailableSlot = false;
foreach ($slots as $slot) {
    if ($slot['is_active'] && (int)$slot['booked'] < (int)$slot['max_capacity'] &&
        ($slot['slot_date'] > $today || $slot['end_time'] > date('H:i:s'))) {
        $hasAvailableSlot = true;
        break;
    }
}
$preOrdersOpen = !empty($s['preorders_enabled']) && $hasAvailableSlot;
$lowStock = $pdo->query('SELECT id, name, stock_quantity, low_stock_threshold FROM menu_items WHERE is_available=1 AND stock_quantity <= low_stock_threshold ORDER BY stock_quantity, name LIMIT 8')->fetchAll();
$activeMenuItems = (int)$pdo->query('SELECT COUNT(*) FROM menu_items WHERE is_available=1')->fetchColumn();
page_header('Admin dashboard'); ?>
<style>
.dash-wrap{max-width:1440px;margin:auto}.dash-hero{position:relative;overflow:hidden;padding:clamp(24px,4vw,48px);border-radius:28px;color:#fff;background:linear-gradient(118deg,#431407 0%,#9a3412 48%,#f97316 100%);box-shadow:0 22px 55px #7c2d122b}
.dash-hero:after{content:"";position:absolute;width:320px;height:320px;border:1px solid #ffffff22;border-radius:50%;right:-75px;top:-155px;box-shadow:0 0 0 35px #ffffff0c,0 0 0 75px #ffffff08}
.dash-hero .hero-kicker{color:#fed7aa}.dash-hero h1{font-size:clamp(1.8rem,4vw,3rem);font-weight:850;letter-spacing:-.05em}.dash-hero p{color:#ffedd5;max-width:560px}
.dash-actions{position:relative;z-index:1;display:flex;gap:9px;flex-wrap:wrap}.dash-actions .btn{border-radius:12px;font-weight:700}
.dash-stat{height:100%;min-height:145px;padding:20px;border:1px solid #f0e5db;border-radius:20px;background:#fff;box-shadow:0 8px 26px #4314070c;transition:transform .18s,box-shadow .18s}
.dash-stat:hover{transform:translateY(-3px);box-shadow:0 15px 30px #43140716}.dash-stat-top{display:flex;justify-content:space-between;align-items:center;color:#776a60;font-size:.85rem}.dash-stat-icon{width:38px;height:38px;border-radius:13px;display:grid;place-items:center;background:#fff1e6;color:#c2410c;font-size:1.1rem}
.dash-stat strong{display:block;font-size:clamp(1.65rem,3vw,2.2rem);letter-spacing:-.04em;color:#27170f;margin-top:10px}.dash-stat small{color:#91857c}
.dash-card{background:#fff;border:1px solid #f0e5db;border-radius:22px;box-shadow:0 8px 26px #4314070c}.dash-card h2{font-size:1.1rem;font-weight:800;color:#31190e}
.week-chart{display:grid;grid-template-columns:repeat(7,minmax(24px,1fr));align-items:end;gap:clamp(8px,2vw,22px);height:190px;padding-top:15px}
.week-day{height:100%;display:flex;flex-direction:column;justify-content:end;align-items:center;gap:8px}.week-bar-wrap{width:min(42px,80%);height:145px;display:flex;align-items:end;background:#fff5ec;border-radius:12px;overflow:hidden}
.week-bar{width:100%;min-height:4px;border-radius:12px 12px 0 0;background:linear-gradient(180deg,#fb923c,#c2410c);transition:height .45s ease}.week-day b{font-size:.75rem;color:#5a4537}.week-day small{font-size:.68rem;color:#8e7b6d}
.dash-table th{font-size:.73rem;text-transform:uppercase;letter-spacing:.08em;color:#8e7b6d;border-bottom-color:#f0e5db}.dash-table td{vertical-align:middle}
.slot-switch{accent-color:#ea580c;width:18px;height:18px}.stock-meter{height:6px;background:#f1e5dc;border-radius:99px;overflow:hidden}.stock-meter span{display:block;height:100%;background:#f97316;border-radius:99px}
.dash-link{border-radius:14px;padding:14px;border:1px solid #f1e5db;color:#321a0e;text-decoration:none;font-weight:700;transition:all .18s}.dash-link:hover{background:#fff3e8;border-color:#fdba74;color:#9a3412;transform:translateX(3px)}
@media(max-width:600px){.dash-hero{border-radius:20px}.dash-hero .btn{flex:1}.week-chart{gap:6px}.dash-stat{padding:15px;min-height:128px}}
</style>
<div class="dash-wrap">
<section class="dash-hero mb-4"><div class="row align-items-center g-4 position-relative" style="z-index:1"><div class="col-lg-7"><span class="hero-kicker">CANTEEN CONTROL CENTER · OPEN ACCESS</span><h1 class="mt-2 mb-2">Canteen dashboard</h1><p class="mb-0">Orders, menu, promotions, and pickup availability in one place.</p></div><div class="col-lg-5"><div class="dash-actions justify-content-lg-end"><a class="btn btn-light" href="menu.php"><i class="bi bi-egg-fried me-1"></i>Manage menu</a><a class="btn btn-outline-light" href="calls.php"><i class="bi bi-megaphone me-1"></i>Call tokens</a><a class="btn btn-outline-light" href="../display/" target="_blank" rel="noopener"><i class="bi bi-display me-1"></i>Open display</a><a class="btn btn-outline-light" href="settings.php"><i class="bi bi-sliders me-1"></i>Settings</a></div></div></div></section>
<?php if ($msg): ?><div class="alert alert-success"><?= e($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endif; ?>
<div class="row g-3 mb-4">
 <div class="col-6 col-xl-3"><div class="dash-stat"><div class="dash-stat-top"><span>Orders today</span><i class="dash-stat-icon bi bi-receipt"></i></div><strong><?= (int)$todayOrders['total_orders'] ?></strong><small><?= (int)$todayOrders['online_orders'] ?> online / preorder · <?= (int)$queue['active'] ?> active now</small></div></div>
 <div class="col-6 col-xl-3"><div class="dash-stat"><div class="dash-stat-top"><span>Money received</span><i class="dash-stat-icon bi bi-cash-coin"></i></div><strong>₹<?= number_format((float)$todayPayment['received'], 2) ?></strong><small>Actual paid transactions</small></div></div>
 <div class="col-6 col-xl-3"><div class="dash-stat"><div class="dash-stat-top"><span>Food units sold</span><i class="dash-stat-icon bi bi-basket2"></i></div><strong><?= $unitsSold ?></strong><small><?= (int)$todayOrders['collected_orders'] ?> orders collected</small></div></div>
 <div class="col-6 col-xl-3"><div class="dash-stat"><div class="dash-stat-top"><span>Pre-order status</span><i class="dash-stat-icon bi bi-calendar2-check"></i></div><strong class="fs-3"><?= $preOrdersOpen ? 'OPEN' : 'CLOSED' ?></strong><small><?= e($s['canteen_name']) ?> · <?= e($queue['crowd']) ?> crowd</small></div></div>
</div>
<div class="row g-4 mb-4">
 <div class="col-lg-7"><section class="dash-card p-4 h-100"><div class="d-flex justify-content-between align-items-start gap-3"><div><h2 class="mb-1">Order activity</h2><p class="small text-muted mb-0">Orders created over the last 7 days</p></div><span class="badge rounded-pill text-bg-light"><?= (int)$todayOrders['missed_orders'] ?> missed today</span></div>
  <div class="week-chart"><?php foreach ($week as $day): ?><div class="week-day" title="<?= (int)$day['orders'] ?> orders · ₹<?= number_format($day['revenue'], 2) ?>"><div class="week-bar-wrap"><div class="week-bar" style="height:<?= max(4, (int)round($day['orders'] / $maxOrders * 100)) ?>%"></div></div><b><?= $day['orders'] ?></b><small><?= e($day['label']) ?></small></div><?php endforeach; ?></div>
  <div class="d-flex justify-content-between border-top pt-3 mt-2 small text-muted"><span>Queue now: <strong class="text-dark"><?= (int)$queue['active'] ?> orders</strong></span><span>Approx. wait: <strong class="text-dark"><?= (int)$queue['wait_minutes'] ?> min</strong></span><a href="reports.php">Full sales report <i class="bi bi-arrow-right"></i></a></div>
 </section></div>
 <div class="col-lg-5"><section class="dash-card p-4 h-100"><div class="d-flex justify-content-between align-items-center mb-3"><div><h2 class="mb-1">Low stock</h2><p class="small text-muted mb-0"><?= count($lowStock) ?> items need a look</p></div><a class="btn btn-sm btn-outline-dark" href="menu.php">Update stock</a></div>
  <?php if (!$lowStock): ?><div class="text-center text-muted py-4"><i class="bi bi-check-circle fs-2 text-success"></i><div class="mt-2">All available foods are stocked up.</div></div><?php else: ?><div class="d-grid gap-3"><?php foreach ($lowStock as $item): $pct = $item['low_stock_threshold'] > 0 ? min(100, (int)round($item['stock_quantity'] / $item['low_stock_threshold'] * 100)) : 10; ?><div><div class="d-flex justify-content-between small mb-1"><span class="fw-semibold"><?= e($item['name']) ?></span><span class="text-danger"><?= (int)$item['stock_quantity'] ?> left</span></div><div class="stock-meter"><span style="width:<?= max(4, $pct) ?>%"></span></div></div><?php endforeach; ?></div><?php endif; ?>
 </section></div>
</div>
<div class="row g-4">
 <div class="col-lg-8"><section class="dash-card p-4"><div class="d-flex justify-content-between align-items-center gap-3 mb-3"><div><h2 class="mb-1">Preorder pickup slots</h2><p class="small text-muted mb-0">Keep up to two enabled pickup windows available at a time. New slots default to 50 places.</p></div><span class="badge <?= $preOrdersOpen ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= $preOrdersOpen ? 'Accepting pre-orders' : 'Not accepting' ?></span></div>
 <form method="post" class="d-flex flex-wrap align-items-center justify-content-between gap-3 border rounded-4 p-3 mb-4"><?= csrf_field() ?><input type="hidden" name="action" value="set_preorders"><div><strong>Preorder ordering</strong><div class="small text-muted">Close preorders without affecting on-campus OTP orders.</div></div><label class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" name="preorders_enabled" <?= !empty($s['preorders_enabled']) ? 'checked' : '' ?>><span class="form-check-label"><?= !empty($s['preorders_enabled']) ? 'Enabled' : 'Disabled' ?></span></label><button class="btn btn-sm btn-teal">Update preorder status</button></form>
 <form method="post" class="row g-2 align-items-end border rounded-4 bg-light p-3 mb-4"><?= csrf_field() ?><input type="hidden" name="action" value="create_slot">
  <div class="col-md-4"><label class="form-label small fw-bold">Slot name</label><input class="form-control" name="slot_name" maxlength="60" placeholder="Lunch pickup A" required></div>
  <div class="col-md-3"><label class="form-label small fw-bold">Pickup date</label><input class="form-control" type="date" name="slot_date" min="<?= e(local_today()) ?>" value="<?= e(local_today()) ?>" required></div>
  <div class="col-6 col-md-2"><label class="form-label small fw-bold">Starts</label><input class="form-control" type="time" name="start_time" required></div>
  <div class="col-6 col-md-2"><label class="form-label small fw-bold">Ends</label><input class="form-control" type="time" name="end_time" required></div>
  <div class="col-6 col-md-2"><label class="form-label small fw-bold">Preorder limit</label><input class="form-control" type="number" name="max_capacity" min="1" max="1000" value="50" required></div>
  <div class="col-6 col-md-3"><label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="is_active" checked> Open for preorders now</label></div>
  <div class="col-md-3"><button class="btn btn-teal w-100"><i class="bi bi-calendar-plus me-1"></i>Add pickup slot</button></div>
 </form>
 <?php if (!$enabledSlots): ?><div class="text-muted py-3">No pickup slots are enabled. Add or enable a slot to accept preorders.</div><?php else: ?><div class="table-responsive"><table class="table dash-table align-middle mb-0"><thead><tr><th>Pickup</th><th>Time</th><th>Preorders</th><th>Enable & capacity</th></tr></thead><tbody>
 <?php foreach ($enabledSlots as $slot): ?><tr><td><strong><?= e($slot['slot_name']) ?></strong><div class="small text-muted"><?= e(date('D, M j', strtotime($slot['slot_date']))) ?></div></td><td><?= e(date('g:i A', strtotime($slot['start_time']))) ?>–<?= e(date('g:i A', strtotime($slot['end_time']))) ?></td><td><?= (int)$slot['booked'] ?> / <?= (int)$slot['max_capacity'] ?></td><td><form method="post" class="d-flex align-items-center gap-2"><?= csrf_field() ?><input type="hidden" name="slot_id" value="<?= (int)$slot['id'] ?>"><input class="form-control form-control-sm" style="max-width:90px" type="number" name="max_capacity" min="<?= max(1, (int)$slot['booked']) ?>" max="1000" value="<?= (int)$slot['max_capacity'] ?>" aria-label="Slot capacity"><label class="d-flex align-items-center gap-1 small"><input class="slot-switch" type="checkbox" name="is_active" checked aria-label="Enable this pickup slot">Enabled</label><button class="btn btn-sm btn-teal">Save</button></form></td></tr><?php endforeach; ?>
 </tbody></table></div><?php endif; ?>
 <?php if ($pausedSlots): ?><details class="mt-3"><summary class="small fw-semibold">Show paused pickup slots (<?= count($pausedSlots) ?>)</summary><div class="table-responsive mt-2"><table class="table dash-table align-middle mb-0"><thead><tr><th>Pickup</th><th>Time</th><th>Preorders</th><th>Enable & capacity</th></tr></thead><tbody>
 <?php foreach ($pausedSlots as $slot): ?><tr><td><strong><?= e($slot['slot_name']) ?></strong><div class="small text-muted"><?= e(date('D, M j', strtotime($slot['slot_date']))) ?></div></td><td><?= e(date('g:i A', strtotime($slot['start_time']))) ?>–<?= e(date('g:i A', strtotime($slot['end_time']))) ?></td><td><?= (int)$slot['booked'] ?> / <?= (int)$slot['max_capacity'] ?></td><td><form method="post" class="d-flex align-items-center gap-2"><?= csrf_field() ?><input type="hidden" name="slot_id" value="<?= (int)$slot['id'] ?>"><input class="form-control form-control-sm" style="max-width:90px" type="number" name="max_capacity" min="<?= max(1, (int)$slot['booked']) ?>" max="1000" value="<?= (int)$slot['max_capacity'] ?>" aria-label="Slot capacity"><label class="d-flex align-items-center gap-1 small"><input class="slot-switch" type="checkbox" name="is_active" aria-label="Enable this pickup slot">Paused</label><button class="btn btn-sm btn-teal">Save</button></form></td></tr><?php endforeach; ?>
 </tbody></table></div></details><?php endif; ?></section></div>
 <div class="col-lg-4"><section class="dash-card p-4 h-100"><h2 class="mb-1">Quick access</h2><p class="small text-muted mb-3">Common canteen tasks</p><div class="d-grid gap-2">
  <a class="dash-link" href="menu.php"><i class="bi bi-journal-richtext me-2"></i>Food menu & offers</a>
  <a class="dash-link" href="reports.php"><i class="bi bi-graph-up-arrow me-2"></i>Sales & profit report</a>
  <a class="dash-link" href="preorders.php"><i class="bi bi-calendar2-check me-2"></i>Manage student preorders</a>
  <a class="dash-link" href="calls.php"><i class="bi bi-megaphone me-2"></i>Call ready tokens</a>
  <a class="dash-link" href="../staff/queue.php"><i class="bi bi-ticket-perforated me-2"></i>Live order tokens</a>
  <a class="dash-link" href="../display/" target="_blank"><i class="bi bi-display me-2"></i>Open TV display</a>
  <a class="dash-link" href="settings.php"><i class="bi bi-gear me-2"></i>Canteen settings</a>
 </div><div class="small text-muted mt-3">Demo payments are shown separately and are not counted as actual money received.</div></section></div>
</div>
</div>
<?php require __DIR__ . '/../includes/footer.php';
