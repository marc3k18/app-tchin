<?php
declare(strict_types=1);

/* Routes: login, passkey login, logout, changelog, guest link. Served before the login check.
 * Included by public/index.php, inside its scope: $path, $post (and after the login check: $uid, $guest).
 * Each block only answers its own paths and ends with an exit (page, redirect, JSON). */

/* ================= Login ================= */
if ($path === '/login') {
    if (user()) redirect('/');
    $err = '';
    if ($post) {
        $un = mb_substr(trim((string)($_POST['username'] ?? '')), 0, 60);
        $pw = (string)($_POST['password'] ?? '');
        if (too_many_attempts($un)) {
            $err = lock_message();
        } elseif (!turnstile_ok((string)($_POST['cf-turnstile-response'] ?? ''))) {
            $err = 'La vérification anti-robot a échoué. Réessaie.';
        } else {
            $u = q('SELECT id, pass_hash, password_disabled FROM users WHERE username = ?', [$un])->fetch();
            // A disabled password counts as a wrong one, with the same message: the answer never tells whether it was right.
            $ok = password_attempt($un, $pw, $u && (int)$u['password_disabled'] === 0 ? $u['pass_hash'] : null);
            if ($ok) {
                if (password_needs_rehash($u['pass_hash'], PASSWORD_ARGON2ID)) q('UPDATE users SET pass_hash = ? WHERE id = ?', [hash_pw($pw), $u['id']]);
                login_as((int)$u['id']);
                $_SESSION['csrf'] = bin2hex(random_bytes(32));
                if (cf_leaked() || pwned_count($pw) > 0) $_SESSION['leak'] = 1;
                redirect('/');
            }
            $err = 'Nom d\'usager ou mot de passe incorrect. Si tu as désactivé la connexion par mot de passe, entre avec ta clé d\'accès.';
        }
    }
    page('Connexion', '<h1 class="sr">Connexion à Tchin</h1><section class="card narrow center"><div class="brandbox">' . logo_full() . '</div>'
        . ($err ? '<div class="alert warn" role="alert">' . e($err) . '</div>' : '')
        . '<meta name="csrf" content="' . csrf() . '">'
        . '<button type="button" class="btn passkey" id="pk-login" hidden>' . icon('key', 18) . ' Entrer avec une clé d\'accès</button>'
        . '<div class="alert warn" id="pk-err" role="alert" hidden></div><p class="or" id="pk-or" hidden>ou avec ton mot de passe</p>'
        . '<form method="post" action="/login">' . csrf_field()
        . '<label>Nom d\'usager<input name="username" autocomplete="username" required></label>'
        . '<label>Mot de passe<input type="password" name="password" autocomplete="current-password" required></label>'
        . '<div class="cf-turnstile" data-sitekey="' . e(env('TURNSTILE_SITEKEY')) . '" data-language="fr"></div>'
        . '<button class="btn">Entrer</button></form>'
        . '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script></section>');
}

if ($path === '/passkey/login/options' && $post) json_out(wa_login_options());
if ($path === '/passkey/login/verify' && $post) {
    if (too_many_attempts('')) json_out(['error' => lock_message()], 429);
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

/* ---------- Changelog ---------- */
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

/* ================= Guest link ================= */
if (preg_match('~^/invite/([a-f0-9]{32})$~', $path, $m)) {
    $gid = q('SELECT id FROM users WHERE guest_token = ? AND guest_until > NOW()', [$m[1]])->fetchColumn();
    if (!$gid) { http_response_code(404); page('Lien expiré', '<p class="empty">Ce lien invité n\'est plus valide.</p>'); }
    session_regenerate_id(true);
    $_SESSION['guest'] = ['uid' => (int)$gid, 'tok' => $m[1]];
    unset($_SESSION['lexie']);
    redirect('/');
}
