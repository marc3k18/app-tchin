<?php
declare(strict_types=1);
// Weekly refresh of SAQ prices and availability (Tuesday cron by default).
// --dry: read and compute everything without writing or sending anything.
// --force: run now, ignoring the day and time set in the admin page.
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/saq.php';
require __DIR__ . '/../src/push.php';
require __DIR__ . '/../src/webauthn.php';
require __DIR__ . '/../src/gemini.php';
require __DIR__ . '/../src/views.php';
require __DIR__ . '/../src/lexie.php';
$dry = in_array('--dry', $argv, true);
// The cron fires every 15 minutes: only run once, on the day and at the time chosen in the admin page.
if (!$dry && !in_array('--force', $argv, true)) {
    $due = (int)date('w') === (int)conf('saq_jour') && date('H:i') >= (string)conf('saq_heure');
    if (!$due || setting('saq_last_day') === date('Y-m-d')) exit;
    // The day is only marked as done at the end: a run that crashes is tried again 15 minutes later.
    // The lock (released when the script ends) keeps a second run from starting while this one is still going.
    if ((int)q('SELECT GET_LOCK("tchin_saq", 0)')->fetchColumn() !== 1) exit;
    $markDone = true;
}
/** Write query, skipped in --dry mode. */
function w(string $sql, array $args = []): void { global $dry; if (!$dry) q($sql, $args); }
function notify(string $t, string $b, string $u): void { global $dry; if ($dry) echo "[push] $t : $b\n"; else push_send(null, $t, $b, $u); }

$rows = q('SELECT id, name, saq_code, image, saq_price, saq_dispo, liked, qty, threshold, promo_price FROM bottles WHERE saq_code IS NOT NULL ORDER BY name')->fetchAll();
$ok = 0; $promoSent = []; $changes = []; $errors = [];
foreach ($rows as $b) {
    try {
        $p = saq_fetch($b['saq_code']);
        if (!$p) { $errors[] = $b['name']; sleep(3); continue; }
        $img = $b['image'] ?: ($p['image_url'] && !$dry ? saq_save_photo($p['image_url'], $p['saq_code']) : null);
        $oldP = $b['saq_price'] !== null ? (float)$b['saq_price'] : null;
        $p['saq_price'] ??= $oldP;   // page without a price: keep the last known one
        if ($oldP !== $p['saq_price'] || $b['saq_dispo'] !== $p['saq_dispo']) {
            $changes[] = [
                'name' => $b['name'],
                'old' => trim(money($oldP) . ' ' . ($b['saq_dispo'] ?? '')),
                'new' => trim(money($p['saq_price']) . ' ' . ($p['saq_dispo'] ?? '')),
            ];
        }
        w('UPDATE bottles SET saq_price = ?, saq_dispo = ?, saq_checked_at = NOW(), image = ? WHERE id = ?', [$p['saq_price'], $p['saq_dispo'], $img, $b['id']]);
        $was = q('SELECT MAX(price) FROM price_history WHERE saq_code = ? AND d >= CURDATE() - INTERVAL ' . (int)conf('promo_jours') . ' DAY AND d < CURDATE()', [$b['saq_code']])->fetchColumn();
        // Last known price (the history only keeps changes)
        $last = q('SELECT price FROM price_history WHERE saq_code = ? AND d < CURDATE() ORDER BY d DESC LIMIT 1', [$b['saq_code']])->fetchColumn();
        $last = $last !== null && $last !== false ? (float)$last : null;
        $was = $was !== null && $was !== false ? (float)$was : $last;
        $promo = $p['saq_price'] !== null && (!empty($p['promo']) || ($was !== null && $p['saq_price'] < $was - (float)conf('promo_baisse')));
        if ($promo) {
            $watch = (int)$b['liked'] === 1 || ((int)$b['liked'] !== -1 && (int)$b['threshold'] >= 0 && (int)$b['qty'] <= (int)$b['threshold']);
            if ($watch && (float)$b['promo_price'] !== (float)$p['saq_price']) {
                $promoSent[] = $b['name'];
                if (conf('notif_promo')) notify('🏷️ ' . $b['name'] . ' en promo', money($p['saq_price']) . ($was !== null && $was > $p['saq_price'] ? ' au lieu de ' . money($was) : '') . ' à la SAQ', '/b/' . $b['id']);
            }
            w('UPDATE bottles SET promo_price = ? WHERE id = ?', [$p['saq_price'], $b['id']]);
        } elseif ($b['promo_price'] !== null) {
            w('UPDATE bottles SET promo_price = NULL WHERE id = ?', [$b['id']]);
        }
        if ($p['saq_price'] !== null && ($last === null || abs($last - (float)$p['saq_price']) >= 0.005)) w('INSERT INTO price_history (saq_code, d, price, dispo) VALUES (?, CURDATE(), ?, ?) ON DUPLICATE KEY UPDATE price = VALUES(price), dispo = VALUES(dispo)', [$b['saq_code'], $p['saq_price'], $p['saq_dispo']]);
        if ($p['rating'] !== null) w('UPDATE bottles SET saq_rating = ?, saq_reviews = ? WHERE id = ?', [$p['rating']['pct'], $p['rating']['n'], $b['id']]);
        $ok++;
    } catch (Throwable $ex) {
        $errors[] = $b['name'];
        error_log('Tchin SAQ cron, ' . $b['name'] . ': ' . $ex->getMessage());
    }
    sleep(3);
}
w('INSERT INTO value_history SELECT CURDATE(), SUM((qty - 1 + COALESCE(level, 100) / 100) * COALESCE(saq_price, price_paid, 0)), SUM(qty * COALESCE(price_paid, saq_price, 0)) FROM bottles WHERE qty > 0 ON DUPLICATE KEY UPDATE saq_value = VALUES(saq_value), paid_value = VALUES(paid_value)');
if (!$dry) setting('saq_last_run', json_encode(['at' => date('Y-m-d H:i'), 'ok' => $ok, 'promos' => $promoSent, 'total' => count($rows), 'changes' => $changes, 'errors' => $errors], JSON_UNESCAPED_UNICODE));
if (!empty($markDone)) setting('saq_last_day', date('Y-m-d'));
// Alert when the SAQ stops answering for a large share of the bottles
if (conf('notif_alerte') && count($errors) > 0 && count($errors) >= ceil(count($rows) * (int)conf('alerte_pct') / 100)) {
    notify('⚠️ Tchin', count($errors) . ' bouteilles sans réponse de la SAQ. Le site a peut-être changé.', '/admin');
}

// Lexie suggests a cocktail with the oldest forgotten bottle
try {
    $o = conf('notif_lexie') ? q('SELECT id, name FROM bottles WHERE qty > 0 AND last_moved_at < NOW() - INTERVAL ' . (int)conf('oubliee_mois') . ' MONTH ORDER BY last_moved_at LIMIT 1')->fetch() : null;
    if ($o) {
        $res = lexie_reply([], 'Propose un seul cocktail qui utilise la bouteille « ' . $o['name'] . ' » (id ' . $o['id'] . '), faisable tout de suite avec ce que j\'ai.');
        $c = $res['cocktails'][0]['nom'] ?? null;
        if ($c) notify('🍸 ' . lexie_name() . ' propose', $c . ' avec ta ' . $o['name'], '/cocktails');
    }
} catch (Throwable $ex) {
    error_log('Tchin Lexie cron: ' . $ex->getMessage());
}

echo date('c') . ($dry ? ' [essai]' : '') . " SAQ : $ok / " . count($rows) . ', ' . count($changes) . ' changement(s)' . PHP_EOL;
