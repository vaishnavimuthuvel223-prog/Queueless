<?php
// CLI only:  php tools/create_admin.php "Name" email@example.com
// Creates (or re-activates) an admin and prompts for the password. Never run from a browser.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
require_once __DIR__ . '/../config/database.php';
[$_, $name, $email] = array_pad($argv, 3, null);
if (!$name || !$email) exit("Usage: php tools/create_admin.php \"Name\" email\n");
echo 'Password (min 10 chars): '; $pw = trim(fgets(STDIN));
if (strlen($pw) < 10) exit("Too short.\n");
db()->prepare("INSERT INTO users (name,email,password_hash,role,is_active) VALUES (?,?,?,'admin',1)
  ON DUPLICATE KEY UPDATE name=VALUES(name), password_hash=VALUES(password_hash), role='admin', is_active=1")
  ->execute([$name, strtolower($email), password_hash($pw, PASSWORD_DEFAULT)]);
echo "Admin ready: $email\n";
