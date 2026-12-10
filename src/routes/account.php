<?php
declare(strict_types=1);

/* Routes: re-confirmation, passkeys and password, notifications, the user's Lexie settings and guest link, export, My account page.
 * Included by public/index.php, inside its scope: $path, $post (and after the login check: $uid, $guest).
 * Each block only answers its own paths and ends with an exit (page, redirect, JSON). */

/* ---------- Re-confirm the user's identity before a sensitive action ---------- */
if ($path === '/confirmer/cle/options' && $post) json_out(wa_reauth_options($uid));
if ($path === '/confirmer/cle/verify' && $post) {
    $un = (string)user()['username'];
    if (too_many_attempts($un)) json_out(['error' => 'Trop de tentatives. Réessaie dans ' . LOCK_MINUTES . ' minutes.'], 429);
    try {
        wa_login_verify(json_in(), 'reauth', $uid);
    } catch (Throwable $ex) {
        record_attempt($un, false);
        json_out(['error' => wa_error_message($ex)], 400);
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
        $h .= '<button type="button" class="btn" id="pk-reauth">' . icon('key', 18) . ' Confirmer avec ma clé d\'accès</button><div class="alert warn" id="pk-err" hidden></div>'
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

/* ---------- The user's passkeys ---------- */
if ($path === '/passkey/register/options' && $post) {
    require_recent_auth('/compte');
    json_out(wa_register_options(user()));
}
if ($path === '/passkey/register/verify' && $post) {
    require_recent_auth('/compte');
    $in = json_in();
    try {
        wa_register_verify(user(), $in, is_string($in['name'] ?? null) ? trim($in['name']) : '');
    } catch (Throwable $ex) {
        json_out(['error' => wa_error_message($ex)], 400);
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

if ($path === '/push/sub' && $post) json_out(['ok' => push_save($uid, json_in())]);
if ($path === '/push/test' && $post) {
    if (!q('SELECT COUNT(*) FROM push_subs WHERE user_id = ?', [$uid])->fetchColumn()) json_out(['sent' => false, 'error' => 'aucun appareil abonné']);
    $n = push_send($uid, '🥂 Tchin', 'Les notifications fonctionnent! Je t\'avertis quand une de tes bouteilles est en promo.', '/acheter');
    json_out(['sent' => $n > 0, 'error' => $n ? '' : 'envoi refusé']);
}

/* ---------- How Lexie addresses the user ---------- */
if ($path === '/compte/lexie' && $post) {
    $g = in_array($_POST['gender'] ?? '', ['h', 'f', 'x'], true) ? $_POST['gender'] : 'h';
    q('UPDATE users SET display_name = ?, gender = ? WHERE id = ?', [mb_substr(trim((string)($_POST['display_name'] ?? '')), 0, 40) ?: null, $g, $uid]);
    flash('C\'est noté, ' . lexie_name() . ' va s\'en souvenir.');
    redirect('/compte#moi');
}

/* ---------- Guest link ---------- */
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

/* ---------- My account ---------- */
if ($path === '/compte') {
    $err = '';
    if ($post) {
        $cur = (string)($_POST['current'] ?? '');
        $new = (string)($_POST['password'] ?? '');
        $hash = (string)q('SELECT pass_hash FROM users WHERE id = ?', [$uid])->fetchColumn();
        $un = (string)user()['username'];
        if (too_many_attempts($un)) $err = 'Trop de tentatives. Réessaie dans ' . LOCK_MINUTES . ' minutes.';
        elseif (!password_verify($cur, $hash)) { record_attempt($un, false); $err = 'Mot de passe actuel incorrect.'; }
        else record_attempt($un, true);
        if ($err === '') {
            if ($new !== ($_POST['password2'] ?? '')) $err = 'Les deux nouveaux mots de passe ne sont pas pareils.';
            else $err = password_problem($new, $un) ?? '';
        }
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
        $kh .= '<div class="keyrow"><div><b>' . icon('key', 16) . ' ' . e($k['name']) . '</b><div class="muted small">ajoutée le ' . e(substr($k['created_at'], 0, 10))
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
    $keysH = $kh; $kh = '';   // $kh then holds the "Pour Lexie" section and the guest link
    $me = user();
    $kh .= '<section class="card narrow" id="moi"><h2>' . icon('chat') . ' Pour ' . e(lexie_name()) . '</h2><form method="post" action="/compte/lexie">' . csrf_field()
        . '<label>Comment elle t\'appelle<input name="display_name" maxlength="40" value="' . e($me['display_name'] ?? '') . '" placeholder="' . e($me['username']) . '"></label>'
        . '<label>Elle te parle au<select name="gender">' . implode('', array_map(fn($k, $t) => '<option value="' . $k . '"' . (($me['gender'] ?? 'h') === $k ? ' selected' : '') . '>' . $t . '</option>', ['h', 'f', 'x'], ['masculin', 'féminin', 'neutre'])) . '</select></label>'
        . '<button class="btn small">Enregistrer</button></form></section>';
    $inv = q('SELECT guest_token, guest_until FROM users WHERE id = ? AND guest_until > NOW()', [$uid])->fetch();
    $kh .= '<section class="card narrow" id="invite"><h2>' . icon('ticket') . ' Lien invité</h2><p class="muted small">Tes invités voient le bar et jasent avec ' . e(lexie_name()) . ', sans rien pouvoir modifier.</p>'
        . ($inv ? '<div class="row"><input id="inv-link" readonly value="' . e(app_url()) . '/invite/' . e($inv['guest_token']) . '"><button type="button" class="btn small" data-copy="#inv-link">Copier</button></div>'
            . '<p class="muted small">Valide jusqu\'au ' . e(substr($inv['guest_until'], 0, 16)) . '.</p>'
            . '<form method="post" action="/compte/invite/revoquer">' . csrf_field() . '<button class="btn small ghost">Révoquer</button></form>'
          : '<form method="post" action="/compte/invite">' . csrf_field() . '<button class="btn">Créer un lien invité (' . (int)conf('invite_duree_h') . ' h)</button></form>')
        . '</section>';
    $nh = '<section class="card narrow" id="notif" data-key="' . e(vapid_public()) . '"><h2>' . icon('bell') . ' Notifications</h2>'
        . '<p class="muted small">Une alerte sur ce téléphone quand une bouteille que tu aimes ou qui est à sec tombe en promo à la SAQ.</p>'
        . '<p class="st muted">…</p><div class="row"><button type="button" class="btn" id="notif-on">Activer les notifications</button>'
        . '<button type="button" class="btn ghost" id="notif-test" hidden>Tester</button></div></section>'
        . '<section class="card narrow" id="install"><h2>' . icon('phone') . ' Installer l\'application</h2>'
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
