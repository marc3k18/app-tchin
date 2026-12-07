<?php
declare(strict_types=1);

/* Lexie, the bartender: conversation with Gemini. */

const LEXIE_BUDGET = 45;       // total seconds for all attempts (Cloudflare cuts at 100 s)
const LEXIE_ATTEMPT_MIN = 8;   // don't start an attempt with less time left than this

function lexie_name(): string
{
    return setting('barmaide_nom') ?: 'Lexie';
}

/** Time of day according to the hours set in the admin page.
 * Returns [period for Gemini, {QUAND} for the greeting]. */
function lexie_period(): array
{
    $h = (int)date('G');
    [$hp, $hd, $ha, $hs] = [(int)conf('heure_party_fin'), (int)conf('heure_dejeuner'), (int)conf('heure_aprem'), (int)conf('heure_soir')];
    return match (true) {
        $h < $hp => ['en plein party, la soirée continue', 'pour continuer la soirée'],
        $h < $hd => ['fin de nuit, on ralentit : doux, digestif ou sans alcool', 'cette nuit'],
        $h < $ha => ['le déjeuner : brunch, mimosa, café arrangé, ou sans alcool', 'ce matin'],
        $h < $hs => ['l\'après-midi : léger et rafraîchissant', $h < 14 ? 'ce midi' : 'cet après-midi'],
        default => ['la soirée, l\'heure de l\'apéro et des cocktails', 'ce soir'],
    };
}

