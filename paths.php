<?php
/**
 * Install path and asset URLs.
 *
 * localhost:8080 (local dev) is served from /mdwiki.
 * Any other host, including the public site, is served from /.
 */
if (!defined('BASE_PATH')) {
    $host = strtolower($_SERVER['HTTP_HOST'] ?? '');
    $local = ($host === 'localhost:8080' || $host === '127.0.0.1:8080');
    define('BASE_PATH', $local ? '/mdwiki' : '');
}

if (!function_exists('wiki_asset')) {
    function wiki_asset(string $path): string
    {
        $file = __DIR__ . $path;
        $version = is_file($file) ? filemtime($file) : 0;
        return BASE_PATH . $path . '?v=' . $version;
    }
}
