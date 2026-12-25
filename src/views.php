<?php
declare(strict_types=1);

function logo_svg(int $size = 36): string
{
    return '<img class="logo" src="/logo-icon.png?v=3" width="' . $size . '" height="' . $size . '" alt="">';
}

function logo_full(): string
{
    return '<img class="logo-full" src="/logo-icon.png?v=3" width="140" height="140" alt="">'
        . '<img class="logo-word" src="/logo-tchin.png?v=3" width="220" alt="Tchin">';
}

/** Displayed bottles that share the same name: what tells them apart, by id.
 * Format first; otherwise colour or subtype, whichever separates them all. */
function twin_labels(array $rows): array
{
    $by = [];
    foreach ($rows as $b) $by[mb_strtolower(trim((string)$b['name']))][] = $b;
    $out = [];
    foreach ($by as $list) {
        if (count($list) < 2) continue;
        foreach (['format', 'color', 'subtype'] as $f) {
            $vals = array_map(fn($b) => trim((string)($b[$f] ?? '')), $list);
            if (!in_array('', $vals, true) && count(array_unique(array_map('mb_strtolower', $vals))) === count($vals)) {
                foreach ($list as $i => $b) $out[(int)$b['id']] = $vals[$i];
                continue 2;
            }
        }
        // Nothing separates them all: show what we have
        foreach ($list as $b) {
            $v = implode(' · ', array_filter([trim((string)($b['format'] ?? '')), trim((string)($b['color'] ?? ''))]));
            if ($v !== '') $out[(int)$b['id']] = $v;
        }
    }
    return $out;
}

/** Vertical range of a small chart: at least 5 % of the mean, centred on the data.
 * A stable value draws an almost flat line instead of a climb across the full height. */
function chart_range(array $v, float $minPct = 0.05): array
{
    $lo = min($v); $hi = max($v);
    $span = max($hi - $lo, abs(array_sum($v) / count($v)) * $minPct, 0.01);
    $mid = ($hi + $lo) / 2;
    return [$mid - $span / 2, $mid + $span / 2];
}

function send_security_headers(): void
{
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https://www.saq.com; script-src 'self' https://challenges.cloudflare.com; frame-src https://challenges.cloudflare.com; style-src 'self' 'unsafe-inline'; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
}

function page(string $title, string $body, string $active = ''): never
{
    $u = user();
    $guest = !$u && !empty($_SESSION['guest']);
    $isAdmin = $u && !empty($u['is_admin']);
    $nav = '';
    $on = ' class="on" aria-current="page"';
    if ($guest) {
        $nav = '<a href="/"' . ($active === '/' ? $on : '') . '><span class="ni">' . icon('bar', 24) . '</span>Bar</a><a href="/cocktails"' . ($active === '/cocktails' ? $on : '') . '><span class="ni">' . icon('bartender', 24) . '</span>Barmaide</a>';
    }
    if ($u) {
        $links = ['/' => ['bar', 'Bar'], '/cocktails' => ['bartender', 'Barmaide'], '/favoris' => ['heart', 'Favoris'], '/acheter' => ['empty-bottle', 'À sec']];
        foreach ($links as $href => [$ic, $tx]) {
            $nav .= '<a href="' . $href . '"' . ($active === $href ? $on : '') . '><span class="ni">' . icon($ic, 24) . '</span>' . e($tx) . '</a>';
        }
    }
    $flash = flash();
    $leak = !empty($_SESSION['leak']) ? '<div class="alert warn">Ton mot de passe a été repéré dans une fuite connue. <a href="/compte">Change-le maintenant</a>.</div>' : '';
    header('Content-Type: text/html; charset=utf-8');
    send_security_headers();
    echo '<!doctype html><html lang="fr-CA"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
        . '<title>' . e($title) . ' · Tchin</title>'
        . '<link rel="manifest" href="/manifest.webmanifest"><meta name="theme-color" content="#0f141b">'
        . '<link rel="icon" href="/favicon.png?v=2" type="image/png">' . ($u || $guest ? '<meta name="csrf" content="' . csrf() . '">' : '') . '<link rel="apple-touch-icon" href="/icon-192.png?v=2">'
        . '<link rel="stylesheet" href="/app.css?v=49"><script src="/app.js?v=37" defer></script></head><body>'
        . '<header class="top' . ($guest ? ' guest' : '') . '">' . ($u || $guest ? '<a class="brand" href="/">' . logo_svg(50) . '<span>Tchin</span></a>' : '<span></span>')
        . ($guest ? '<div class="tools"><span class="guestpill">Invité</span></div>' : '')
        . ($u ? '<div class="tools"><button type="button" class="gs-btn" id="gs-btn" aria-label="Rechercher" aria-expanded="false">' . icon('search') . '</button><a class="addbtn' . ($active === '/ajouter' ? ' on' : '') . '" href="/ajouter">+ Ajouter</a>'
            . '<details class="usermenu"><summary aria-label="Menu de ' . e($u['username']) . '"><span class="avatar" aria-hidden="true">' . e(mb_strtoupper(mb_substr($u['username'], 0, 1))) . '</span><span class="car" aria-hidden="true">▾</span></summary><div class="dd"><div class="ddname">' . e($u['username']) . '</div>'
            . '<a href="/compte"><span class="mi">' . icon('user', 18) . '</span>Mes infos</a><a href="/stats"><span class="mi">' . icon('stats', 18) . '</span>Stats</a>'
            . ($isAdmin ? '<a href="/admin"><span class="mi">' . icon('settings', 18) . '</span>Administration</a>' : '')
            . '<form method="post" action="/logout">' . csrf_field() . '<button><span class="mi">' . icon('logout', 18) . '</span>Se déconnecter</button></form></div></details></div>' : '') . '</header>'
        . ($u ? '<div class="gs" id="gs" hidden><input type="search" id="gs-q" placeholder="Bouteille, type, cocktail, ingrédient…" autocomplete="off" aria-label="Recherche globale"><div id="gs-res" class="gs-res"></div></div>' : '')
        . ($nav ? '<nav class="nav' . ($guest ? ' two' : '') . '" aria-label="Menu principal">' . $nav . '</nav>' : '')
        . '<main>' . $leak . ($flash ? '<div class="alert" role="status">' . e($flash) . '</div>' : '') . $body . '</main>'
        . '<footer class="foot"><a href="/changelog">Tchin v' . APP_VERSION . '</a></footer>'
        . '</body></html>';
    exit;
}

