<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/csrf.php';
db(); // sets canteen timezone for PHP + MySQL

// mbstring is on by default in XAMPP; these fallbacks keep the app working if it is disabled.
if (!function_exists('mb_substr')) { function mb_substr($s, $a, $l = null) { return substr($s, $a, $l); } }
if (!function_exists('mb_strlen')) { function mb_strlen($s) { return strlen($s); } }

class OrderError extends Exception {}

function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
/**
 * Creates a lightweight browser-bound student identity for the public ordering
 * link. It has no password and is never exposed as a login account.
 */
function public_student(): array {
    $u = current_user();
    if ($u && $u['role'] === 'student') return $u;
    if (!empty($_SESSION['public_student_id'])) {
        $q = db()->prepare('SELECT id, name, role, is_active FROM users WHERE id = ? AND role = ? AND is_active = 1');
        $q->execute([(int)$_SESSION['public_student_id'], 'student']);
        if ($row = $q->fetch()) {
            $_SESSION['user'] = ['id' => (int)$row['id'], 'name' => $row['name'], 'role' => 'student'];
            return $_SESSION['user'];
        }
    }
    $id = bin2hex(random_bytes(10));
    $q = db()->prepare('INSERT INTO users (name, email, password_hash, role, is_active) VALUES (?, ?, ?, ?, 1)');
    $q->execute(['Guest ' . strtoupper(substr($id, 0, 6)), 'guest-' . $id . '@local.queueless', password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), 'student']);
    $_SESSION['public_student_id'] = (int)db()->lastInsertId();
    $_SESSION['user'] = ['id' => $_SESSION['public_student_id'], 'name' => 'Guest', 'role' => 'student'];
    return $_SESSION['user'];
}
function json_out(array $d, int $code = 200): void {
    http_response_code($code); header('Content-Type: application/json'); header('Cache-Control: no-store');
    echo json_encode($d); exit;
}
function settings(): array {
    static $s = null;
    return $s ??= db()->query('SELECT * FROM canteen_settings WHERE id = 1')->fetch();
}
function local_today(): string { return date('Y-m-d'); }
function canteen_open(?array $s = null): bool {
    $s ??= settings();
    $t = date('H:i:s');
    $in = $s['opening_time'] < $s['closing_time']
        ? ($t >= $s['opening_time'] && $t < $s['closing_time'])
        : ($t >= $s['opening_time'] || $t < $s['closing_time']);
    return (bool)$s['is_open'] && $in;
}

/* ---------- OTP / display code (rotating, HMAC, hash-only storage) ---------- */
function otp_for_window(int $w): string {
    $h = hash_hmac('sha256', 'otp|' . $w, app_secret());
    return str_pad((string)(hexdec(substr($h, 0, 8)) % 1000000), 6, '0', STR_PAD_LEFT);
}
function code_hash(string $code): string { return hash_hmac('sha256', $code, app_secret()); }
/** Returns the current plaintext code (display only) and records its hash for the 30s window. */
function current_display_code(): array {
    $v = max(10, (int)settings()['otp_validity_seconds']);
    $w = intdiv(time(), $v);
    $code = otp_for_window($w);
    $h = code_hash($code);
    $q = db()->prepare('SELECT id FROM canteen_display_codes WHERE code_hash = ? LIMIT 1');
    $q->execute([$h]);
    if (!$q->fetchColumn()) {
        db()->prepare('INSERT INTO canteen_display_codes (code_hash, valid_from, valid_until) VALUES (?, ?, ?)')
            ->execute([$h, date('Y-m-d H:i:s', $w * $v), date('Y-m-d H:i:s', ($w + 1) * $v)]);
        db()->exec('DELETE FROM canteen_display_codes WHERE valid_until < NOW() - INTERVAL 1 DAY');
    }
    return ['code' => $code, 'seconds_left' => (($w + 1) * $v) - time(), 'validity' => $v];
}

/* ---------- Offers + pricing (server is the only source of truth) ---------- */
function active_offers(): array {
    return db()->query("SELECT * FROM offers WHERE is_active = 1 AND NOW() BETWEEN start_at AND end_at")->fetchAll();
}
/** Best discount for a line. Returns [discount_amount, offer_title|null]. */
function line_discount(array $item, int $qty, array $offers): array {
    $best = [0.0, null];
    foreach ($offers as $o) {
        $hit = $o['menu_item_id'] ? (int)$o['menu_item_id'] === (int)$item['id']
                                  : ($o['category'] !== null && $o['category'] === $item['category']);
        if (!$hit || $qty < (int)$o['min_quantity']) continue;
        if ($o['min_stock_required'] !== null && (int)$item['stock_quantity'] < (int)$o['min_stock_required']) continue;
        $units = $o['max_quantity_per_order'] !== null ? min($qty, (int)$o['max_quantity_per_order']) : $qty;
        $per = $o['discount_type'] === 'percentage'
            ? round($item['price'] * $o['discount_value'] / 100, 2)
            : min((float)$o['discount_value'], (float)$item['price']);
        $d = min(round($per * $units, 2), round($item['price'] * $qty, 2));
        if ($d > $best[0]) $best = [$d, $o['title']];
    }
    return $best;
}
function menu_with_offers(bool $onlyOrderable = false): array {
    $items = db()->query('SELECT * FROM menu_items ORDER BY category, name')->fetchAll();
    $offers = active_offers(); $out = [];
    foreach ($items as $i) {
        $orderable = $i['is_available'] && $i['stock_quantity'] > 0;
        if ($onlyOrderable && !$orderable) continue;
        [$d, $t] = line_discount($i, 1, $offers);
        $i['orderable'] = $orderable; $i['offer_title'] = $t;
        $i['unit_price_after_offer'] = round($i['price'] - $d, 2);
        $i['low_stock'] = $i['stock_quantity'] <= $i['low_stock_threshold'];
        $out[] = $i;
    }
    return $out;
}

/* ---------- Daily remote-order usage (read-only view for UI) ---------- */
function usage_today(int $uid): array {
    $s = db()->prepare('SELECT remote_orders_count FROM daily_order_usage WHERE user_id = ? AND usage_date = ?');
    $s->execute([$uid, local_today()]);
    $used = (int)($s->fetchColumn() ?: 0);
    return ['used' => $used, 'limit' => null, 'remaining' => null, 'unlimited' => true];
}

/* ---------- Queue estimates ---------- */
function queue_stats(): array {
    $s = settings();
    $q = db()->prepare("SELECT COUNT(*) FROM orders WHERE token_date = ? AND order_status IN ('pending','accepted','preparing','delayed')");
    $q->execute([local_today()]);
    $active = (int)$q->fetchColumn();
    $level = $active < $s['low_crowd_threshold'] ? 'Low' : ($active < $s['medium_crowd_threshold'] ? 'Medium' : 'High');
    $wait = $active === 0 ? 0 : (int)ceil($active / max(1, $s['parallel_preparation_capacity'])) * (int)$s['default_preparation_time_minutes'] + (int)$s['preparation_buffer_minutes'];
    return ['active' => $active, 'crowd' => $level, 'wait_minutes' => $wait];
}
