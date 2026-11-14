<?php
declare(strict_types=1);
// Tests des fonctions de calcul de Tchin, sans framework. Lancé par bin/verifier.sh.
// Usage : php tests/run.php   (sort avec le code 1 s'il y a un échec). Lit la base au besoin, n'écrit rien.
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/saq.php';
require __DIR__ . '/../src/scan.php';
require __DIR__ . '/../src/views.php';
require __DIR__ . '/../src/webauthn.php';

$cas = 0; $echecs = 0;
function verifie(string $nom, bool $ok): void
{
    global $cas, $echecs;
    $cas++;
    if (!$ok) { $echecs++; echo "  ÉCHEC : $nom\n"; }
}
/** Vrai si $f lance une exception de la classe $classe. */
function lance(callable $f, string $classe): bool
{
    try { $f(); } catch (Throwable $e) { return $e instanceof $classe; }
    return false;
}

// parse_price : prix payé écrit à la main
verifie('parse_price 24,95', parse_price('24,95') === 24.95);
verifie('parse_price 24.95 $', parse_price('24.95 $') === 24.95);
verifie('parse_price 1 024,95', parse_price('1 024,95') === 1024.95);
verifie('parse_price vide', parse_price('') === null);
verifie('parse_price -5', parse_price('-5') === false);
verifie('parse_price abc', parse_price('abc') === false);
verifie('parse_price 1234567', parse_price('1234567') === false);

// saq_code_from : lien SAQ ou code seul
verifie('saq_code_from lien', saq_code_from('https://www.saq.com/fr/15392692') === '15392692');
verifie('saq_code_from code seul', saq_code_from(' 15392692 ') === '15392692');
verifie('saq_code_from sans code', saq_code_from('du gin, svp') === null);

// cup_norm : zéros de tête retirés
verifie('cup_norm zéros de tête', cup_norm('00050037599220') === '50037599220');
verifie('cup_norm espaces et tirets', cup_norm(' 0 5003-7599220 ') === '50037599220');

// chart_range : des valeurs égales donnent une plage non nulle
[$lo, $hi] = chart_range([20.0, 20.0, 20.0]);
verifie('chart_range valeurs égales', $hi - $lo > 0 && $lo < 20 && $hi > 20);
[$lo, $hi] = chart_range([10.0, 30.0]);
verifie('chart_range contient les valeurs', $lo <= 10 && $hi >= 30);

// twin_labels : deux bouteilles du même nom, formats différents
$t = twin_labels([
    ['id' => 1, 'name' => 'Tia Maria', 'format' => '1,14 L', 'color' => '', 'subtype' => ''],
    ['id' => 2, 'name' => 'tia maria ', 'format' => '750 ml', 'color' => '', 'subtype' => ''],
    ['id' => 3, 'name' => 'Baileys', 'format' => '1,14 L', 'color' => '', 'subtype' => ''],
]);
verifie('twin_labels formats', ($t[1] ?? null) === '1,14 L' && ($t[2] ?? null) === '750 ml');
verifie('twin_labels bouteille unique', !isset($t[3]));

// duree_mois
verifie('duree_mois 1', duree_mois(1) === 'd\'un mois');
verifie('duree_mois 12', duree_mois(12) === 'd\'un an');
verifie('duree_mois 18', duree_mois(18) === 'de 18 mois');
verifie('duree_mois 24', duree_mois(24) === 'de 2 ans');

// clip
verifie('clip coupe', clip('  abcdef ', 3) === 'abc');
verifie('clip vide', clip('   ', 10) === null);
verifie('clip accents', clip('Épicé', 2) === 'Ép');

// cocktail_valid
verifie('cocktail_valid valide', cocktail_valid(['nom' => 'Negroni', 'ingredients' => [['nom' => 'Gin']], 'etapes' => ['Mélanger.']]));
verifie('cocktail_valid nom vide', !cocktail_valid(['nom' => ' ', 'ingredients' => []]));
verifie('cocktail_valid ingrédient non tableau', !cocktail_valid(['nom' => 'X', 'ingredients' => ['Gin']]));

// cbor_decode
$o = 0; verifie('cbor entier', cbor_decode("\x18\x64", $o) === 100);
$o = 0; verifie('cbor chaîne', cbor_decode("\x63abc", $o) === 'abc');
$o = 0; verifie('cbor tableau', cbor_decode("\x83\x01\x02\x03", $o) === [1, 2, 3]);
$o = 0; verifie('cbor map', cbor_decode("\xa1\x01\x41\x7a", $o) === [1 => 'z']);
verifie('cbor longueur négative refusée (Rec 007)', lance(function () { $o = 0; cbor_decode("\x9a\xff\xff\xff\xff\x5b\xff\xff\xff\xff\xff\xff\xff\xf7", $o); }, RuntimeException::class));
verifie('cbor tronqué refusé', lance(function () { $o = 0; cbor_decode("\x65ab", $o); }, RuntimeException::class));

// b64u : aller-retour
$b = random_bytes(33);
verifie('b64u aller-retour', b64u_dec(b64u_enc($b)) === $b);
verifie('b64u sans = ni + ni /', !preg_match('~[=+/]~', b64u_enc("\xfb\xff\xfe")));
verifie('b64u invalide refusé', lance(fn() => b64u_dec('@@@'), RuntimeException::class));

echo "$cas cas, $echecs échec(s)\n";
exit($echecs ? 1 : 0);
