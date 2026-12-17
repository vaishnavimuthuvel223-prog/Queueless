<?php
require_once __DIR__ . '/includes/functions.php';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = trim($_POST['name'] ?? ''); $email = strtolower(trim($_POST['email'] ?? '')); $pw = $_POST['password'] ?? '';
    if ($name === '' || mb_strlen($name) > 100) $err = 'Enter your name.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Enter a valid email.';
    elseif (strlen($pw) < 8) $err = 'Password must be at least 8 characters.';
    else {
        try {
            // role is ALWAYS student here; staff/admin are created by an admin or tools/create_admin.php
            db()->prepare("INSERT INTO users (name, email, password_hash, role, is_active) VALUES (?, ?, ?, 'student', 1)")
                ->execute([$name, $email, password_hash($pw, PASSWORD_DEFAULT)]);
            header('Location: login.php?registered=1'); exit;
        } catch (PDOException $ex) { $err = $ex->getCode() == 23000 ? 'That email is already registered.' : 'Could not register.'; }
    }
}
require_once __DIR__ . '/includes/header.php'; page_header('Register'); ?>
<div class="row justify-content-center"><div class="col-md-5"><div class="ql-card card p-4">
<h3>Student registration</h3><?php if ($err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endif; ?>
<form method="post"><?= csrf_field() ?>
<div class="mb-3"><label class="form-label">Name</label><input class="form-control" name="name" required maxlength="100"></div>
<div class="mb-3"><label class="form-label">Email</label><input class="form-control" type="email" name="email" required></div>
<div class="mb-3"><label class="form-label">Password (min 8)</label><input class="form-control" type="password" name="password" required minlength="8"></div>
<button class="btn btn-teal w-100">Create account</button></form></div></div></div>
<?php require __DIR__ . '/includes/footer.php';
