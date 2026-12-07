<?php
declare(strict_types=1);

/** Finds a SAQ product code in a link, shared text or a typed code. */
function saq_code_from(string $s): ?string
{
    if (preg_match('~saq\.com/(?:fr|en)/(?:[^\s/?#]+/)*?(\d{3,9})(?:[/?#\s]|$)~i', $s, $m)) return $m[1];
    if (preg_match('~^\s*(\d{3,9})\s*$~', $s, $m)) return $m[1];
    if (preg_match('~\b(\d{5,9})\b~', $s, $m)) return $m[1];
    return null;
}

function saq_url(string $code): string
{
    return 'https://www.saq.com/fr/' . rawurlencode($code);
}

/**
 * Product details from the SAQ GraphQL API (since late 2026, the product page no longer
 * contains the "Infos détaillées" table: it is loaded by JavaScript).
 * Returns ['attrs' => [code => value], 'cats' => [[name, level], ...]] or null.
 */
function saq_details(string $code): ?array
{
    $r = http_request('https://www.saq.com/graphql', [
        'headers' => ['Store: fr'],
        'json' => [
            'query' => 'query ($s: String!) { products(filter: { sku: { eq: $s } }) { items { sku categories { name level }'
                . ' custom_attributesV2 { items { code ... on AttributeValue { value } ... on AttributeSelectedOptions { selected_options { label } } } } } } }',
            'variables' => ['s' => $code],
        ],
        'timeout' => 15,
    ]);
    $j = json_decode((string)$r['body'], true);
    foreach ($j['data']['products']['items'] ?? [] as $it) {
        if ((string)($it['sku'] ?? '') !== $code) continue;
        $attrs = [];
        foreach ($it['custom_attributesV2']['items'] ?? [] as $a) {
            $v = $a['value'] ?? implode(',', array_map(fn($o) => (string)($o['label'] ?? ''), $a['selected_options'] ?? []));
            $v = trim(html_entity_decode((string)$v, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($v !== '') $attrs[(string)$a['code']] = $v;
        }
        $cats = [];
        foreach ($it['categories'] ?? [] as $c) $cats[] = [trim((string)($c['name'] ?? '')), (int)($c['level'] ?? 0)];
        return ['attrs' => $attrs, 'cats' => $cats];
    }
    return null;
}

/** Main category path: Produits > Spiritueux > Liqueur et Crème > ... (without Produits). */
function saq_cat_path(array $cats): array
{
    $path = []; $lvl = null;
    foreach ($cats as [$name, $level]) {
        if ($lvl === null) { if ($name === 'Produits' && $level === 2) $lvl = 2; continue; }
        if ($level !== $lvl + 1) break;
        $path[] = $name; $lvl = $level;
    }
    return $path;
}

/** 750 -> "750 ml", 1140 -> "1,14 L" (as the SAQ used to display it). */
function saq_format_ml(?string $ml): ?string
{
    if ($ml === null || !is_numeric($ml) || (float)$ml <= 0) return null;
    $ml = (float)$ml;
    if ($ml < 1000) return rtrim(rtrim(number_format($ml, 1, ',', ''), '0'), ',') . ' ml';
    return rtrim(rtrim(number_format($ml / 1000, 3, ',', ''), '0'), ',') . ' L';
}

/** 15.700000 -> "15,7 %". */
function saq_alcohol(?string $v): ?string
{
    if ($v === null || !is_numeric($v)) return null;
    return rtrim(rtrim(number_format((float)$v, 2, ',', ''), '0'), ',') . ' %';
}

/** Product barcodes, newest first. The SAQ returns them as {'1999-09-25':'05013626111291', ...}. */
function saq_cups(?string $v): array
{
    if (!$v || !preg_match_all("~'([0-9-]+)'\s*:\s*'(\d{6,14})'~", $v, $m, PREG_SET_ORDER)) return [];
    usort($m, fn($a, $b) => strcmp($b[1], $a[1]));
    return array_values(array_unique(array_map(fn($x) => $x[2], $m)));
}

/** Reads a SAQ product page. Returns null when the product does not exist. */
function saq_fetch(string $code): ?array
{
    $r = http_request(saq_url($code), ['timeout' => 20]);
    if ($r['code'] !== 200 || !$r['body']) return null;

    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="utf-8"?>' . $r['body'], LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
    $x = new DOMXPath($dom);

    $meta = function (string $p) use ($x): ?string {
        $n = $x->query("//meta[@property='$p']")->item(0);
        return $n ? trim(html_entity_decode($n->getAttribute('content'), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : null;
    };

    $title = $meta('og:title');
    if (!$title) return null;
    $promo = (bool)preg_match('~(^|\|)\s*EN PROMOTION\s*\|~iu', $title);
    $title = trim(preg_replace('~^(\s*(VENTE FINALE|NOUVEAUTÉ|EN PROMOTION)\s*\|\s*)+~iu', '', $title));

    // Details from the API; if it does not answer, the bottle is still created with its name, price and photo.
    $det = saq_details($code) ?? ['attrs' => [], 'cats' => []];
    $a = $det['attrs'];
    $path = saq_cat_path($det['cats']);
    $category = $path[0] ?? null;
    $family = $path[1] ?? null;

    $desc = $meta('og:description') ?? '';
    $subtype = trim(explode('.', $desc)[0] ?? '') ?: ($a['identite_produit'] ?? '');
    $taste = $a['pastille_gout'] ?? null;
    if (!$taste && preg_match('~Pastille de goût\s*:\s*(.+)$~u', $desc, $m)) $taste = trim($m[1]);

    $image = $meta('og:image');
    if ($image) {
        $image = preg_replace('~\?.*$~', '', $image) . '?optimize=high&fit=bounds&height=600&width=600&canvas=600:600&format=jpeg';
    }

    $price = $meta('product:price:amount');
    $avail = $meta('product:availability');
    $cups = saq_cups($a['cup'] ?? null);
    $region = implode(', ', array_filter([$a['region_origine'] ?? null, $a['sous_region_origine_1'] ?? null]));

    // Each text is cut to its column size (MariaDB runs in strict mode)
    return [
        'saq_code' => clip($code, 12),
        'name' => clip($title, 200),
        'category' => clip($category, 80),
        'family' => clip((($category === 'Vin' || $family === 'Vin') && preg_match('~^Vin (rouge|blanc|rosé|orange|de dessert)~u', $subtype, $vm)) ? 'Vin ' . $vm[1] : ($family ?: ($subtype ?: null)), 80),
        'subtype' => clip($subtype, 120),
        'taste' => clip($taste, 120),
        'format' => clip(saq_format_ml($a['format_contenant_ml'] ?? null), 40),
        'country' => clip($a['pays_origine'] ?? null, 80),
        'region' => clip($region, 80),
        'alcohol' => clip(saq_alcohol($a['pourcentage_alcool_par_volume'] ?? null), 20),
        'color' => clip($a['couleur'] ?? null, 40),
        'producer' => clip($a['nom_producteur'] ?? null, 160),
        'cup' => clip($cups[0] ?? null, 20),
        'cups' => $cups,
        'description' => $desc ?: null,
        'image_url' => $image,
        'saq_price' => is_numeric($price) ? (float)$price : null,
        'promo' => $promo, 'saq_dispo' => $avail === 'in stock' ? 'En stock' : ($avail ? 'Rupture' : null),
    ];
}

/** Downloads the bottle photo and returns the local file name. */
function saq_save_photo(string $url, string $code): ?string
{
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    if ($host !== 'www.saq.com' && !str_ends_with($host, '.saq.com')) return null;
    $r = http_request($url, ['timeout' => 20]);
    if ($r['code'] !== 200 || !$r['body'] || strlen($r['body']) > 5_000_000) return null;
    $info = @getimagesizefromstring($r['body']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) return null;
    if ($info[0] * $info[1] > 12_000_000) return null;   // beyond that, the decoded image exceeds PHP's memory limit
    $file = preg_replace('~[^0-9]~', '', $code) . '.jpg';
    if (!is_dir(PHOTO_DIR)) mkdir(PHOTO_DIR, 0750, true);
    $img = @imagecreatefromstring($r['body']);
    if (!$img) return null;
    imagejpeg($img, PHOTO_DIR . '/' . $file, 85);
    imagedestroy($img);
    return $file;
}

/** SAQ customer rating: ['pct' => 0-100, 'n' => number of reviews] or null. */
function saq_rating(string $code): ?array
{
    $r = http_request('https://www.saq.com/graphql', [
        'headers' => ['Store: fr'],
        'json' => ['query' => 'query($q:String!){products(search:$q,pageSize:3){items{sku rating_summary review_count}}}', 'variables' => ['q' => $code]],
        'timeout' => 15,
    ]);
    $j = json_decode((string)$r['body'], true);
    foreach ($j['data']['products']['items'] ?? [] as $it) {
        if ((string)($it['sku'] ?? '') === $code) {
            $n = (int)($it['review_count'] ?? 0);
            return ['pct' => $n > 0 ? (int)round((float)$it['rating_summary']) : null, 'n' => $n];
        }
    }
    return null;
}

/** Saves the SAQ rating of a bottle. */
function saq_rating_save(int $id, string $code): void
{
    $r = saq_rating($code);
    if ($r !== null) q('UPDATE bottles SET saq_rating = ?, saq_reviews = ? WHERE id = ?', [$r['pct'], $r['n'], $id]);
}
