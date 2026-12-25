<?php
declare(strict_types=1);

/* Read-only inventory API, for outside tools such as a Home Assistant voice assistant.
 * Enabled by API_TOKEN in the environment file (at least 32 characters); without it the route answers 404.
 * The caller sends the token in an "Authorization: Bearer <token>" header. No session, no cookie, no write. */

/** Requests per hour, all callers together (a Home Assistant integration polls every few minutes). */
const API_HOURLY_LIMIT = 600;

/** The configured API token, or null when the API is off (missing or too short to be safe). */
function api_token(): ?string
{
    $t = (string)env('API_TOKEN', '');
    return strlen($t) >= 32 ? $t : null;
}

/** True when this IP sent too many wrong tokens lately (same limits as logins, counted apart: user "api"). */
function api_locked(): bool
{
    return (int)q('SELECT COUNT(*) FROM login_attempts WHERE ok = 0 AND username = ? AND ip = ? AND at > NOW() - INTERVAL ' . LOCK_MINUTES . ' MINUTE',
        [API_LOG_USER, client_ip()])->fetchColumn() >= MAX_ATTEMPTS;
}

/** True if the request's Authorization header carries the API token. */
function api_authorized(string $token, string $header): bool
{
    return preg_match('~^Bearer\s+(\S+)\s*$~i', $header, $m) === 1 && hash_equals($token, $m[1]);
}

/** One bottle for the API: typed values, empty fields left out, derived flags added. */
function api_bottle(array $b, bool $toTaste, bool $toBuy): array
{
    $num = fn($v) => $v === null || $v === '' ? null : (float)$v;
    $int = fn($v) => $v === null || $v === '' ? null : (int)$v;
    $qty = (int)$b['qty'];
    $threshold = (int)$b['threshold'];
    $out = [
        'id' => (int)$b['id'],
        'name' => $b['name'],
        'category' => $b['category'],
        'family' => $b['family'],
        'subtype' => $b['subtype'],
        'taste_tag' => $b['taste'],
        'format' => $b['format'],
        'alcohol' => $b['alcohol'],
        'color' => $b['color'],
        'country' => $b['country'],
        'region' => $b['region'],
        'producer' => $b['producer'],
        'aromas' => $b['aromas'],
        'description' => $b['description'],
        'qty' => $qty,
        'restock_at' => $threshold >= 0 ? $threshold : null,
        'to_buy' => $toBuy,
        'opened_level_pct' => $int($b['level']),
        'opened_on' => $b['opened_at'],
        'to_taste' => $toTaste,
        'price_paid' => $num($b['price_paid']),
        'saq_price' => $num($b['saq_price']),
        'saq_promo_price' => $num($b['promo_price']),
        'saq_availability' => $b['saq_dispo'],
        'saq_checked_at' => $b['saq_checked_at'],
        'saq_code' => $b['saq_code'],
        'saq_rating_pct' => $int($b['saq_rating']),
        'saq_reviews' => $int($b['saq_reviews']),
        'my_rating' => $int($b['rating']),
        'liked' => match ((int)$b['liked']) { 1 => true, -1 => false, default => null },
        'notes' => $b['notes'],
        'last_moved_at' => $b['last_moved_at'],
        'added_at' => $b['created_at'],
        'url' => rtrim((string)env('APP_URL', ''), '/') . '/b/' . (int)$b['id'],
    ];
    return array_filter($out, fn($v) => $v !== null && $v !== '');
}

/** The whole inventory: a summary, then every bottle (in stock first). Pass $inStock to leave out finished bottles. */
function api_inventory(bool $inStock = false): array
{
    $rows = q('SELECT * FROM bottles' . ($inStock ? ' WHERE qty > 0' : '') . ' ORDER BY qty <= 0, category, family, name')->fetchAll();
    $toBuy = array_flip(q('SELECT b.id FROM bottles b WHERE ' . TO_BUY_SQL)->fetchAll(PDO::FETCH_COLUMN));
    $bottles = array_map(fn($b) => api_bottle($b, is_to_taste($b), isset($toBuy[$b['id']])), $rows);
    // value_saq: same formula as the bar header (an opened bottle counts for its remaining level). value_paid: as in Stats.
    $t = q('SELECT COALESCE(SUM(qty), 0) units,
            COALESCE(SUM((qty - 1 + COALESCE(level, 100) / 100) * COALESCE(saq_price, price_paid, 0)), 0) value,
            COALESCE(SUM(qty * COALESCE(price_paid, saq_price, 0)), 0) paid
        FROM bottles WHERE qty > 0')->fetch();
    return [
        'app' => 'Tchin ' . APP_VERSION,
        'generated_at' => date('c'),
        'currency' => 'CAD',
        'summary' => [
            'bottles' => count($rows),
            'in_stock' => count(array_filter($rows, fn($b) => (int)$b['qty'] > 0)),
            'units' => (int)$t['units'],
            'value_saq' => round((float)$t['value'], 2),
            'value_paid' => round((float)$t['paid'], 2),
            'to_buy' => count(array_filter($bottles, fn($b) => $b['to_buy'])),
        ],
        'bottles' => $bottles,
    ];
}
