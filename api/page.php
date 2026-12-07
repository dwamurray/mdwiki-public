<?php
header('Content-Type: application/json; charset=utf-8');
$page = $_GET['page'] ?? 'home';

if (!preg_match('#^[A-Za-z0-9/_-]+$#', $page) || str_contains($page, '..')) {
    http_response_code(400);
    echo json_encode(['success'=>false,'error'=>'Invalid page name']);
    exit;
}

$file = __DIR__ . '/../content/' . $page . '.md';
if (!is_file($file)) {
    http_response_code(404);
    echo json_encode(['success'=>false,'error'=>'Page not found']);
    exit;
}

echo json_encode([
    'success'=>true,
    'page'=>$page,
    'modified'=>filemtime($file),
    'markdown'=>file_get_contents($file)
]);
