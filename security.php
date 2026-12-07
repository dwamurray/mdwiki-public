<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/paths.php';

ini_set('display_errors', '0');
ini_set('log_errors', '1');

function wiki_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $path = BASE_PATH === '' ? '/' : BASE_PATH . '/';

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => $path,
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    session_start();
}

function wiki_client_ip(): string
{
    if (defined('TRUST_PROXY') && TRUST_PROXY) {
        $fwd = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
        if ($fwd !== '') {
            $first = trim(explode(',', $fwd)[0]);
            if (filter_var($first, FILTER_VALIDATE_IP)) {
                return $first;
            }
        }
    }

    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
}

function wiki_cidr_match(string $ip, string $cidr): bool
{
    if (!str_contains($cidr, '/')) {
        return false;
    }

    [$subnet, $bits] = explode('/', $cidr, 2);
    $bits = (int) $bits;
    $ipBin = @inet_pton($ip);
    $subBin = @inet_pton($subnet);
    if ($ipBin === false || $subBin === false || strlen($ipBin) !== strlen($subBin)) {
        return false;
    }

    $maxBits = strlen($ipBin) * 8;
    if ($bits < 0 || $bits > $maxBits) {
        return false;
    }

    $bytes = intdiv($bits, 8);
    $rem = $bits % 8;
    if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subBin, 0, $bytes)) {
        return false;
    }
    if ($rem === 0) {
        return true;
    }

    $mask = (0xFF << (8 - $rem)) & 0xFF;
    return (ord($ipBin[$bytes]) & $mask) === (ord($subBin[$bytes]) & $mask);
}

function wiki_admin_ip_allowed(): bool
{
    if (!defined('RESTRICT_ADMIN_BY_IP') || !RESTRICT_ADMIN_BY_IP) {
        return true;
    }

    $ip = wiki_client_ip();
    if ($ip === '') {
        return false;
    }

    $list = defined('ALLOWED_ADMIN_IPS') ? ALLOWED_ADMIN_IPS : [];
    foreach ($list as $rule) {
        $rule = trim((string) $rule);
        if ($rule === '') {
            continue;
        }
        if ($rule === $ip || wiki_cidr_match($ip, $rule)) {
            return true;
        }
    }

    return false;
}

function wiki_require_admin_ip(): void
{
    if (wiki_admin_ip_allowed()) {
        return;
    }

    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Forbidden';
    exit;
}

function wiki_safe_redirect(string $candidate): string
{
    $base = BASE_PATH;
    $fallback = $base === '' ? '/' : $base . '/';

    if ($candidate === '' || $candidate[0] !== '/' || str_starts_with($candidate, '//')) {
        return $fallback;
    }
    if (preg_match('/[\r\n]/', $candidate)) {
        return $fallback;
    }
    if ($base !== '' && $candidate !== $base && !str_starts_with($candidate, $base . '/')) {
        return $fallback;
    }

    return $candidate;
}

function wiki_attempts_file(): string
{
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }
    return $dir . '/login-attempts.json';
}

function wiki_login_throttled(string $ip): bool
{
    if ($ip === '') {
        return true;
    }

    $file = wiki_attempts_file();
    $fh = fopen($file, 'c+');
    if ($fh === false) {
        return false;
    }

    $throttled = false;
    if (flock($fh, LOCK_SH)) {
        $raw = stream_get_contents($fh);
        $data = json_decode($raw ?: '{}', true);
        if (!is_array($data)) {
            $data = [];
        }
        $now = time();
        $window = defined('LOGIN_WINDOW_SECONDS') ? LOGIN_WINDOW_SECONDS : 900;
        $max = defined('LOGIN_MAX_ATTEMPTS') ? LOGIN_MAX_ATTEMPTS : 8;
        $hits = array_filter($data[$ip] ?? [], static fn($t) => is_int($t) && $t > $now - $window);
        $throttled = count($hits) >= $max;
        flock($fh, LOCK_UN);
    }
    fclose($fh);

    return $throttled;
}

function wiki_login_record_failure(string $ip): void
{
    if ($ip === '') {
        return;
    }

    $file = wiki_attempts_file();
    $fh = fopen($file, 'c+');
    if ($fh === false) {
        return;
    }

    if (flock($fh, LOCK_EX)) {
        $raw = stream_get_contents($fh);
        $data = json_decode($raw ?: '{}', true);
        if (!is_array($data)) {
            $data = [];
        }
        $now = time();
        $window = defined('LOGIN_WINDOW_SECONDS') ? LOGIN_WINDOW_SECONDS : 900;
        $hits = array_values(array_filter(
            $data[$ip] ?? [],
            static fn($t) => is_int($t) && $t > $now - $window
        ));
        $hits[] = $now;
        $data[$ip] = $hits;

        // Drop stale IPs so the file stays small.
        foreach ($data as $key => $times) {
            if (!is_array($times)) {
                unset($data[$key]);
                continue;
            }
            $fresh = array_values(array_filter($times, static fn($t) => is_int($t) && $t > $now - $window));
            if ($fresh === []) {
                unset($data[$key]);
            } else {
                $data[$key] = $fresh;
            }
        }

        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($data));
        fflush($fh);
        flock($fh, LOCK_UN);
    }
    fclose($fh);
}

function wiki_login_clear(string $ip): void
{
    if ($ip === '') {
        return;
    }

    $file = wiki_attempts_file();
    if (!is_file($file)) {
        return;
    }

    $fh = fopen($file, 'c+');
    if ($fh === false) {
        return;
    }

    if (flock($fh, LOCK_EX)) {
        $raw = stream_get_contents($fh);
        $data = json_decode($raw ?: '{}', true);
        if (!is_array($data)) {
            $data = [];
        }
        unset($data[$ip]);
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($data));
        fflush($fh);
        flock($fh, LOCK_UN);
    }
    fclose($fh);
}
