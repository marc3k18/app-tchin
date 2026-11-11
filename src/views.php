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

/** Bouteilles affichées qui portent le même nom : ce qui les distingue, par id.
 * Le format d'abord; sinon la couleur ou le sous-type, le premier qui les sépare toutes. */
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
        // Rien ne les sépare toutes : on montre ce qu'on a
        foreach ($list as $b) {
            $v = implode(' · ', array_filter([trim((string)($b['format'] ?? '')), trim((string)($b['color'] ?? ''))]));
            if ($v !== '') $out[(int)$b['id']] = $v;
        }
    }
    return $out;
}

/** Plage verticale d'un petit graphique : au moins 5 % de la moyenne, centrée sur les données.
 * Une valeur stable donne une ligne presque plate au lieu d'une montée sur toute la hauteur. */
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
    if ($guest) {
        $nav = '<a href="/"' . ($active === '/' ? ' class="on"' : '') . '><span class="ni">🥃</span>Bar</a><a href="/cocktails"' . ($active === '/cocktails' ? ' class="on"' : '') . '><span class="ni">🍸</span>Barmaide</a>';
    }
    if ($u) {
        $links = ['/' => '🥃 Bar', '/cocktails' => '🍸 Barmaide', '/favoris' => '🥂 Favoris', '/acheter' => '🫗 À sec'];
        foreach ($links as $href => $label) {
            [$ic, $tx] = explode(' ', $label, 2);
            $nav .= '<a href="' . $href . '"' . ($active === $href ? ' class="on"' : '') . '><span class="ni">' . $ic . '</span>' . e($tx) . '</a>';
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
        . '<link rel="stylesheet" href="/app.css?v=41"><script src="/app.js?v=28" defer></script></head><body>'
        . '<header class="top' . ($guest ? ' guest' : '') . '">' . ($u || $guest ? '<a class="brand" href="/">' . logo_svg(50) . '<span>Tchin</span></a>' : '<span></span>')
        . ($guest ? '<div class="tools"><span class="guestpill">Invité</span></div>' : '')
        . ($u ? '<div class="tools"><button type="button" class="gs-btn" id="gs-btn" aria-label="Rechercher" aria-expanded="false">🔍</button><a class="addbtn' . ($active === '/ajouter' ? ' on' : '') . '" href="/ajouter">+ Ajouter</a>'
            . '<details class="usermenu"><summary aria-label="Menu de ' . e($u['username']) . '"><span class="avatar">' . e(mb_strtoupper(mb_substr($u['username'], 0, 1))) . '</span><span class="car">▾</span></summary><div class="dd"><div class="ddname">' . e($u['username']) . '</div>'
            . '<a href="/compte"><span class="mi">👤</span>Mes infos</a><a href="/stats"><span class="mi">📊</span>Stats</a>'
            . ($isAdmin ? '<a href="/admin"><span class="mi">⚙️</span>Administration</a>' : '')
            . '<form method="post" action="/logout">' . csrf_field() . '<button><span class="mi">🚪</span>Se déconnecter</button></form></div></details></div>' : '') . '</header>'
        . ($u ? '<div class="gs" id="gs" hidden><input type="search" id="gs-q" placeholder="Bouteille, type, cocktail, ingrédient…" autocomplete="off" aria-label="Recherche globale"><div id="gs-res" class="gs-res"></div></div>' : '')
        . ($nav ? '<nav class="nav' . ($guest ? ' two' : '') . '">' . $nav . '</nav>' : '')
        . '<main>' . $leak . ($flash ? '<div class="alert">' . e($flash) . '</div>' : '') . $body . '</main>'
        . '<footer class="foot"><a href="/changelog">Tchin v' . APP_VERSION . '</a></footer>'
        . '</body></html>';
    exit;
}

function photo_url(array $b): string
{
    if (!$b['image']) return '/logo-icon.png?v=2';
    return '/p/' . (int)$b['id'] . '-' . photo_hash((int)$b['id'], (string)$b['image']) . '.jpg';
}

/** Adresse publique impossible à deviner, change si la photo change. */
function photo_hash(int $id, string $image): string
{
    $f = PHOTO_DIR . '/' . basename($image);
    return substr(hash_hmac('sha256', $id . '|' . $image . '|' . (is_file($f) ? filemtime($f) : 0), setting('photo_salt')), 0, 20);
}

function thumbs(string $type, int $id, ?int $liked, string $json = ''): string
{
    $j = $json !== '' ? ' data-json="' . e($json) . '"' : '';
    return '<span class="thumbs" data-type="' . $type . '" data-id="' . $id . '"' . $j . '>'
        . '<button type="button" data-v="1" class="' . ($liked === 1 ? 'on' : '') . '" aria-pressed="' . ($liked === 1 ? 'true' : 'false') . '" aria-label="J\'aime">👍</button>'
        . '<button type="button" data-v="-1" class="' . ($liked === -1 ? 'on' : '') . '" aria-pressed="' . ($liked === -1 ? 'true' : 'false') . '" aria-label="J\'aime pas">👎</button></span>';
}

function level_ico(?int $l): string
{
    if ($l === null) return '';
    return '<span class="lvl-ico" title="Bouteille entamée : ' . $l . ' %"><i style="height:' . $l . '%"></i></span>';
}


const AROMAS = ['Fruité', 'Agrumes', 'Fruits secs', 'Noix', 'Caramel', 'Vanille', 'Chocolat', 'Café', 'Épicé', 'Floral', 'Herbacé', 'Fumé', 'Boisé', 'Crémeux', 'Sucré', 'Sec'];

/** Petite bouteille qui montre le niveau. */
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
    return $b['promo_price'] !== null ? '<span class="tag promo">🏷️ Promo ' . money($b['promo_price']) . '</span>' : '';
}

