<?php
header('Content-Type: application/json; charset=utf-8');

$category = trim($_GET['category'] ?? '', '/');
if ($category === '' || strlen($category) > 200 || str_contains($category, '..')) {
    http_response_code(400);
    echo json_encode(['success'=>false,'error'=>'Invalid category']);
    exit;
}

$contentRoot = realpath(__DIR__ . '/../content');
$pages = [];
$known = [];

if ($contentRoot !== false) {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($contentRoot, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
        if ($file->getExtension() !== 'md') continue;

        $text = file_get_contents($file->getPathname());
        $pageCategories = parseCategories($text);
        foreach ($pageCategories as $item) {
            $known[$item] = true;
        }

        $fullPath = $file->getPathname();
        $relative = ltrim(str_replace($contentRoot, '', $fullPath), DIRECTORY_SEPARATOR);
        $page = str_replace(DIRECTORY_SEPARATOR, '/', preg_replace('/\.md$/i', '', $relative));

        $title = $page;
        if (preg_match('/^#\s+(.+)$/m', $text, $match)) {
            $title = trim($match[1]);
        }

        $pages[] = ['title'=>$title,'page'=>$page,'categories'=>$pageCategories];
    }
}

$canonical = canonicalCategory($category, array_keys($known));
if ($canonical === null) {
    http_response_code(404);
    echo json_encode(['success'=>false,'error'=>'Category not found']);
    exit;
}

$matched = [];
foreach ($pages as $page) {
    foreach ($page['categories'] as $item) {
        if (strcasecmp($item, $canonical) === 0) {
            $matched[] = ['title'=>$page['title'],'page'=>$page['page']];
            break;
        }
    }
}
usort($matched, fn($a,$b)=>strcasecmp($a['title'],$b['title']));

$childCounts = [];
$prefix = $canonical . '/';
foreach (array_keys($known) as $path) {
    if (strncasecmp($path, $prefix, strlen($prefix)) !== 0) continue;
    $rest = substr($path, strlen($prefix));
    $childName = explode('/', $rest)[0];
    $childPath = $canonical . '/' . $childName;
    if (!isset($childCounts[$childPath])) $childCounts[$childPath] = 0;
    if (strcasecmp($path, $childPath) === 0) $childCounts[$childPath]++;
}

$subcategories = [];
foreach ($childCounts as $path => $count) {
    $subcategories[] = [
        'name' => substr($path, strlen($prefix)),
        'path' => $path,
        'count' => $count,
    ];
}
usort($subcategories, fn($a,$b)=>strnatcasecmp($a['name'],$b['name']));

echo json_encode([
    'success' => true,
    'category' => $canonical,
    'pages' => $matched,
    'subcategories' => $subcategories,
]);

function parseCategories(string $text): array {
    if (!preg_match('/\A---\s*\R(.*?)\R---\s*\R?/s', $text, $match)) return [];

    $frontMatter = $match[1];
    if (!preg_match('/^categories:\s*$/mi', $frontMatter, $m, PREG_OFFSET_CAPTURE)) return [];

    $remaining = substr($frontMatter, $m[0][1] + strlen($m[0][0]));
    $categories = [];
    $stack = [];

    foreach (preg_split('/\R/', $remaining) as $line) {
        if (!preg_match('/^(\s*)-\s*(.+?)\s*$/', $line, $item)) {
            if (trim($line) !== '') break;
            continue;
        }

        $indent = strlen(str_replace("\t", '  ', $item[1]));
        $name = trim($item[2], " \t\"'");
        if ($name === '' || str_contains($name, '..')) continue;

        if (str_contains($name, '/')) {
            $parts = array_values(array_filter(array_map('trim', explode('/', $name)), fn($part) => $part !== ''));
            $path = implode('/', $parts);
            $stack = [['indent' => $indent, 'path' => $path]];
        } else {
            $stack = array_values(array_filter($stack, fn($entry) => $entry['indent'] < $indent));
            $parent = $stack === [] ? '' : $stack[count($stack) - 1]['path'];
            $path = $parent === '' ? $name : $parent . '/' . $name;
            $stack[] = ['indent' => $indent, 'path' => $path];
        }

        $categories[] = $path;
    }

    return array_values(array_unique(array_filter($categories)));
}

function canonicalCategory(string $requested, array $paths): ?string {
    $want = array_values(array_filter(array_map('trim', explode('/', $requested)), fn($part) => $part !== ''));
    if ($want === []) return null;

    foreach ($paths as $path) {
        $parts = explode('/', $path);
        if (count($parts) < count($want)) continue;

        $matches = true;
        for ($i = 0; $i < count($want); $i++) {
            if (strcasecmp($parts[$i], $want[$i]) !== 0) {
                $matches = false;
                break;
            }
        }
        if ($matches) return implode('/', array_slice($parts, 0, count($want)));
    }

    return null;
}
