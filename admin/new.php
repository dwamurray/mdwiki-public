<?php
require __DIR__ . '/../config.php';
require 'auth.php';
requireLogin();

$base = BASE_PATH;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $page = trim($_POST['page'] ?? '', '/');
    $page = preg_replace('#\.md$#i', '', $page); // strip .md if provided

    if (
        $page === '' ||
        strpos($page, '..') !== false ||
        !preg_match('#^[A-Za-z0-9/_-]+$#', $page)
    ) {
        $error = 'Invalid page path. Use only letters, numbers, hyphens, underscores, and slashes.';
    } else {
        // Redirect to the editor; it will treat a missing file as new
        header('Location: ' . $base . '/admin/edit.php?file=' . rawurlencode($page));
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New page — Markdown Wiki</title>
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
    <div class="admin-card">
        <h1>Create a new page</h1>
        <p class="admin-sub">Enter a path relative to the wiki root. You can use folders (e.g. <code>docs/install</code>).</p>

        <?php if ($error): ?>
            <p class="form-message form-message-error"><?= htmlspecialchars($error) ?></p>
        <?php endif; ?>

        <form method="post" action="">
            <label>
                Page path
                <input type="text" name="page" placeholder="docs/my-new-page" required autofocus
                       value="<?= htmlspecialchars($_POST['page'] ?? '') ?>">
            </label>
            <button type="submit">Create & edit</button>
        </form>

        <p class="admin-back"><a href="<?= htmlspecialchars($base) ?>/">← Back to wiki</a></p>
    </div>
</body>
</html>
