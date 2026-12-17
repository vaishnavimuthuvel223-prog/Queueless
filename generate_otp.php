<?php
// PUBLIC: feeds the canteen TV only. Returns the current rotating code (plaintext, by design: it is
// displayed on screen). Hashes are never returned.
require_once __DIR__ . '/../includes/functions.php';
$c = current_display_code();
json_out(['ok' => true, 'code' => $c['code'], 'seconds_left' => $c['seconds_left'], 'validity' => $c['validity'], 'qr' => 'QL:' . $c['code']]);
