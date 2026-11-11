<?php
declare(strict_types=1);

/* ================= Santé (Uptime Kuma) =================
 * Avant tout le reste : aucune session, aucun cookie. Le chargement de bootstrap.php
 * lit déjà la base, donc il est dans le try pour répondre 503 si MariaDB ne répond pas. */
if ((rtrim((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/') ?: '/') === '/sante') {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        require __DIR__ . '/../src/bootstrap.php';
        $ok = (int)db()->query('SELECT 1')->fetchColumn() === 1;
    } catch (Throwable $ex) {
        error_log('Tchin /sante : ' . $ex->getMessage());
        $ok = false;
    }
    http_response_code($ok ? 200 : 503);
    exit($ok ? 'ok' : 'base de données injoignable');
}

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/saq.php';
require __DIR__ . '/../src/gemini.php';
require __DIR__ . '/../src/views.php';
require __DIR__ . '/../src/changelog.php';
require __DIR__ . '/../src/webauthn.php';
require __DIR__ . '/../src/scan.php';
require __DIR__ . '/../src/lexie.php';
require __DIR__ . '/../src/push.php';

function json_out(array $d, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_in(): array
{
    $j = json_decode((string)file_get_contents('php://input'), true);
    return is_array($j) ? $j : [];
}

$path = rtrim((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/') ?: '/';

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

start_session();
$post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
if ($post) check_csrf();


/* ================= Connexion ================= */
if ($path === '/login') {
    if (user()) redirect('/');
    $err = '';
    if ($post) {
        $un = mb_substr(trim((string)($_POST['username'] ?? '')), 0, 60);
        $pw = (string)($_POST['password'] ?? '');
        if (too_many_attempts($un)) {
            $err = 'Trop de tentatives. Réessaie dans ' . LOCK_MINUTES . ' minutes.';
        } elseif (!turnstile_ok((string)($_POST['cf-turnstile-response'] ?? ''))) {
            $err = 'La vérification anti-robot a échoué. Réessaie.';
        } else {
            $u = q('SELECT id, pass_hash, password_disabled FROM users WHERE username = ?', [$un])->fetch();
            $ok = $u && password_verify($pw, $u['pass_hash']);
            $pwOff = $ok && (int)$u['password_disabled'] === 1;
            if ($pwOff) $ok = false;
            if (!$u) password_verify($pw, '$argon2id$v=19$m=65536,t=4,p=1$c29tZXNhbHRzb21lc2FsdA$4oCmIGR1bW15IGhhc2ggcGFkZGluZw');
            record_attempt($un, $ok);
            if ($ok) {
                if (password_needs_rehash($u['pass_hash'], PASSWORD_ARGON2ID)) q('UPDATE users SET pass_hash = ? WHERE id = ?', [hash_pw($pw), $u['id']]);
                login_as((int)$u['id']);
                $_SESSION['csrf'] = bin2hex(random_bytes(32));
                if (cf_leaked() || pwned_count($pw) > 0) $_SESSION['leak'] = 1;
                redirect('/');
            }
            $err = !empty($pwOff) ? 'La connexion par mot de passe est désactivée pour ce compte. Utilise ta clé d\'accès.' : 'Nom d\'usager ou mot de passe incorrect.';
        }
    }
    page('Connexion', '<section class="card narrow center"><div class="brandbox">' . logo_full() . '</div>'
        . ($err ? '<div class="alert warn">' . e($err) . '</div>' : '')
        . '<meta name="csrf" content="' . csrf() . '">'
        . '<button type="button" class="btn passkey" id="pk-login" hidden>🔑 Entrer avec une clé d\'accès</button>'
        . '<div class="alert warn" id="pk-err" hidden></div><p class="or" id="pk-or" hidden>ou avec ton mot de passe</p>'
        . '<form method="post" action="/login">' . csrf_field()
        . '<label>Nom d\'usager<input name="username" autocomplete="username" required></label>'
        . '<label>Mot de passe<input type="password" name="password" autocomplete="current-password" required></label>'
        . '<div class="cf-turnstile" data-sitekey="' . e(env('TURNSTILE_SITEKEY')) . '" data-language="fr"></div>'
        . '<button class="btn">Entrer</button></form>'
        . '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script></section>');
}

if ($path === '/passkey/login/options' && $post) json_out(wa_login_options());
if ($path === '/passkey/login/verify' && $post) {
    if (too_many_attempts('')) json_out(['error' => 'Trop de tentatives. Réessaie dans ' . LOCK_MINUTES . ' minutes.'], 429);
    try {
        $id = wa_login_verify(json_in());
    } catch (Throwable $ex) {
        record_attempt('(clé)', false);
        json_out(['error' => $ex->getMessage()], 400);
    }
    record_attempt('(clé) ' . q('SELECT username FROM users WHERE id = ?', [$id])->fetchColumn(), true);
    login_as($id);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    unset($_SESSION['leak']);
    json_out(['ok' => true]);
}

if ($path === '/logout' && $post) {
    $_SESSION = [];
    session_destroy();
    redirect('/login');
}

/* ---------- Journal des changements ---------- */
if ($path === '/changelog') {
    require_login();
    $h = '<h1>Journal des changements</h1>';
    foreach (changelog() as [$v, $d, $items]) {
        $h .= '<section class="card"><h2>Version ' . e($v) . ' <span class="muted small">' . e($d) . '</span></h2><ul>';
        foreach ($items as $i) $h .= '<li>' . e($i) . '</li>';
        $h .= '</ul></section>';
    }
    page('Changements', $h);
}

/* ================= Lien invité ================= */
if (preg_match('~^/invite/([a-f0-9]{32})$~', $path, $m)) {
    $gid = q('SELECT id FROM users WHERE guest_token = ? AND guest_until > NOW()', [$m[1]])->fetchColumn();
    if (!$gid) { http_response_code(404); page('Lien expiré', '<p class="empty">Ce lien invité n\'est plus valide.</p>'); }
    session_regenerate_id(true);
    $_SESSION['guest'] = ['uid' => (int)$gid, 'tok' => $m[1]];
    unset($_SESSION['lexie']);
    redirect('/');
}

/* ================= Tout le reste exige une connexion (ou un lien invité) ================= */
$guest = false;
if (!user() && !empty($_SESSION['guest'])) {
    $g = $_SESSION['guest'];
    $valid = is_array($g) && q('SELECT 1 FROM users WHERE id = ? AND guest_token = ? AND guest_until > NOW()', [(int)($g['uid'] ?? 0), (string)($g['tok'] ?? '')])->fetchColumn();
    if (!$valid) { unset($_SESSION['guest']); redirect('/login'); }
    $guest = true;
    $allowed = $post ? ['/lexie', '/lexie/nouveau'] : ['/', '/cocktails', '/barmaide-img'];
    if (!in_array($path, $allowed, true) && ($post || !preg_match('~^/b/\d+$~', $path))) redirect('/');
    $uid = 0;
} else {
    unset($_SESSION['guest']);
    require_login();
    $uid = (int)user()['id'];
}

/* ---------- Reconfirmer que c'est bien toi, avant une action sensible ---------- */
if ($path === '/confirmer/cle/options' && $post) json_out(wa_reauth_options($uid));
if ($path === '/confirmer/cle/verify' && $post) {
    $un = (string)user()['username'];
    if (too_many_attempts($un)) json_out(['error' => 'Trop de tentatives. Réessaie dans ' . LOCK_MINUTES . ' minutes.'], 429);
    try {
        wa_login_verify(json_in(), 'reauth', $uid);
    } catch (Throwable $ex) {
        record_attempt($un, false);
        json_out(['error' => $ex->getMessage()], 400);
    }
    record_attempt($un, true);
    $_SESSION['auth_at'] = time();
    flash('Merci, c\'est confirmé. Tu peux refaire ton action.');
    json_out(['ok' => true, 'retour' => reauth_back()]);
}
if ($path === '/confirmer') {
    $un = (string)user()['username'];
    $me = q('SELECT pass_hash, password_disabled, (SELECT COUNT(*) FROM passkeys p WHERE p.user_id = users.id) cles FROM users WHERE id = ?', [$uid])->fetch();
    $pwOff = (int)$me['password_disabled'] === 1;
    $keys = (int)$me['cles'] > 0;
    $err = '';
    if ($post) {
        if ($pwOff) {
            $err = 'Le mot de passe est désactivé pour ton compte. Confirme avec ta clé d\'accès.';
        } elseif (too_many_attempts($un)) {
            $err = 'Trop de tentatives. Réessaie dans ' . LOCK_MINUTES . ' minutes.';
        } else {
            $ok = password_verify((string)($_POST['password'] ?? ''), (string)$me['pass_hash']);
            record_attempt($un, $ok);
            if ($ok) {
                $_SESSION['auth_at'] = time();
                flash('Merci, c\'est confirmé. Tu peux refaire ton action.');
                redirect(reauth_back());
            }
            $err = 'Mot de passe incorrect.';
        }
    }
    $h = '<section class="card narrow center"><h1>Confirme que c\'est toi</h1>'
        . '<p class="muted small">Pour une action sensible, Tchin te redemande ' . ($pwOff ? 'ta clé d\'accès' : ($keys ? 'ton mot de passe ou ta clé d\'accès' : 'ton mot de passe')) . '.</p>'
        . ($err ? '<div class="alert warn">' . e($err) . '</div>' : '');
    if ($keys) {
        $h .= '<button type="button" class="btn" id="pk-reauth">🔑 Confirmer avec ma clé d\'accès</button><div class="alert warn" id="pk-err" hidden></div>'
            . ($pwOff ? '' : '<p class="or">ou avec ton mot de passe</p>');
    }
    if (!$pwOff) {
        $h .= '<form method="post" action="/confirmer">' . csrf_field()
            . '<input type="text" name="username" value="' . e($un) . '" autocomplete="username" hidden>'
            . '<label>Mot de passe<input type="password" name="password" autocomplete="current-password" required></label>'
            . '<button class="btn">Confirmer</button></form>';
    }
    page('Confirmer', $h . '</section>');
}

/* ---------- Clés d'accès de l'usager ---------- */
if ($path === '/passkey/register/options' && $post) {
    require_recent_auth('/compte');
    json_out(wa_register_options(user()));
}
if ($path === '/passkey/register/verify' && $post) {
    require_recent_auth('/compte');
    $in = json_in();
    try {
        wa_register_verify(user(), $in, trim((string)($in['name'] ?? '')));
    } catch (Throwable $ex) {
        json_out(['error' => $ex->getMessage()], 400);
    }
    flash('Clé d\'accès ajoutée. Tu peux maintenant entrer avec ton pouce.');
    json_out(['ok' => true]);
}
if (preg_match('~^/compte/cle/(\d+)/supprimer$~', $path, $m) && $post) {
    require_recent_auth('/compte');
    q('DELETE FROM passkeys WHERE id = ? AND user_id = ?', [(int)$m[1], $uid]);
    if (!(int)q('SELECT COUNT(*) FROM passkeys WHERE user_id = ?', [$uid])->fetchColumn()) q('UPDATE users SET password_disabled = 0 WHERE id = ?', [$uid]);
    bump_sessions($uid);
    flash('Clé d\'accès retirée.');
    redirect('/compte');
}
if ($path === '/compte/motdepasse' && $post) {
    require_recent_auth('/compte');
    $n = (int)q('SELECT COUNT(*) FROM passkeys WHERE user_id = ?', [$uid])->fetchColumn();
    $off = isset($_POST['off']) && $n > 0 ? 1 : 0;
    q('UPDATE users SET password_disabled = ? WHERE id = ?', [$off, $uid]);
    flash($off ? 'Connexion par mot de passe désactivée. Seules tes clés d\'accès fonctionnent.' : 'Connexion par mot de passe réactivée.');
    redirect('/compte');
}

/* ---------- Pouces ---------- */
if ($path === '/niveau' && $post) {
    $in = json_in();
    $l = in_array($in['level'] ?? null, [25, 50, 75], true) ? $in['level'] : null;
    if ($l === null) q('UPDATE bottles SET level = NULL, opened_at = NULL WHERE id = ?', [(int)($in['id'] ?? 0)]);
    else q('UPDATE bottles SET level = ?, opened_at = COALESCE(opened_at, CURDATE()) WHERE id = ?', [$l, (int)($in['id'] ?? 0)]);
    json_out(['ok' => true, 'level' => $l]);
}
if ($path === '/push/sub' && $post) json_out(['ok' => push_save($uid, json_in())]);
if ($path === '/push/test' && $post) {
    if (!q('SELECT COUNT(*) FROM push_subs WHERE user_id = ?', [$uid])->fetchColumn()) json_out(['sent' => false, 'error' => 'aucun appareil abonné']);
    $n = push_user($uid, '🥂 Tchin', 'Les notifications fonctionnent! Je t\'avertis quand une de tes bouteilles est en promo.', '/acheter');
    json_out(['sent' => $n > 0, 'error' => $n ? '' : 'envoi refusé']);
}

if (preg_match('#^/prix/(\d+)$#', $path, $m)) {
    $b = q('SELECT id, name, saq_code, saq_price, saq_dispo, price_paid FROM bottles WHERE id = ?', [(int)$m[1]])->fetch();
    if (!$b) json_out(['error' => 'Introuvable'], 404);
    $pts = $b['saq_code'] ? q('SELECT d, price, dispo FROM price_history WHERE saq_code = ? ORDER BY d', [$b['saq_code']])->fetchAll() : [];
    $paid = q('SELECT DATE(at) d, unit_price price, delta FROM movements WHERE bottle_id = ? AND delta > 0 AND unit_price IS NOT NULL ORDER BY at', [$b['id']])->fetchAll();
    json_out(['name' => $b['name'], 'saq' => (bool)$b['saq_code'], 'now' => $b['saq_price'] !== null ? (float)$b['saq_price'] : null, 'dispo' => $b['saq_dispo'],
        'points' => array_map(fn($r) => ['d' => $r['d'], 'p' => $r['price'] !== null ? (float)$r['price'] : null, 'dispo' => $r['dispo']], $pts),
        'paid' => array_map(fn($r) => ['d' => $r['d'], 'p' => (float)$r['price'], 'n' => (int)$r['delta']], $paid)]);
}

if ($path === '/vote' && $post) {
    $in = json_in();
    $v = (int)($in['v'] ?? 0);
    $v = $v > 0 ? 1 : ($v < 0 ? -1 : 0);
    $id = (int)($in['id'] ?? 0);
    if (($in['type'] ?? '') === 'b') {
        $cur = q('SELECT liked FROM bottles WHERE id = ?', [$id])->fetchColumn();
        if ($cur === false) json_out(['error' => 'Introuvable'], 404);
        $new = ($cur !== null && (int)$cur === $v) ? null : $v;
        q('UPDATE bottles SET liked = ? WHERE id = ?', [$new, $id]);
        json_out(['liked' => $new, 'id' => $id]);
    }
    if (($in['type'] ?? '') === 'c') {
        if ($id === 0) {
            if ($v === 0) json_out(['error' => 'Vote invalide'], 400);
            $c = json_decode((string)($in['json'] ?? ''), true);
            if (!cocktail_valid($c)) json_out(['error' => 'Cocktail invalide'], 400);
            q('INSERT INTO recipes (title, body, liked) VALUES (?, ?, ?)', [mb_substr((string)$c['nom'], 0, 200), json_encode($c, JSON_UNESCAPED_UNICODE), $v]);
            json_out(['liked' => $v, 'id' => (int)db()->lastInsertId()]);
        }
        $cur = q('SELECT liked FROM recipes WHERE id = ?', [$id])->fetchColumn();
        if ($cur === false) json_out(['error' => 'Introuvable'], 404);
        $new = ($cur !== null && (int)$cur === $v) ? null : $v;
        q('UPDATE recipes SET liked = ? WHERE id = ?', [$new, $id]);
        json_out(['liked' => $new, 'id' => $id]);
    }
    json_out(['error' => 'Type invalide'], 400);
}

/* ---------- Scanner ---------- */
if ($path === '/scan/lookup' && $post) {
    if (!quota_ok($uid, 'scan', (int)conf('quota_scan'))) json_out(['error' => 'Doucement, réessaie dans quelques minutes.'], 429);
    $code = (string)(json_in()['code'] ?? '');
    if (cup_norm($code) === '') json_out(['error' => 'Code-barres invalide.'], 400);
    if ($b = cup_find_local($code)) {
        json_out(['local' => ['id' => (int)$b['id'], 'name' => $b['name'], 'qty' => (int)$b['qty'], 'format' => $b['format'], 'photo' => $b['image'] ? '/photo/' . $b['id'] : '/logo-icon.png?v=2']]);
    }
    if ($p = cup_find_saq($code)) {
        json_out(['saq' => ['code' => $p['saq_code'], 'name' => $p['name'], 'format' => $p['format'], 'price' => money($p['saq_price']), 'photo' => $p['image_url']]]);
    }
    json_out(['none' => true]);
}
if ($path === '/scanner') redirect('/ajouter?scan=1');

/* ---------- Image de la Barmaide ---------- */
if ($path === '/barmaide-img') {
    $f = setting('barmaide_img');
    $file = $f !== '' ? APP_ROOT . '/storage/' . basename($f) : '';
    if (!$file || !is_file($file)) redirect('/barmaide.svg');
    $types = ['gif' => 'image/gif', 'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    header('Content-Type: ' . ($types[pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    header_remove('Pragma'); header_remove('Expires');
    header('Cache-Control: private, max-age=2592000, immutable');
    readfile($file);
    exit;
}

/* ---------- Photo ---------- */
if (preg_match('~^/photo/(\d+)$~', $path, $m)) {
    $img = q('SELECT image FROM bottles WHERE id = ?', [(int)$m[1]])->fetchColumn();
    $f = $img ? PHOTO_DIR . '/' . basename((string)$img) : '';
    if (!$f || !is_file($f)) { http_response_code(404); exit; }
    header('Content-Type: image/jpeg');
    header_remove('Pragma'); header_remove('Expires');
    header('Cache-Control: private, max-age=2592000, immutable');
    readfile($f);
    exit;
}

/* ---------- Inventaire ---------- */
if ($path === '/') {
    // Filtres de la vitrine
    $filters = ['stock' => 'En stock', 'notes' => 'Notées', 'entamees' => 'Ouvertes', 'promo' => 'Promo', 'tout' => 'Tout'];
    $show = isset($filters[$_GET['voir'] ?? '']) ? $_GET['voir'] : 'stock';
    if ($guest && $show === 'promo') $show = 'stock';
    $sql = [
        'stock' => 'WHERE qty > 0 ORDER BY COALESCE(family, category, "Autre"), name',
        'notes' => 'WHERE qty > 0 AND rating IS NOT NULL ORDER BY rating DESC, name',
        'entamees' => 'WHERE qty > 0 AND level IS NOT NULL ORDER BY level, name',
        'promo' => 'WHERE promo_price IS NOT NULL ORDER BY name',
        'tout' => 'ORDER BY COALESCE(family, category, "Autre"), name',
    ][$show];
    $rows = q('SELECT * FROM bottles ' . $sql)->fetchAll();
    $total = q('SELECT COALESCE(SUM(qty),0) n, COALESCE(SUM((qty - 1 + COALESCE(level, 100) / 100) * COALESCE(saq_price, price_paid, 0)),0) v FROM bottles WHERE qty > 0')->fetch();
    $groups = [];
    $byFamily = in_array($show, ['stock', 'tout'], true);
    foreach ($rows as $b) $groups[$byFamily ? ($b['family'] ?: ($b['category'] ?: 'Autre')) : $filters[$show]][] = $b;

    $h = '<div class="vt-head"><div><b>' . (int)$total['n'] . '</b> bouteilles</div>' . ($guest ? '' : '<div class="vt-val">' . money($total['v']) . '</div>') . '</div>'
        . '<div class="chips vt-chips">';
    $cnt = q('SELECT SUM(qty > 0) stock, SUM(qty > 0 AND rating IS NOT NULL) notes, SUM(qty > 0 AND level IS NOT NULL) entamees, SUM(promo_price IS NOT NULL) promo, COUNT(*) tout FROM bottles')->fetch();
    foreach ($filters as $k => $t) {
        if ($guest && $k === 'promo') continue;
        if (in_array($k, ['notes', 'entamees', 'promo'], true) && !(int)$cnt[$k] && $show !== $k) continue;
        $h .= '<a href="/?voir=' . $k . '"' . ($show === $k ? ' class="on"' : '') . '>' . $t . ' <span class="cnt">' . (int)$cnt[$k] . '</span></a>';
    }
    $h .= '</div>';
    if (!$rows) {
        $h .= '<p class="empty">' . [
            'stock' => 'Ton bar est vide. <a href="/ajouter">Ajoute une première bouteille</a>.',
            'notes' => 'Aucune bouteille notée pour l\'instant. Ouvre une fiche et donne-lui des étoiles dans « Mes infos ».',
            'entamees' => 'Aucune bouteille entamée. Dans une fiche, choisis ¾, ½ ou ¼ pour la bouteille ouverte.',
            'promo' => 'Aucune de tes bouteilles n\'est en promo à la SAQ cette semaine.',
            'tout' => 'Ton bar est vide.',
        ][$show] . '</p>';
    }
    $twins = twin_labels($rows);
    foreach ($groups as $g => $list) {
        $h .= '<section class="vt-group"><h2 class="group">' . e($g) . ' <span class="muted">' . count($list) . '</span></h2><div class="vitrine">';
        foreach ($list as $b) {
            $qty = (int)$b['qty'];
            $badges = ($qty > 1 ? '<span class="vt-n">×' . $qty . '</span>' : '') . ($qty <= 0 ? '<span class="vt-n dry">à sec</span>' : '');
            $flags = (!$guest && $b['promo_price'] !== null ? '<span class="vt-f promo" title="En promo">🏷️</span>' : '') . (taste_tag($b) ? '<span class="vt-f" title="À goûter">⏳</span>' : '');
            $h .= '<a class="tile' . ($qty <= 0 ? ' dry' : '') . '" href="/b/' . $b['id'] . '" data-name="' . e(mb_strtolower($b['name'] . ' ' . $b['family'] . ' ' . $b['subtype'] . ' ' . ($twins[(int)$b['id']] ?? ''))) . '">'
                . '<span class="vt-ph"><img src="' . photo_url($b) . '" alt="" loading="lazy">' . $badges
                . ($flags ? '<span class="vt-flags">' . $flags . '</span>' : '')
                . ($b['level'] !== null ? '<span class="vt-lvl">' . level_ico((int)$b['level']) . '</span>' : '')
                . ($b['rating'] !== null ? '<span class="vt-stars">' . stars((int)$b['rating']) . '</span>' : '') . '</span>'
                . '<span class="vt-nm">' . e($b['name']) . '</span>'
                . (isset($twins[(int)$b['id']]) ? '<span class="vt-sub">' . e($twins[(int)$b['id']]) . '</span>' : '') . '</a>';
        }
        $h .= '</div></section>';
    }
    $h .= '<meta name="csrf" content="' . csrf() . '">';
    page('Bar', $h, '/');
}

/* ---------- Arômes (appel JS) ---------- */
if ($path === '/aromes' && $post) {
    $in = json_in();
    $id = (int)($in['id'] ?? 0);
    $a = (string)($in['a'] ?? '');
    $cur = q('SELECT aromas FROM bottles WHERE id = ?', [$id])->fetchColumn();
    if ($cur === false || !in_array($a, AROMAS, true)) json_out(['error' => 'Invalide'], 400);
    $list = array_values(array_filter(array_map('trim', explode(',', (string)$cur))));
    $list = in_array($a, $list, true) ? array_values(array_diff($list, [$a])) : [...$list, $a];
    q('UPDATE bottles SET aromas = ? WHERE id = ?', [$list ? implode(',', $list) : null, $id]);
    json_out(['aromas' => $list]);
}

/* ---------- Cuisine (appel JS) ---------- */
if ($path === '/cuisine' && $post) {
    $in = json_in();
    $item = trim(mb_substr(str_replace(["\n", "\r", ','], ' ', (string)($in['item'] ?? '')), 0, 40));
    if ($item === '') json_out(['error' => 'Vide'], 400);
    $list = array_values(array_filter(array_map('trim', explode("\n", setting('pantry')))));
    $low = array_map('mb_strtolower', $list);
    $i = array_search(mb_strtolower($item), $low, true);
    $has = $i === false;
    if ($has) $list[] = $item; else array_splice($list, $i, 1);
    setting('pantry', implode("\n", array_slice($list, 0, 150)));
    json_out(['has' => $has, 'item' => $item]);
}

/* ---------- Note sur 5 (appel JS) ---------- */
if ($path === '/note' && $post) {
    $in = json_in();
    $id = (int)($in['id'] ?? 0);
    $cur = q('SELECT rating FROM bottles WHERE id = ?', [$id])->fetchColumn();
    if ($cur === false) json_out(['error' => 'Introuvable'], 404);
    $r = (int)($in['r'] ?? 0);
    $r = ($r >= 1 && $r <= 5 && $r !== (int)$cur) ? $r : null;   // toucher la note actuelle l'enlève
    // 4-5 étoiles : aimée ; 1-2 : pas aimée ; 3 ou rien : neutre
    $liked = $r === null || $r === 3 ? null : ($r >= 4 ? 1 : -1);
    q('UPDATE bottles SET rating = ?, liked = ? WHERE id = ?', [$r, $liked, $id]);
    json_out(['rating' => $r]);
}

/* ---------- Recherche globale (appel JS) ---------- */
if ($path === '/recherche' && !$guest) {
    $t = trim(mb_substr((string)($_GET['q'] ?? ''), 0, 60));
    if (mb_strlen($t) < 2) json_out(['bottles' => [], 'cocktails' => []]);
    $like = '%' . addcslashes($t, '%_\\') . '%';
    $bs = q('SELECT id, name, family, format, color, subtype, qty, image, rating FROM bottles
             WHERE name LIKE ? OR family LIKE ? OR subtype LIKE ? OR producer LIKE ? OR country LIKE ? OR notes LIKE ? OR saq_code = ? OR cup = ?
             ORDER BY qty > 0 DESC, name LIMIT ' . (int)conf('resultats_bouteilles'), [$like, $like, $like, $like, $like, $like, $t, $t])->fetchAll();
    $cs = q('SELECT id, title FROM recipes WHERE (liked IS NULL OR liked = 1) AND (title LIKE ? OR body LIKE ?) ORDER BY title LIMIT ' . (int)conf('resultats_cocktails'), [$like, $like])->fetchAll();
    $tw = twin_labels($bs);
    json_out([
        'bottles' => array_map(fn($b) => ['url' => '/b/' . $b['id'], 'name' => $b['name'], 'sub' => implode(' · ', array_filter([$b['family'], $b['format'],
            ($tw[(int)$b['id']] ?? '') !== (string)$b['format'] ? ($tw[(int)$b['id']] ?? '') : '', (int)$b['qty'] > 0 ? (int)$b['qty'] . ' au bar' : 'à sec'])), 'photo' => photo_url($b), 'stars' => (int)$b['rating']], $bs),
        'cocktails' => array_map(fn($c) => ['url' => '/favoris#c' . $c['id'], 'name' => $c['title']], $cs),
    ]);
}

/* ---------- Changer la quantité (appel JS) ---------- */
if ($path === '/qty' && $post) {
    $id = (int)($_POST['id'] ?? 0);
    $d = (int)($_POST['d'] ?? 0) >= 0 ? 1 : -1;
    $b = q('SELECT price_paid, saq_price FROM bottles WHERE id = ?', [$id])->fetch();
    if (!$b) { http_response_code(404); exit; }
    // Un seul UPDATE conditionnel : deux « −1 » en même temps ne peuvent pas descendre sous zéro
    $changed = $d > 0
        ? q('UPDATE bottles SET qty = qty + 1, last_moved_at = NOW() WHERE id = ?', [$id])->rowCount()
        : q('UPDATE bottles SET qty = qty - 1, last_moved_at = NOW(), level = NULL, opened_at = NULL WHERE id = ? AND qty > 0', [$id])->rowCount();
    if ($changed) q('INSERT INTO movements (bottle_id, delta, unit_price) VALUES (?, ?, ?)', [$id, $d, $d > 0 ? ($b['price_paid'] ?? $b['saq_price']) : null]);
    header('Content-Type: application/json');
    echo json_encode(['qty' => (int)q('SELECT qty FROM bottles WHERE id = ?', [$id])->fetchColumn()]);
    exit;
}

/* ---------- Ajouter ---------- */
if ($path === '/ajouter') {
    $shared = trim(implode(' ', array_filter([(string)($_GET['url'] ?? ''), (string)($_GET['text'] ?? ''), (string)($_GET['title'] ?? '')])));
    $err = '';
    if ($post && ($_POST['mode'] ?? '') === 'saq' && !quota_ok($uid, 'saq', (int)conf('quota_saq'))) { flash('Doucement, réessaie dans quelques minutes.'); redirect('/ajouter'); }
    if ($post && ($_POST['mode'] ?? '') === 'saq') {
        $code = saq_code_from((string)($_POST['lien'] ?? ''));
        $qty = max(1, min((int)conf('qty_max'), (int)($_POST['qty'] ?? 1)));
        $paid = trim((string)($_POST['price_paid'] ?? ''));
        $paidV = parse_price($paid);
        if ($paidV === false) {
            $err = price_error($paid);
        } elseif (!$code) {
            $err = 'Je ne trouve pas de code SAQ dans ce que tu as entré.';
        } else {
            $ex = q('SELECT id, price_paid, saq_price FROM bottles WHERE saq_code = ?', [$code])->fetch();
            if ($ex) {
                q('UPDATE bottles SET qty = qty + ?, last_moved_at = NOW() WHERE id = ?', [$qty, $ex['id']]);
                q('INSERT INTO movements (bottle_id, delta, unit_price) VALUES (?, ?, ?)', [$ex['id'], $qty, $paidV ?? ($ex['price_paid'] ?? $ex['saq_price'])]);
                flash("Déjà dans ton bar : j'ai ajouté $qty bouteille(s).");
                redirect('/b/' . $ex['id']);
            }
            $p = saq_fetch($code);
            if (!$p) {
                $err = "La SAQ n'a pas de fiche pour le code $code (ou le site ne répond pas).";
            } else {
                $img = $p['image_url'] ? saq_save_photo($p['image_url'], $p['saq_code']) : null;
                $price = $paidV ?? $p['saq_price'];
                q('INSERT INTO bottles (saq_code, name, category, family, subtype, taste, format, country, region, alcohol, color, producer, cup, description, image, saq_price, saq_dispo, saq_checked_at, price_paid, qty)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),?,?)', [
                    $p['saq_code'], $p['name'], $p['category'], $p['family'], $p['subtype'], $p['taste'], $p['format'], $p['country'], $p['region'],
                    $p['alcohol'], $p['color'], $p['producer'], $p['cup'], $p['description'], $img, $p['saq_price'], $p['saq_dispo'], $price, $qty,
                ]);
                $id = (int)db()->lastInsertId();
                q('INSERT INTO movements (bottle_id, delta, unit_price) VALUES (?, ?, ?)', [$id, $qty, $price]);
                q('UPDATE bottles SET threshold = ? WHERE id = ?', [(int)conf('seuil_defaut'), $id]);
                saq_rating_save($id, (string)$p['saq_code']);
                flash('Ajoutée : ' . $p['name']);
                redirect('/b/' . $id);
            }
        }
    }
    if ($post && ($_POST['mode'] ?? '') === 'manuel') {
        $name = trim((string)($_POST['name'] ?? ''));
        $paid = (string)($_POST['price_paid'] ?? '');
        $paidV = parse_price($paid);
        $qty = max(1, min((int)conf('qty_max'), (int)($_POST['qty'] ?? 1)));
        if ($name === '') $err = 'Il faut au moins un nom.';
        elseif ($paidV === false) $err = price_error($paid);
        else {
            q('INSERT INTO bottles (name, family, format, alcohol, price_paid, qty) VALUES (?,?,?,?,?,?)', [
                clip($name, 200), clip($_POST['family'] ?? '', 80), clip($_POST['format'] ?? '', 40),
                clip($_POST['alcohol'] ?? '', 20), $paidV, $qty,
            ]);
            $id = (int)db()->lastInsertId();
            q('UPDATE bottles SET threshold = ? WHERE id = ?', [(int)conf('seuil_defaut'), $id]);
            q('INSERT INTO movements (bottle_id, delta, unit_price) VALUES (?, ?, ?)', [$id, $qty, $paidV]);
            redirect('/b/' . $id);
        }
    }
    $val = (string)($_POST['lien'] ?? $shared);
    $sq = trim((string)($_GET['q'] ?? ''));
    if ($sq !== '' && !quota_ok($uid, 'saq', (int)conf('quota_saq'))) { flash('Doucement, réessaie dans quelques minutes.'); redirect('/ajouter'); }
    $found = $sq !== '' ? saq_search($sq, 12) : [];
    $sh = '<section class="card"><h2>Chercher à la SAQ par nom</h2><form method="get" class="row"><input name="q" value="' . e($sq) . '" placeholder="comont rhum"><button class="btn small">Chercher</button></form>';
    if ($sq !== '' && !$found) $sh .= '<p class="muted">Aucun résultat.</p>';
    foreach ($found as $f) {
        $sh .= '<form method="post" class="result">' . csrf_field() . '<input type="hidden" name="mode" value="saq"><input type="hidden" name="lien" value="' . e($f['code']) . '">'
            . '<span>' . e($f['name']) . ' <span class="muted small">' . e($f['code']) . '</span></span><button class="btn small ghost">Ajouter</button></form>';
    }
    $sh .= '</section>';
    $auto = isset($_GET['scan']) ? '1' : '0';
    $scan = '<section class="card scanner" id="scanner" data-auto="' . $auto . '"><h2>Scanner le code-barres</h2>'
        . '<button type="button" class="btn" id="sc-start">📷 Ouvrir la caméra</button><button type="button" class="btn ghost" id="sc-stop" hidden>✕ Fermer la caméra</button>'
        . '<div class="cam" id="sc-cam" hidden><video id="sc-video" playsinline muted></video><div class="aim"></div></div>'
        . '<p class="muted small" id="sc-status"></p><div id="sc-result"></div>'
        . '<details><summary class="muted small">Entrer le code-barres à la main</summary><form id="sc-manual" class="row"><input id="sc-code" inputmode="numeric" placeholder="00628011553164"><button class="btn small">Chercher</button></form></details>'
        . '</section>';
    page('Ajouter', '<h1>Ajouter une bouteille</h1>' . ($err ? '<div class="alert warn">' . e($err) . '</div>' : '') . $scan
        . '<section class="card"><h2>Lien ou code SAQ</h2>'
        . '<form method="post" class="addform">' . csrf_field() . '<input type="hidden" name="mode" value="saq">'
        . '<label>Colle le lien ou tape le code<input name="lien" value="' . e($val) . '" placeholder="https://www.saq.com/fr/15392692 ou 15392692" required></label>'
        . '<div class="row"><label>Quantité<input type="number" name="qty" value="1" min="1" max="' . (int)conf('qty_max') . '"></label>'
        . '<label>Prix payé (facultatif)<input name="price_paid" inputmode="decimal" placeholder="prix SAQ"></label></div>'
        . '<button class="btn">Chercher à la SAQ et ajouter</button></form>'
        . '<p class="muted small">Astuce : dans l\'app SAQ, touche Partager puis Tchin.</p></section>' . $sh
        . '<details class="card"><summary>Ajouter sans la SAQ</summary><form method="post">' . csrf_field() . '<input type="hidden" name="mode" value="manuel">'
        . '<label>Nom<input name="name" maxlength="200" required></label><div class="row"><label>Type<input name="family" maxlength="80" placeholder="Rhum, Gin, Vin rouge…"></label>'
        . '<label>Format<input name="format" maxlength="40" placeholder="750 ml"></label></div><div class="row"><label>Degré<input name="alcohol" maxlength="20" placeholder="40 %"></label>'
        . '<label>Quantité<input type="number" name="qty" value="1" min="1" max="' . (int)conf('qty_max') . '"></label><label>Prix payé<input name="price_paid" inputmode="decimal"></label></div>'
        . '<button class="btn ghost">Ajouter</button></form></details>', '/ajouter');
}

/* ---------- Fiche d'une bouteille ---------- */
if (preg_match('~^/b/(\d+)(/(\w+))?$~', $path, $m)) {
    $id = (int)$m[1];
    $act = $m[3] ?? '';
    $b = q('SELECT * FROM bottles WHERE id = ?', [$id])->fetch();
    if (!$b) { http_response_code(404); page('Introuvable', '<p>Cette bouteille n\'existe pas.</p>'); }

    if ($post && $act === 'save') {
        $paid = (string)($_POST['price_paid'] ?? '');
        $paidV = parse_price($paid);
        if ($paidV === false) { flash(price_error($paid)); redirect("/b/$id"); }
        q('UPDATE bottles SET price_paid = ?, threshold = ?, notes = ?, family = ? WHERE id = ?', [
            $paidV, max(-1, min(99, (int)($_POST['threshold'] ?? 0))),
            mb_substr(trim((string)($_POST['notes'] ?? '')), 0, (int)conf('notes_max')), clip($_POST['family'] ?? '', 80), $id,
        ]);
        flash('Fiche enregistrée.');
        redirect("/b/$id");
    }
    if ($post && $act === 'delete') {
        if ($b['image'] && is_file(PHOTO_DIR . '/' . basename($b['image']))) @unlink(PHOTO_DIR . '/' . basename($b['image']));
        q('DELETE FROM bottles WHERE id = ?', [$id]);
        flash('Bouteille supprimée.');
        redirect('/?voir=tout');
    }

    $ro = $guest;   // l'invité regarde sans rien modifier
    $mv = q('SELECT delta, unit_price, at FROM movements WHERE bottle_id = ? ORDER BY at DESC LIMIT ' . (int)conf('historique'), [$id])->fetchAll();
    $qty = (int)$b['qty'];
    $lvl = $b['level'] !== null ? (int)$b['level'] : null;
    $rating = $b['rating'] !== null ? (int)$b['rating'] : null;

    // En-tête
    $chips = array_filter([$b['subtype'] ?: $b['family'], $b['country']]);
    $h = '<article class="fx-hero"><img class="fx-pic" src="' . photo_url($b) . '" alt="">'
        . '<div class="fx-id">' . implode('', array_map(fn($c) => '<span class="fx-chip">' . e($c) . '</span>', $chips))
        . '<h1>' . e($b['name']) . '</h1>'
        . '<p class="fx-sub">' . e(implode(' · ', array_filter([$b['format'], $b['alcohol'], $b['producer']]))) . '</p>'
        . ($ro ? stars($rating) : star_picker($id, $rating))
        . ($b['saq_code'] ? '<a class="fx-saq" href="' . e(saq_url($b['saq_code'])) . '" target="_blank" rel="noopener">' . ($b['saq_reviews'] ? 'SAQ ' . (int)$b['saq_rating'] . ' % <span>· ' . (int)$b['saq_reviews'] . ' avis</span>' : 'Voir à la SAQ') . ' <span class="ext">↗</span></a>' : '')
        . '<div class="fx-tags">' . ($ro ? '' : promo_tag($b)) . taste_tag($b) . ($qty <= 0 ? '<span class="tag miss">à sec</span>' : '') . '</div>'
        . '</div></article>';

    // Bouteille ouverte
    if ($qty > 0) {
        $days = $b['opened_at'] ? (int)floor((time() - strtotime($b['opened_at'])) / 86400) : null;
        $h .= '<section class="fx-card"><p class="fx-k"><span>Bouteille ouverte</span><span class="opened">' . ($days !== null ? 'depuis ' . ($days === 0 ? 'aujourd\'hui' : $days . ' jour' . ($days > 1 ? 's' : '')) : '') . '</span></p>'
            . '<div class="fx-lvl">' . level_gauge($lvl) . ($ro ? '<span class="muted">' . ($lvl ? ['75' => '¾', '50' => '½', '25' => '¼'][(string)$lvl] : 'Pleine') . '</span>' : level_picker($id, $lvl)) . '</div></section>';
    }

    // Valeur
    if (!$ro && ($b['saq_price'] !== null || $b['price_paid'] !== null)) {
        $deal = $b['price_paid'] !== null && $b['saq_price'] !== null ? (float)$b['saq_price'] - (float)$b['price_paid'] : 0;
        $ph = $b['saq_code'] ? q('SELECT price FROM price_history WHERE saq_code = ? AND price IS NOT NULL ORDER BY d DESC LIMIT 12', [$b['saq_code']])->fetchAll(PDO::FETCH_COLUMN) : [];
        $h .= '<section class="fx-card pricebtn" data-id="' . $id . '" role="button" tabindex="0" aria-label="Historique des prix"><p class="fx-k"><span>Valeur</span>'
            . ($deal >= max(0.01, (float)conf('bonne_affaire')) ? '<span class="good">payée ' . money($deal) . ' sous le prix SAQ</span>' : '<span>📈 historique</span>') . '</p>'
            . '<div class="fx-val"><div><small>SAQ</small><b>' . (money($b['saq_price']) ?: '?') . '</b></div><div><small>Payé</small><b>' . (money($b['price_paid']) ?: '?') . '</b></div></div>';
        if (count($ph) > 1) {
            $ph = array_reverse(array_map('floatval', $ph)); [$lo, $hi] = chart_range($ph);
            $h .= '<div class="fx-spark">' . implode('', array_map(fn($p) => '<i style="height:' . (int)(25 + 75 * ($p - $lo) / max(0.01, $hi - $lo)) . '%"></i>', $ph)) . '</div>';
        }
        $h .= '</section>';
    }

    // Cocktails avec cette bouteille
    $stock = array_column(q('SELECT id, qty FROM bottles WHERE qty > 0')->fetchAll(), 'qty', 'id');
    $cks = [];
    foreach (q('SELECT id, body FROM recipes WHERE liked IS NULL OR liked = 1')->fetchAll() as $r) {
        $c = json_decode($r['body'], true);
        if (!is_array($c)) continue;
        $uses = false; $miss = 0;
        foreach ($c['ingredients'] ?? [] as $i) {
            if (!is_array($i)) continue;
            $bid = (int)($i['bouteille_id'] ?? 0);
            if ($bid === $id || mb_stripos((string)($i['bouteille'] ?? $i['nom'] ?? ''), $b['name']) !== false) $uses = true;
            if (($i['source'] ?? '') === 'manque' || (($i['source'] ?? '') === 'bar' && !isset($stock[$bid]))) $miss++;
        }
        if ($uses) $cks[] = ['id' => (int)$r['id'], 'nom' => (string)($c['nom'] ?? ''), 'miss' => $miss];
    }
    $ask = $ro ? 'Propose-moi un cocktail avec la bouteille « ' . $b['name'] . ' » (id ' . $id . ') du bar.'
               : 'Propose-moi un cocktail avec ma bouteille « ' . $b['name'] . ' » (id ' . $id . '), faisable avec ce que j\'ai.';
    $h .= '<section class="fx-card"><p class="fx-k"><span>Avec cette bouteille</span><span>' . count($cks) . ' favori' . (count($cks) > 1 ? 's' : '') . '</span></p>';
    foreach (array_slice($cks, 0, (int)conf('avec_cocktails')) as $c) {
        $h .= '<a class="fx-ck" href="/favoris#c' . $c['id'] . '"><span>🍸 ' . e($c['nom']) . '</span><small>' . ($c['miss'] ? 'il manque ' . $c['miss'] : 'faisable') . '</small></a>';
    }
    if (!$cks) $h .= '<p class="muted small">Aucun cocktail favori avec cette bouteille pour l\'instant.</p>';
    $h .= '<a class="fx-ask" href="/cocktails?say=' . rawurlencode($ask) . '">✨ Demander une idée à ' . e(lexie_name()) . '</a></section>';

    // Détails, notes et historique
    $det = array_filter([
        'Type' => $b['subtype'], 'Format' => $b['format'], 'Degré' => $b['alcohol'], 'Couleur' => $b['color'],
        'Pays' => trim(($b['country'] ?? '') . ($b['region'] ? ', ' . $b['region'] : ''), ', '), 'Producteur' => $b['producer'],
        'Pastille' => $b['taste'], 'Dispo SAQ' => $ro ? null : $b['saq_dispo'], 'Code SAQ' => $b['saq_code'], 'Code-barres' => $ro ? null : $b['cup'],
    ]);
    $h .= '<details class="fx-card fx-more"><summary>' . ($ro ? 'Détails' : 'Détails, notes et historique') . '</summary><div class="fx-det">';
    foreach ($det as $k => $v) $h .= '<div><small>' . e($k) . '</small>' . e($v) . '</div>';
    $h .= '</div>';
    if (!$ro) {
        $h .= '<form method="post" action="/b/' . $id . '/save">' . csrf_field() . '<h3>Mes infos</h3>'
            . '<div class="row"><label>Prix payé<input name="price_paid" inputmode="decimal" value="' . e($b['price_paid']) . '"></label>'
            . '<label>Racheter quand il reste<input type="number" name="threshold" min="-1" max="99" value="' . (int)$b['threshold'] . '"></label></div>'
            . '<p class="muted small">Mets -1 pour ne jamais la mettre dans la liste d\'achat.</p>'
            . '<label>Catégorie dans le bar<input name="family" maxlength="80" value="' . e($b['family']) . '"></label>'
            . '<label>Notes de dégustation<textarea name="notes" rows="4">' . e($b['notes']) . '</textarea></label>'
            . '<button class="btn">Enregistrer</button></form>';
        if ($mv) {
            $h .= '<h3>Historique</h3><ul class="hist">';
            foreach ($mv as $r) $h .= '<li>' . e(date('Y-m-d', strtotime($r['at']))) . ' : ' . ((int)$r['delta'] > 0 ? '+' : '') . (int)$r['delta'] . ($r['unit_price'] ? ' à ' . money($r['unit_price']) : '') . '</li>';
            $h .= '</ul>';
        }
        $h .= '<form method="post" action="/b/' . $id . '/delete" class="fx-del" data-confirm="Supprimer cette bouteille et son historique?">' . csrf_field() . '<button>Supprimer la bouteille</button></form>';
    } elseif ($b['notes'] && conf('invite_voit_notes')) {
        $h .= '<p class="fx-notes">' . nl2br(e($b['notes'])) . '</p>';
    }
    $h .= '</details>';

    // Barre fixe en bas
    $h .= '<div class="fx-dock">'
        . ($ro ? '<span class="fx-n">' . $qty . ' au bar</span>'
              : '<div class="qty" data-id="' . $id . '" data-name="' . e($b['name']) . '"><button data-d="-1" aria-label="Moins">−</button><b>' . $qty . '</b><button data-d="1" aria-label="Plus">+</button></div>')
        . ($b['saq_code'] ? '<a class="fx-dk" href="' . e(saq_url($b['saq_code'])) . '" target="_blank" rel="noopener">↗ SAQ</a>' : '')
        . '<a class="fx-dk lexie" href="/cocktails?say=' . rawurlencode($ask) . '">✨ ' . e(lexie_name()) . '</a></div>'
        . '<meta name="csrf" content="' . csrf() . '">';
    page($b['name'], '<div class="fiche2">' . $h . '</div>');
}

/* ---------- Liste d'achat ---------- */
if ($path === '/acheter') {
    $rows = q('SELECT b.* FROM bottles b
        WHERE b.threshold >= 0
          AND (b.liked IS NULL OR b.liked <> -1)
          AND (b.qty <= b.threshold OR (b.qty = 1 AND b.level = 25))
          AND NOT EXISTS (
            SELECT 1 FROM bottles o
            WHERE o.id <> b.id
              AND LOWER(TRIM(o.name)) = LOWER(TRIM(b.name))
              AND o.family <=> b.family
              AND o.qty > 0
              AND NOT (o.qty = 1 AND COALESCE(o.level, 100) = 25))
        ORDER BY (b.liked = 1) DESC, b.family, b.name')->fetchAll();
    $h = '<h1>À sec</h1>';
    $promos = q('SELECT * FROM bottles WHERE promo_price IS NOT NULL ORDER BY (liked = 1) DESC, name')->fetchAll();
    if ($promos) {
        $h .= '<section class="card promos"><h2>🏷️ En promo à la SAQ</h2>';
        foreach ($promos as $b) $h .= '<div class="buy"><img src="' . photo_url($b) . '" alt=""><div><a href="/b/' . $b['id'] . '"><b>' . e($b['name']) . '</b></a><div class="muted small">' . e(implode(' · ', array_filter([$b['format'], money($b['promo_price'])]))) . '</div></div></div>';
        $h .= '</section>';
    }
    $h .= '<h2>À racheter</h2><p class="muted">Les bouteilles à racheter. Tes préférées en premier.</p>';
    if (!$rows) $h .= '<p class="empty">Rien à sec. Le bar est plein!</p>';
    $sum = 0;
    foreach ($rows as $b) {
        $sum += (float)($b['saq_price'] ?? 0);
        $h .= '<div class="card buy"><img src="' . photo_url($b) . '" alt=""><div><a href="/b/' . $b['id'] . '"><b>' . e($b['name']) . '</b></a>'
            . '<div class="muted small">' . e(implode(' · ', array_filter([$b['format'], money($b['saq_price']), $b['saq_dispo']]))) . '</div></div>'
            . ($b['saq_code'] ? '<a class="btn small ghost" href="' . e(saq_url($b['saq_code'])) . '" target="_blank" rel="noopener">SAQ</a>' : '') . '</div>';
    }
    if ($rows) $h .= '<p class="muted">Total estimé : ' . money($sum) . '</p>';
    page('À sec', $h, '/acheter');
}

/* ---------- Lexie, la barmaide ---------- */
if ($path === '/lexie' && $post) {
    // Invité : le compteur suit le lien invité (son jeton), pas la session. Rouvrir le lien ne le remet donc pas à zéro.
    $qk = $guest ? 'g' . substr(hash('sha256', (string)($_SESSION['guest']['tok'] ?? '')), 0, 19) : 'lexie';
    if (!quota_ok($uid, $qk, $guest ? (int)conf('invite_lexie_h') : (int)conf('quota_lexie'))) json_out(['error' => 'Doucement, réessaie dans quelques minutes.'], 429);
    $in = json_in();
    $msg = trim(mb_substr((string)($in['msg'] ?? ''), 0, (int)conf('lexie_msg_max')));
    if ($msg === '') json_out(['error' => 'Écris-moi quelque chose!'], 400);
    // On libère la session pendant l'appel à Gemini : les autres pages de l'usager ne restent pas bloquées.
    session_write_close();
    $res = lexie_reply($_SESSION['lexie'] ?? [], $msg, !empty($in['stock']), $guest);
    if (!$res) json_out(['error' => lexie_name() . ' est débordée, réessaie dans un instant.'], 502);
    // On rouvre la session et on relit l'historique : il a pu changer pendant l'attente (ex. « Nouvelle conversation »).
    session_start();
    $hist = $_SESSION['lexie'] ?? [];
    $hist[] = ['role' => 'user', 'text' => $msg];
    $summary = $res['message'];
    if ($res['cocktails']) $summary .= ' (Recettes proposées : ' . implode(', ', array_column($res['cocktails'], 'nom')) . ')';
    $hist[] = ['role' => 'model', 'text' => $summary, 'res' => $res];
    $_SESSION['lexie'] = array_slice($hist, -(int)conf('lexie_garde'));
    json_out(['html' => lexie_reply_html($res)]);
}
if ($path === '/lexie/nouveau' && $post) {
    unset($_SESSION['lexie']);
    redirect('/cocktails');
}
if ($path === '/cocktails') {
    if ($post && !empty($_POST['pantry_save'])) {
        setting('pantry', mb_substr(str_replace("\r", '', (string)($_POST['pantry'] ?? '')), 0, 3000));
        flash('Liste de la cuisine enregistrée.');
        redirect('/cocktails');
    }
    $nom = lexie_name();
    $h = '<div class="chat" id="chat" data-rate="' . (float)conf('voix_vitesse') . '" data-pitch="' . (float)conf('voix_tonalite') . '">'
        . '<div class="msg lexie hero"><img class="av" src="/barmaide-img?v=' . e(setting('barmaide_v') ?: '1') . '" alt="' . e($nom) . '">'
        . '<div><div class="who">' . e($nom) . ' <span class="muted">ta barmaide</span><button type="button" class="speak" aria-label="Écouter">🔊</button>' . ($guest ? '' : '<button type="button" class="fridge-btn" id="fridge-btn" aria-label="Mon frigo : ce que j\'ai à la cuisine" title="Mon frigo">' . fridge_icon() . '</button>') . '</div><div class="bubble">' . e(conf_fill((string)conf($guest ? 'lexie_accueil_invite' : 'lexie_accueil'), ['NOM' => $nom, 'USAGER' => $guest ? '' : user_display(), 'QUAND' => lexie_periode()[1]])) . '</div></div></div>';
    foreach ($_SESSION['lexie'] ?? [] as $m) {
        $h .= $m['role'] === 'user' ? me_bubble($m['text']) : lexie_reply_html($m['res']);
    }
    $h .= '</div>'
        . '<div class="chips" id="chips">' . implode('', array_map(function ($l) {
            [$t, $say] = array_map('trim', explode('|', $l, 2) + [1 => '']);
            return $t === '' ? '' : '<button type="button" data-say="' . e($say !== '' ? $say : $t) . '">' . e($t) . '</button>';
        }, explode("\n", (string)conf('lexie_chips')))) . '</div>'
        . '<div class="toggles"><label class="onlystock"><input type="checkbox" id="only-stock"' . (conf('lexie_stock_defaut') ? ' checked' : '') . '><span>Seulement ce que j\'ai</span></label>'
        . '<label class="onlystock" id="auto-voice-wrap" hidden><input type="checkbox" id="auto-voice"><span>🔊 Lexie parle</span></label></div>'
        . '<form class="composer" id="composer"><input id="say" autocomplete="off" maxlength="' . (int)conf('lexie_msg_max') . '" placeholder="Dis-moi ce qui te tente…"><button class="send" aria-label="Envoyer">➤</button></form>'
        . (!empty($_SESSION['lexie']) ? '<form method="post" action="/lexie/nouveau" class="center spaced">' . csrf_field() . '<button class="btn small ghost">Nouvelle conversation</button></form>' : '')
        . ($guest ? '' : kitchen_editor());
    page($nom, $h, '/cocktails');
}

/* ---------- Favoris ---------- */
if ($path === '/favoris/ajouter' && $post) {
    $c = json_decode((string)($_POST['json'] ?? ''), true);
    if (!cocktail_valid($c)) { flash('Cocktail invalide.'); redirect('/favoris'); }
    {
        q('INSERT INTO recipes (title, body) VALUES (?, ?)', [mb_substr((string)$c['nom'], 0, 200), json_encode($c, JSON_UNESCAPED_UNICODE)]);
        flash('Ajouté aux favoris : ' . $c['nom']);
    }
    redirect('/favoris');
}
if (preg_match('~^/favoris/(\d+)/supprimer$~', $path, $m) && $post) {
    q('DELETE FROM recipes WHERE id = ?', [(int)$m[1]]);
    redirect('/favoris');
}
if ($path === '/favoris' || $path === '/favoris/imprimer') {
    $rows = q('SELECT * FROM recipes WHERE liked IS NULL OR liked = 1 ORDER BY title')->fetchAll();
    if ($path === '/favoris/imprimer') {
        header('Content-Type: text/html; charset=utf-8');
        send_security_headers();
        echo '<!doctype html><html lang="fr-CA"><head><meta charset="utf-8"><title>Carte des cocktails</title><link rel="stylesheet" href="/print.css?v=1"></head><body>'
            . '<header>' . logo_svg(56) . '<h1>Carte des cocktails</h1></header><main>';
        foreach ($rows as $r) {
            $c = json_decode($r['body'], true);
            if (!is_array($c)) continue;
            $ing = array_map(fn($i) => is_array($i) ? ($i['bouteille'] ?? $i['nom'] ?? '') : (string)$i, $c['ingredients'] ?? []);
            echo '<article><h2>' . e($c['nom'] ?? '') . '</h2><p>' . e($c['description'] ?? '') . '</p><p class="ing">' . e(implode(' · ', $ing)) . '</p></article>';
        }
        echo '</main></body></html>';
        exit;
    }
    $fav = q('SELECT * FROM bottles WHERE rating >= 4 ORDER BY rating DESC, family, name')->fetchAll();
    $h = '<h1>Favoris</h1><h2 class="group">Mes boissons <span class="muted">' . count($fav) . '</span></h2>';
    if (!$fav) $h .= '<p class="muted">Donne 4 ou 5 étoiles à une bouteille pour la retrouver ici.</p>';
    else {
        $h .= '<div class="grid">';
        $twins = twin_labels($fav);
        foreach ($fav as $b) {
            $h .= '<div class="bottle card"><a href="/b/' . $b['id'] . '" class="ph"><img src="' . photo_url($b) . '" alt="" loading="lazy"></a>'
                . '<div class="info"><a href="/b/' . $b['id'] . '" class="nm">' . e($b['name']) . '</a>'
                . (isset($twins[(int)$b['id']]) ? '<span class="twin">' . e($twins[(int)$b['id']]) . '</span>' : '')
                . '<div class="muted small">' . ((int)$b['qty'] > 0 ? (int)$b['qty'] . ' au bar' : 'à sec') . ($b['saq_price'] ? ' · ' . money($b['saq_price']) : '') . '</div>'
                . stars($b['rating'] !== null ? (int)$b['rating'] : null) . '</div></div>';
        }
        $h .= '</div>';
    }
    $h .= '<div class="bar-head"><h2 class="group">Mes cocktails <span class="muted">' . count($rows) . '</span></h2>' . ($rows ? '<a class="btn small ghost" href="/favoris/imprimer" target="_blank">Carte imprimable</a>' : '') . '</div>';
    if (!$rows) $h .= '<p class="muted">Mets un 👍 sur les cocktails que tu aimes dans la page Barmaide.</p>';
    foreach ($rows as $r) {
        $h .= str_replace(['<article class="card cocktail">', '</article>'], ['<article class="card cocktail" id="c' . $r['id'] . '">', '<form method="post" action="/favoris/' . $r['id'] . '/supprimer" data-confirm="Retirer ce favori?">' . csrf_field() . '<button class="btn small ghost">Retirer</button></form></article>'], cocktail_card(json_decode($r['body'], true), (int)$r['id'], $r['liked'] !== null ? (int)$r['liked'] : null));
    }
    page('Favoris', $h, '/favoris');
}

/* ---------- Statistiques ---------- */
if ($path === '/stats') {
    $years = q('SELECT YEAR(at) y, SUM(CASE WHEN delta > 0 THEN delta END) achats, SUM(CASE WHEN delta > 0 THEN delta * COALESCE(unit_price, 0) END) depense, SUM(CASE WHEN delta < 0 THEN -delta END) bues FROM movements GROUP BY YEAR(at) ORDER BY y DESC')->fetchAll();
    $old = q('SELECT id, name, last_moved_at FROM bottles WHERE qty > 0 AND last_moved_at < NOW() - INTERVAL ' . (int)conf('oubliee_mois') . ' MONTH ORDER BY last_moved_at')->fetchAll();
    $top = q('SELECT b.id, b.name, SUM(-m.delta) n FROM movements m JOIN bottles b ON b.id = m.bottle_id WHERE m.delta < 0 GROUP BY b.id ORDER BY n DESC LIMIT ' . (int)conf('stats_top'))->fetchAll();
    // v : valeur réelle de ce qui reste (bouteille entamée au prorata). vp et p : bouteilles pleines, pour comparer les prix sur la même base.
    $val = q('SELECT SUM((qty - 1 + COALESCE(level, 100) / 100) * COALESCE(saq_price, price_paid, 0)) v, SUM(qty * COALESCE(saq_price, price_paid, 0)) vp, SUM(qty * COALESCE(price_paid, saq_price, 0)) p, SUM(qty) n FROM bottles WHERE qty > 0')->fetch();
    $exp = q('SELECT id, name, qty, COALESCE(saq_price, price_paid) u FROM bottles WHERE qty > 0 AND COALESCE(saq_price, price_paid) IS NOT NULL ORDER BY u DESC LIMIT ' . (int)conf('stats_top'))->fetchAll();
    $vh = q('SELECT d, saq_value FROM value_history ORDER BY d')->fetchAll();
    $diff = (float)$val['vp'] - (float)$val['p'];
    $h = '<h1>Statistiques</h1><section class="card"><h2>💰 Valeur du bar</h2><div class="kpis">'
        . '<div><b>' . money($val['v']) . '</b><span>au prix SAQ du jour</span></div>'
        . '<div><b>' . money($val['p']) . '</b><span>ce que tu as payé</span></div>'
        . '<div><b class="' . ($diff >= 0 ? 'up' : 'down') . '">' . ($diff >= 0 ? '+' : '−') . money(abs($diff)) . '</b><span>écart de prix SAQ depuis tes achats</span></div>'
        . '<div><b>' . (int)$val['n'] . '</b><span>bouteilles</span></div></div>';
    if (count($vh) > 1) {
        $vs = array_map(fn($r) => (float)$r['saq_value'], $vh); [$lo, $hi] = chart_range($vs); $n = count($vs) - 1;
        $pts = []; foreach ($vs as $i => $v) $pts[] = round(10 + $i / $n * 460, 1) . ',' . round(10 + ($hi - $v) / ($hi - $lo) * 80, 1);
        $h .= '<svg class="spark" viewBox="0 0 480 100"><polyline fill="none" stroke="#8b5cf6" stroke-width="3" stroke-linejoin="round" points="' . implode(' ', $pts) . '"/></svg>'
            . '<p class="muted small">Depuis le ' . e($vh[0]['d']) . ' : de ' . money($vs[0]) . ' à ' . money(end($vs)) . '.</p>';
    } else {
        $h .= '<p class="muted small">La courbe de la valeur va se dessiner chaque semaine, après la mise à jour SAQ.</p>';
    }
    $h .= '<h3>Les plus précieuses</h3><ol>';
    foreach ($exp as $x) $h .= '<li><a href="/b/' . $x['id'] . '">' . e($x['name']) . '</a> <span class="muted small">' . money($x['u']) . ((int)$x['qty'] > 1 ? ' x' . (int)$x['qty'] : '') . '</span></li>';
    $h .= '</ol></section><section class="card"><h2>Par année</h2><table><tr><th>Année</th><th>Achetées</th><th>Dépensé</th><th>Finies</th></tr>';
    foreach ($years as $y) $h .= '<tr><td>' . (int)$y['y'] . '</td><td>' . (int)$y['achats'] . '</td><td>' . money($y['depense']) . '</td><td>' . (int)$y['bues'] . '</td></tr>';
    $h .= '</table></section><section class="card"><h2>Les plus populaires</h2><ol>';
    foreach ($top as $t) $h .= '<li><a href="/b/' . $t['id'] . '">' . e($t['name']) . '</a> (' . (int)$t['n'] . ')</li>';
    $h .= '</ol></section><section class="card"><h2>Bouteilles oubliées</h2>' . ($old ? '<ul>' : '<p class="muted">Aucune bouteille qui dort depuis plus ' . duree_mois((int)conf('oubliee_mois')) . '.</p>');
    foreach ($old as $o) $h .= '<li><a href="/b/' . $o['id'] . '">' . e($o['name']) . '</a> <span class="muted small">depuis ' . e(date('Y-m-d', strtotime($o['last_moved_at']))) . '</span></li>';
    page('Stats', $h . ($old ? '</ul>' : '') . '</section>', '/stats');
}

/* ---------- Comment Lexie m'appelle ---------- */
if ($path === '/compte/lexie' && $post) {
    $g = in_array($_POST['gender'] ?? '', ['h', 'f', 'x'], true) ? $_POST['gender'] : 'h';
    q('UPDATE users SET display_name = ?, gender = ? WHERE id = ?', [mb_substr(trim((string)($_POST['display_name'] ?? '')), 0, 40) ?: null, $g, $uid]);
    flash('C\'est noté, ' . lexie_name() . ' va s\'en souvenir.');
    redirect('/compte#moi');
}

/* ---------- Lien invité ---------- */
if ($path === '/compte/invite' && $post) {
    q('UPDATE users SET guest_token = ?, guest_until = NOW() + INTERVAL ' . (int)conf('invite_duree_h') . ' HOUR WHERE id = ?', [bin2hex(random_bytes(16)), $uid]);
    flash('Lien invité créé, valide ' . (int)conf('invite_duree_h') . ' heures.');
    redirect('/compte#invite');
}
if ($path === '/compte/invite/revoquer' && $post) {
    q('UPDATE users SET guest_token = NULL, guest_until = NULL WHERE id = ?', [$uid]);
    flash('Lien invité révoqué.');
    redirect('/compte#invite');
}

/* ---------- Export (admin) ---------- */
if ($path === '/export') {
    require_admin();
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="tchin-' . date('Y-m-d') . '.json"');
    header('Cache-Control: no-store');
    echo json_encode(tchin_export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/* ---------- Mon compte ---------- */
if ($path === '/compte') {
    $err = '';
    if ($post) {
        $cur = (string)($_POST['current'] ?? '');
        $new = (string)($_POST['password'] ?? '');
        $hash = (string)q('SELECT pass_hash FROM users WHERE id = ?', [$uid])->fetchColumn();
        if (!password_verify($cur, $hash)) $err = 'Mot de passe actuel incorrect.';
        elseif ($new !== ($_POST['password2'] ?? '')) $err = 'Les deux nouveaux mots de passe ne sont pas pareils.';
        else $err = password_problem($new, user()['username']) ?? '';
        if ($err === '') {
            q('UPDATE users SET pass_hash = ? WHERE id = ?', [hash_pw($new), $uid]);
            unset($_SESSION['leak']);
            session_regenerate_id(true);
            bump_sessions($uid);
            flash('Mot de passe changé.');
            redirect('/compte');
        }
    }
    $keys = q('SELECT id, name, created_at, last_used_at FROM passkeys WHERE user_id = ? ORDER BY created_at', [$uid])->fetchAll();
    $pwOff = (int)q('SELECT password_disabled FROM users WHERE id = ?', [$uid])->fetchColumn() === 1;
    $kh = '<section class="card narrow"><h2>Clés d\'accès</h2><p class="muted small">Entre avec ton pouce, ton visage ou le NIP de ton appareil, sans mot de passe.</p>';
    foreach ($keys as $k) {
        $kh .= '<div class="keyrow"><div><b>🔑 ' . e($k['name']) . '</b><div class="muted small">ajoutée le ' . e(substr($k['created_at'], 0, 10))
            . ($k['last_used_at'] ? ', utilisée le ' . e(substr($k['last_used_at'], 0, 10)) : '') . '</div></div>'
            . '<form method="post" action="/compte/cle/' . $k['id'] . '/supprimer" data-confirm="Retirer cette clé d\'accès?">' . csrf_field() . '<button class="btn small ghost">Retirer</button></form></div>';
    }
    $kh .= '<meta name="csrf" content="' . csrf() . '"><label>Nom de l\'appareil<input id="pk-name" placeholder="Mon téléphone" maxlength="80"></label>'
        . '<button type="button" class="btn" id="pk-add">Ajouter une clé d\'accès</button><div class="alert warn" id="pk-err" hidden></div>';
    if ($keys) {
        $kh .= '<form method="post" action="/compte/motdepasse" class="spaced">' . csrf_field()
            . '<label class="check"><input type="checkbox" name="off"' . ($pwOff ? ' checked' : '') . '> Désactiver la connexion par mot de passe</label>'
            . '<button class="btn small ghost">Enregistrer</button></form>';
    }
    $kh .= '</section>';
    $keysH = $kh; $kh = '';   // $kh garde ensuite « Pour Lexie » et le lien invité
    $me = user();
    $kh .= '<section class="card narrow" id="moi"><h2>💬 Pour ' . e(lexie_name()) . '</h2><form method="post" action="/compte/lexie">' . csrf_field()
        . '<label>Comment elle t\'appelle<input name="display_name" maxlength="40" value="' . e($me['display_name'] ?? '') . '" placeholder="' . e($me['username']) . '"></label>'
        . '<label>Elle te parle au<select name="gender">' . implode('', array_map(fn($k, $t) => '<option value="' . $k . '"' . (($me['gender'] ?? 'h') === $k ? ' selected' : '') . '>' . $t . '</option>', ['h', 'f', 'x'], ['masculin', 'féminin', 'neutre'])) . '</select></label>'
        . '<button class="btn small">Enregistrer</button></form></section>';
    $inv = q('SELECT guest_token, guest_until FROM users WHERE id = ? AND guest_until > NOW()', [$uid])->fetch();
    $kh .= '<section class="card narrow" id="invite"><h2>🎟️ Lien invité</h2><p class="muted small">Tes invités voient le bar et jasent avec ' . e(lexie_name()) . ', sans rien pouvoir modifier.</p>'
        . ($inv ? '<div class="row"><input id="inv-link" readonly value="https://tchin.kaifi.ca/invite/' . e($inv['guest_token']) . '"><button type="button" class="btn small" data-copy="#inv-link">Copier</button></div>'
            . '<p class="muted small">Valide jusqu\'au ' . e(substr($inv['guest_until'], 0, 16)) . '.</p>'
            . '<form method="post" action="/compte/invite/revoquer">' . csrf_field() . '<button class="btn small ghost">Révoquer</button></form>'
          : '<form method="post" action="/compte/invite">' . csrf_field() . '<button class="btn">Créer un lien invité (' . (int)conf('invite_duree_h') . ' h)</button></form>')
        . '</section>';
    $nh = '<section class="card narrow" id="notif" data-key="' . e(vapid_public()) . '"><h2>🔔 Notifications</h2>'
        . '<p class="muted small">Une alerte sur ce téléphone quand une bouteille que tu aimes ou qui est à sec tombe en promo à la SAQ.</p>'
        . '<p class="st muted">…</p><div class="row"><button type="button" class="btn" id="notif-on">Activer les notifications</button>'
        . '<button type="button" class="btn ghost" id="notif-test" hidden>Tester</button></div></section>'
        . '<section class="card narrow" id="install"><h2>📲 Installer l\'application</h2>'
        . '<p class="muted small" id="inst-msg">Ajoute Tchin à ton écran d\'accueil pour l\'ouvrir comme une vraie app.</p>'
        . '<button type="button" class="btn" id="inst-btn" hidden>Installer Tchin</button>'
        . '<div id="inst-help" class="muted small"><p>Si le bouton n\'apparaît pas : dans Chrome, touche le menu <b>⋮</b> en haut à droite, puis <b>Ajouter à l\'écran d\'accueil</b> (ou <b>Installer l\'application</b>), puis <b>Installer</b>.</p></div></section>';
    page('Mon compte', '<h1 class="narrow">Mon compte</h1>' . $keysH
        . '<section class="card narrow" id="motdepasse"><h2>Changer le mot de passe</h2>' . ($err ? '<div class="alert warn">' . e($err) . '</div>' : '')
        . '<form method="post" action="/compte#motdepasse">' . csrf_field()
        . '<label>Actuel<input type="password" name="current" autocomplete="current-password" required></label>'
        . '<label>Nouveau (' . (int)conf('mdp_min') . ' caractères ou plus)<input type="password" name="password" autocomplete="new-password" minlength="' . (int)conf('mdp_min') . '" required></label>'
        . '<label>Confirmer<input type="password" name="password2" autocomplete="new-password" minlength="' . (int)conf('mdp_min') . '" required></label>'
        . '<button class="btn">Changer</button></form></section>'
        . $kh . $nh
        . '<form method="post" action="/logout" class="narrow center">' . csrf_field() . '<button class="btn ghost">Se déconnecter</button></form>');
}

/* ---------- Administration ---------- */
if (str_starts_with($path, '/admin')) {
    require __DIR__ . '/../src/admin.php';
}

http_response_code(404);
page('Introuvable', '<p class="empty">Page introuvable. <a href="/">Retour au bar</a>.</p>');
