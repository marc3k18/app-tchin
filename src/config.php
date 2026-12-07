<?php
declare(strict_types=1);

/* Settings editable in the admin page.
 * Each setting: type, default, label, help (the "?" bubble), and bounds when needed.
 * Types: int, float, bool, text, textarea, time, jour (day of the week).
 * Keys and labels are stored/displayed as-is: keys are persisted in the settings table, labels are French UI text. */

function conf_defs(): array
{
    static $d = null;
    if ($d !== null) return $d;
    $kitchen = "Agrumes : Citron, Lime, Orange, Pamplemousse, Clémentine, Jus de citron, Jus de lime\n"
        . "Fruits : Ananas, Fraises, Framboises, Bleuets, Mûres, Pêches, Mangue, Fruit de la passion, Banane, Pomme, Poire, Melon d'eau, Concombre, Canneberges\n"
        . "Garnitures : Cerises au marasquin, Olives, Oignons à cocktail, Zeste d'orange, Sucre à rebord, Sel à rebord, Tajín, Céleri\n"
        . "Sucres et sirops : Sucre, Sucre glace, Cassonade, Sirop simple, Sirop d'érable, Miel, Sirop d'agave, Grenadine, Sirop d'orgeat, Sirop de vanille, Sirop de caramel, Sirop de cassis, Sirop de framboise, Sirop de gingembre, Sirop au chocolat\n"
        . "Sodas et eaux : Soda club, Eau pétillante, Tonic, Soda gingembre, Bière de gingembre, Cola, Sprite, 7up, Limonade, Red Bull, Bière\n"
        . "Jus : Jus d'orange, Jus de pamplemousse, Jus de canneberge, Jus d'ananas, Jus de pomme, Jus de tomate, Clamato, Jus de mangue, Jus de grenade, Nectar de pêche, Purée de fraises\n"
        . "Café et thé : Café, Espresso, Café froid, Thé noir, Thé vert, Chocolat chaud\n"
        . "Crèmerie : Lait, Crème 35 %, Crème 15 %, Crème 10 %, Crème fouettée, Oeufs, Blancs d'oeufs, Lait de coco, Crème de coco, Lait d'avoine, Crème glacée, Lait de poule\n"
        . "Herbes et épices : Menthe fraîche, Basilic, Romarin, Thym, Gingembre frais, Piment jalapeño, Cannelle, Bâtons de cannelle, Muscade, Anis étoilé, Clou de girofle, Vanille, Sel, Poivre\n"
        . "Sauces et amers : Tabasco, Sauce Worcestershire, Sauce sriracha, Raifort, Angostura, Amer à l'orange, Peychaud's\n"
        . "Douceurs : Chocolat, Cacao, Caramel, Guimauves, Biscuits Graham, Noix de coco râpée";
    $chips = "🎲 Roulette | 🎲 Roulette! Pige-moi un seul cocktail au hasard que je peux faire tout de suite avec ce que j'ai, sans rien acheter.\n"
        . "❄️ Crémeux d'hiver | Quelque chose de crémeux pour l'hiver\n"
        . "🎉 Soirée à 6 | On est 6 ce soir, fais-nous un menu de 3 cocktails\n"
        . "🛒 Quoi acheter? | Qu'est-ce que je devrais acheter pour faire plus de cocktails?";

    return $d = [
        'lexie' => ['Lexie : personnalité', [
            'lexie_instructions' => ['textarea', (string)@file_get_contents(__DIR__ . '/lexie_default.txt'), 'Ses instructions',
                'Tout ce que Lexie sait sur son rôle, son ton et ses règles. Gemini lit ce texte avant chaque réponse. Mots remplacés automatiquement : {NOM} (son nom), {USAGER} (ton prénom), {MOMENT} (jour, heure et ambiance), {QUAND} (ce matin, ce midi, ce soir…), {VEDETTE} (bouteilles pigées au hasard), {DONNEES} (ton bar, ton frigo, tes goûts). Garde {DONNEES}, sinon elle ne connaît plus ton bar.', ['rows' => 18, 'reset' => true]],
            'lexie_accueil' => ['text', 'Salut {USAGER}, c\'est {NOM}. Qu\'est-ce que je te prépare {QUAND}?', 'Accueil',
                'La phrase dans sa bulle quand tu ouvres la page Barmaide. {USAGER} devient ton prénom, {NOM} son nom, {QUAND} le moment de la journée (ce matin, ce midi, cet après-midi, ce soir, cette nuit), selon les heures de « Moments de la journée ».'],
            'lexie_accueil_invite' => ['text', 'Salut, c\'est {NOM}. Qu\'est-ce que je te prépare {QUAND}?', 'Accueil des invités',
                'La phrase d\'accueil quand un invité ouvre la page Barmaide avec ton lien invité. {NOM} devient son nom, {QUAND} le moment de la journée.'],
            'lexie_chips' => ['textarea', $chips, 'Boutons de suggestion',
                'Les boutons sous l\'accueil. Une ligne par bouton : le texte du bouton, une barre verticale |, puis la phrase envoyée à Lexie quand on le touche.', ['rows' => 5]],
            'lexie_stock_defaut' => ['bool', 1, '« Seulement ce que j\'ai » activé au départ',
                'Position de l\'interrupteur la première fois qu\'un appareil ouvre la page. Ensuite, chaque appareil garde son propre choix.'],
        ]],
        'gemini' => ['Lexie : cerveau et voix', [
            'gemini_fallback' => ['text', 'gemini-3.5-flash-lite', 'Modèle de secours (plan B)',
                'Si le modèle principal de Gemini est surchargé ou trop lent, Tchin repose la question à celui-ci. Prends un modèle léger et toujours disponible. Laisse vide pour ne pas avoir de plan B.'],
            'gemini_delai' => ['int', 20, 'Délai avant le plan B (secondes)', 'Combien de temps on attend le modèle principal avant de passer au modèle de secours.', ['min' => 5, 'max' => 60]],
            'lexie_temperature' => ['float', 0.7, 'Créativité', 'De 0 à 1. Bas : recettes classiques et prévisibles. Haut : plus d\'imagination, mais plus de mélanges bizarres. 0,7 est un bon équilibre.', ['min' => 0, 'max' => 1, 'step' => 0.05]],
            'lexie_memoire' => ['int', 12, 'Mémoire de la conversation', 'Combien de messages précédents Lexie relit pour suivre la conversation. Plus haut : elle se souvient mieux, mais répond un peu moins vite.', ['min' => 2, 'max' => 40]],
            'lexie_garde' => ['int', 30, 'Messages gardés à l\'écran', 'Combien de messages restent affichés dans la page Barmaide avant que les plus vieux disparaissent.', ['min' => 10, 'max' => 100]],
            'lexie_msg_max' => ['int', 500, 'Longueur maximale d\'un message', 'Nombre de caractères maximum qu\'on peut écrire à Lexie en un message.', ['min' => 100, 'max' => 2000]],
            'lexie_gouts' => ['int', 20, 'Cocktails aimés dont elle tient compte', 'Combien de tes derniers cocktails aimés ou pas aimés Lexie connaît pour deviner tes goûts.', ['min' => 0, 'max' => 100]],
            'lexie_vedettes' => ['int', 4, 'Bouteilles en vedette', 'À chaque message, Tchin pige ce nombre de bouteilles au hasard et Lexie doit en mettre au moins une en valeur. Ça l\'empêche de toujours proposer la même chose.', ['min' => 0, 'max' => 10]],
            'voix_vitesse' => ['float', 1.05, 'Vitesse de la voix', 'Vitesse quand Lexie parle avec la voix du téléphone. 1 = normal, 1,2 = plus vite, 0,8 = plus lent.', ['min' => 0.5, 'max' => 2, 'step' => 0.05]],
            'voix_tonalite' => ['float', 1.15, 'Tonalité de la voix', 'Plus haut = voix plus aiguë et pétillante. 1 = voix normale du téléphone.', ['min' => 0.5, 'max' => 2, 'step' => 0.05]],
        ]],
        'moments' => ['Moments de la journée', [
            'heure_party_fin' => ['int', 3, 'Fin du party (heure)', 'Jusqu\'à cette heure du matin, Lexie considère que la soirée de la veille continue.', ['min' => 0, 'max' => 6]],
            'heure_dejeuner' => ['int', 7, 'Début du déjeuner', 'À partir de cette heure, Lexie pense brunch, mimosa, café arrangé ou sans alcool. Entre la fin du party et cette heure, c\'est la fin de nuit : doux et tranquille.', ['min' => 4, 'max' => 11]],
            'heure_aprem' => ['int', 11, 'Début de l\'après-midi', 'À partir de cette heure, Lexie propose du léger et rafraîchissant.', ['min' => 10, 'max' => 15]],
            'heure_soir' => ['int', 17, 'Début de la soirée', 'À partir de cette heure, c\'est l\'heure de l\'apéro et des cocktails.', ['min' => 14, 'max' => 21]],
        ]],
        'invites' => ['Invités', [
            'invite_duree_h' => ['int', 24, 'Durée du lien invité (heures)', 'Combien de temps un lien invité fonctionne après sa création. Après, il faut en créer un nouveau.', ['min' => 1, 'max' => 168]],
            'invite_lexie_h' => ['int', 10, 'Messages à Lexie par heure', 'Combien de messages on peut envoyer à Lexie par heure avec un même lien invité. La limite est par lien : tous ceux qui utilisent le même lien la partagent. Ça protège ta clé Gemini.', ['min' => 1, 'max' => 100]],
            'invite_voit_notes' => ['bool', 1, 'Les invités voient tes notes de dégustation', 'Si c\'est activé, tes notes écrites dans une fiche apparaissent aux invités, dans la section Détails.'],
        ]],
        'bouteilles' => ['Bouteilles et affichage', [
            'frigo' => ['textarea', $kitchen, 'Liste du frigo', 'Les ingrédients proposés dans « Mon frigo ». Une ligne par groupe : le nom du groupe, deux-points, puis les ingrédients séparés par des virgules.', ['rows' => 12, 'reset' => true]],
            'gouter_jours' => ['int', 90, '« À goûter » après (jours)', 'Une bouteille fragile ouverte depuis plus longtemps reçoit l\'étiquette ⏳ à goûter, pour te rappeler qu\'elle peut perdre ses saveurs.', ['min' => 7, 'max' => 730]],
            'gouter_familles' => ['text', 'vermouth, crème, vin, porto, xérès', 'Familles fragiles', 'Les mots qui rendent une bouteille fragile une fois ouverte (cherchés dans son type et sa catégorie). Sépare-les par des virgules.'],
            'oubliee_mois' => ['int', 12, '« Oubliée » après (mois)', 'Une bouteille en stock qui n\'a pas bougé depuis ce temps apparaît dans Stats et peut inspirer le « Lexie propose » du mardi.', ['min' => 1, 'max' => 60]],
            'seuil_defaut' => ['int', 0, 'Seuil « À sec » des nouvelles bouteilles', 'Quand il en reste ce nombre ou moins, la bouteille va dans À sec. 0 = seulement quand il n\'en reste plus. Tu peux le changer ensuite dans chaque fiche.', ['min' => -1, 'max' => 20]],
            'qty_max' => ['int', 48, 'Quantité maximale par ajout', 'Le plus grand nombre de bouteilles qu\'on peut ajouter d\'un coup, pour éviter une faute de frappe comme 100 au lieu de 1.', ['min' => 1, 'max' => 500]],
            'bonne_affaire' => ['float', 0.5, '« Bonne affaire » à partir de ($)', 'Si tu as payé au moins ce montant de moins que le prix SAQ, la fiche te le dit en vert.', ['min' => 0, 'max' => 50, 'step' => 0.25]],
            'historique' => ['int', 30, 'Lignes d\'historique dans une fiche', 'Combien des derniers mouvements (+1, −1) sont affichés dans une fiche.', ['min' => 5, 'max' => 200]],
            'avec_cocktails' => ['int', 5, 'Cocktails dans « Avec cette bouteille »', 'Combien de tes cocktails favoris qui utilisent la bouteille sont montrés dans sa fiche.', ['min' => 1, 'max' => 20]],
            'notes_max' => ['int', 5000, 'Longueur des notes de dégustation', 'Nombre de caractères maximum dans les notes d\'une fiche.', ['min' => 200, 'max' => 20000]],
            'resultats_bouteilles' => ['int', 12, 'Résultats de recherche : bouteilles', 'Combien de bouteilles la loupe en haut affiche au maximum.', ['min' => 3, 'max' => 50]],
            'resultats_cocktails' => ['int', 8, 'Résultats de recherche : cocktails', 'Combien de cocktails la loupe en haut affiche au maximum.', ['min' => 0, 'max' => 30]],
            'stats_top' => ['int', 5, 'Palmarès dans Stats', 'Combien de bouteilles dans « Les plus précieuses » et « Les plus populaires ».', ['min' => 3, 'max' => 20]],
        ]],
        'saq' => ['SAQ et notifications', [
            'saq_jour' => ['jour', 2, 'Jour de la mise à jour SAQ', 'Le jour où Tchin vérifie les prix, la disponibilité, les promos et les notes SAQ. La circulaire commence le lundi, alors le mardi est un bon choix.'],
            'saq_heure' => ['time', '06:30', 'Heure de la mise à jour SAQ', 'L\'heure où la vérification commence. Elle prend environ 2 minutes.'],
            'promo_baisse' => ['float', 0.5, 'Baisse minimale pour une promo ($)', 'Si le prix baisse d\'au moins ce montant par rapport au plus haut prix récent, c\'est considéré comme une promo, même sans l\'étiquette de la SAQ.', ['min' => 0.01, 'max' => 20, 'step' => 0.25]],
            'promo_jours' => ['int', 120, 'Prix de référence sur (jours)', 'Pour détecter une baisse, Tchin compare au plus haut prix vu pendant cette période.', ['min' => 14, 'max' => 365]],
            'notif_promo' => ['bool', 1, 'Notification des promos', 'Une notification quand une bouteille à 4 ou 5 étoiles, ou à sec, tombe en promo.'],
            'notif_lexie' => ['bool', 1, 'Notification « Lexie propose »', 'Après la mise à jour, Lexie propose un cocktail avec ta plus vieille bouteille oubliée.'],
            'notif_alerte' => ['bool', 1, 'Alerte si la SAQ ne répond plus', 'Une notification si une bonne partie des bouteilles n\'a pas pu être vérifiée. Souvent signe que le site de la SAQ a changé.'],
            'alerte_pct' => ['int', 30, 'Seuil de l\'alerte (%)', 'Le pourcentage de bouteilles sans réponse à partir duquel l\'alerte part.', ['min' => 5, 'max' => 100]],
        ]],
        'securite' => ['Sécurité et limites', [
            'max_tentatives' => ['int', 10, 'Tentatives par adresse avant blocage', 'Après ce nombre de mauvais mots de passe venant d\'une même adresse Internet, la connexion est bloquée un moment.', ['min' => 3, 'max' => 50]],
            'max_tentatives_usager' => ['int', 50, 'Tentatives par nom d\'usager', 'Même chose, mais pour un nom d\'usager, toutes adresses confondues. Protège contre les attaques venant de plusieurs endroits.', ['min' => 10, 'max' => 500]],
            'blocage_min' => ['int', 15, 'Durée du blocage (minutes)', 'Combien de temps la connexion reste bloquée après trop de tentatives.', ['min' => 1, 'max' => 1440]],
            'reconfirmer_min' => ['int', 10, 'Reconfirmer après (minutes)', 'Pour ajouter ou retirer une clé d\'accès, désactiver le mot de passe ou faire un changement dans l\'administration, Tchin te redemande ton mot de passe ou ta clé si ta dernière connexion date de plus longtemps que ça. Ça protège ton compte si quelqu\'un met la main sur ta session.', ['min' => 1, 'max' => 120]],
            'session_jours' => ['int', 30, 'Durée d\'une connexion (jours)', 'Combien de temps tu restes connecté sans avoir à te reconnecter. S\'applique aux prochaines connexions. Maximum 30 jours : le serveur efface les connexions inactives après ce délai.', ['min' => 1, 'max' => 30]],
            'journal_jours' => ['int', 30, 'Garder le journal des connexions (jours)', 'Les tentatives de connexion plus vieilles sont effacées automatiquement.', ['min' => 1, 'max' => 365]],
            'mdp_min' => ['int', 12, 'Longueur minimale d\'un mot de passe', 'Nombre de caractères minimum pour un nouveau mot de passe.', ['min' => 8, 'max' => 64]],
            'quota_lexie' => ['int', 60, 'Messages à Lexie par heure', 'Limite par usager connecté. Protège ta clé Gemini si quelqu\'un abuse.', ['min' => 5, 'max' => 1000]],
            'quota_saq' => ['int', 120, 'Recherches SAQ par heure', 'Limite d\'ajouts et de recherches à la SAQ par usager. Évite de te faire bloquer par la SAQ.', ['min' => 10, 'max' => 1000]],
            'quota_scan' => ['int', 120, 'Scans par heure', 'Limite de codes-barres scannés par heure par usager.', ['min' => 10, 'max' => 1000]],
            'photo_max_mo' => ['int', 8, 'Taille maximale de la photo de Lexie (Mo)', 'Pour la photo ou le GIF de Lexie. Le serveur accepte au plus 8 Mo.', ['min' => 1, 'max' => 8]],
        ]],
    ];
}