function photo_url(array $b): string
{
    if (!$b['image']) return '/logo-icon.png?v=3';
    return '/p/' . (int)$b['id'] . '-' . photo_hash((int)$b['id'], (string)$b['image']) . '.jpg';
}

/** Unguessable public URL, changes when the photo changes. */
function photo_hash(int $id, string $image): string
{
    $f = PHOTO_DIR . '/' . basename($image);
    return substr(hash_hmac('sha256', $id . '|' . $image . '|' . (is_file($f) ? filemtime($f) : 0), photo_salt()), 0, 20);
}

/** Secret key of the photo URLs, created on first use (an empty HMAC key would make the URLs guessable). */
function photo_salt(): string
{
    return setting_init('photo_salt', fn() => bin2hex(random_bytes(32)));
}

function thumbs(string $type, int $id, ?int $liked, string $json = ''): string
{
    $j = $json !== '' ? ' data-json="' . e($json) . '"' : '';
    return '<span class="thumbs" data-type="' . $type . '" data-id="' . $id . '"' . $j . '>'
        . '<button type="button" data-v="1" class="' . ($liked === 1 ? 'on' : '') . '" aria-pressed="' . ($liked === 1 ? 'true' : 'false') . '" aria-label="J\'aime">' . icon('thumb-up', 18) . '</button>'
        . '<button type="button" data-v="-1" class="' . ($liked === -1 ? 'on' : '') . '" aria-pressed="' . ($liked === -1 ? 'true' : 'false') . '" aria-label="J\'aime pas">' . icon('thumb-down', 18) . '</button></span>';
}

function level_ico(?int $l): string
{
    if ($l === null) return '';
    return '<span class="lvl-ico" title="Bouteille entamée : ' . $l . ' %"><i style="height:' . $l . '%"></i></span>';
}


/** SQL condition (table alias b): bottles to buy again. Shared by the "À sec" page and the inventory API.
 * Empty, at the restock threshold or down to a last quarter; not disliked, and no usable twin (same name and family) in stock. */
const TO_BUY_SQL = 'b.threshold >= 0
    AND (b.liked IS NULL OR b.liked <> -1)
    AND (b.qty <= b.threshold OR (b.qty = 1 AND b.level = 25))
    AND NOT EXISTS (
        SELECT 1 FROM bottles o
        WHERE o.id <> b.id
          AND LOWER(TRIM(o.name)) = LOWER(TRIM(b.name))
          AND o.family <=> b.family
          AND o.qty > 0
          AND NOT (o.qty = 1 AND COALESCE(o.level, 100) = 25))';

