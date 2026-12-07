<?php
declare(strict_types=1);

/* Routes: public PWA files (manifest, SAQ photos), served before the session starts.
 * Included by public/index.php, inside its scope: $path, $post (and after the login check: $uid, $guest).
 * Each block only answers its own paths and ends with an exit (page, redirect, JSON). */

/* ================= Public PWA files ================= */
if ($path === '/manifest.webmanifest') {
    header('Content-Type: application/manifest+json');
    header('Cache-Control: public, max-age=86400');
    echo json_encode([
        'name' => 'Tchin', 'short_name' => 'Tchin', 'lang' => 'fr-CA',
        'start_url' => '/', 'scope' => '/', 'display' => 'standalone',
        'background_color' => '#0f141b', 'theme_color' => '#0f141b',
        'icons' => [
            ['src' => '/icon-192.png?v=2', 'sizes' => '192x192', 'type' => 'image/png'],
            ['src' => '/icon-512.png?v=2', 'sizes' => '512x512', 'type' => 'image/png'],
            ['src' => '/icon-512.png?v=2', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
        ],
        'shortcuts' => [
            ['name' => 'Scanner', 'url' => '/ajouter?scan=1', 'icons' => [['src' => '/icon-192.png?v=2', 'sizes' => '192x192']]],
            ['name' => 'Barmaide', 'url' => '/cocktails', 'icons' => [['src' => '/icon-192.png?v=2', 'sizes' => '192x192']]],
            ['name' => 'À sec', 'url' => '/acheter', 'icons' => [['src' => '/icon-192.png?v=2', 'sizes' => '192x192']]],
        ],
        'share_target' => ['action' => '/ajouter', 'method' => 'GET', 'params' => ['title' => 'title', 'text' => 'text', 'url' => 'url']],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Public bottle photos (SAQ photos), cached by Cloudflare
if (preg_match('~^/p/(\d+)-([a-f0-9]{20})\.jpg$~', $path, $m)) {
    $img = q('SELECT image FROM bottles WHERE id = ?', [(int)$m[1]])->fetchColumn();
    $f = $img ? PHOTO_DIR . '/' . basename((string)$img) : '';
    if (!$f || !is_file($f) || !hash_equals(photo_hash((int)$m[1], (string)$img), $m[2])) { http_response_code(404); exit; }
    header('Content-Type: image/jpeg');
    header('Cache-Control: public, max-age=31536000, immutable');
    readfile($f);
    exit;
}
