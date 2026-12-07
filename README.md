# PHP Markdown Wiki

Public copy of the wiki software. The `content/` pages from the private wiki are not included. `content/home.md` is only a starter page. Set `ADMIN_PASS_HASH` in `api/login.php` before anyone can log in.

This version adds MediaWiki-style categories without Composer.

## Base path (subdirectory installs)

Set the install path in **one place**: `config.php`

```php
define('BASE_PATH', '/mdwiki');  // no trailing slash
```

- Root install: `define('BASE_PATH', '');`
- Subdir (e.g. `http://localhost:8080/mdwiki/`): `define('BASE_PATH', '/mdwiki');`

Also set the same path in `.htaccess`:

```apache
RewriteBase /mdwiki/
```

(or `RewriteBase /` for a root install).

`index.php` injects `window.WIKI_BASE` into the page. All frontend URLs and API calls use that value — no hardcoding in JS.

## Add categories to a page

Put this at the top of a Markdown file:

```markdown
---
title: Installing Debian
categories:
  - Linux
    - Debian
  - Servers
---
```

`Linux / Debian` is a subcategory of `Linux`. The same path can be written as `Linux/Debian`. A page can belong to several categories. A parent category lists its subcategories separately from pages filed directly in that parent.

## Front-end URLs

(Paths below are relative to `BASE_PATH`.)

- `/` - home
- `/categories` - all categories
- `/categories/Linux` - pages in the Linux category
- `/categories/Linux/Debian` - pages in that subcategory
- `/docs/install` - normal wiki page
- `/search?q=apache` - search

## API

- `GET /api/page.php?page=docs/install`
- `GET /api/navigation.php`
- `GET /api/categories.php`
- `GET /api/category.php?category=Linux`
- `GET /api/search.php?q=apache`

The front-matter parser is intentionally small. It supports the category syntax shown above rather than implementing full YAML.

## Public read-only mode

Editing is already session-gated. Before putting the wiki on the internet, open [config.php](config.php) and:

1. Set `RESTRICT_ADMIN_BY_IP` to `true`.
2. Put your public IP (or a CIDR such as `203.0.113.0/24`) in `ALLOWED_ADMIN_IPS`.

With the flag on and the list empty, login and saves are denied for everyone. From any other address the login form returns 403, `POST /api/save.php` returns 403, and the header hides Login / Edit / New page so visitors only read.

Also in place, always:

- Session cookie is `HttpOnly` and `SameSite=Lax`, and `Secure` when the request is HTTPS.
- Failed logins are limited to 8 attempts per IP per 15 minutes (`data/login-attempts.json`, not web-readable).
- Directory listing is off. `config.php`, `security.php`, and `content/*.md` are not served directly.
- Login redirects are limited to this site (no open redirect).

Rotate `ADMIN_USER` / `ADMIN_PASS_HASH` in [api/login.php](api/login.php) before going public. Generate a hash with:

```bash
php -r "echo password_hash('YourPassword', PASSWORD_DEFAULT), PHP_EOL;"
```

If the wiki is behind a reverse proxy you control, set `TRUST_PROXY` to `true` so the allowlist sees the visitor IP. Leave it `false` otherwise.