function lexie_context(): array
{
    $bottles = q('SELECT id, name, family, subtype, taste, alcohol, qty, liked FROM bottles WHERE qty > 0 ORDER BY family, name')->fetchAll();
    $pantry = array_values(array_filter(array_map('trim', explode("\n", setting('pantry')))));
    $bar = [];
    foreach ($bottles as $b) {
        $bar[] = sprintf('- id %d : %s (%s%s%s) x%d%s', $b['id'], $b['name'], $b['subtype'] ?: $b['family'], $b['taste'] ? ', ' . $b['taste'] : '',
            $b['alcohol'] ? ', ' . $b['alcohol'] : '', $b['qty'], (int)$b['liked'] === 1 ? ' [aimée]' : ((int)$b['liked'] === -1 ? ' [pas aimée, à éviter]' : ''));
    }
    $dry = q('SELECT name FROM bottles WHERE qty <= 0 ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
    $cup = q('SELECT title FROM recipes WHERE liked = 1 ORDER BY id DESC LIMIT ' . (int)conf('lexie_gouts'))->fetchAll(PDO::FETCH_COLUMN);
    $cdown = q('SELECT title FROM recipes WHERE liked = -1 ORDER BY id DESC LIMIT ' . (int)conf('lexie_gouts'))->fetchAll(PDO::FETCH_COLUMN);
    $txt = "Bouteilles au bar :\n" . ($bar ? implode("\n", $bar) : '(aucune)')
        . "\n\nÀ sec (finies) : " . ($dry ? implode(', ', $dry) : 'rien')
        . "\nCuisine : " . ($pantry ? implode(', ', $pantry) : 'rien') . ", eau, glace"
        . "\nCocktails aimés : " . ($cup ? implode(', ', $cup) : 'aucun encore')
        . "\nCocktails pas aimés (ne pas reproposer) : " . ($cdown ? implode(', ', $cdown) : 'aucun');
    return [$txt, array_column($bottles, null, 'id')];
}

function lexie_schema(): array
{
    $s = cocktail_schema();
    $s['properties'] = ['message' => ['type' => 'STRING']] + $s['properties'];
    $s['required'] = ['message', 'cocktails'];
    return $s;
}

/** Returns ['message' => ..., 'cocktails' => [...], 'achats' => [...]] or null. */
function lexie_reply(array $history, string $msg, bool $onlyStock = false, bool $guest = false): ?array
{
    $name = lexie_name();
    [$ctx, $stock] = lexie_context();
    // A few randomly picked bottles to vary the suggestions
    $pool = array_values(array_filter($stock, fn($b) => (int)$b['liked'] !== -1));
    shuffle($pool);
    $featured = implode(', ', array_map(fn($b) => $b['name'], array_slice($pool, 0, (int)conf('lexie_vedettes')))) ?: 'ce qu\'il y a au bar';
    $dayNames = ['Monday' => 'lundi', 'Tuesday' => 'mardi', 'Wednesday' => 'mercredi', 'Thursday' => 'jeudi', 'Friday' => 'vendredi', 'Saturday' => 'samedi', 'Sunday' => 'dimanche'];
    $monthNames = [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    // Times of day: until 3 a.m., it is still the previous evening
    $h = (int)date('G');
    $hp = (int)conf('heure_party_fin');
    $day = $h < $hp ? 'la nuit de ' . $dayNames[date('l', strtotime('-1 day'))] . ' à ' . $dayNames[date('l')] : $dayNames[date('l')];
    [$period, $when] = lexie_period();
    $moment = $day . ', ' . $h . ' h, ' . $monthNames[(int)date('n')] . ' (' . $period . ')';
    $usager = $guest ? '' : user_display();
    $owner = (string)(q('SELECT COALESCE(NULLIF(display_name, ""), username) FROM users WHERE is_admin = 1 ORDER BY id LIMIT 1')->fetchColumn() ?: $usager);
    if ($guest) $usager = $owner;
    if ($usager === '') $usager = $owner;   // cron: no session, use the owner
    $system = conf_fill((string)conf('lexie_instructions'), ['NOM' => $name, 'USAGER' => $usager, 'MOMENT' => $moment, 'QUAND' => $when, 'VEDETTE' => $featured, 'DONNEES' => $ctx]);
    if (!$guest) {
        $g = user()['gender'] ?? 'h';
        $system .= "\n\n" . $usager . ($g === 'f' ? ' est une femme : accorde au féminin quand tu parles d\'elle ou à elle.' : ($g === 'x' ? ' préfère un langage neutre : évite d\'accorder au masculin ou au féminin quand tu parles de cette personne.' : ' est un homme.'));
    }
    if ($guest) {
        $system .= "\n\nATTENTION : la personne devant toi n'est PAS $owner. C'est un invité ou une invitée de $owner, venu à son bar. "
            . "Ne l'appelle jamais $owner et ne présume pas son nom ni son genre (si la personne se présente, utilise son prénom). Tu la tutoies comme au comptoir. "
            . "Tu sers à boire avec les bouteilles de $owner et tu peux en parler (« $owner a un super Taylor 20 ans… »).";
    }
    if ($onlyStock) {
        $system .= "\n\nMODE « SEULEMENT CE QUE J'AI » ACTIVÉ : chaque recette doit être faisable tout de suite avec les bouteilles au bar et la cuisine (plus eau et glace). "
            . "Aucun ingrédient avec la source \"manque\". Si c'est impossible pour ce qu'il demande, dis-le gentiment dans \"message\" et propose ce qui s'en approche le plus avec ce qu'il a. "
            . "Exception : s'il demande quoi acheter, tu peux remplir \"achats\".";
    }
    if (!$onlyStock) {
        $system .= "\n\nMODE LIBRE (« seulement ce que j'ai » désactivé) : quand il demande une recette précise, "
            . "un classique ou « la vraie recette », donne la recette originale fidèle avec ses vrais ingrédients "
            . "et quantités, même s'il lui en manque (source \"manque\"). Ensuite, tu peux proposer en une phrase "
            . "une version adaptée à son bar. Quand il ne demande rien de précis, continue de privilégier ses bouteilles.";
    }

    $contents = [];
    foreach (array_slice($history, -(int)conf('lexie_memoire')) as $h) {
        $contents[] = ['role' => $h['role'] === 'user' ? 'user' : 'model', 'parts' => [['text' => (string)$h['text']]]];
    }
    $contents[] = ['role' => 'user', 'parts' => [['text' => $msg]]];

    // Plan B: if the main model is overloaded or too slow, fall back to the lightweight model
    $clean = fn(string $m): string => (string)preg_replace('~[^a-z0-9.\-]~', '', strtolower(trim($m)));   // goes into the API URL
    $models = array_values(array_unique(array_filter([$clean(cfg('gemini_model', 'GEMINI_MODEL', GEMINI_DEFAULT_MODEL)), $clean((string)conf('gemini_fallback'))])));
    // Total budget: all attempts, across all models, fit within LEXIE_BUDGET seconds.
    $deadline = microtime(true) + LEXIE_BUDGET;
    $r = ['code' => 0, 'body' => null];
    foreach ($models as $n => $model) {
        $gc = ['responseMimeType' => 'application/json', 'responseSchema' => lexie_schema(), 'temperature' => (float)conf('lexie_temperature')];
        if (!str_contains($model, 'lite')) $gc['thinkingConfig'] = ['thinkingLevel' => 'low'];
        // 2nd attempt on the same model if Google is overloaded (not if the timeout expired)
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $left = (int)floor($deadline - microtime(true));
            if ($left < LEXIE_ATTEMPT_MIN) { error_log("Tchin Lexie: " . LEXIE_BUDGET . " s budget spent before $model attempt $attempt"); break 2; }
            $r = http_request("https://generativelanguage.googleapis.com/v1beta/models/$model:generateContent", [
                'headers' => ['x-goog-api-key: ' . cfg('gemini_key', 'GEMINI_API_KEY')],
                'json' => ['systemInstruction' => ['parts' => [['text' => $system]]], 'contents' => $contents, 'generationConfig' => $gc],
                'timeout' => min($left, $n === 0 && count($models) > 1 ? (int)conf('gemini_delai') : 40),
            ]);
            if ($r['code'] === 200) break 2;
            error_log("Tchin Lexie $model attempt $attempt HTTP " . $r['code'] . ' ' . substr((string)$r['body'], 0, 200));
            if ($attempt === 1 && in_array($r['code'], [429, 500, 503], true) && $deadline - microtime(true) >= LEXIE_ATTEMPT_MIN + 2) { sleep(2); continue; }
            break;
        }
    }
    if ($r['code'] !== 200) return null;
    $j = json_decode((string)$r['body'], true);
    $res = json_decode((string)($j['candidates'][0]['content']['parts'][0]['text'] ?? ''), true);
    if (!is_array($res) || !isset($res['message'])) return null;

    $res = cocktails_verify($res, $stock);
    // Stock-mode guard: drop recipes that require buying something
    if ($onlyStock) $res['cocktails'] = array_values(array_filter($res['cocktails'], fn($c) => (int)($c['manque'] ?? 0) === 0));
    return $res;
}

function lexie_bubble(string $text, bool $small = false): string
{
    return '<div class="msg lexie' . ($small ? ' small-av' : '') . '"><img class="av" src="/barmaide-img?v=' . e(setting('barmaide_v') ?: '1') . '" alt="">'
        . '<div><div class="who">' . e(lexie_name()) . '<button type="button" class="speak" aria-label="Écouter">' . icon('speaker', 18) . '</button></div><div class="bubble">' . nl2br(e($text)) . '</div></div></div>';
}

function me_bubble(string $text): string
{
    return '<div class="msg me"><div class="bubble">' . nl2br(e($text)) . '</div></div>';
}

function lexie_reply_html(array $res): string
{
    $h = lexie_bubble($res['message'], true);
    if (!empty($res['achats'])) {
        $h .= '<div class="card achats"><h3>' . icon('cart', 18) . ' À acheter</h3><ul>';
        foreach ($res['achats'] as $a) $h .= '<li><b>' . e($a['nom']) . '</b> : ' . e($a['raison']) . '</li>';
        $h .= '</ul></div>';
    }
    foreach ($res['cocktails'] as $c) $h .= cocktail_card($c);
    return $h;
}
