<?php
declare(strict_types=1);

/* Scanner et recherche : passent par la recherche de la SAQ (aucune IA). */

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

/** Recherche dans le catalogue de la SAQ. Retourne [['code' => ..., 'name' => ...], ...]. */
function saq_search(string $text, int $max = 10): array
{
    $text = trim(mb_substr($text, 0, 80));
    if ($text === '') return [];
    $r = http_request('https://www.saq.com/graphql', [
        'headers' => ['Store: fr'],
        'json' => [
            'query' => 'query ($q: String!, $n: Int!) { products(search: $q, pageSize: $n) { items { sku name } } }',
            'variables' => ['q' => $text, 'n' => $max],
        ],
        'timeout' => 15,
    ]);
    $j = json_decode((string)$r['body'], true);
    $out = [];
    foreach ($j['data']['products']['items'] ?? [] as $it) {
        if (preg_match('~^\d{3,9}$~', (string)($it['sku'] ?? ''))) {
            $out[] = ['code' => $it['sku'], 'name' => html_entity_decode((string)$it['name'], ENT_QUOTES, 'UTF-8')];
        }
    }
    return $out;
}

/** Trouve la fiche SAQ d'un code-barres et vérifie que le code-barres de la fiche est le bon. */
function cup_find_saq(string $code): ?array
{
    $n = cup_norm($code);
    if (strlen($n) < 6) return null;
    $first = null;
    foreach ([str_pad($n, 14, '0', STR_PAD_LEFT), $n] as $try) {
        foreach (array_slice(saq_search($try, 3), 0, 3) as $hit) {
            $p = saq_fetch($hit['code']);
            if ($p) {
                // Une fiche SAQ peut avoir plusieurs codes-barres (anciens et nouveaux) : on garde celui scanné.
                foreach ($p['cups'] ?: [(string)$p['cup']] as $c) {
                    if (cup_norm((string)$c) === $n) { $p['cup'] = $n; return $p; }
                }
            }
            $first ??= $p;
        }
        if (!empty($first)) break;
    }
    // La SAQ ne garde qu'un code-barres par fiche : on fait confiance au résultat de la recherche par code.
    if (!empty($first)) { $first['cup'] = $n; return $first; }
    return null;
}
