<?php
declare(strict_types=1);

/* Routes : fiche d'une bouteille et ses appels JS (niveau, prix, photo, arômes, note).
 * Incluses par public/index.php, dans sa portée : $path, $post (et après la connexion : $uid, $guest).
 * Chaque bloc ne répond qu'à ses propres chemins et se termine par une sortie (page, redirection, JSON). */

/* ---------- Pouces ---------- */
if ($path === '/niveau' && $post) {
    $in = json_in();
    $l = in_array($in['level'] ?? null, [25, 50, 75], true) ? $in['level'] : null;
    if ($l === null) q('UPDATE bottles SET level = NULL, opened_at = NULL WHERE id = ?', [(int)($in['id'] ?? 0)]);
    else q('UPDATE bottles SET level = ?, opened_at = COALESCE(opened_at, CURDATE()) WHERE id = ?', [$l, (int)($in['id'] ?? 0)]);
    json_out(['ok' => true, 'level' => $l]);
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
        // Bouteille ajoutée sans la SAQ : nom, format et degré se corrigent ici
        $manuelle = $b['saq_code'] === null;
        $name = $manuelle ? clip($_POST['name'] ?? '', 200) : null;
        if ($manuelle && $name === null) { flash('Il faut au moins un nom.'); redirect("/b/$id"); }
        q('UPDATE bottles SET price_paid = ?, threshold = ?, notes = ?, family = ? WHERE id = ?', [
            $paidV, max(-1, min(99, (int)($_POST['threshold'] ?? 0))),
            mb_substr(trim((string)($_POST['notes'] ?? '')), 0, (int)conf('notes_max')), clip($_POST['family'] ?? '', 80), $id,
        ]);
        if ($manuelle) {
            q('UPDATE bottles SET name = ?, format = ?, alcohol = ? WHERE id = ? AND saq_code IS NULL', [
                $name, clip($_POST['format'] ?? '', 40), clip($_POST['alcohol'] ?? '', 20), $id,
            ]);
        }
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
        . ($b['saq_code'] ? '<a class="fx-saq" href="' . e(saq_url($b['saq_code'])) . '" target="_blank" rel="noopener">' . ($b['saq_reviews'] ? 'SAQ ' . (int)$b['saq_rating'] . ' % <span>· ' . (int)$b['saq_reviews'] . ' avis</span>' : 'Voir à la SAQ') . ' <span class="ext">' . icon('externe', 14) . '</span></a>' : '')
        . '<div class="fx-tags">' . ($ro ? '' : promo_tag($b)) . taste_tag($b) . ($qty <= 0 ? '<span class="tag miss">à sec</span>' : '') . '</div>'
        . '</div></article>';

    // Bouteille ouverte
    if ($qty > 0) {
        $days = $b['opened_at'] ? (int)floor((time() - strtotime($b['opened_at'])) / 86400) : null;
        $h .= '<section class="fx-card"><p class="fx-k"><span>Bouteille ouverte</span><span class="opened">' . ($days !== null ? 'depuis ' . ($days === 0 ? 'aujourd\'hui' : $days . ' jour' . ($days > 1 ? 's' : '')) : '') . '</span></p>'
            . '<div class="fx-lvl">' . level_gauge($lvl) . ($ro ? '<span class="muted">' . ($lvl ? ['75' => '¾', '50' => '½', '25' => '¼'][(string)$lvl] : 'Pleine') . '</span>' : level_picker($id, $lvl)) . '</div></section>';
    }

    // Arômes de dégustation (l'invité voit seulement ceux qui sont choisis)
    $aro = array_values(array_filter(array_map('trim', explode(',', (string)$b['aromas']))));
    if (!$ro) {
        $h .= '<section class="fx-card"><p class="fx-k"><span>Arômes de dégustation</span></p><div class="aromas" data-id="' . $id . '" role="group" aria-label="Arômes de dégustation">';
        foreach (AROMAS as $a) {
            $on = in_array($a, $aro, true);
            $h .= '<button type="button" data-a="' . e($a) . '" class="' . ($on ? 'on' : '') . '" aria-pressed="' . ($on ? 'true' : 'false') . '">' . e($a) . '</button>';
        }
        $h .= '</div></section>';
    } elseif ($aro) {
        $h .= '<section class="fx-card"><p class="fx-k"><span>Arômes de dégustation</span></p><div class="aromas">'
            . implode('', array_map(fn($a) => '<span class="on">' . e($a) . '</span>', $aro)) . '</div></section>';
    }

    // Valeur
    if (!$ro && ($b['saq_price'] !== null || $b['price_paid'] !== null)) {
        $deal = $b['price_paid'] !== null && $b['saq_price'] !== null ? (float)$b['saq_price'] - (float)$b['price_paid'] : 0;
        $ph = $b['saq_code'] ? q('SELECT price FROM price_history WHERE saq_code = ? AND price IS NOT NULL ORDER BY d DESC LIMIT 12', [$b['saq_code']])->fetchAll(PDO::FETCH_COLUMN) : [];
        $h .= '<section class="fx-card pricebtn" data-id="' . $id . '" role="button" tabindex="0" aria-label="Historique des prix"><p class="fx-k"><span>Valeur</span>'
            . ($deal >= max(0.01, (float)conf('bonne_affaire')) ? '<span class="good">payée ' . money($deal) . ' sous le prix SAQ</span>' : '<span>' . icon('courbe', 14) . ' historique</span>') . '</p>'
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
        $h .= '<a class="fx-ck" href="/favoris#c' . $c['id'] . '"><span>' . icon('barmaide', 16) . ' ' . e($c['nom']) . '</span><small>' . ($c['miss'] ? 'il manque ' . $c['miss'] : 'faisable') . '</small></a>';
    }
    if (!$cks) $h .= '<p class="muted small">Aucun cocktail favori avec cette bouteille pour l\'instant.</p>';
    $h .= '</section>';   // le bouton Lexie est dans la barre du bas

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
            . ($b['saq_code'] === null
                ? '<label>Nom<input name="name" maxlength="200" required value="' . e($b['name']) . '"></label>'
                  . '<div class="row"><label>Format<input name="format" maxlength="40" value="' . e($b['format']) . '"></label>'
                  . '<label>Degré<input name="alcohol" maxlength="20" value="' . e($b['alcohol']) . '"></label></div>'
                : '')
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
        . ($b['saq_code'] ? '<a class="fx-dk" href="' . e(saq_url($b['saq_code'])) . '" target="_blank" rel="noopener">' . icon('externe', 16) . ' SAQ</a>' : '')
        . '<a class="fx-dk lexie" href="/cocktails?say=' . rawurlencode($ask) . '">' . icon('barmaide', 18) . ' ' . e(lexie_name()) . '</a></div>'
        . '<meta name="csrf" content="' . csrf() . '">';
    page($b['name'], '<div class="fiche2">' . $h . '</div>');
}