const AROMAS = ['Fruité', 'Agrumes', 'Fruits secs', 'Noix', 'Caramel', 'Vanille', 'Chocolat', 'Café', 'Épicé', 'Floral', 'Herbacé', 'Fumé', 'Boisé', 'Crémeux', 'Sucré', 'Sec'];

/** Small bottle showing the fill level. */
function level_gauge(?int $l): string
{
    return '<span class="btl" aria-hidden="true"><b style="bottom:75%"></b><b style="bottom:50%"></b><b style="bottom:25%"></b><i style="height:' . ($l ?? 100) . '%"></i></span>';
}

function level_picker(int $id, ?int $l): string
{
    $h = '<div class="level" data-id="' . $id . '">';
    foreach ([null => 'Pleine', 75 => '¾', 50 => '½', 25 => '¼'] as $v => $t) {
        $v = $v === '' ? null : $v;
        $h .= '<button type="button" data-l="' . ($v ?? '') . '" class="' . ($l === $v ? 'on' : '') . '" aria-pressed="' . ($l === $v ? 'true' : 'false') . '">' . $t . '</button>';
    }
    $h .= '<button type="button" data-l="vide" class="empty-btn">Vide</button>';
    return $h . '</div>';
}

function promo_tag(array $b): string
{
    return $b['promo_price'] !== null ? '<span class="tag promo">' . icon('promo', 12) . ' Promo ' . money($b['promo_price']) . '</span>' : '';
}

/** Fragile bottle opened for longer than the configured number of days. */
function taste_tag(array $b): string
{
    return is_to_taste($b) ? '<span class="tag taste">⏳ à goûter</span>' : '';
}

/** True for a fragile bottle (family or type in the « Familles fragiles » setting) opened longer ago than « À goûter après ». */
function is_to_taste(array $b): bool
{
    if (empty($b['opened_at']) || strtotime($b['opened_at']) > strtotime('-' . (int)conf('gouter_jours') . ' days')) return false;
    $t = mb_strtolower(($b['family'] ?? '') . ' ' . ($b['subtype'] ?? ''));
    foreach (array_filter(array_map('trim', explode(',', mb_strtolower((string)conf('gouter_familles'))))) as $w) {
        if (str_contains($t, $w)) return true;
    }
    return false;
}

/** Clickable stars on the bottle page (1 to 5). Tapping the current rating clears it. */
function star_picker(int $id, ?int $r): string
{
    $h = '<div class="rate-stars" data-id="' . $id . '" role="group" aria-label="Ma note">';
    for ($n = 1; $n <= 5; $n++) {
        $h .= '<button type="button" data-r="' . $n . '" class="' . ($r !== null && $n <= $r ? 'on' : '') . '" aria-pressed="' . ($r === $n ? 'true' : 'false') . '" aria-label="' . $n . ' sur 5">★</button>';
    }
    return $h . '</div>';
}

function stars(?int $r): string
{
    return $r ? '<span class="stars" aria-label="' . $r . ' sur 5">' . str_repeat('★', $r) . str_repeat('☆', 5 - $r) . '</span>' : '';
}

/** Validates a cocktail received from the browser. */
function cocktail_valid(mixed $c): bool
{
    if (!is_array($c) || !is_string($c['nom'] ?? null) || trim($c['nom']) === '') return false;
    foreach ($c['ingredients'] ?? [] as $i) if (!is_array($i) || !is_string($i['nom'] ?? $i['bouteille'] ?? null)) return false;
    foreach ($c['etapes'] ?? [] as $s) if (!is_string($s)) return false;
    return strlen(json_encode($c, JSON_UNESCAPED_UNICODE)) < 20000;
}


