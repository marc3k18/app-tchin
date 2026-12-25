<?php
declare(strict_types=1);

/* Routes: Lexie the bartender: image, kitchen, conversation, Barmaide page.
 * Included by public/index.php, inside its scope: $path, $post (and after the login check: $uid, $guest).
 * Each block only answers its own paths and ends with an exit (page, redirect, JSON). */

/* ---------- Bartender image ---------- */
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

/* ---------- Kitchen (JS call) ---------- */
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

/* ---------- Lexie, the bartender ---------- */
if ($path === '/lexie' && $post) {
    // Guest: the counter follows the guest link (its token), not the session, so reopening the link does not reset it.
    $qk = $guest ? 'g' . substr(hash('sha256', (string)($_SESSION['guest']['tok'] ?? '')), 0, 19) : 'lexie';
    if (!quota_ok($uid, $qk, $guest ? (int)conf('invite_lexie_h') : (int)conf('quota_lexie'))) json_out(['error' => 'Doucement, réessaie dans quelques minutes.'], 429);
    $in = json_in();
    $msg = trim(mb_substr((string)($in['msg'] ?? ''), 0, (int)conf('lexie_msg_max')));
    if ($msg === '') json_out(['error' => 'Écris-moi quelque chose!'], 400);
    // Release the session during the Gemini call so the user's other pages are not blocked.
    session_write_close();
    $res = lexie_reply($_SESSION['lexie'] ?? [], $msg, !empty($in['stock']), $guest);
    if (!$res) json_out(['error' => lexie_name() . ' est débordée, réessaie dans un instant.'], 502);
    // Reopen the session and re-read the history: it may have changed while waiting (e.g. "Nouvelle conversation").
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
    $name = lexie_name();
    $h = '<h1 class="sr">' . e($name) . ', ta barmaide</h1><div class="chat" id="chat" role="log" data-rate="' . (float)conf('voix_vitesse') . '" data-pitch="' . (float)conf('voix_tonalite') . '">'
        . '<div class="msg lexie hero"><img class="av" src="/barmaide-img?v=' . e(setting('barmaide_v') ?: '1') . '" alt="' . e($name) . '">'
        . '<div><div class="who">' . e($name) . ' <span class="muted">ta barmaide</span><button type="button" class="speak" aria-label="Écouter">' . icon('speaker', 18) . '</button>' . ($guest ? '' : '<button type="button" class="fridge-btn" id="fridge-btn" aria-label="Mon frigo : ce que j\'ai à la cuisine" title="Mon frigo">' . fridge_icon() . '</button>') . '</div><div class="bubble">' . e(conf_fill((string)conf($guest ? 'lexie_accueil_invite' : 'lexie_accueil'), ['NOM' => $name, 'USAGER' => $guest ? '' : user_display(), 'QUAND' => lexie_period()[1]])) . '</div></div></div>';
    foreach ($_SESSION['lexie'] ?? [] as $m) {
        $h .= $m['role'] === 'user' ? me_bubble($m['text']) : lexie_reply_html($m['res']);
    }
    $h .= '</div>'
        . '<div class="chips" id="chips">' . implode('', array_map(function ($l) {
            [$t, $say] = array_map('trim', explode('|', $l, 2) + [1 => '']);
            return $t === '' ? '' : '<button type="button" data-say="' . e($say !== '' ? $say : $t) . '">' . e($t) . '</button>';
        }, explode("\n", (string)conf('lexie_chips')))) . '</div>'
        . '<div class="toggles"><label class="onlystock"><input type="checkbox" id="only-stock"' . (conf('lexie_stock_defaut') ? ' checked' : '') . '><span>Seulement ce que j\'ai</span></label>'
        . '<label class="onlystock" id="auto-voice-wrap" hidden><input type="checkbox" id="auto-voice"><span>' . icon('speaker', 16) . ' Lexie parle</span></label></div>'
        . '<form class="composer" id="composer"><input id="say" aria-label="Ton message" autocomplete="off" maxlength="' . (int)conf('lexie_msg_max') . '" placeholder="Dis-moi ce qui te tente…"><button class="send" aria-label="Envoyer">' . icon('send') . '</button></form>'
        . (!empty($_SESSION['lexie']) ? '<form method="post" action="/lexie/nouveau" class="center spaced">' . csrf_field() . '<button class="btn small ghost">Nouvelle conversation</button></form>' : '')
        . ($guest ? '' : kitchen_editor());
    page($name, $h, '/cocktails');
}
