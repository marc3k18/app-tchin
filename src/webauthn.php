<?php
declare(strict_types=1);

/*
 * Passkeys (WebAuthn) without any external library.
 * The cryptography (signature checks) is done by OpenSSL.
 * Exception messages ending with a period are shown to the user (French UI); the others only go to the log.
 */

const WA_TTL = 180; // seconds a challenge stays valid

/** Relying party id: the host name of APP_URL. */
function wa_rp_id(): string { return (string)parse_url(app_url(), PHP_URL_HOST); }
/** Expected origin of the WebAuthn client data. */
function wa_origin(): string { return app_url(); }

function b64u_enc(string $b): string { return rtrim(strtr(base64_encode($b), '+/', '-_'), '='); }
function b64u_dec(string $s): string
{
    $r = base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
    if ($r === false) throw new RuntimeException('base64');
    return $r;
}

/* ---------- CBOR (the minimum needed for WebAuthn) ---------- */

const CBOR_MAX_DEPTH = 8;   // WebAuthn never nests more than 3 or 4 levels

function cbor_decode(string $d, int &$o = 0, int $depth = 0): mixed
{
    if ($depth > CBOR_MAX_DEPTH) throw new RuntimeException('CBOR too deep');
    if ($o >= strlen($d)) throw new RuntimeException('CBOR truncated');
    $ib = ord($d[$o++]);
    $mt = $ib >> 5;
    $ai = $ib & 0x1f;
    if ($mt === 7) {
        return match ($ai) { 20 => false, 21 => true, 22, 23 => null, default => throw new RuntimeException('Unsupported CBOR simple value') };
    }
    $len = cbor_len($d, $o, $ai);
    // Types 2 to 5: every declared byte or item needs at least one remaining byte
    if ($mt >= 2 && $mt <= 5 && $len > strlen($d) - $o) throw new RuntimeException('CBOR truncated');
    switch ($mt) {
        case 0: return $len;
        case 1: return -1 - $len;
        case 2:
        case 3:
            if ($o + $len > strlen($d)) throw new RuntimeException('CBOR truncated');
            $v = substr($d, $o, $len); $o += $len; return $v;
        case 4:
            $a = []; for ($i = 0; $i < $len; $i++) $a[] = cbor_decode($d, $o, $depth + 1); return $a;
        case 5:
            $m = [];
            for ($i = 0; $i < $len; $i++) {
                $k = cbor_decode($d, $o, $depth + 1);
                if (!is_int($k) && !is_string($k)) throw new RuntimeException('Invalid CBOR map key');
                $m[$k] = cbor_decode($d, $o, $depth + 1);
            }
            return $m;
    }
    throw new RuntimeException('Unsupported CBOR type');
}

/** Message shown to the user: only the ones written for them (RuntimeException from this file). Everything else goes to the log. */
function wa_error_message(Throwable $ex): string
{
    // PDOException extends RuntimeException: exclude it explicitly
    if ($ex instanceof RuntimeException && !($ex instanceof PDOException)) return $ex->getMessage();
    error_log('Tchin passkey: ' . $ex::class . ' : ' . $ex->getMessage());
    return 'La clé d\'accès a été refusée. Réessaie.';
}

function cbor_len(string $d, int &$o, int $ai): int
{
    if ($ai < 24) return $ai;
    $n = match ($ai) { 24 => 1, 25 => 2, 26 => 4, 27 => 8, default => throw new RuntimeException('Invalid CBOR length') };
    if ($o + $n > strlen($d)) throw new RuntimeException('CBOR truncated');
    $v = 0;
    for ($i = 0; $i < $n; $i++) $v = ($v << 8) | ord($d[$o + $i]);
    if ($v < 0) throw new RuntimeException('Invalid CBOR length');
    $o += $n;
    return $v;
}

/* ---------- COSE public key to PEM ---------- */

function der_len(int $n): string
{
    if ($n < 0x80) return chr($n);
    $b = ltrim(pack('N', $n), "\0");
    return chr(0x80 | strlen($b)) . $b;
}
function der(int $tag, string $v): string { return chr($tag) . der_len(strlen($v)) . $v; }
function der_uint(string $b): string
{
    $b = ltrim($b, "\0");
    if ($b === '' || (ord($b[0]) & 0x80)) $b = "\0" . $b;
    return der(0x02, $b);
}

