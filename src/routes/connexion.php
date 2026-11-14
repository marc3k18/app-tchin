<?php
declare(strict_types=1);

/* Routes : connexion, clés d'accès à la connexion, déconnexion, journal des changements, lien invité. Avant le contrôle de connexion.
 * Incluses par public/index.php, dans sa portée : $path, $post (et après la connexion : $uid, $guest).
 * Chaque bloc ne répond qu'à ses propres chemins et se termine par une sortie (page, redirection, JSON). */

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
        . '<button type="button" class="btn passkey" id="pk-login" hidden>' . icon('cle', 18) . ' Entrer avec une clé d\'accès</button>'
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
        json_out(['error' => wa_error_message($ex)], 400);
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
