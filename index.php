<?php
require __DIR__ . '/config.php';
require_once __DIR__ . '/paths.php';
$base = BASE_PATH; // e.g. '' or '/mdwiki'
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Markdown Wiki</title>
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
<body>
    <header>
        <h1><a href="<?= htmlspecialchars($base) ?>/" data-page="home">Markdown Wiki</a></h1>
        <nav id="main-nav">
            <a href="<?= htmlspecialchars($base) ?>/categories" data-special="categories">Categories</a>
        </nav>
        <form id="search-form">
            <input id="search-input" type="search" placeholder="Search…" required>
            <button type="submit">Search</button>
        </form>
        <div class="theme-picker" role="group" aria-label="Color theme">
            <button type="button" data-theme-choice="light" style="--swatch:#f6f7f9" title="Light" aria-label="Light theme"></button>
            <button type="button" data-theme-choice="dark" style="--swatch:#1c2028" title="Dark" aria-label="Dark theme"></button>
            <button type="button" data-theme-choice="sepia" style="--swatch:#e6d3a8" title="Sepia" aria-label="Sepia theme"></button>
            <button type="button" data-theme-choice="forest" style="--swatch:#1f6b45" title="Forest" aria-label="Forest theme"></button>
        </div>
        <div id="auth-area" class="auth-area"></div>
    </header>

    <main>
        <div id="content">
            <p>Loading…</p>
        </div>
    </main>

    <footer class="site-footer">
        <p>Theme preference is stored in your browser. A login cookie is set only when an admin signs in. Cloudflare may set a security cookie. The wiki software is <a href="<?= htmlspecialchars($base) ?>/license.php">MIT licensed</a>.</p>
    </footer>

    <button type="button" id="back-to-top" class="back-to-top" hidden>Back to top</button>

    <script>
        // Injected from config.php — do not hardcode elsewhere
        window.WIKI_BASE = <?= json_encode($base) ?>;
    </script>
    <script src="<?= htmlspecialchars(wiki_asset('/js/marked.min.js')) ?>"></script>
    <script src="<?= htmlspecialchars(wiki_asset('/js/app.js')) ?>"></script>
</body>
</html>