/** Returns [pem, alg]. */
function cose_to_pem(array $k): array
{
    $kty = $k[1] ?? null;
    $alg = (int)($k[3] ?? 0);
    if ($kty === 2 && $alg === -7 && ($k[-1] ?? null) === 1 && strlen($k[-2] ?? '') === 32 && strlen($k[-3] ?? '') === 32) {
        $spki = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $k[-2] . $k[-3];
    } elseif ($kty === 3 && $alg === -257 && isset($k[-1], $k[-2])) {
        $rsa = der(0x30, der_uint($k[-1]) . der_uint($k[-2]));
        $spki = der(0x30, der(0x30, hex2bin('06092a864886f70d0101010500')) . der(0x03, "\0" . $rsa));
    } else {
        throw new RuntimeException('Unsupported key type');
    }
    return ["-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n", $alg];
}

/* ---------- Authenticator data ---------- */

function wa_parse_auth_data(string $a): array
{
    if (strlen($a) < 37) throw new RuntimeException('authData too short');
    $r = ['rpIdHash' => substr($a, 0, 32), 'flags' => ord($a[32]), 'signCount' => unpack('N', substr($a, 33, 4))[1]];
    if ($r['flags'] & 0x40) {
        if (strlen($a) < 55) throw new RuntimeException('authData truncated');
        $l = unpack('n', substr($a, 53, 2))[1];
        $r['credId'] = substr($a, 55, $l);
        $o = 55 + $l;
        $r['cose'] = cbor_decode($a, $o);
    }
    return $r;
}

function wa_check_common(array $ad, string $clientJson, string $type, string $challenge): void
{
    $c = json_decode($clientJson, true);
    if (!is_array($c)) throw new RuntimeException('Invalid clientData');
    if (($c['type'] ?? '') !== $type) throw new RuntimeException('Wrong type');
    if (!hash_equals($challenge, (string)($c['challenge'] ?? ''))) throw new RuntimeException('Invalid challenge');
    if (($c['origin'] ?? '') !== wa_origin()) throw new RuntimeException('Invalid origin');
    if (!hash_equals(hash('sha256', wa_rp_id(), true), $ad['rpIdHash'])) throw new RuntimeException('Wrong relying party');
    if (!($ad['flags'] & 0x01)) throw new RuntimeException('User presence not confirmed');
    if (!($ad['flags'] & 0x04)) throw new RuntimeException('User not verified (biometrics or PIN)');
}

function wa_new_challenge(string $purpose): string
{
    $c = b64u_enc(random_bytes(32));
    $_SESSION['wa'] = ['c' => $c, 'p' => $purpose, 't' => time()];
    return $c;
}

function wa_take_challenge(string $purpose): string
{
    $w = $_SESSION['wa'] ?? null;
    unset($_SESSION['wa']);
    if (!$w || $w['p'] !== $purpose || time() - $w['t'] > WA_TTL) throw new RuntimeException('Défi expiré, recommence.');
    return $w['c'];
}

/* ---------- Registration ---------- */

