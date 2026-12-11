<?php
declare(strict_types=1);
// Unit tests for Tchin's helper functions, without a framework. Run by bin/test.sh and bin/smoke-test.sh.
// Usage: php tests/run.php   (exits with code 1 on any failure). Reads the database when needed, never writes.
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/saq.php';
require __DIR__ . '/../src/scan.php';
require __DIR__ . '/../src/views.php';
require __DIR__ . '/../src/webauthn.php';
require __DIR__ . '/../src/gemini.php';
require __DIR__ . '/../src/push.php';
require __DIR__ . '/../src/changelog.php';
require __DIR__ . '/../src/api.php';

$cases = 0; $failures = 0;
function check(string $name, bool $ok): void
{
    global $cases, $failures;
    $cases++;
    if (!$ok) { $failures++; echo "  FAIL: $name\n"; }
}
/** True if $f throws an exception of class $class. */
function throws(callable $f, string $class): bool
{
    try { $f(); } catch (Throwable $e) { return $e instanceof $class; }
    return false;
}

// parse_price: price paid, typed by hand
check('parse_price 24,95', parse_price('24,95') === 24.95);
check('parse_price 24.95 $', parse_price('24.95 $') === 24.95);
check('parse_price 1 024,95', parse_price('1 024,95') === 1024.95);
check('parse_price empty', parse_price('') === null);
check('parse_price -5', parse_price('-5') === false);
check('parse_price abc', parse_price('abc') === false);
check('parse_price 1234567', parse_price('1234567') === false);

// saq_code_from: SAQ link or bare code
check('saq_code_from link', saq_code_from('https://www.saq.com/fr/15392692') === '15392692');
check('saq_code_from bare code', saq_code_from(' 15392692 ') === '15392692');
check('saq_code_from no code', saq_code_from('du gin, svp') === null);

// cup_norm: leading zeros removed
check('cup_norm leading zeros', cup_norm('00050037599220') === '50037599220');
check('cup_norm spaces and dashes', cup_norm(' 0 5003-7599220 ') === '50037599220');

// chart_range: equal values give a non-zero range
[$lo, $hi] = chart_range([20.0, 20.0, 20.0]);
check('chart_range equal values', $hi - $lo > 0 && $lo < 20 && $hi > 20);
[$lo, $hi] = chart_range([10.0, 30.0]);
check('chart_range contains the values', $lo <= 10 && $hi >= 30);

// twin_labels: two bottles with the same name, different formats
$t = twin_labels([
    ['id' => 1, 'name' => 'Tia Maria', 'format' => '1,14 L', 'color' => '', 'subtype' => ''],
    ['id' => 2, 'name' => 'tia maria ', 'format' => '750 ml', 'color' => '', 'subtype' => ''],
    ['id' => 3, 'name' => 'Baileys', 'format' => '1,14 L', 'color' => '', 'subtype' => ''],
]);
check('twin_labels formats', ($t[1] ?? null) === '1,14 L' && ($t[2] ?? null) === '750 ml');
check('twin_labels single bottle', !isset($t[3]));

// months_phrase
check('months_phrase 1', months_phrase(1) === 'd\'un mois');
check('months_phrase 12', months_phrase(12) === 'd\'un an');
check('months_phrase 18', months_phrase(18) === 'de 18 mois');
check('months_phrase 24', months_phrase(24) === 'de 2 ans');

// clip
check('clip cuts', clip('  abcdef ', 3) === 'abc');
check('clip empty', clip('   ', 10) === null);
check('clip accents', clip('Épicé', 2) === 'Ép');

// cocktail_valid
check('cocktail_valid valid', cocktail_valid(['nom' => 'Negroni', 'ingredients' => [['nom' => 'Gin']], 'etapes' => ['Mélanger.']]));
check('cocktail_valid empty name', !cocktail_valid(['nom' => ' ', 'ingredients' => []]));
check('cocktail_valid non-array ingredient', !cocktail_valid(['nom' => 'X', 'ingredients' => ['Gin']]));

// cbor_decode
$o = 0; check('cbor integer', cbor_decode("\x18\x64", $o) === 100);
$o = 0; check('cbor string', cbor_decode("\x63abc", $o) === 'abc');
$o = 0; check('cbor array', cbor_decode("\x83\x01\x02\x03", $o) === [1, 2, 3]);
$o = 0; check('cbor map', cbor_decode("\xa1\x01\x41\x7a", $o) === [1 => 'z']);
check('cbor negative length rejected', throws(function () { $o = 0; cbor_decode("\x9a\xff\xff\xff\xff\x5b\xff\xff\xff\xff\xff\xff\xff\xf7", $o); }, RuntimeException::class));
check('cbor truncated rejected', throws(function () { $o = 0; cbor_decode("\x65ab", $o); }, RuntimeException::class));

