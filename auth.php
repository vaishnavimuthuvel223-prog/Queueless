<?php
ini_set('session.use_strict_mode', '1');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
if (session_status() === PHP_SESSION_NONE) session_start();

function current_user(): ?array { return $_SESSION['user'] ?? null; }

/** Role gate. Re-reads role/is_active from the DB so deactivated users lose access immediately. */
function require_role(array $roles, bool $api = false): array {
    $u = current_user();
    if ($u) {
        $s = db()->prepare('SELECT id, name, role, is_active FROM users WHERE id = ?');
        $s->execute([$u['id']]);
        $row = $s->fetch();
        if ($row && $row['is_active'] && in_array($row['role'], $roles, true)) {
            $_SESSION['user'] = ['id' => (int)$row['id'], 'name' => $row['name'], 'role' => $row['role']];
            return $_SESSION['user'];
        }
    }
    if ($api) json_out(['ok' => false, 'error' => 'Not authorized'], 403);
    header('Location: ' . BASE_URL . '/login.php'); exit;
}
function home_for(string $role): string {
    return BASE_URL . ['student' => '/student/menu.php', 'staff' => '/staff/queue.php', 'admin' => '/admin/dashboard.php'][$role];
}