/** Value of a setting (saved, otherwise default), already cast to the right type. */
function conf(string $k): mixed
{
    static $all = null;
    if ($all === null) {
        $all = [];
        foreach (q('SELECT k, v FROM settings WHERE k LIKE "c:%"')->fetchAll() as $r) $all[substr($r['k'], 2)] = $r['v'];
    }
    foreach (conf_defs() as [, $items]) {
        if (!isset($items[$k])) continue;
        [$type, $def] = $items[$k];
        $v = $all[$k] ?? null;
        if ($v === null || ($v === '' && $type !== 'text')) return $def;
        return match ($type) { 'int', 'jour' => (int)$v, 'float' => (float)$v, 'bool' => $v === '1', default => $v };
    }
    throw new LogicException("Unknown setting: $k");
}

/** Saves a group's settings from a form. Returns the number of changed values. */
function conf_save(string $group, array $post): int
{
    $items = conf_defs()[$group][1] ?? [];
    $n = 0;
    foreach ($items as $k => $d) {
        [$type, $def] = $d;
        $o = $d[4] ?? [];
        if (!empty($post['reset_' . $k])) { q('DELETE FROM settings WHERE k = ?', ['c:' . $k]); $n++; continue; }
        if ($type === 'bool') $v = isset($post[$k]) ? '1' : '0';
        elseif (!array_key_exists($k, $post)) continue;
        else {
            $v = str_replace("\r", '', (string)$post[$k]);
            if ($type === 'int' || $type === 'jour') $v = (string)max((int)($o['min'] ?? ($type === 'jour' ? 0 : PHP_INT_MIN)), min((int)($o['max'] ?? ($type === 'jour' ? 6 : PHP_INT_MAX)), (int)$v));
            elseif ($type === 'float') $v = (string)max((float)($o['min'] ?? -1e9), min((float)($o['max'] ?? 1e9), (float)str_replace(',', '.', $v)));
            elseif ($type === 'time') $v = preg_match('~^([01]\d|2[0-3]):[0-5]\d$~', $v) ? $v : (string)$def;
            else $v = mb_substr(trim($v), 0, 20000);
        }
        if ($v === (is_bool($def) ? ($def ? '1' : '0') : (string)$def)) { q('DELETE FROM settings WHERE k = ?', ['c:' . $k]); continue; }
        setting('c:' . $k, $v);
        $n++;
    }
    return $n;
}

