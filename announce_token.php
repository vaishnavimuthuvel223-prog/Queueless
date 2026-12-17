<?php
require_once __DIR__ . '/../includes/functions.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'POST required'], 405);
csrf_check(true);
$input = json_decode(file_get_contents('php://input'), true) ?: [];
$orderId = filter_var($input['order_id'] ?? null, FILTER_VALIDATE_INT);
if (!$orderId || $orderId < 1) json_out(['ok' => false, 'error' => 'Choose a valid ready token.'], 422);

$pdo = db();
$u = current_user();
if (!$u || !in_array($u['role'] ?? '', ['staff', 'admin'], true)) $u = null;
try {
    $pdo->beginTransaction();
    $q = $pdo->prepare("SELECT id, token_date, token_number, order_status FROM orders WHERE id = ? FOR UPDATE");
    $q->execute([$orderId]); $order = $q->fetch();
    if (!$order || $order['token_date'] !== local_today()) throw new OrderError('That token is not from today.');
    if ($order['order_status'] !== 'ready') throw new OrderError('Only ready orders can be called for collection.');
    $pdo->prepare('INSERT INTO display_token_announcements (order_id, token_date, token_number, announced_by_user_id) VALUES (?,?,?,?)')
        ->execute([$order['id'], $order['token_date'], $order['token_number'], $u['id'] ?? null]);
    $announcementId = (int)$pdo->lastInsertId();
    $pdo->commit();
    json_out(['ok' => true, 'announcement_id' => $announcementId, 'token' => (int)$order['token_number'],
        'message' => 'Token #' . (int)$order['token_number'] . ' sent to the display.']);
} catch (OrderError $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_out(['ok' => false, 'error' => $e->getMessage()], 422);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('announce_token: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Could not send the token call. Please try again.'], 500);
}
