<?php
/**
 * localhost:8080 uses /mdwiki. Every other host uses the site root.
 * See paths.php. This file is safe to share between dev and the live server.
 */
require_once __DIR__ . '/paths.php';

/**
 * Public-internet lockdown for editing.
 *
 * Leave RESTRICT_ADMIN_BY_IP false while developing locally.
 * Before exposing the wiki, set it to true and list the public IPs
 * (or CIDR ranges) that may log in and save. An empty list with the
 * flag on denies everyone — fail closed.
 *
 * TRUST_PROXY: only enable if the site sits behind a reverse proxy you
 * control. Otherwise X-Forwarded-For is ignored (it is easy to spoof).
 * Turn this on for the live site if it is behind Cloudflare.
 */
define('RESTRICT_ADMIN_BY_IP', false);
define('ALLOWED_ADMIN_IPS', [
    // '203.0.113.10',
    // '203.0.113.0/24',
]);
define('TRUST_PROXY', false);

/** Failed logins allowed per IP inside LOGIN_WINDOW_SECONDS. */
define('LOGIN_MAX_ATTEMPTS', 8);
define('LOGIN_WINDOW_SECONDS', 900);