/** Replaces {NOM}, {USAGER}, etc. in a setting's text. */
function conf_fill(string $txt, array $vars): string
{
    return strtr($txt, array_combine(array_map(fn($k) => '{' . $k . '}', array_keys($vars)), array_values($vars)));
}

/** Fridge ingredient groups, read from the setting. */
function kitchen_groups(): array
{
    $g = [];
    foreach (explode("\n", (string)conf('frigo')) as $line) {
        if (!str_contains($line, ':')) continue;
        [$name, $items] = array_map('trim', explode(':', $line, 2));
        $list = array_values(array_filter(array_map('trim', explode(',', $items))));
        if ($name !== '' && $list) $g[$name] = $list;
    }
    return $g;
}

/** Admin form for a group, with the "?" bubble next to each setting. */
function conf_form(string $group): string
{
    [$title, $items] = conf_defs()[$group];
    $ico = ['lexie' => 'bartender', 'gemini' => 'chat', 'moments' => 'clock', 'invites' => 'ticket', 'bouteilles' => 'bottle', 'saq' => 'promo', 'securite' => 'lock'][$group] ?? '';
    $days = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $h = '<details class="card cfg" id="cfg-' . e($group) . '"><summary><span>' . ($ico ? icon($ico) . ' ' : '') . e($title) . '</span></summary><form method="post" action="/admin/reglages/' . e($group) . '">' . csrf_field();
    foreach ($items as $k => $d) {
        [$type, $def, $label, $help] = $d;
        $o = $d[4] ?? [];
        $v = conf($k);
        $custom = setting('c:' . $k) !== '';
        $tip = '<button type="button" class="tip" aria-label="C\'est quoi?" data-tip="' . e($help) . '">?</button>';
        $h .= '<div class="cfg-row' . ($type === 'textarea' ? ' wide' : '') . '"><div class="cfg-l"><label for="c-' . $k . '">' . e($label) . '</label>' . $tip . ($custom ? '<span class="cfg-mod" title="Modifié">●</span>' : '') . '</div><div class="cfg-in">';
        $h .= match ($type) {
            'bool' => '<label class="onlystock"><input type="checkbox" id="c-' . $k . '" name="' . $k . '"' . ($v ? ' checked' : '') . '><span></span></label>',
            'textarea' => '<textarea id="c-' . $k . '" name="' . $k . '" rows="' . (int)($o['rows'] ?? 4) . '">' . e($v) . '</textarea>',
            'jour' => '<select id="c-' . $k . '" name="' . $k . '">' . implode('', array_map(fn($i) => '<option value="' . $i . '"' . ($i === $v ? ' selected' : '') . '>' . $days[$i] . '</option>', range(0, 6))) . '</select>',
            'time' => '<input type="time" id="c-' . $k . '" name="' . $k . '" value="' . e($v) . '">',
            'int', 'float' => '<input type="number" id="c-' . $k . '" name="' . $k . '" value="' . e($v) . '"' . (isset($o['min']) ? ' min="' . $o['min'] . '"' : '') . (isset($o['max']) ? ' max="' . $o['max'] . '"' : '') . ' step="' . ($o['step'] ?? ($type === 'float' ? '0.01' : '1')) . '" inputmode="decimal">',
            default => '<input id="c-' . $k . '" name="' . $k . '" value="' . e($v) . '">',
        };
        if ($custom) $h .= '<label class="cfg-reset"><input type="checkbox" name="reset_' . $k . '"> Remettre la valeur par défaut</label>';
        $h .= '</div></div>';
    }
    return $h . '<button class="btn">Enregistrer</button></form></details>';
}