function cocktail_card(array $c, ?int $rid = null, ?int $liked = null): string
{
    $h = '<article class="card cocktail"><div class="ctop"><h3>' . e($c['nom'] ?? '') . '</h3>'
        . thumbs('c', (int)$rid, $liked, $rid ? '' : json_encode($c, JSON_UNESCAPED_UNICODE)) . '</div>';
    if (!empty($c['description'])) $h .= '<p class="muted">' . e($c['description']) . '</p>';
    $h .= '<ul class="ing">';
    foreach ($c['ingredients'] ?? [] as $i) {
        $src = $i['source'] ?? '';
        $tag = $src === 'manque' ? '<span class="tag miss">à acheter</span>' : ($src === 'bar' ? '<span class="tag bar">bar</span>' : '');
        $h .= '<li><b>' . e($i['quantite'] ?? '') . '</b> ' . e($i['bouteille'] ?? $i['nom'] ?? '') . ' ' . $tag . '</li>';
    }
    $h .= '</ul><ol class="steps">';
    foreach ($c['etapes'] ?? [] as $s) $h .= '<li>' . e($s) . '</li>';
    $h .= '</ol>';
    $extra = array_filter([!empty($c['verre']) ? 'Verre : ' . $c['verre'] : '', !empty($c['garniture']) ? 'Garniture : ' . $c['garniture'] : '']);
    if ($extra) $h .= '<p class="muted small">' . e(implode(' · ', $extra)) . '</p>';
    if (empty($_SESSION['guest'])) $h .= '<button type="button" class="btn small ghost share"' . ($rid ? ' data-id="' . (int)$rid . '"' : '') . '>' . icon('share', 16) . ' Partager</button>';
    return $h . '</article>';
}

/* ---------- Export and import ---------- */

function tchin_export(): array
{
    $hide = ['vapid_priv', 'vapid_pub', 'gemini_key', 'photo_salt'];
    $set = array_values(array_filter(q('SELECT k, v FROM settings')->fetchAll(), fn($r) => !in_array($r['k'], $hide, true)));
    return [
        'app' => 'tchin', 'version' => APP_VERSION, 'date' => date('c'),
        'bottles' => q('SELECT * FROM bottles ORDER BY id')->fetchAll(),
        'movements' => q('SELECT * FROM movements ORDER BY id')->fetchAll(),
        'recipes' => q('SELECT * FROM recipes ORDER BY id')->fetchAll(),
        'price_history' => q('SELECT * FROM price_history ORDER BY saq_code, d')->fetchAll(),
        'value_history' => q('SELECT * FROM value_history ORDER BY d')->fetchAll(),
        'settings' => $set,
    ];
}

/** Imports a backup (same format as the export). Returns the number of bottles processed. */
function tchin_import(array $d): int
{
    $cols = q('SHOW COLUMNS FROM bottles')->fetchAll(PDO::FETCH_COLUMN);
    $keep = array_values(array_diff($cols, ['id', 'image', 'created_at']));
    db()->beginTransaction();
    try {
        $n = 0;
        foreach ($d['bottles'] as $b) {
            if (!is_array($b) || !is_string($b['name'] ?? null) || trim($b['name']) === '') continue;
            $row = array_intersect_key($b, array_flip($keep));
            $ex = !empty($b['saq_code'])
                ? q('SELECT id FROM bottles WHERE saq_code = ?', [(string)$b['saq_code']])->fetchColumn()
                : q('SELECT id FROM bottles WHERE name = ? AND saq_code IS NULL', [(string)$b['name']])->fetchColumn();
            if ($ex) {
                q('UPDATE bottles SET ' . implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($row))) . ' WHERE id = ?', [...array_values($row), $ex]);
            } else {
                q('INSERT INTO bottles (' . implode(', ', array_map(fn($k) => "`$k`", array_keys($row))) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')', array_values($row));
            }
            $n++;
        }
        foreach ($d['recipes'] ?? [] as $r) {
            if (!is_array($r) || !is_string($r['title'] ?? null) || !is_string($r['body'] ?? null)) continue;
            if (!cocktail_valid(json_decode($r['body'], true))) continue;
            if (q('SELECT 1 FROM recipes WHERE title = ? AND body = ?', [$r['title'], $r['body']])->fetchColumn()) continue;
            q('INSERT INTO recipes (title, body, liked) VALUES (?, ?, ?)', [mb_substr($r['title'], 0, 200), $r['body'], isset($r['liked']) ? (int)$r['liked'] : null]);
        }
        foreach ($d['price_history'] ?? [] as $p) {
            if (!is_array($p) || empty($p['saq_code']) || empty($p['d'])) continue;
            q('INSERT INTO price_history (saq_code, d, price, dispo) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE price = VALUES(price), dispo = VALUES(dispo)',
                [(string)$p['saq_code'], (string)$p['d'], $p['price'] ?? null, $p['dispo'] ?? null]);
        }
        db()->commit();
        return $n;
    } catch (Throwable $ex) {
        db()->rollBack();
        throw $ex;
    }
}

