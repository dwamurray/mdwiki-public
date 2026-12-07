<?php
require_once __DIR__ . '/../security.php';
wiki_session_start();
header('Content-Type: application/json; charset=utf-8');

/*
 * Replace this hash with one generated using:
 *
 * php -r "echo password_hash('YourPassword', PASSWORD_DEFAULT), PHP_EOL;"
 */
const ADMIN_USER = 'admin';
const ADMIN_PASS_HASH = '';

if (!wiki_admin_ip_allowed()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Forbidden']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'POST required']);
    exit;
}

$ip = wiki_client_ip();
if (wiki_login_throttled($ip)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Too many attempts. Try again later.']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true) ?? [];
$user = $data['username'] ?? '';
$pass = $data['password'] ?? '';

if ($user === ADMIN_USER && password_verify($pass, ADMIN_PASS_HASH)) {
    wiki_login_clear($ip);
    session_regenerate_id(true);
    $_SESSION['logged_in'] = true;

    echo json_encode(['success' => true]);
    exit;
}

wiki_login_record_failure($ip);
http_response_code(401);
echo json_encode(['success' => false, 'error' => 'Invalid login']);
