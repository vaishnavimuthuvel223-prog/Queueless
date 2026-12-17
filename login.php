<?php
require_once __DIR__ . '/includes/functions.php';
$err = '';
if ($u = current_user()) {
    if ($u['role'] === 'student' && empty($_SESSION['public_student_id'])) {
        header('Location: ' . BASE_URL . '/student/menu.php'); exit;
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $now = time();
    $_SESSION['lf'] = array_filter($_SESSION['lf'] ?? [], fn($t) => $t > $now - 600);
    if (count($_SESSION['lf']) >= 5) {
        $err = 'Too many failed attempts. Try again in a few minutes.';
    } else {
        $s = db()->prepare("SELECT * FROM users WHERE email = ? AND role = 'student'");
        $s->execute([strtolower(trim($_POST['email'] ?? ''))]);
        $u = $s->fetch();
        $ok = password_verify($_POST['password'] ?? '', $u['password_hash'] ?? '$2y$10$usesomesillystringforsaltuIzhWfJwYGhyEs0yJxwOe0mNM6u2');
        if ($u && $ok && $u['is_active']) {
            session_regenerate_id(true);
            $_SESSION['user'] = ['id' => (int)$u['id'], 'name' => $u['name'], 'role' => 'student'];
            unset($_SESSION['lf'], $_SESSION['public_student_id']); header('Location: ' . BASE_URL . '/student/menu.php'); exit;
        }
        $_SESSION['lf'][] = $now; $err = 'Invalid email or password.';
    }
}
require_once __DIR__ . '/includes/header.php'; page_header('Student sign in'); ?>
<style>
.student-auth{max-width:1040px;margin:3vh auto;display:grid;grid-template-columns:1.05fr .95fr;overflow:hidden;border-radius:30px;background:#fff;box-shadow:0 24px 70px #43140720}
.student-auth-art{position:relative;overflow:hidden;display:flex;flex-direction:column;justify-content:space-between;min-height:530px;padding:clamp(25px,4vw,48px);color:#fff;background:radial-gradient(circle at 85% 20%,#fb923c 0,#fb923c00 32%),linear-gradient(145deg,#431407,#9a3412 65%,#ea580c)}
.student-auth-art:after{content:"🍳";position:absolute;font-size:clamp(7rem,15vw,12rem);right:0;bottom:30px;opacity:.88;transform:rotate(-13deg);filter:drop-shadow(0 18px 15px #43140766);animation:panBob 4s ease-in-out infinite}
.student-auth-art:before{content:"🥞  🥄  🥘";position:absolute;right:25px;top:46%;font-size:clamp(2rem,4vw,3.5rem);letter-spacing:.25rem;opacity:.65;transform:rotate(8deg)}
.student-auth-art h1{font-size:clamp(2.3rem,4.4vw,4rem);font-weight:900;line-height:1.02;letter-spacing:-.06em;max-width:470px}.student-auth-art p{color:#ffedd5;max-width:390px}.student-auth-form{padding:clamp(25px,5vw,58px);display:flex;flex-direction:column;justify-content:center}.student-auth-form h2{font-weight:850;color:#431407;letter-spacing:-.04em}.student-auth-form .form-control{min-height:50px;border-radius:13px}.student-auth-submit{min-height:50px;border:0;border-radius:13px;background:linear-gradient(100deg,#c2410c,#f97316);color:white;font-weight:800;box-shadow:0 10px 22px #ea580c2e}.student-auth-submit:hover{color:white;background:linear-gradient(100deg,#9a3412,#ea580c)}@keyframes panBob{50%{transform:translateY(-10px) rotate(-8deg)}}
@media(max-width:720px){.student-auth{grid-template-columns:1fr;margin:0 auto}.student-auth-art{min-height:260px;padding:25px}.student-auth-art:after{font-size:6rem;bottom:3px}.student-auth-art:before{top:auto;bottom:30px}.student-auth-art h1{font-size:2.4rem}.student-auth-form{padding:28px}}
</style>
<section class="student-auth"><div class="student-auth-art"><div><span class="hero-kicker text-white">QUEUELESS STUDENT</span><h1 class="mt-3">Good food.<br>Less waiting.</h1><p>Sign in to save your orders, verify at the canteen and collect with your live token.</p></div><div class="small text-white-50"><i class="bi bi-lightning-charge-fill text-warning me-1"></i>Fresh from the kitchen, ready on your schedule.</div></div>
<div class="student-auth-form"><span class="hero-kicker">STUDENT ACCOUNT</span><h2 class="mt-2 mb-1">Welcome back</h2><p class="text-muted mb-4">Sign in with your student email.</p>
<?php if (isset($_GET['registered'])): ?><div class="alert alert-success">Account created. Sign in to continue.</div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endif; ?>
<form method="post"><?= csrf_field() ?>
<div class="mb-3"><label class="form-label fw-semibold">Student email</label><input class="form-control" type="email" name="email" autocomplete="username" required></div>
<div class="mb-3"><label class="form-label fw-semibold">Password</label><input class="form-control" type="password" name="password" autocomplete="current-password" required></div>
<button class="student-auth-submit w-100">Sign in</button></form>
<p class="mt-4 mb-0 small text-center">New student? <a class="fw-bold text-danger" href="register.php">Create an account</a></p>
</div></section>
<?php require __DIR__ . '/includes/footer.php';