/** Line icon (24 grid, single stroke weight) in the text colour. Decorative: the text or aria-label carries the meaning. */
function icon(string $name, int $size = 20): string
{
    static $traces = [
        'bar' => '<path d="M5.5 5h13l-1.6 13.4a2 2 0 0 1-2 1.6H9.1a2 2 0 0 1-2-1.6z"/><path d="M6.3 11h11.4"/>',
        'bartender' => '<path d="M4 4.5h16l-8 8.5z"/><path d="M12 13v7M8 20h8M15.5 4.5l2-2.5"/>',
        'heart' => '<path d="M12 20s-7.5-4.6-7.5-10.2A4.3 4.3 0 0 1 12 7.2a4.3 4.3 0 0 1 7.5 2.6C19.5 15.4 12 20 12 20z"/>',
        'empty-bottle' => '<path d="M10 2.5h4v4.3l1.5 2.2a3 3 0 0 1 .5 1.7V20a1.5 1.5 0 0 1-1.5 1.5h-5A1.5 1.5 0 0 1 8 20v-9.3a3 3 0 0 1 .5-1.7L10 6.8z"/>',
        'bottle' => '<path d="M10 2.5h4v4.3l1.5 2.2a3 3 0 0 1 .5 1.7V20a1.5 1.5 0 0 1-1.5 1.5h-5A1.5 1.5 0 0 1 8 20v-9.3a3 3 0 0 1 .5-1.7L10 6.8z"/><path d="M8 13h8v4.5H8z"/>',
        'search' => '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/>',
        'user' => '<circle cx="12" cy="8" r="3.5"/><path d="M5 20a7 7 0 0 1 14 0"/>',
        'stats' => '<path d="M4 20h16M6.5 20v-7M12 20V5M17.5 20v-10"/>',
        'settings' => '<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>',
        'logout' => '<path d="M10 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h4M15 8l4 4-4 4M19 12H9"/>',
        'promo' => '<path d="M3.5 12.6V4.5a1 1 0 0 1 1-1h8.1a1 1 0 0 1 .7.3l7.2 7.2a1 1 0 0 1 0 1.4l-8.1 8.1a1 1 0 0 1-1.4 0l-7.2-7.2a1 1 0 0 1-.3-.7z"/><circle cx="8" cy="8" r="1.5"/>',
        'hourglass' => '<path d="M7 3h10M7 21h10M8 3v3a4 4 0 0 0 1.6 3.2L12 12l2.4-2.8A4 4 0 0 0 16 6V3M8 21v-3a4 4 0 0 1 1.6-3.2L12 12l2.4 2.8A4 4 0 0 1 16 18v3"/>',
        'camera' => '<path d="M4 8.5a2 2 0 0 1 2-2h2l1.5-2h5l1.5 2h2a2 2 0 0 1 2 2V18a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2z"/><circle cx="12" cy="13" r="3.5"/>',
        'key' => '<circle cx="8" cy="15.5" r="4"/><path d="M10.9 12.6L19.5 4M16.5 7l2.5 2.5M14.3 9.2l2 2"/>',
        'bell' => '<path d="M6 16.5V11a6 6 0 0 1 12 0v5.5l1.5 1.5h-15z"/><path d="M10 20.5a2 2 0 0 0 4 0"/>',
        'phone' => '<rect x="7" y="2.5" width="10" height="19" rx="2"/><path d="M11 18.5h2"/>',
        'ticket' => '<path d="M4 7.5A1.5 1.5 0 0 1 5.5 6h13A1.5 1.5 0 0 1 20 7.5V10a2 2 0 0 0 0 4v2.5a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 16.5V14a2 2 0 0 0 0-4z"/><path d="M14.5 6v2M14.5 11v2M14.5 16v2"/>',
        'chart' => '<path d="M4 4v16h16"/><path d="M7.5 15l3.5-4 3 2.5 5-6"/>',
        'speaker' => '<path d="M4 9.5h3.5L12 5.5v13l-4.5-4H4z"/><path d="M15.5 9a4 4 0 0 1 0 6M18 6.5a7.5 7.5 0 0 1 0 11"/>',
        'send' => '<path d="M4.5 11.5l15-7-6 15.5-2.6-6.2z"/><path d="M10.9 13.8l8.6-9.3"/>',
        'cart' => '<path d="M3 4h2.5l2.1 10.4a1.5 1.5 0 0 0 1.5 1.2h7.7a1.5 1.5 0 0 0 1.5-1.1L20 8H6.3"/><circle cx="10" cy="19.5" r="1.2"/><circle cx="17" cy="19.5" r="1.2"/>',
        'share' => '<path d="M12 3.5v11M8 7.5l4-4 4 4M5.5 11.5v7A1.5 1.5 0 0 0 7 20h10a1.5 1.5 0 0 0 1.5-1.5v-7"/>',
        'external' => '<path d="M14 4h6v6M20 4l-9 9M18 14v4.5a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 4 18.5v-11A1.5 1.5 0 0 1 5.5 6H10"/>',
        'download' => '<path d="M12 4v11M7.5 10.5L12 15l4.5-4.5M5 20h14"/>',
        'chat' => '<path d="M5 5h14a1.5 1.5 0 0 1 1.5 1.5v8.5a1.5 1.5 0 0 1-1.5 1.5h-8.5L6 20v-3.5H5A1.5 1.5 0 0 1 3.5 15V6.5A1.5 1.5 0 0 1 5 5z"/>',
        'clock' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
        'lock' => '<rect x="5" y="10.5" width="14" height="10" rx="2"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/>',
        'thumb-up' => '<path d="M7.5 10.5V20H5a1 1 0 0 1-1-1v-7.5a1 1 0 0 1 1-1zM7.5 10.5l3.4-6.3a1.6 1.6 0 0 1 3 1.1L13 9.5h5.1a2 2 0 0 1 2 2.3l-1.1 6.5a2 2 0 0 1-2 1.7H7.5"/>',
        'thumb-down' => '<g transform="rotate(180 12 12)"><path d="M7.5 10.5V20H5a1 1 0 0 1-1-1v-7.5a1 1 0 0 1 1-1zM7.5 10.5l3.4-6.3a1.6 1.6 0 0 1 3 1.1L13 9.5h5.1a2 2 0 0 1 2 2.3l-1.1 6.5a2 2 0 0 1-2 1.7H7.5"/></g>',
        'fridge' => '<rect x="5" y="2.5" width="14" height="19" rx="2.5"/><path d="M5 10h14M9 6v2M9 13v3"/>',
    ];
    return '<svg class="ic" viewBox="0 0 24 24" width="' . $size . '" height="' . $size . '" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . ($traces[$name] ?? '') . '</svg>';
}

