<?php
header('Content-Type: application/json; charset=utf-8');

$contentRoot = realpath(__DIR__ . '/../content');
$counts = [];

if ($contentRoot !== false) {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($contentRoot, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
        if ($file->getExtension() !== 'md') continue;

        foreach (parseCategories(file_get_contents($file->getPathname())) as $category) {
            $counts[$category] = ($counts[$category] ?? 0) + 1;
        }
    }
}

echo json_encode(categoryTree($counts));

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

function categoryTree(array $counts): array {
    $all = $counts;
    foreach (array_keys($counts) as $path) {
        $acc = '';
        foreach (explode('/', $path) as $part) {
            $acc = $acc === '' ? $part : $acc . '/' . $part;
            if (!isset($all[$acc])) $all[$acc] = 0;
        }
    }

    $nodes = [];
    foreach ($all as $path => $count) {
        $ref = &$nodes;
        $acc = '';
        $parts = explode('/', $path);
        foreach ($parts as $index => $part) {
            $acc = $acc === '' ? $part : $acc . '/' . $part;
            if (!isset($ref[$part])) {
                $ref[$part] = [
                    'name' => $part,
                    'path' => $acc,
                    'count' => 0,
                    'children' => [],
                ];
            }
            if ($index === count($parts) - 1) {
                $ref[$part]['count'] = $count;
            }
            $ref = &$ref[$part]['children'];
        }
        unset($ref);
    }

    $toList = function (array $map) use (&$toList): array {
        $list = array_values($map);
        usort($list, fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
        foreach ($list as &$item) {
            $item['children'] = $toList($item['children']);
        }
        return $list;
    };

    return $toList($nodes);
}