// b64u : aller-retour
$b = random_bytes(33);
check('b64u round trip', b64u_dec(b64u_enc($b)) === $b);
check('b64u without =, + or /', !preg_match('~[=+/]~', b64u_enc("\xfb\xff\xfe")));
check('b64u invalid rejected', throws(fn() => b64u_dec('@@@'), RuntimeException::class));

// cocktails_verify: a bottle not in stock becomes "manque", malformed parts of a Gemini answer are dropped
$stock = [7 => ['name' => 'Gin Ungava']];
$v = cocktails_verify(['cocktails' => [
    ['nom' => 'A', 'ingredients' => [['nom' => 'Gin', 'source' => 'bar', 'bouteille_id' => 7], ['nom' => 'Rhum', 'source' => 'bar', 'bouteille_id' => 99], ['nom' => 'Glaçons', 'source' => 'manque'], 'texte']],
    ['nom' => 'B'],
    'pas un cocktail',
], 'achats' => [['nom' => 'Vermouth', 'raison' => 'Negroni'], 'x']], $stock);
check('cocktails_verify bottle in stock', ($v['cocktails'][0]['ingredients'][0]['bouteille'] ?? null) === 'Gin Ungava');
check('cocktails_verify bottle not in stock', ($v['cocktails'][0]['ingredients'][1]['source'] ?? null) === 'manque');
check('cocktails_verify ice is not missing', ($v['cocktails'][0]['ingredients'][2]['source'] ?? null) === 'cuisine');
check('cocktails_verify missing count', ($v['cocktails'][0]['manque'] ?? null) === 1);
check('cocktails_verify malformed parts dropped', count($v['cocktails']) === 2 && count($v['cocktails'][0]['ingredients']) === 3 && $v['cocktails'][1]['ingredients'] === [] && count($v['achats']) === 1);

// get_str: query parameters sent as arrays are ignored
$_GET = ['a' => 'x', 'b' => ['y']];
check('get_str string', get_str('a') === 'x');
check('get_str array', get_str('b') === '');
check('get_str missing', get_str('c') === '');
$_GET = [];

// Web Push: what wp_encrypt produces is readable by the browser's key (RFC 8291 decryption done here by hand)
[$uaKey, $uaPub] = wp_new_key();
$auth = random_bytes(16);
$msg = json_encode(['title' => 'Tchin', 'body' => 'Promo à la SAQ']);
$enc = wp_encrypt($msg, $uaPub, $auth);
$salt = substr($enc, 0, 16); $idLen = ord($enc[20]); $asPub = substr($enc, 21, $idLen); $body = substr($enc, 21 + $idLen);
$ecdh = openssl_pkey_derive(openssl_pkey_get_public(wp_pub_pem($asPub)), $uaKey, 32);
$ikm = hash_hkdf('sha256', $ecdh, 32, "WebPush: info\0" . $uaPub . $asPub, $auth);
$plain = openssl_decrypt(substr($body, 0, -16), 'aes-128-gcm', hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt),
    OPENSSL_RAW_DATA, hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt), substr($body, -16));
check('push header', unpack('N', substr($enc, 16, 4))[1] === 4096 && $idLen === 65);
check('push round trip', $plain === $msg . "\x02");

// Passkeys: COSE keys (ES256 and RS256) become PEM keys that verify a signature made by the authenticator
$ec = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
$d = openssl_pkey_get_details($ec)['ec'];
$cose = [1 => 2, 3 => -7, -1 => 1, -2 => str_pad($d['x'], 32, "\0", STR_PAD_LEFT), -3 => str_pad($d['y'], 32, "\0", STR_PAD_LEFT)];
[$pem, $alg] = cose_to_pem($cose);
openssl_sign('données signées', $sig, $ec, OPENSSL_ALGO_SHA256);
check('cose ES256', $alg === -7 && openssl_verify('données signées', $sig, $pem, OPENSSL_ALGO_SHA256) === 1);
$rsa = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
$d = openssl_pkey_get_details($rsa)['rsa'];
[$pem, $alg] = cose_to_pem([1 => 3, 3 => -257, -1 => $d['n'], -2 => $d['e']]);
openssl_sign('données signées', $sig, $rsa, OPENSSL_ALGO_SHA256);
check('cose RS256', $alg === -257 && openssl_verify('données signées', $sig, $pem, OPENSSL_ALGO_SHA256) === 1);
check('cose unsupported key rejected', throws(fn() => cose_to_pem([1 => 1, 3 => -8]), RuntimeException::class));

