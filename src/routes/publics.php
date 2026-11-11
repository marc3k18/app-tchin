<?php
declare(strict_types=1);

/* Routes : fichiers publics de la PWA (manifeste, photos SAQ), servis avant la session.
 * Incluses par public/index.php, dans sa portée : $path, $post (et après la connexion : $uid, $guest).
 * Chaque bloc ne répond qu'à ses propres chemins et se termine par une sortie (page, redirection, JSON). */

/* ================= Fichiers publics de la PWA ================= */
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

// Photos de bouteilles publiques (photos SAQ), gardées en cache par Cloudflare
if (preg_match('~^/p/(\d+)-([a-f0-9]{20})\.jpg$~', $path, $m)) {
    $img = q('SELECT image FROM bottles WHERE id = ?', [(int)$m[1]])->fetchColumn();
    $f = $img ? PHOTO_DIR . '/' . basename((string)$img) : '';
    if (!$f || !is_file($f) || !hash_equals(photo_hash((int)$m[1], (string)$img), $m[2])) { http_response_code(404); exit; }
    header('Content-Type: image/jpeg');
    header('Cache-Control: public, max-age=31536000, immutable');
    readfile($f);
    exit;
}
