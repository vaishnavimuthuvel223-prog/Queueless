<?php
require_once __DIR__ . '/../includes/functions.php'; require_once __DIR__ . '/../includes/header.php';
$u = current_user(); $msg = ''; $err = '';
$int = ['pickup_grace_period_minutes' => [0, 240], 'low_crowd_threshold' => [1, 1000], 'medium_crowd_threshold' => [2, 1000],
        'otp_validity_seconds' => [10, 300], 'pickup_window_minutes' => [1, 240], 'parallel_preparation_capacity' => [1, 50], 'default_preparation_time_minutes' => [1, 120], 'preparation_buffer_minutes' => [0, 60]];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $v = [];
    foreach ($int as $k => [$lo, $hi]) { $n = filter_var($_POST[$k] ?? null, FILTER_VALIDATE_INT); if ($n === false || $n < $lo || $n > $hi) $err = "$k must be $lo–$hi."; $v[$k] = $n; }
    $name = trim($_POST['canteen_name'] ?? ''); $o = $_POST['opening_time'] ?? ''; $c = $_POST['closing_time'] ?? '';
    if (!$name || !preg_match('/^\d\d:\d\d/', $o) || !preg_match('/^\d\d:\d\d/', $c) || $o === $c) $err = $err ?: 'Check name and opening/closing times.';
    if (!$err && $v['medium_crowd_threshold'] <= $v['low_crowd_threshold']) $err = 'Medium threshold must be above low threshold.';
    if (!$err) {
        $set = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($int)));
        $st = db()->prepare("UPDATE canteen_settings SET $set, canteen_name = :n, opening_time = :o, closing_time = :c, is_open = :io, closure_message = :cm,
            cancelled_orders_consume_allowance = :ca, updated_by_user_id = :u WHERE id = 1");
        $st->execute($v + [':n' => $name, ':o' => $o, ':c' => $c, ':io' => isset($_POST['is_open']) ? 1 : 0, ':cm' => trim($_POST['closure_message'] ?? '') ?: null,
            ':ca' => isset($_POST['cancel_consumes']) ? 1 : 0, ':u' => $u['id'] ?? null]);
        $msg = 'Settings saved. New limits apply to the very next order request.';
    }
}
$s = db()->query('SELECT * FROM canteen_settings WHERE id = 1')->fetch();
page_header('Settings'); ?>
<h4>Canteen settings</h4><?php if ($msg): ?><div class="alert alert-success"><?= e($msg) ?></div><?php endif; ?><?php if ($err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endif; ?>
<form method="post" class="ql-card card p-4"><?= csrf_field() ?><div class="row g-3">
 <div class="col-md-6"><label class="form-label">Canteen name</label><input class="form-control" name="canteen_name" value="<?= e($s['canteen_name']) ?>" required></div>
 <div class="col-md-3"><label class="form-label">Opens</label><input type="time" class="form-control" name="opening_time" value="<?= e(substr($s['opening_time'], 0, 5)) ?>"></div>
 <div class="col-md-3"><label class="form-label">Closes</label><input type="time" class="form-control" name="closing_time" value="<?= e(substr($s['closing_time'], 0, 5)) ?>"></div>
 <div class="col-md-4"><div class="alert alert-success h-100 mb-0"><strong>Student order limits</strong><div class="small mt-1">OTP-verified on-campus orders are unlimited. Preorders are limited to one per student per day and by each pickup slot’s capacity.</div></div></div>
 <?php foreach (['pickup_grace_period_minutes' => 'Pickup grace (min)', 'pickup_window_minutes' => 'Counter pickup window (min)', 'otp_validity_seconds' => 'OTP validity (sec)', 'low_crowd_threshold' => 'Crowd: Medium from (active orders)', 'medium_crowd_threshold' => 'Crowd: High from', 'parallel_preparation_capacity' => 'Orders cooked at once', 'default_preparation_time_minutes' => 'Avg prep time (min)', 'preparation_buffer_minutes' => 'Wait buffer (min)'] as $k => $l): ?>
 <div class="col-md-4"><label class="form-label"><?= e($l) ?></label><input type="number" class="form-control" name="<?= $k ?>" value="<?= (int)$s[$k] ?>"></div><?php endforeach; ?>
 <div class="col-md-8"><label class="form-label">Closure message</label><input class="form-control" name="closure_message" value="<?= e($s['closure_message']) ?>"></div>
 <div class="col-md-4 pt-4"><label class="form-check"><input type="checkbox" class="form-check-input" name="is_open" <?= $s['is_open'] ? 'checked' : '' ?>> Canteen open (manual override)</label>
  <label class="form-check"><input type="checkbox" class="form-check-input" name="cancel_consumes" <?= $s['cancelled_orders_consume_allowance'] ? 'checked' : '' ?>> Cancelled orders still use allowance</label></div>
</div><button class="btn btn-teal mt-3">Save settings</button></form>
<?php require __DIR__ . '/../includes/footer.php';
