<?php
require_once __DIR__ . '/../includes/functions.php';
$u = public_student();
$usage = usage_today($u['id']);
json_out(['ok' => true, 'used' => $usage['used'], 'limit' => null, 'remaining' => null, 'unlimited' => true]);
