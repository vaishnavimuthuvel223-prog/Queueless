<?php
require_once __DIR__ . '/../includes/functions.php';
$u = public_student();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'POST required'], 405);
csrf_check(true);
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$raw = trim((string)($in['code'] ?? ''));
$method = ($in['method'] ?? 'otp') === 'qr' ? 'qr' : 'otp';
if (str_starts_with($raw, 'QL:')) { $raw = substr($raw, 3); $method = 'qr'; }
if (!preg_match('/^\d{6}$/', $raw)) json_out(['ok' => false, 'error' => 'Enter the 6-digit code shown on the canteen screen.'], 422);

try {
    $pdo = db(); $s = settings(); $uid = $u['id'];
    $ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . app_secret());
    $sess = hash('sha256', session_id());

    // Rate limit (per student) + attempt lockout
    $q = $pdo->prepare('SELECT COUNT(*) FROM otp_challenges WHERE user_id = ? AND created_at > NOW() - INTERVAL 1 HOUR');
    $q->execute([$uid]);
    if ($q->fetchColumn() >= $s['otp_requests_per_hour']) json_out(['ok' => false, 'error' => 'Too many verification attempts this hour. Please try again later or order at the counter.'], 429);
    $q = $pdo->prepare("SELECT MAX(created_at) FROM otp_challenges WHERE user_id = ? AND verification_status IN ('failed','expired') AND created_at > NOW() - INTERVAL 10 MINUTE HAVING COUNT(*) >= ?");
    $q->execute([$uid, $s['otp_max_attempts']]);
    if ($q->fetchColumn()) json_out(['ok' => false, 'error' => 'Too many wrong codes. Locked for a few minutes.'], 429);

    $h = code_hash($raw);
    $q = $pdo->prepare('SELECT valid_from, valid_until FROM canteen_display_codes WHERE code_hash = ? ORDER BY id DESC LIMIT 1');
    $q->execute([$h]); $row = $q->fetch();
    $status = 'failed'; $msg = 'Invalid code. Check the canteen screen and try again.';
    if ($row) {
        if (strtotime($row['valid_from']) <= time() && strtotime($row['valid_until']) > time()) {
            $status = 'verified'; $msg = 'Verified! You can place your order.';
        } else {
            $status = 'expired'; $msg = 'That code has expired. Enter the new code on the screen.';
        }
    }
    $cid = bin2hex(random_bytes(16));
    $pdo->prepare('INSERT INTO otp_challenges (challenge_id, challenge_hash, user_id, ordering_session_hash, challenge_method, verification_status,
       expires_at, verified_at, attempts, max_attempts, last_attempt_at, request_ip_hash)
       VALUES (?,?,?,?,?,?, NOW() + INTERVAL ? SECOND, ?, 1, ?, NOW(), ?)')
        ->execute([$cid, $h, $uid, $sess, $method, $status, (int)$s['otp_validity_seconds'], $status === 'verified' ? date('Y-m-d H:i:s') : null, $s['otp_max_attempts'], $ip]);
    if ($status === 'verified') { $_SESSION['otp_challenge_id'] = $cid; json_out(['ok' => true, 'message' => $msg]); }
    json_out(['ok' => false, 'error' => $msg], 422);
} catch (Throwable $e) {
    error_log('verify_otp: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Verification service error. Please try again or contact the canteen if it continues.'], 500);
}
