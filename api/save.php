<?php
require_once __DIR__ . '/../security.php';
wiki_session_start();
header('Content-Type: application/json; charset=utf-8');

if (!wiki_admin_ip_allowed()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Forbidden']);
    exit;
}

if (empty($_SESSION['logged_in'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Not logged in']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'POST required']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true) ?? [];
$page = trim($data['page'] ?? '', '/');
$markdown = $data['markdown'] ?? '';

if (
    $page === '' ||
    strpos($page, '..') !== false ||
    !preg_match('#^[A-Za-z0-9/_-]+$#', $page)
) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid page']);
    exit;
}

$file = __DIR__ . '/../content/' . $page . '.md';
$directory = dirname($file);

if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Could not create directory']);
    exit;
}

if (file_put_contents($file, $markdown, LOCK_EX) === false) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Could not save page']);
    exit;
}

echo json_encode(['success' => true]);
