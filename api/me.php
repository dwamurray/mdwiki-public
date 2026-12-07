<?php
require_once __DIR__ . '/../security.php';
wiki_session_start();
header('Content-Type: application/json; charset=utf-8');

$allowed = wiki_admin_ip_allowed();

echo json_encode([
    'logged_in' => $allowed && !empty($_SESSION['logged_in']),
    'can_edit' => $allowed,
]);
