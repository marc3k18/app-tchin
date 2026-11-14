<?php
declare(strict_types=1);

/* Routes : statistiques.
 * Incluses par public/index.php, dans sa portée : $path, $post (et après la connexion : $uid, $guest).
 * Chaque bloc ne répond qu'à ses propres chemins et se termine par une sortie (page, redirection, JSON). */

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
    $h = '<h1>Statistiques</h1><section class="card"><h2>' . icon('courbe') . ' Valeur du bar</h2><div class="kpis">'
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
