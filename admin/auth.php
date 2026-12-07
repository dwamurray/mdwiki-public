<?php
require_once __DIR__ . '/../security.php';
wiki_session_start();

function requireLogin(): void
{
    wiki_require_admin_ip();

    if (empty($_SESSION['logged_in'])) {
        $base = BASE_PATH;
        $here = $_SERVER['REQUEST_URI'] ?? ($base . '/admin/login.php');
        $redirect = rawurlencode(wiki_safe_redirect($here));
        header('Location: ' . $base . '/admin/login.php?redirect=' . $redirect);
        exit;
    }
}
