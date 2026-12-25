<?php
declare(strict_types=1);

require_admin();
$me = (int)user()['id'];
$sub = substr($path, strlen('/admin'));

/* ----- Actions ----- */
if ($post) {
    require_recent_auth('/admin');   // every admin action requires a recent authentication
    switch ($sub) {
        case '/gemini':
            $key = trim((string)($_POST['gemini_key'] ?? ''));
            if ($key !== '') setting('gemini_key', mb_substr($key, 0, 200));
            setting('gemini_model', preg_replace('~[^a-z0-9.\-]~', '', strtolower((string)($_POST['gemini_model'] ?? ''))) ?: GEMINI_DEFAULT_MODEL);
            flash('Réglages Gemini enregistrés.');
            redirect('/admin');
        case '/gemini/test':
            $r = gemini_json('Réponds en JSON : {"ok": true}', ['type' => 'OBJECT', 'properties' => ['ok' => ['type' => 'BOOLEAN']]], 0);
            flash(($r['ok'] ?? false) ? 'Gemini répond correctement.' : 'Gemini ne répond pas. Vérifie la clé et le modèle.');
            redirect('/admin');
        case '/usager':
            $un = trim((string)($_POST['username'] ?? ''));
            $pw = (string)($_POST['password'] ?? '');
            $n = (int)q('SELECT COUNT(*) FROM users')->fetchColumn();
            if ($n >= MAX_USERS) { flash('Maximum de ' . MAX_USERS . ' usagers atteint.'); redirect('/admin'); }
            if (!preg_match('~^[a-zA-Z0-9._-]{3,40}$~', $un)) { flash('Nom d\'usager : 3 à 40 caractères (lettres, chiffres, . _ -).'); redirect('/admin'); }
            if (q('SELECT 1 FROM users WHERE username = ?', [$un])->fetchColumn()) { flash('Ce nom d\'usager existe déjà.'); redirect('/admin'); }
            if ($p = password_problem($pw, $un)) { flash($p); redirect('/admin'); }
            q('INSERT INTO users (username, pass_hash, is_admin) VALUES (?, ?, ?)', [$un, hash_pw($pw), isset($_POST['is_admin']) ? 1 : 0]);
            flash("Usager $un créé.");
            redirect('/admin');
    }
    if (preg_match('~^/usager/(\d+)/cles$~', $sub, $m)) {
        q('DELETE FROM passkeys WHERE user_id = ?', [(int)$m[1]]);
        q('UPDATE users SET password_disabled = 0 WHERE id = ?', [(int)$m[1]]);
        bump_sessions((int)$m[1]);
        flash('Clés d\'accès retirées, connexion par mot de passe réactivée.');
        redirect('/admin');
    }
    if (preg_match('~^/usager/(\d+)/(supprimer|admin|motdepasse)$~', $sub, $m)) {
        $id = (int)$m[1];
        $u = q('SELECT id, username, is_admin FROM users WHERE id = ?', [$id])->fetch();
        if (!$u) redirect('/admin');
        $admins = (int)q('SELECT COUNT(*) FROM users WHERE is_admin = 1')->fetchColumn();
        if ($m[2] === 'supprimer') {
            if ($id === $me) flash('Tu ne peux pas supprimer ton propre compte.');
            else { q('DELETE FROM users WHERE id = ?', [$id]); flash('Usager ' . $u['username'] . ' supprimé.'); }
        } elseif ($m[2] === 'admin') {
            if ($u['is_admin'] && $admins <= 1) flash('Il faut garder au moins un administrateur.');
            else { q('UPDATE users SET is_admin = 1 - is_admin WHERE id = ?', [$id]); flash('Droits modifiés pour ' . $u['username'] . '.'); }
        } else {
            $pw = (string)($_POST['password'] ?? '');
            if ($p = password_problem($pw, $u['username'])) flash($p);
            else { q('UPDATE users SET pass_hash = ?, password_disabled = 0 WHERE id = ?', [hash_pw($pw), $id]); bump_sessions($id); flash('Mot de passe changé pour ' . $u['username'] . ' (connexion par mot de passe réactivée).'); }
        }
        redirect('/admin');
    }
    if ($sub === '/barmaide/nom') {
        setting('barmaide_nom', mb_substr(trim((string)($_POST['nom'] ?? '')), 0, 30) ?: 'Lexie');
        flash('Nom de la barmaide enregistré.');
        redirect('/admin');
    }
    if ($sub === '/barmaide') {
        $old = setting('barmaide_img');
        if (isset($_POST['retirer'])) {
            if ($old !== '') @unlink(APP_ROOT . '/storage/' . basename($old));
            setting('barmaide_img', ''); setting('barmaide_v', (string)time());
            flash('Image de la Barmaide retirée.');
            redirect('/admin');
        }
        $up = $_FILES['image'] ?? null;
        $maxMb = (int)conf('photo_max_mo');
        if (!$up || ($up['error'] ?? 1) !== UPLOAD_ERR_OK || $up['size'] > $maxMb * 1048576) { flash("Aucune image reçue ($maxMb Mo maximum)."); redirect('/admin'); }
        $info = @getimagesize($up['tmp_name']);
        $ext = [IMAGETYPE_GIF => 'gif', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
        if (!$ext) { flash('Format non accepté. Utilise un GIF, JPEG, PNG ou WebP.'); redirect('/admin'); }
        if ($info[0] * $info[1] > 12_000_000) { flash('Image trop grande (12 mégapixels maximum).'); redirect('/admin'); }
        $name = 'barmaide.' . $ext;
        if ($ext === 'gif') {
            move_uploaded_file($up['tmp_name'], APP_ROOT . '/storage/' . $name);   // keeps the animation
        } else {
            $src = imagecreatefromstring((string)file_get_contents($up['tmp_name']));
            $s = min(imagesx($src), imagesy($src));
            $dst = imagecreatetruecolor(320, 320);
            imagecopyresampled($dst, $src, 0, 0, (int)((imagesx($src) - $s) / 2), 0, 320, 320, $s, $s);
            $name = 'barmaide.jpg';
            imagejpeg($dst, APP_ROOT . '/storage/' . $name, 86);
        }
        if ($old !== '' && $old !== $name) @unlink(APP_ROOT . '/storage/' . basename($old));
        setting('barmaide_img', $name); setting('barmaide_v', (string)time());
        flash('Nouvelle image de la Barmaide enregistrée.');
        redirect('/admin');
    }
    if ($sub === '/import') {
        $up = $_FILES['fichier'] ?? null;
        $d = $up && ($up['error'] ?? 1) === UPLOAD_ERR_OK ? json_decode((string)file_get_contents($up['tmp_name']), true) : null;
        if (!is_array($d) || !isset($d['bottles']) || !is_array($d['bottles'])) { flash('Fichier invalide.'); redirect('/admin'); }
        try {
            $n = tchin_import($d);
            flash("Import terminé : $n bouteilles. Les photos manquantes seront récupérées à la prochaine mise à jour SAQ.");
        } catch (Throwable $ex) {
            flash('Import annulé : ' . $ex->getMessage());
        }
        redirect('/admin');
    }
    if (preg_match('~^/reglages/(\w+)$~', $sub, $m) && isset(conf_defs()[$m[1]])) {
        $n = conf_save($m[1], $_POST);
        flash($n ? 'Réglages enregistrés.' : 'Aucun changement.');
        redirect('/admin#cfg-' . $m[1]);
    }
    if ($sub === '/journal/vider') {
        q('DELETE FROM login_attempts');
        flash('Journal des connexions vidé.');
        redirect('/admin');
    }
    redirect('/admin');
}

/* ----- Page ----- */
$users = q('SELECT u.id, u.username, u.is_admin, u.created_at, u.password_disabled, (SELECT COUNT(*) FROM passkeys p WHERE p.user_id = u.id) cles FROM users u ORDER BY u.username')->fetchAll();
$log = q('SELECT ip, username, ok, at FROM login_attempts ORDER BY at DESC LIMIT 30')->fetchAll();
$key = cfg('gemini_key', 'GEMINI_API_KEY');
$stats = q('SELECT COUNT(*) n, MAX(saq_checked_at) last FROM bottles WHERE saq_code IS NOT NULL')->fetch();

$h = '<h1>Administration</h1>';

// Users
$h .= '<section class="card"><h2>Usagers <span class="muted small">' . count($users) . ' sur ' . MAX_USERS . '</span></h2><table class="adm users">';
foreach ($users as $u) {
    $h .= '<tr><td><b>' . e($u['username']) . '</b>' . ($u['is_admin'] ? ' <span class="tag bar">admin</span>' : '') . '<div class="muted small">depuis ' . e(substr($u['created_at'], 0, 10)) . ' · ' . (int)$u['cles'] . ' clé(s) d\'accès' . ($u['password_disabled'] ? ' · mot de passe désactivé' : '') . '</div></td><td class="acts">'
        . ((int)$u['cles'] ? '<form method="post" action="/admin/usager/' . $u['id'] . '/cles" class="inline" data-confirm="Retirer toutes les clés d\'accès de ' . e($u['username']) . '?">' . csrf_field() . '<button class="btn small ghost">Retirer les clés</button></form>' : '')
        . '<details><summary class="btn small ghost">Mot de passe</summary><form method="post" action="/admin/usager/' . $u['id'] . '/motdepasse">' . csrf_field()
        . '<input type="password" name="password" minlength="' . (int)conf('mdp_min') . '" autocomplete="new-password" placeholder="Nouveau mot de passe" required><button class="btn small">Changer</button></form></details>'
        . '<form method="post" action="/admin/usager/' . $u['id'] . '/admin" class="inline">' . csrf_field() . '<button class="btn small ghost">' . ($u['is_admin'] ? 'Retirer admin' : 'Rendre admin') . '</button></form>'
        . ((int)$u['id'] !== $me ? '<form method="post" action="/admin/usager/' . $u['id'] . '/supprimer" class="inline" data-confirm="Supprimer ' . e($u['username']) . '?">' . csrf_field() . '<button class="btn small danger">Supprimer</button></form>' : '')
        . '</td></tr>';
}
$h .= '</table>';
if (count($users) < MAX_USERS) {
    $h .= '<details><summary class="btn small">Ajouter un usager</summary><form method="post" action="/admin/usager">' . csrf_field()
        . '<div class="row"><label>Nom d\'usager<input name="username" required autocomplete="off"></label>'
        . '<label>Mot de passe<input type="password" name="password" minlength="' . (int)conf('mdp_min') . '" required autocomplete="new-password"></label></div>'
        . '<label class="check"><input type="checkbox" name="is_admin"> Administrateur</label><button class="btn">Créer</button></form></details>';
}
$h .= '</section>';

// Bartender
$h .= '<section class="card"><h2>Barmaide</h2><form method="post" action="/admin/barmaide/nom" class="row">' . csrf_field() . '<label>Son nom<input name="nom" maxlength="30" value="' . e(setting('barmaide_nom') ?: 'Lexie') . '"></label><button class="btn small" style="align-self:end;margin-bottom:10px">Enregistrer</button></form><div class="bm"><img class="bm-av" src="/barmaide-img?v=' . e(setting('barmaide_v') ?: '1') . '" alt="">'
    . '<p class="muted small">Sa photo ou son GIF animé, affiché en rond dans la page Barmaide. GIF, JPEG, PNG ou WebP, ' . (int)conf('photo_max_mo') . ' Mo maximum.</p></div>'
    . '<form method="post" action="/admin/barmaide" enctype="multipart/form-data">' . csrf_field()
    . '<input type="file" name="image" aria-label="Image de la barmaide" accept="image/gif,image/jpeg,image/png,image/webp" required><button class="btn small">Téléverser</button></form>'
    . (setting('barmaide_img') !== '' ? '<form method="post" action="/admin/barmaide" class="spaced">' . csrf_field() . '<input type="hidden" name="retirer" value="1"><button class="btn small ghost">Revenir au dessin</button></form>' : '')
    . '</section>';

// Gemini
$h .= '<section class="card"><h2>Gemini</h2><form method="post" action="/admin/gemini">' . csrf_field()
    . '<label>Clé API <span class="muted small">' . ($key ? 'enregistrée, se termine par ' . e(substr($key, -4)) : 'aucune') . '</span>'
    . '<input type="password" name="gemini_key" autocomplete="off" placeholder="Laisser vide pour garder la clé actuelle"></label>'
    . '<label>Modèle<input name="gemini_model" value="' . e(cfg('gemini_model', 'GEMINI_MODEL', GEMINI_DEFAULT_MODEL)) . '"></label>'
    . '<button class="btn">Enregistrer</button></form>'
    . '<form method="post" action="/admin/gemini/test" class="spaced">' . csrf_field() . '<button class="btn small ghost">Tester Gemini</button></form></section>';

// SAQ
$run = json_decode(setting('saq_last_run'), true);
$h .= '<section class="card"><h2>Prix SAQ</h2><p class="muted small">Mise à jour automatique chaque ' . ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'][(int)conf('saq_jour')] . ' à ' . e(str_replace(':', ' h ', (string)conf('saq_heure'))) . '. '
    . (int)$stats['n'] . ' bouteilles liées à la SAQ.</p>';
if (is_array($run)) {
    $h .= '<p><b>Dernière mise à jour :</b> ' . e(substr((string)$run['at'], 0, 16)) . ' · ' . (int)$run['ok'] . ' sur ' . (int)$run['total'] . ' vérifiées</p>';
    if (!empty($run['changes'])) {
        $h .= '<table class="adm"><tr><th>Bouteille</th><th>Avant</th><th>Maintenant</th></tr>';
        foreach ($run['changes'] as $c) {
            $h .= '<tr><td>' . e($c['name']) . '</td><td>' . e($c['old']) . '</td><td><b>' . e($c['new']) . '</b></td></tr>';
        }
        $h .= '</table>';
    } else {
        $h .= '<p class="muted">Aucun changement de prix ni de disponibilité.</p>';
    }
    if (!empty($run['errors'])) $h .= '<p class="muted small">Pas de réponse de la SAQ pour : ' . e(implode(', ', $run['errors'])) . '</p>';
} else {
    $h .= '<p class="muted">Pas encore de mise à jour. La première aura lieu ' . ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'][(int)conf('saq_jour')] . '.</p>';
}
$h .= '<p><a href="/cocktails">Modifier la liste de la cuisine</a></p></section>';

// Login log
$h .= '<section class="card"><h2>Journal des connexions</h2><p class="muted small">Blocage après ' . MAX_ATTEMPTS . ' échecs en ' . LOCK_MINUTES . ' minutes.</p><table class="adm log">';
foreach ($log as $l) {
    $h .= '<tr><td>' . e(substr($l['at'], 5, 11)) . '</td><td>' . e($l['username']) . '</td><td>' . e($l['ip']) . '</td><td>' . ($l['ok'] ? '<span class="tag bar">ok</span>' : '<span class="tag miss">échec</span>') . '</td></tr>';
}
$h .= '</table>' . ($log ? '<form method="post" action="/admin/journal/vider" data-confirm="Vider le journal?">' . csrf_field() . '<button class="btn small ghost">Vider le journal</button></form>' : '') . '</section>';

$h .= '<h2 class="group">' . icon('settings') . ' Réglages</h2><p class="muted small">Touche un groupe pour l\'ouvrir. Le ? à côté de chaque réglage explique à quoi il sert. Un ● veut dire que la valeur a été modifiée.</p>';
foreach (array_keys(conf_defs()) as $g) $h .= conf_form($g);

$h .= '<section class="card"><h2>Système</h2><p class="muted small">Tchin v' . APP_VERSION . ' · PHP ' . PHP_VERSION . ' · MariaDB ' . e(db()->query('SELECT VERSION()')->fetchColumn()) . '</p>'
    . '<p><a class="btn small ghost" href="/export">' . icon('download', 16) . ' Exporter les données (JSON)</a></p>'
    . '<form method="post" action="/admin/import" enctype="multipart/form-data" data-confirm="Importer ce fichier? Les bouteilles existantes seront mises à jour.">' . csrf_field()
    . '<label>Importer des bouteilles et des cocktails (fichier JSON de Tchin)<input type="file" name="fichier" accept="application/json,.json" required></label><button class="btn small ghost">Importer</button></form>'
    . '<p class="muted small">L\'import reprend les bouteilles, les cocktails et l\'historique des prix. Il ne reprend pas les mouvements, les statistiques, les réglages ni les photos. La vraie sauvegarde est celle du serveur.</p></section>';

page('Administration', $h, '/admin');
