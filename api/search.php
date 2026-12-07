<?php
header('Content-Type: application/json; charset=utf-8');

$query = trim($_GET['q'] ?? '');
if ($query === '') {
    echo json_encode([]);
    exit;
}

$contentRoot = realpath(__DIR__ . '/../content');
$results = [];

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($contentRoot, FilesystemIterator::SKIP_DOTS)
);

foreach ($iterator as $file) {
    if ($file->getExtension() !== 'md') continue;

    $text = file_get_contents($file->getPathname());
    if (stripos($text, $query) === false) continue;

    $relative = ltrim(str_replace($contentRoot, '', $file->getPathname()), DIRECTORY_SEPARATOR);
    $page = str_replace(DIRECTORY_SEPARATOR, '/', preg_replace('/\.md$/i', '', $relative));

    $title = $page;
    if (preg_match('/^#\s+(.+)$/m', $text, $match)) $title = trim($match[1]);

    $body = preg_replace('/\A---\s*\R.*?\R---\s*\R?/s', '', $text, 1);
    $source = stripos($body, $query) !== false ? $body : $text;
    $lines = preg_split('/\R/', $source);
    $hit = 0;
    foreach ($lines as $index => $line) {
        if (stripos($line, $query) !== false) {
            $hit = $index;
            break;
        }
    }
    $start = max(0, $hit - 2);
    $snippet = implode("\n", array_slice($lines, $start, 5));

    $results[] = [
        'title' => $title,
        'page' => $page,
        'file' => $page . '.md',
        'snippet' => $snippet,
    ];
}

usort($results, fn($a,$b)=>strcasecmp($a['title'],$b['title']));
echo json_encode($results);