/** Bouteille fragile ouverte depuis plus de 90 jours. */
function taste_tag(array $b): string
{
    if (empty($b['opened_at']) || strtotime($b['opened_at']) > strtotime('-' . (int)conf('gouter_jours') . ' days')) return '';
    $t = mb_strtolower(($b['family'] ?? '') . ' ' . ($b['subtype'] ?? ''));
    foreach (array_filter(array_map('trim', explode(',', mb_strtolower((string)conf('gouter_familles'))))) as $w) {
        if (str_contains($t, $w)) return '<span class="tag taste">⏳ à goûter</span>';
    }
    return '';
}

/** Étoiles cliquables de la fiche (1 à 5). Toucher la note actuelle l'enlève. */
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

/** Valide un cocktail reçu du navigateur. */
function cocktail_valid(mixed $c): bool
{
    if (!is_array($c) || !is_string($c['nom'] ?? null) || trim($c['nom']) === '') return false;
    foreach ($c['ingredients'] ?? [] as $i) if (!is_array($i) || !is_string($i['nom'] ?? $i['bouteille'] ?? null)) return false;
    foreach ($c['etapes'] ?? [] as $s) if (!is_string($s)) return false;
    return strlen(json_encode($c, JSON_UNESCAPED_UNICODE)) < 20000;
}

function price_btn(int $id): string
{
    return '<button type="button" class="pricebtn" data-id="' . $id . '" aria-label="Historique des prix" title="Historique des prix">📈</button>';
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
    if (empty($_SESSION['guest'])) $h .= '<button type="button" class="btn small ghost share"' . ($rid ? ' data-id="' . (int)$rid . '"' : '') . '>📤 Partager</button>';
    return $h . '</article>';
}

/* ---------- Export et import ---------- */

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

/** Importe une sauvegarde (même format que l'export). Retourne le nombre de bouteilles traitées. */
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

/** Liste de la cuisine : des pastilles à toucher (j'ai / j'ai pas) et un champ pour en ajouter. */
function fridge_icon(): string
{
    return '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="2.5" width="14" height="19" rx="2.5"/><path d="M5 10h14M9 6v2M9 13v3"/></svg>';
}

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