function fridge_icon(): string
{
    return icon('fridge');
}

/** Kitchen list: chips to tap (have / don't have) and a field to add more. */
function kitchen_editor(): string
{
    $mine = array_values(array_filter(array_map('trim', explode("\n", setting('pantry')))));
    $low = array_map('mb_strtolower', $mine);
    $known = [];
    $h = '<dialog class="kitchen" id="kitchen"><div class="k-top"><h2>Mon frigo <span class="muted small">' . count($mine) . '</span></h2><button type="button" class="k-close" aria-label="Fermer">✕</button></div>'
        . '<p class="muted small">Touche ce que tu as. Lexie s\'en sert pour ses recettes.</p>';
    foreach (kitchen_groups() as $g => $items) {
        $h .= '<p class="k-h">' . e($g) . '</p><div class="k-list">';
        foreach ($items as $it) {
            $known[] = mb_strtolower($it);
            $on = in_array(mb_strtolower($it), $low, true);
            $h .= '<button type="button" class="k-it' . ($on ? ' on' : '') . '" data-item="' . e($it) . '" aria-pressed="' . ($on ? 'true' : 'false') . '">' . e($it) . '</button>';
        }
        $h .= '</div>';
    }
    $h .= '<p class="k-h">Autres</p><div class="k-list" id="k-other">';
    foreach ($mine as $it) {
        if (in_array(mb_strtolower($it), $known, true) || mb_strtolower($it) === 'glace' || mb_strtolower($it) === 'eau') continue;
        $h .= '<button type="button" class="k-it on" data-item="' . e($it) . '" aria-pressed="true">' . e($it) . '</button>';
    }
    return $h . '</div><form class="row k-add" id="k-add"><input id="k-new" maxlength="40" placeholder="Ajouter un ingrédient" autocomplete="off"><button class="btn small">Ajouter</button></form>'
        . '<p class="muted small">L\'eau et la glace sont toujours comptées.</p></dialog>';
}
