<?php
// The admin dashboard is intentionally public in this demo. This action is
// protected by the session CSRF token and is limited to today's ready tokens.
require_once __DIR__ . '/../includes/functions.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false, 'error' => 'POST required'], 405);
csrf_check(true);
$input = json_decode(file_get_contents('php://input'), true) ?: [];
$orderId = filter_var($input['order_id'] ?? null, FILTER_VALIDATE_INT);
if (!$orderId || $orderId < 1) json_out(['ok' => false, 'error' => 'Choose a valid token.'], 422);

$pdo = db();
try {
    $pdo->beginTransaction();
    $query = $pdo->prepare('SELECT id, token_date, token_number, order_status FROM orders WHERE id = ? FOR UPDATE');
    $query->execute([$orderId]);
    $order = $query->fetch();
    if (!$order || $order['token_date'] !== local_today()) {
        throw new OrderError('That token is not from today.');
    }
    if ($order['order_status'] !== 'ready') {
        throw new OrderError('Only a ready token can be marked not received.');
    }

    $pdo->prepare("UPDATE orders SET order_status = 'missed', missed_at = NOW() WHERE id = ?")
        ->execute([$orderId]);
    $pdo->prepare('INSERT INTO order_status_history (order_id, changed_by_user_id, previous_status, new_status, reason)
        VALUES (?, NULL, ?, ?, ?)')
        ->execute([$orderId, 'ready', 'missed', 'Marked not received from the admin token desk.']);
    $pdo->commit();
    json_out([
        'ok' => true,
        'token' => (int)$order['token_number'],
        'message' => 'Token #' . (int)$order['token_number'] . ' marked not received and moved to Not collected.',
    ]);
} catch (OrderError $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    json_out(['ok' => false, 'error' => $e->getMessage()], 422);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('mark_not_received: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Could not update this token. Please try again.'], 500);
}
