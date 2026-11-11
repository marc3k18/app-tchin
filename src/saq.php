<?php
declare(strict_types=1);

/** Trouve un code SAQ dans un lien, un texte partagé ou un code tapé. */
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

/** Lit une fiche produit SAQ. Retourne null si la fiche est introuvable. */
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

    $d = [];
    foreach ($x->query('//strong[@data-th]') as $n) {
        $k = trim(html_entity_decode($n->getAttribute('data-th'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $d[$k] = trim(preg_replace('/\s+/u', ' ', $n->textContent));
    }

    $crumbs = [];
    foreach ($x->query("//div[contains(@class,'breadcrumbs')]//li") as $li) {
        $t = trim(preg_replace('/\s+/u', ' ', $li->textContent));
        if ($t !== '') $crumbs[] = $t;
    }
    // Accueil > Produits > Spiritueux > Rhum > Rhum ambré > code
    $category = $crumbs[2] ?? null;
    $family = $crumbs[3] ?? null;
    if ($family !== null && preg_match('~^\d+$~', $family)) $family = null;

    $desc = $meta('og:description') ?? '';
    $subtype = trim(explode('.', $desc)[0] ?? '');
    $taste = null;
    if (preg_match('~Pastille de goût\s*:\s*(.+)$~u', $desc, $m)) $taste = trim($m[1]);

    $image = $meta('og:image');
    if ($image) {
        $image = preg_replace('~\?.*$~', '', $image) . '?optimize=high&fit=bounds&height=600&width=600&canvas=600:600&format=jpeg';
    }

    $price = $meta('product:price:amount');
    $avail = $meta('product:availability');

    // Chaque texte est coupé à la taille de sa colonne (MariaDB est en mode strict)
    return [
        'saq_code' => clip($d['Code SAQ'] ?? $code, 12),
        'name' => clip($title, 200),
        'category' => clip($category, 80),
        'family' => clip((($category === 'Vin' || $family === 'Vin') && preg_match('~^Vin (rouge|blanc|rosé|orange|de dessert)~u', $subtype, $vm)) ? 'Vin ' . $vm[1] : ($family ?: ($subtype ?: null)), 80),
        'subtype' => clip($subtype, 120),
        'taste' => clip($taste, 120),
        'format' => clip($d['Format'] ?? null, 40),
        'country' => clip($d['Pays'] ?? null, 80),
        'region' => clip($d['Région'] ?? null, 80),
        'alcohol' => clip($d["Degré d'alcool"] ?? null, 20),
        'color' => clip($d['Couleur'] ?? null, 40),
        'producer' => clip($d['Producteur'] ?? null, 160),
        'cup' => clip($d['Code CUP'] ?? null, 20),
        'description' => $desc ?: null,
        'image_url' => $image,
        'saq_price' => is_numeric($price) ? (float)$price : null,
        'promo' => $promo, 'saq_dispo' => $avail === 'in stock' ? 'En stock' : ($avail ? 'Rupture' : null),
    ];
}

/** Télécharge la photo de la bouteille et retourne le nom du fichier local. */
function saq_save_photo(string $url, string $code): ?string
{
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    if ($host !== 'www.saq.com' && !str_ends_with($host, '.saq.com')) return null;
    $r = http_request($url, ['timeout' => 20]);
    if ($r['code'] !== 200 || !$r['body'] || strlen($r['body']) > 5_000_000) return null;
    $info = @getimagesizefromstring($r['body']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) return null;
    if ($info[0] * $info[1] > 12_000_000) return null;   // au-delà, l'image décodée dépasse la mémoire PHP
    $file = preg_replace('~[^0-9]~', '', $code) . '.jpg';
    if (!is_dir(PHOTO_DIR)) mkdir(PHOTO_DIR, 0750, true);
    $img = @imagecreatefromstring($r['body']);
    if (!$img) return null;
    imagejpeg($img, PHOTO_DIR . '/' . $file, 85);
    imagedestroy($img);
    return $file;
}

/** Note des clients SAQ : ['pct' => 0-100, 'n' => nombre d'avis] ou null. */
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

/** Enregistre la note SAQ d'une bouteille. */
function saq_rating_save(int $id, string $code): void
{
    $r = saq_rating($code);
    if ($r !== null) q('UPDATE bottles SET saq_rating = ?, saq_reviews = ? WHERE id = ?', [$r['pct'], $r['n'], $id]);
}
