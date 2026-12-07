<?php
require __DIR__ . '/config.php';
require_once __DIR__ . '/paths.php';
$base = BASE_PATH;
$text = file_get_contents(__DIR__ . '/LICENSE');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>License — Markdown Wiki</title>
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
        <h1><a href="<?= htmlspecialchars($base) ?>/">Markdown Wiki</a></h1>
    </header>
    <main>
        <div id="content">
            <h1>License</h1>
            <p>The wiki software is released under the MIT License.</p>
            <pre class="license-text"><?= htmlspecialchars($text) ?></pre>
            <p class="back-link"><a href="<?= htmlspecialchars($base) ?>/">← Back to the wiki</a></p>
        </div>
    </main>
</body>
</html>
