<?php
// QueueLess - database connection. Edit DB_* for your XAMPP setup.
const DB_HOST = '127.0.0.1';
const DB_NAME = 'queueless_db';
const DB_USER = 'root';
const DB_PASS = '';          // XAMPP default is empty
const BASE_URL = '/queueless';

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    // Canteen-local time: PHP and MySQL session both follow canteen_settings.timezone
    $tz = $pdo->query('SELECT timezone FROM canteen_settings WHERE id = 1')->fetchColumn() ?: 'Asia/Kolkata';
    date_default_timezone_set($tz);
    $pdo->exec("SET time_zone = '" . date('P') . "'");
    return $pdo;
}

// Server secret for HMAC of OTP codes. Auto-created once, never stored in the DB.
function app_secret(): string {
    $f = __DIR__ . '/secret.key';
    if (!is_file($f)) file_put_contents($f, bin2hex(random_bytes(32)));
    return trim(file_get_contents($f));
}