// Passkeys: client data and authenticator data checks
$ad = fn(int $flags) => wa_parse_auth_data(hash('sha256', wa_rp_id(), true) . chr($flags) . pack('N', 7));
$cd = fn(string $origin, string $type = 'webauthn.get') => json_encode(['type' => $type, 'challenge' => 'abc', 'origin' => $origin]);
check('authData sign count', $ad(0x05)['signCount'] === 7);
check('passkey check ok', !throws(fn() => wa_check_common($ad(0x05), $cd(wa_origin()), 'webauthn.get', 'abc'), Throwable::class));
check('passkey wrong origin', throws(fn() => wa_check_common($ad(0x05), $cd('https://evil.example'), 'webauthn.get', 'abc'), RuntimeException::class));
check('passkey wrong challenge', throws(fn() => wa_check_common($ad(0x05), $cd(wa_origin()), 'webauthn.get', 'xyz'), RuntimeException::class));
check('passkey wrong type', throws(fn() => wa_check_common($ad(0x05), $cd(wa_origin(), 'webauthn.create'), 'webauthn.get', 'abc'), RuntimeException::class));
check('passkey without user verification', throws(fn() => wa_check_common($ad(0x01), $cd(wa_origin()), 'webauthn.get', 'abc'), RuntimeException::class));
check('authData too short', throws(fn() => wa_parse_auth_data('abc'), RuntimeException::class));

// SAQ: barcodes and rating read from the API
check('saq_cups newest first', saq_cups("{'2019-01-01':'00012345678905','2024-05-24':'00628011553164'}") === ['00628011553164', '00012345678905']);
check('saq_rating_of', saq_rating_of(['rating_summary' => '72.6', 'review_count' => 3]) === ['pct' => 73, 'n' => 3]);
check('saq_rating_of without reviews', saq_rating_of(['rating_summary' => 0, 'review_count' => 0]) === ['pct' => null, 'n' => 0]);

// Inventory API: token check and bottle format
$tok = str_repeat('a1', 20);
check('api token ok', api_authorized($tok, "Bearer $tok"));
check('api token case-insensitive scheme', api_authorized($tok, "bearer $tok"));
check('api token wrong', !api_authorized($tok, 'Bearer ' . str_repeat('b2', 20)));
check('api token prefix only', !api_authorized($tok, 'Bearer ' . substr($tok, 0, 10)));
check('api token missing', !api_authorized($tok, ''));
check('api token basic scheme refused', !api_authorized($tok, 'Basic ' . base64_encode("x:$tok")));
$row = ['id' => '7', 'name' => 'Gin X', 'category' => 'Spiritueux', 'family' => 'Gin', 'subtype' => null, 'taste' => 'Aromatique et rond',
    'format' => '750 ml', 'alcohol' => '43 %', 'color' => null, 'country' => 'Canada', 'region' => '', 'producer' => null, 'aromas' => null,
    'description' => null, 'qty' => '1', 'threshold' => '0', 'level' => '25', 'opened_at' => '2026-01-02', 'price_paid' => '39.75',
    'saq_price' => '42.00', 'promo_price' => null, 'saq_dispo' => null, 'saq_checked_at' => null, 'saq_code' => '123', 'saq_rating' => '88',
    'saq_reviews' => '12', 'rating' => '5', 'liked' => '1', 'notes' => '', 'last_moved_at' => '2026-12-01 10:00:00', 'created_at' => '2025-01-01 10:00:00', 'image' => 'x.jpg', 'cup' => '000'];
$b = api_bottle($row, false);
check('api_bottle types', $b['id'] === 7 && $b['qty'] === 1 && $b['price_paid'] === 39.75 && $b['saq_rating_pct'] === 88 && $b['liked'] === true);
check('api_bottle taste tag', $b['taste_tag'] === 'Aromatique et rond');
check('api_bottle empty fields left out', !array_key_exists('region', $b) && !array_key_exists('notes', $b) && !array_key_exists('subtype', $b));
check('api_bottle no photo or barcode', !array_key_exists('image', $b) && !array_key_exists('cup', $b));
check('api_bottle last opened bottle at 25% is to buy', $b['to_buy'] === true && $b['to_taste'] === false);
check('api_bottle false flags kept', api_bottle(['qty' => '3', 'level' => null] + $row, false)['to_buy'] === false);
check('api_bottle never restock', !array_key_exists('restock_at', api_bottle(['threshold' => '-1', 'qty' => '0'] + $row, false)));

echo "$cases cases, $failures failure(s)\n";
exit($failures ? 1 : 0);
