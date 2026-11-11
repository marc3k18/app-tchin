<?php
declare(strict_types=1);

/* Routes : votes et favoris (bouteilles et cocktails), carte imprimable.
 * Incluses par public/index.php, dans sa portée : $path, $post (et après la connexion : $uid, $guest).
 * Chaque bloc ne répond qu'à ses propres chemins et se termine par une sortie (page, redirection, JSON). */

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
