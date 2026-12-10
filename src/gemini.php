<?php
declare(strict_types=1);

/** Gemini model used when none is saved in the settings. */
const GEMINI_DEFAULT_MODEL = 'gemini-3.5-flash';

function gemini_json(string $prompt, array $schema, float $temperature = 0.8): ?array
{
    $model = cfg('gemini_model', 'GEMINI_MODEL', GEMINI_DEFAULT_MODEL);
    $r = http_request("https://generativelanguage.googleapis.com/v1beta/models/$model:generateContent", [
        'headers' => ['x-goog-api-key: ' . cfg('gemini_key', 'GEMINI_API_KEY')],
        'json' => [
            'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'responseSchema' => $schema,
                'temperature' => $temperature,
            ],
        ],
        'timeout' => 60,
    ]);
    if ($r['code'] !== 200) {
        error_log('Tchin Gemini HTTP ' . $r['code'] . ' ' . substr((string)$r['body'], 0, 300));
        return null;
    }
    $j = json_decode((string)$r['body'], true);
    $t = $j['candidates'][0]['content']['parts'][0]['text'] ?? null;
    $out = $t ? json_decode($t, true) : null;
    return is_array($out) ? $out : null;
}

function cocktail_schema(): array
{
    $ingredient = [
        'type' => 'OBJECT',
        'properties' => [
            'nom' => ['type' => 'STRING'],
            'quantite' => ['type' => 'STRING'],
            'source' => ['type' => 'STRING', 'enum' => ['bar', 'cuisine', 'manque']],
            'bouteille_id' => ['type' => 'INTEGER', 'nullable' => true],
        ],
        'required' => ['nom', 'quantite', 'source'],
    ];
    return [
        'type' => 'OBJECT',
        'properties' => [
            'cocktails' => [
                'type' => 'ARRAY',
                'items' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'nom' => ['type' => 'STRING'],
                        'description' => ['type' => 'STRING'],
                        'verre' => ['type' => 'STRING'],
                        'garniture' => ['type' => 'STRING'],
                        'ingredients' => ['type' => 'ARRAY', 'items' => $ingredient],
                        'etapes' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                    ],
                    'required' => ['nom', 'description', 'ingredients', 'etapes'],
                ],
            ],
            'achats' => [
                'type' => 'ARRAY',
                'items' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'nom' => ['type' => 'STRING'],
                        'raison' => ['type' => 'STRING'],
                    ],
                    'required' => ['nom', 'raison'],
                ],
            ],
        ],
        'required' => ['cocktails'],
    ];
}

/** The array items of $v that pass $keep (all arrays by default), re-indexed. Anything else from Gemini becomes []. */
function list_of(mixed $v, ?callable $keep = null): array
{
    return array_values(array_filter(is_array($v) ? $v : [], $keep ?? 'is_array'));
}

/** Guard: a bottle referenced by a recipe must really be in stock.
 * The recipe keys (nom, bouteille_id, source, manque, achats...) are French on purpose: recipes are stored as JSON in the database. */
function cocktails_verify(array $res, array $stock): array
{
    $res['cocktails'] = list_of($res['cocktails'] ?? null);
    foreach ($res['cocktails'] as &$c) {
        $missing = 0;
        $c['ingredients'] = list_of($c['ingredients'] ?? null);
        foreach ($c['ingredients'] as &$i) {
            if (($i['source'] ?? '') === 'bar') {
                $id = (int)($i['bouteille_id'] ?? 0);
                if (!isset($stock[$id])) { $i['source'] = 'manque'; $i['bouteille_id'] = null; }
                else $i['bouteille'] = $stock[$id]['name'];
            }
            if (($i['source'] ?? '') === 'manque' && preg_match('~^(eau|glace|glaçons?)\\b~iu', trim((string)($i['nom'] ?? '')))) $i['source'] = 'cuisine';
            if (($i['source'] ?? '') === 'manque') $missing++;
        }
        unset($i);
        $c['manque'] = $missing;
    }
    unset($c);
    $res['achats'] = list_of($res['achats'] ?? null, fn($a) => is_array($a) && isset($a['nom'], $a['raison']));
    return $res;
}
