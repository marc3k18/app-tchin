<?php
declare(strict_types=1);

/* Routes : Lexie la barmaide : image, cuisine, conversation, page Barmaide.
 * Incluses par public/index.php, dans sa portée : $path, $post (et après la connexion : $uid, $guest).
 * Chaque bloc ne répond qu'à ses propres chemins et se termine par une sortie (page, redirection, JSON). */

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
