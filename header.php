<?php
function page_header(string $title, bool $nav = true): void {
    // Forest/gold restaurant theme is applied to student-facing pages only; admin, staff and TV display keep their own look.
    $themed = !preg_match('~/(admin|staff|display)/~', str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? ''));
    $u = current_user(); ?>
<!doctype html><html lang="en"<?= $themed ? ' data-bs-theme="dark"' : '' ?>><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · QueueLess</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,600;0,800;1,600&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link href="<?= BASE_URL ?>/assets/css/style.css" rel="stylesheet">
<link href="<?= BASE_URL ?>/assets/css/theme.css" rel="stylesheet">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
<script src="<?= BASE_URL ?>/assets/js/app.js"></script></head><body<?= $themed ? ' class="ql-dark"' : '' ?>>
<?php if ($nav): ?>
<nav class="navbar navbar-expand-md navbar-dark ql-nav"><div class="container">
  <a class="navbar-brand fw-bold" href="<?= BASE_URL ?>/"><i class="bi bi-fire"></i> QueueLess</a>
  <button class="navbar-toggler" data-bs-toggle="collapse" data-bs-target="#nv"><span class="navbar-toggler-icon"></span></button>
  <div class="collapse navbar-collapse" id="nv"><ul class="navbar-nav me-auto">
  <?php if ($u && $u['role'] === 'student'): ?>
    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/student/menu.php">Menu</a></li>
    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/student/my_orders.php">My Orders</a></li>
  <?php elseif ($u && $u['role'] === 'staff'): ?>
    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/staff/queue.php">Queue</a></li>
    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/staff/counter_order.php">Counter Order</a></li>
  <?php elseif ($u && $u['role'] === 'admin'): ?>
    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/admin/dashboard.php">Dashboard</a></li>
    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/admin/menu.php">Menu & offers</a></li>
    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/admin/reports.php">Sales report</a></li>
    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/admin/calls.php">Call tokens</a></li>
    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/admin/settings.php">Settings</a></li>
    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/staff/queue.php">Queue</a></li>
    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/staff/counter_order.php">Counter Order</a></li>
  <?php endif; ?>
    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/admin/">Admin panel</a></li>
    <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/display/" target="_blank">TV Display</a></li>
  </ul><div class="d-flex align-items-center gap-2 text-white">
  <?php if ($u && $u['role'] === 'student' && !empty($_SESSION['public_student_id'])): ?>
    <a class="btn btn-sm btn-outline-light" href="<?= BASE_URL ?>/login.php">Student sign in</a>
    <a class="btn btn-sm btn-light" href="<?= BASE_URL ?>/register.php">Register</a>
  <?php elseif ($u): ?><span class="small"><?= e($u['name']) ?> (<?= e($u['role']) ?>)</span>
    <a class="btn btn-sm btn-outline-info" href="<?= BASE_URL ?>/logout.php">Logout</a>
  <?php else: ?><a class="btn btn-sm btn-outline-info" href="<?= BASE_URL ?>/login.php">Login</a><?php endif; ?>
  </div></div></div></nav>
<?php endif; ?>
<main class="container py-4">
<?php }
