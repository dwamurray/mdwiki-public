<?php
header('Content-Type: application/json; charset=utf-8');

$contentRoot = realpath(__DIR__ . '/../content');
if ($contentRoot === false) {
    echo json_encode([]);
    exit;
}

$topLevelOnly = isset($_GET['top']) && $_GET['top'] !== '0';
$pages = [];

if ($topLevelOnly) {
    // Only .md files directly under content/
    $dir = new DirectoryIterator($contentRoot);
    foreach ($dir as $file) {
        if ($file->isDot() || !$file->isFile() || $file->getExtension() !== 'md') {
            continue;
        }

        $page = preg_replace('/\.md$/i', '', $file->getFilename());
        $text = file_get_contents($file->getPathname());

        $title = $page;
        if (preg_match('/^#\s+(.+)$/m', $text, $match)) {
            $title = trim($match[1]);
        }

        $pages[] = [
            'title' => $title,
            'page'  => $page,
        ];
    }
} else {
    // Full recursive listing (existing behaviour)
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($contentRoot, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
        if ($file->getExtension() !== 'md') continue;

        $fullPath = $file->getPathname();
        $relative = ltrim(str_replace($contentRoot, '', $fullPath), DIRECTORY_SEPARATOR);
        $page = preg_replace('/\.md$/i', '', $relative);
        $text = file_get_contents($fullPath);

        $title = $page;
        if (preg_match('/^#\s+(.+)$/m', $text, $match)) {
            $title = trim($match[1]);
        }

        $pages[] = [
            'title' => $title,
            'page'  => str_replace(DIRECTORY_SEPARATOR, '/', $page),
        ];
    }
}

usort($pages, fn($a, $b) => strcasecmp($a['title'], $b['title']));
echo json_encode($pages);