function wa_register_options(array $u): array
{
    $exclude = array_map(fn($r) => ['type' => 'public-key', 'id' => $r['cred_id']],
        q('SELECT cred_id FROM passkeys WHERE user_id = ?', [$u['id']])->fetchAll());
    return [
        'challenge' => wa_new_challenge('reg'),
        'rp' => ['id' => wa_rp_id(), 'name' => 'Tchin'],
        'user' => ['id' => b64u_enc(pack('N', $u['id'])), 'name' => $u['username'], 'displayName' => $u['username']],
        'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7], ['type' => 'public-key', 'alg' => -257]],
        'authenticatorSelection' => ['residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'required'],
        'excludeCredentials' => $exclude,
        'attestation' => 'none',
        'timeout' => 60000,
    ];
}

/** Text field received from the browser. Any other type (array, number) is rejected cleanly instead of raising a PHP warning. */
function wa_str(array $in, string $k): string
{
    $v = $in[$k] ?? '';
    if (!is_string($v)) throw new RuntimeException('Réponse de la clé d\'accès invalide.');
    return $v;
}

function wa_register_verify(array $u, array $in, string $name): void
{
    $challenge = wa_take_challenge('reg');
    $clientJson = b64u_dec(wa_str($in, 'clientDataJSON'));
    $o = 0;
    $att = cbor_decode(b64u_dec(wa_str($in, 'attestationObject')), $o);
    if (!is_array($att) || !isset($att['authData'])) throw new RuntimeException('Invalid attestation');
    $ad = wa_parse_auth_data($att['authData']);
    wa_check_common($ad, $clientJson, 'webauthn.create', $challenge);
    if (empty($ad['credId']) || !is_array($ad['cose'] ?? null)) throw new RuntimeException('Missing credential');
    [$pem, $alg] = cose_to_pem($ad['cose']);
    if (!openssl_pkey_get_public($pem)) throw new RuntimeException('Unreadable public key');
    $id = b64u_enc($ad['credId']);
    if (q('SELECT 1 FROM passkeys WHERE cred_id = ?', [$id])->fetchColumn()) throw new RuntimeException('Cette clé est déjà enregistrée.');
    q('INSERT INTO passkeys (user_id, cred_id, public_key, alg, sign_count, name) VALUES (?, ?, ?, ?, ?, ?)',
        [$u['id'], $id, $pem, $alg, $ad['signCount'], mb_substr($name ?: 'Clé d\'accès', 0, 80)]);
}

/* ---------- Login ---------- */

function wa_login_options(): array
{
    return ['challenge' => wa_new_challenge('auth'), 'rpId' => wa_rp_id(), 'allowCredentials' => [], 'userVerification' => 'required', 'timeout' => 60000];
}

/** Options to re-confirm the logged-in user: only their own passkeys. */
function wa_reauth_options(int $uid): array
{
    $allow = array_map(fn($r) => ['type' => 'public-key', 'id' => $r['cred_id']],
        q('SELECT cred_id FROM passkeys WHERE user_id = ?', [$uid])->fetchAll());
    return ['challenge' => wa_new_challenge('reauth'), 'rpId' => wa_rp_id(), 'allowCredentials' => $allow, 'userVerification' => 'required', 'timeout' => 60000];
}

/** Returns the user id when the passkey is valid.
 * $purpose: 'auth' (login) or 'reauth' (re-confirmation). $mustBe: the passkey must belong to this user. */
function wa_login_verify(array $in, string $purpose = 'auth', ?int $mustBe = null): int
{
    $challenge = wa_take_challenge($purpose);
    $credId = wa_str($in, 'id');
    $pk = q('SELECT * FROM passkeys WHERE cred_id = ?', [$credId])->fetch();
    if (!$pk) throw new RuntimeException('Clé d\'accès inconnue.');
    if ($mustBe !== null && (int)$pk['user_id'] !== $mustBe) throw new RuntimeException('Cette clé d\'accès n\'est pas à toi.');
    $clientJson = b64u_dec(wa_str($in, 'clientDataJSON'));
    $authData = b64u_dec(wa_str($in, 'authenticatorData'));
    $sig = b64u_dec(wa_str($in, 'signature'));
    $ad = wa_parse_auth_data($authData);
    wa_check_common($ad, $clientJson, 'webauthn.get', $challenge);
    if (!empty($in['userHandle']) && b64u_dec(wa_str($in, 'userHandle')) !== pack('N', (int)$pk['user_id'])) throw new RuntimeException('Invalid user handle');
    $ok = openssl_verify($authData . hash('sha256', $clientJson, true), $sig, $pk['public_key'], OPENSSL_ALGO_SHA256);
    if ($ok !== 1) throw new RuntimeException('Invalid signature');
    $count = (int)$ad['signCount'];
    if ($count > 0 && $count <= (int)$pk['sign_count']) throw new RuntimeException('Compteur suspect, clé possiblement copiée.');
    q('UPDATE passkeys SET sign_count = ?, last_used_at = NOW() WHERE id = ?', [$count, $pk['id']]);
    return (int)$pk['user_id'];
}
