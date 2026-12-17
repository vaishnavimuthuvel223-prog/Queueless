<?php
require_once __DIR__ . '/config/database.php'; require_once __DIR__ . '/config/auth.php';
$_SESSION = []; session_destroy(); header('Location: ' . BASE_URL . '/login.php');
