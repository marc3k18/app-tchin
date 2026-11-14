<?php
declare(strict_types=1);
// Notifications Web Push (RFC 8030, 8291, 8292), sans librairie externe.

const PUSH_HOSTS = '~^(fcm\.googleapis\.com|[a-z0-9.-]+\.push\.services\.mozilla\.com|[a-z0-9.-]+\.notify\.windows\.com|web\.push\.apple\.com)$~';

function wp_pub_pem(string $raw): string
{
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

function wp_new_key(): array
{
    $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    $d = openssl_pkey_get_details($k)['ec'];
    $raw = "\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT);
    return [$k, $raw];
}

function vapid_public(): string
{
    if (setting('vapid_priv') === '') {
        [$k, $raw] = wp_new_key();
        openssl_pkey_export($k, $pem);
        setting('vapid_priv', $pem);
        setting('vapid_pub', b64u_enc($raw));
    }
    return setting('vapid_pub');
}

function wp_jwt(string $aud): string
{
    vapid_public();
    $data = b64u_enc('{"typ":"JWT","alg":"ES256"}') . '.' . b64u_enc(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => 'https://tchin.kaifi.ca']));
    openssl_sign($data, $der, openssl_pkey_get_private(setting('vapid_priv')), OPENSSL_ALGO_SHA256);
    // DER -> r||s brut
    $o = 3; $sig = '';
    for ($i = 0; $i < 2; $i++) {
        $len = ord($der[$o]); $v = substr($der, $o + 1, $len); $o += $len + 2;
        $sig .= str_pad(ltrim($v, "\0"), 32, "\0", STR_PAD_LEFT);
    }
    return $data . '.' . b64u_enc($sig);
}

function wp_encrypt(string $payload, string $uaPub, string $auth): string
{
    [$k, $asPub] = wp_new_key();
    $ecdh = openssl_pkey_derive(openssl_pkey_get_public(wp_pub_pem($uaPub)), $k, 32);
    $ikm = hash_hkdf('sha256', $ecdh, 32, "WebPush: info\0" . $uaPub . $asPub, $auth);
    $salt = random_bytes(16);
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
    $ct = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
    return $salt . pack('N', 4096) . chr(65) . $asPub . $ct . $tag;
}

/** Envoie à un abonnement. Retourne le code HTTP. */
function push_one(array $s, array $msg): int
{
    try {
        $u = parse_url($s['endpoint']);
        $body = wp_encrypt(json_encode($msg, JSON_UNESCAPED_UNICODE), b64u_dec($s['p256dh']), b64u_dec($s['auth']));
        $ch = curl_init($s['endpoint']);
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'TTL: 172800', 'Urgency: high',
                'Authorization: vapid t=' . wp_jwt($u['scheme'] . '://' . $u['host']) . ', k=' . vapid_public(),
            ],
        ]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($code === 404 || $code === 410) q('DELETE FROM push_subs WHERE id = ?', [$s['id']]);
        return $code;
    } catch (Throwable $ex) {
        error_log('Tchin push : ' . $ex->getMessage());
        return 0;
    }
}

/** Envoie à tous les appareils abonnés. Retourne le nombre de réussites. */
function push_all(string $title, string $body, string $url = '/'): int
{
    $n = 0;
    foreach (q('SELECT * FROM push_subs')->fetchAll() as $s) {
        $c = push_one($s, ['title' => $title, 'body' => $body, 'url' => $url]);
        if ($c >= 200 && $c < 300) $n++;
    }
    return $n;
}

/** Envoie aux appareils d'un seul usager. */
function push_user(int $uid, string $title, string $body, string $url = '/'): int
{
    $n = 0;
    foreach (q('SELECT * FROM push_subs WHERE user_id = ?', [$uid])->fetchAll() as $s) {
        $c = push_one($s, ['title' => $title, 'body' => $body, 'url' => $url]);
        if ($c >= 200 && $c < 300) $n++;
    }
    return $n;
}

function push_save(int $uid, array $in): bool
{
    $ep = (string)($in['endpoint'] ?? '');
    $u = parse_url($ep);
    if (($u['scheme'] ?? '') !== 'https' || !preg_match(PUSH_HOSTS, $u['host'] ?? '')) return false;
    if (!empty($in['off'])) { q('DELETE FROM push_subs WHERE hash = ? AND user_id = ?', [hash('sha256', $ep), $uid]); return true; }
    $p = (string)($in['keys']['p256dh'] ?? ''); $a = (string)($in['keys']['auth'] ?? '');
    try {
        if (strlen(b64u_dec($p)) !== 65 || strlen(b64u_dec($a)) !== 16) return false;
    } catch (Throwable) {
        return false;
    }
    q('INSERT INTO push_subs (hash, user_id, endpoint, p256dh, auth) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), p256dh = VALUES(p256dh), auth = VALUES(auth)',
        [hash('sha256', $ep), $uid, $ep, $p, $a]);
    return true;
}
