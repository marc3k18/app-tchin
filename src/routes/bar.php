<?php
declare(strict_types=1);

/* Routes : scanner, vitrine du bar, recherche globale, quantités, ajout de bouteilles, liste « À sec ».
 * Incluses par public/index.php, dans sa portée : $path, $post (et après la connexion : $uid, $guest).
 * Chaque bloc ne répond qu'à ses propres chemins et se termine par une sortie (page, redirection, JSON). */

/* ---------- Scanner ---------- */
if ($path === '/scan/lookup' && $post) {
    if (!quota_ok($uid, 'scan', (int)conf('quota_scan'))) json_out(['error' => 'Doucement, réessaie dans quelques minutes.'], 429);
    session_write_close();   // la recherche à la SAQ peut être lente : on ne bloque pas les autres pages
    $code = (string)(json_in()['code'] ?? '');
    if (cup_norm($code) === '') json_out(['error' => 'Code-barres invalide.'], 400);
    $local = fn(array $b): array => ['local' => ['id' => (int)$b['id'], 'name' => $b['name'], 'qty' => (int)$b['qty'], 'format' => $b['format'], 'photo' => $b['image'] ? '/photo/' . $b['id'] : '/logo-icon.png?v=3']];
    if ($b = cup_find_local($code)) json_out($local($b));
    if ($p = cup_find_saq($code)) {
        // La SAQ garde parfois un autre code-barres que celui de la bouteille : elle est peut-être déjà au bar
        $ex = q('SELECT id, name, qty, format, image FROM bottles WHERE saq_code = ?', [$p['saq_code']])->fetch();
        if ($ex) json_out($local($ex));
        json_out(['saq' => ['code' => $p['saq_code'], 'name' => $p['name'], 'format' => $p['format'], 'price' => money($p['saq_price']), 'photo' => $p['image_url']]]);
    }
    json_out(['none' => true]);
}
if ($path === '/scanner') redirect('/ajouter?scan=1');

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
            $flags = (!$guest && $b['promo_price'] !== null ? '<span class="vt-f promo" title="En promo" role="img" aria-label="En promo">' . icon('promo', 13) . '</span>' : '') . (taste_tag($b) ? '<span class="vt-f" title="À goûter" role="img" aria-label="À goûter">' . icon('sablier', 13) . '</span>' : '');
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
        . '<button type="button" class="btn" id="sc-start">' . icon('camera', 18) . ' Ouvrir la caméra</button><button type="button" class="btn ghost" id="sc-stop" hidden>✕ Fermer la caméra</button>'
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
        $h .= '<section class="card promos"><h2>' . icon('promo') . ' En promo à la SAQ</h2>';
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
