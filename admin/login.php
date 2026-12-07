<?php
require_once __DIR__ . '/../security.php';
wiki_session_start();

$base = BASE_PATH;

if (!wiki_admin_ip_allowed()) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Forbidden';
    exit;
}

// Already logged in → send to wiki or requested page
if (!empty($_SESSION['logged_in'])) {
    header('Location: ' . wiki_safe_redirect($_GET['redirect'] ?? ''));
    exit;
}

$redirect = wiki_safe_redirect($_GET['redirect'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — Markdown Wiki</title>
    <script>
    (function () {
        var t = localStorage.getItem('wiki-theme');
        if (t && t !== 'light') document.documentElement.setAttribute('data-theme', t);
    })();
    </script>
    <link rel="icon" href="<?= htmlspecialchars(wiki_asset('/favicon.ico')) ?>" sizes="any">
    <link rel="icon" href="<?= htmlspecialchars(wiki_asset('/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= htmlspecialchars(wiki_asset('/css/style.css')) ?>">
</head>
<body class="admin-page">
    <div class="admin-card login-card">
        <h1>Admin login</h1>
        <p class="admin-sub">Sign in to edit wiki pages.</p>

        <form id="login-form">
            <label>
                Username
                <input id="username" type="text" autocomplete="username" required>
            </label>
            <label>
                Password
                <input id="password" type="password" autocomplete="current-password" required>
            </label>
            <button type="submit">Login</button>
        </form>

        <p id="message" class="form-message" role="alert"></p>
        <p class="admin-back"><a href="<?= htmlspecialchars($base) ?>/">← Back to wiki</a></p>
    </div>

    <script>
    const BASE = <?= json_encode($base) ?>;
    const REDIRECT = <?= json_encode($redirect) ?>;

    document.getElementById('login-form').addEventListener('submit', async (event) => {
        event.preventDefault();
        const message = document.getElementById('message');
        message.textContent = '';

        const response = await fetch(BASE + '/api/login.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            credentials: 'same-origin',
            body: JSON.stringify({
                username: document.getElementById('username').value,
                password: document.getElementById('password').value
            })
        });

        const data = await response.json();

        if (data.success) {
            window.location.href = REDIRECT;
        } else {
            document.getElementById('message').textContent = data.error || 'Login failed';
        }
    });
    </script>
</body>
</html>
