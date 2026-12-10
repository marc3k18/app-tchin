<?php
declare(strict_types=1);

/* Scanner and search: both go through the SAQ search (no AI). */

function cup_norm(string $c): string
{
    return ltrim((string)preg_replace('~\D~', '', $c), '0');
}

function cup_find_local(string $code): ?array
{
    $n = cup_norm($code);
    if ($n === '') return null;
    return q("SELECT id, name, qty, format, image FROM bottles WHERE TRIM(LEADING '0' FROM cup) = ? LIMIT 1", [$n])->fetch() ?: null;
}

/** Searches the SAQ catalogue. Returns [['code' => ..., 'name' => ...], ...].
 * $cups: also return each product's barcodes (['cups' => [...]]), in the same request. */
function saq_search(string $text, int $max = 10, bool $cups = false): array
{
    $text = trim(mb_substr($text, 0, 80));
    if ($text === '') return [];
    $r = http_request('https://www.saq.com/graphql', [
        'headers' => ['Store: fr'],
        'json' => [
            'query' => 'query ($q: String!, $n: Int!) { products(search: $q, pageSize: $n) { items { sku name'
                . ($cups ? ' custom_attributesV2 { items { code ... on AttributeValue { value } } }' : '') . ' } } }',
            'variables' => ['q' => $text, 'n' => $max],
        ],
        'timeout' => 15,
    ]);
    $j = json_decode((string)$r['body'], true);
    $out = [];
    foreach ($j['data']['products']['items'] ?? [] as $it) {
        if (preg_match('~^\d{3,9}$~', (string)($it['sku'] ?? ''))) {
            $hit = ['code' => $it['sku'], 'name' => html_entity_decode((string)$it['name'], ENT_QUOTES, 'UTF-8')];
            if ($cups) {
                $cup = array_values(array_filter($it['custom_attributesV2']['items'] ?? [], fn($a) => ($a['code'] ?? '') === 'cup'))[0]['value'] ?? null;
                $hit['cups'] = saq_cups(is_string($cup) ? $cup : null);
            }
            $out[] = $hit;
        }
    }
    return $out;
}

/** Finds the SAQ product for a barcode. The search returns each hit's barcodes, so only the chosen product's page is fetched
 * (1 or 2 searches and 1 page, instead of up to 6 pages and 6 API calls). */
function cup_find_saq(string $code): ?array
{
    $n = cup_norm($code);
    if (strlen($n) < 6) return null;
    $pick = null;
    foreach ([str_pad($n, 14, '0', STR_PAD_LEFT), $n] as $try) {
        $hits = saq_search($try, 3, true);
        // A SAQ product can have several barcodes (old and new): the one whose list holds the scanned code wins.
        foreach ($hits as $hit) {
            foreach ($hit['cups'] as $c) if (cup_norm($c) === $n) { $pick = $hit; break 3; }
        }
        // Otherwise trust the first result of the code search (the SAQ does not always list every barcode).
        if ($hits) { $pick = $hits[0]; break; }
    }
    $p = $pick ? saq_fetch($pick['code']) : null;
    if (!$p) return null;
    $p['cup'] = $n;   // keep the scanned barcode
    return $p;
}
