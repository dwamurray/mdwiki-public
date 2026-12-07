<?php
require __DIR__ . '/../config.php';
require 'auth.php';
requireLogin();

$base = BASE_PATH;
$file = trim($_GET['file'] ?? '', '/');

if (
    $file === '' ||
    strpos($file, '..') !== false ||
    !preg_match('#^[A-Za-z0-9/_-]+$#', $file)
) {
    http_response_code(400);
    exit('Invalid file');
}

$fullPath = __DIR__ . '/../content/' . $file . '.md';

$isNew = !is_file($fullPath);
if ($isNew) {
    // Starter template for a new page
    $markdown = "---\ntitle: " . basename(str_replace(['-', '_'], ' ', $file)) . "\ncategories:\n  - General\n---\n\n# " . basename(str_replace(['-', '_'], ' ', $file)) . "\n\nWrite your content here.\n";
} else {
    $markdown = file_get_contents($fullPath);
}

$viewUrl = $base . '/' . implode('/', array_map('rawurlencode', explode('/', $file)));
$actionLabel = $isNew ? 'Create' : 'Edit';
$section = null;
if (!$isNew && isset($_GET['section']) && $_GET['section'] !== '') {
    if (!ctype_digit((string) $_GET['section'])) {
        http_response_code(400);
        exit('Invalid section');
    }
    $section = (int) $_GET['section'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $isNew ? 'Create' : 'Edit' ?> <?= htmlspecialchars($file) ?> — Markdown Wiki</title>
    <script>
    (function () {
        var t = localStorage.getItem('wiki-theme');
        if (t && t !== 'light') document.documentElement.setAttribute('data-theme', t);
    })();
    </script>
    <link rel="icon" href="<?= htmlspecialchars(wiki_asset('/favicon.ico')) ?>" sizes="any">
    <link rel="icon" href="<?= htmlspecialchars(wiki_asset('/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= htmlspecialchars(wiki_asset('/css/style.css')) ?>">
    <script src="<?= htmlspecialchars(wiki_asset('/js/marked.min.js')) ?>"></script>
</head>
<body class="admin-page">
    <header class="admin-header">
        <h1><?= $isNew ? 'Create' : 'Edit' ?> <code><?= htmlspecialchars($file) ?></code></h1>
        <div class="admin-header-actions">
            <a class="btn btn-ghost" href="<?= htmlspecialchars($viewUrl) ?>">View page</a>
            <a class="btn btn-ghost" href="<?= htmlspecialchars($base) ?>/">Wiki home</a>
        </div>
    </header>

    <main class="editor-layout">
        <section class="editor-pane">
            <div class="editor-toolbar">
                <span class="editor-label" id="editor-label">Markdown</span>
                <button type="button" id="save" class="btn btn-primary">Save</button>
                <a class="btn btn-ghost" id="cancel" href="<?= htmlspecialchars($viewUrl) ?>">Cancel</a>
                <span id="message" class="form-message" role="status"></span>
            </div>
            <textarea id="editor" spellcheck="false"><?= htmlspecialchars($markdown) ?></textarea>
        </section>

        <section class="preview-pane">
            <div class="editor-toolbar">
                <span class="editor-label">Preview</span>
            </div>
            <div id="preview" class="preview-body"></div>
        </section>
    </main>

    <script>
    const BASE = <?= json_encode($base) ?>;
    const page = <?= json_encode($file) ?>;
    const viewUrl = <?= json_encode($viewUrl) ?>;
    const fullMarkdown = <?= json_encode($markdown) ?>;
    const sectionIndex = <?= json_encode($section) ?>;
    const editor = document.getElementById('editor');
    const preview = document.getElementById('preview');
    const message = document.getElementById('message');
    const saveBtn = document.getElementById('save');
    const editorLabel = document.getElementById('editor-label');

    function wikiSections(markdown) {
        const lines = String(markdown).split('\n');
        let inFrontMatter = lines[0] && lines[0].trim() === '---';
        let fence = null;
        const sections = [];

        for (let i = 0; i < lines.length; i++) {
            const line = lines[i];
            if (inFrontMatter) {
                if (i > 0 && line.trim() === '---') inFrontMatter = false;
                continue;
            }
            const fenceMatch = line.match(/^(`{3,}|~{3,})/);
            if (fenceMatch) {
                const marker = fenceMatch[1][0];
                if (!fence) fence = marker;
                else if (line.startsWith(fence)) fence = null;
                continue;
            }
            if (fence) continue;
            const heading = /^(#{1,6})\s+(.+?)\s*#*\s*$/.exec(line);
            if (heading) sections.push({ start: i, title: heading[2].trim() });
        }

        sections.forEach((section, index) => {
            section.end = index + 1 < sections.length ? sections[index + 1].start : lines.length;
        });
        return { lines, sections };
    }

    let sectionRange = null;
    if (sectionIndex !== null) {
        const parsed = wikiSections(fullMarkdown);
        const section = parsed.sections[sectionIndex];
        if (!section) {
            editor.value = '';
            editor.disabled = true;
            saveBtn.disabled = true;
            message.textContent = 'That section was not found.';
            message.className = 'form-message form-message-error';
        } else {
            sectionRange = section;
            editor.value = parsed.lines.slice(section.start, section.end).join('\n');
            editorLabel.textContent = 'Section';
            document.querySelector('.admin-header h1').textContent = 'Edit section: ' + section.title;
        }
    }

    function markdownToSave() {
        if (!sectionRange) return editor.value;
        const parsed = wikiSections(fullMarkdown);
        const chunk = editor.value.length ? editor.value.split('\n') : [];
        const next = parsed.lines.slice();
        next.splice(sectionRange.start, sectionRange.end - sectionRange.start, ...chunk);
        return next.join('\n');
    }

    function updatePreview() {
        // Strip front-matter for a cleaner preview
        const body = editor.value.replace(/^---\s*\n[\s\S]*?\n---\s*\n?/, '');
        preview.innerHTML = marked.parse(body);
        preview.querySelectorAll('a[href]').forEach(a => {
            let parsed;
            try {
                parsed = new URL(a.getAttribute('href'), window.location.href);
            } catch (e) {
                return;
            }
            if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') return;
            if (parsed.origin === window.location.origin) return;
            a.target = '_blank';
            a.rel = 'noopener noreferrer';
        });
        preview.querySelectorAll('pre').forEach(pre => {
            const code = pre.querySelector('code');
            if (!code || pre.closest('.code-block')) return;
            const wrap = document.createElement('div');
            wrap.className = 'code-block';
            pre.parentNode.insertBefore(wrap, pre);
            wrap.appendChild(pre);
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'code-copy';
            button.textContent = 'Copy';
            button.addEventListener('click', async () => {
                const text = code.textContent.replace(/\n$/, '');
                try {
                    await navigator.clipboard.writeText(text);
                    button.textContent = 'Copied';
                } catch (e) {
                    button.textContent = 'Copy failed';
                }
                window.setTimeout(() => { button.textContent = 'Copy'; }, 1500);
            });
            wrap.appendChild(button);
        });
    }

    editor.addEventListener('input', updatePreview);
    updatePreview();

    saveBtn.addEventListener('click', async () => {
        saveBtn.disabled = true;
        message.textContent = 'Saving…';
        message.className = 'form-message';

        try {
            const response = await fetch(BASE + '/api/save.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                credentials: 'same-origin',
                body: JSON.stringify({
                    page: page,
                    markdown: markdownToSave()
                })
            });

            const data = await response.json();

            if (data.success) {
                message.textContent = 'Saved. ';
                message.className = 'form-message form-message-ok';
                const back = document.createElement('a');
                back.href = viewUrl;
                back.textContent = 'Return to article';
                message.appendChild(back);
            } else {
                message.textContent = data.error || 'Save failed';
                message.className = 'form-message form-message-error';
            }
        } catch (err) {
            message.textContent = 'Network error';
            message.className = 'form-message form-message-error';
        } finally {
            saveBtn.disabled = false;
        }
    });

    // Ctrl/Cmd+S to save
    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key === 's') {
            e.preventDefault();
            saveBtn.click();
        }
    });
    </script>
</body>
</html>
