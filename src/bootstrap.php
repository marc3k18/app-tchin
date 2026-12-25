<?php
declare(strict_types=1);

const APP_ROOT = __DIR__ . '/..';
const PHOTO_DIR = APP_ROOT . '/storage/photos';
const UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130 Safari/537.36';

date_default_timezone_set('America/Toronto');

/* Safety net: an uncaught exception is logged in full to the server log.
 * The user only sees a simple page (or JSON for JS calls), without any technical detail. */
set_exception_handler(function (Throwable $ex): void {
    error_log('Tchin exception ' . $ex::class . ' : ' . $ex->getMessage() . ' (' . $ex->getFile() . ':' . $ex->getLine() . ")\n" . $ex->getTraceAsString());
    if (PHP_SAPI === 'cli') { fwrite(STDERR, 'Error: ' . $ex->getMessage() . PHP_EOL); exit(255); }
    $msg = 'Oups, quelque chose a planté de notre bord. Réessaie dans un instant.';
    $json = wants_json();
    if (!headers_sent()) {
        header_remove('Location');
        http_response_code(500);
        header('Content-Type: ' . ($json ? 'application/json' : 'text/html; charset=utf-8'));
        header('Cache-Control: no-store');
    }
    if ($json) { echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE); return; }
    echo '<!doctype html><html lang="fr-CA"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Oups · Tchin</title><link rel="stylesheet" href="/app.css"></head><body><main>'
        . '<section class="card narrow center"><h1>Oups!</h1><p>' . $msg . ' Si ça continue, l\'erreur est notée dans le journal du serveur.</p>'
        . '<p><a class="btn" href="/">Retour au bar</a></p></section></main></body></html>';
});

/** True for a call made by the JavaScript (CSRF header, JSON body or JSON accepted): errors must be answered in JSON. */
function wants_json(): bool
{
    return isset($_SERVER['HTTP_X_CSRF']) || str_contains((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'json')
        || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'json');
}

/** Value from the environment file (default /etc/tchin/tchin.env, override with the TCHIN_ENV_FILE variable). */
function env(string $k, ?string $d = null): ?string
{
    static $e = null;
    if ($e === null) {
        $e = [];
        $file = getenv('TCHIN_ENV_FILE') ?: '/etc/tchin/tchin.env';
        foreach (@file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $l) {
            if ($l === '' || $l[0] === '#' || !str_contains($l, '=')) continue;
            [$a, $b] = explode('=', $l, 2);
            $e[trim($a)] = trim($b);
        }
    }
    return $e[$k] ?? $d;
}

/** Public base URL of the app, without a trailing slash (APP_URL in the environment file, e.g. https://tchin.example.com). */
function app_url(): string
{
    $u = rtrim((string)env('APP_URL', ''), '/');
    if ($u === '') throw new LogicException('APP_URL is missing from the environment file.');
    return $u;
}

function db(): PDO
{
    static $p = null;
    if ($p === null) {
        $p = new PDO(
            'mysql:host=' . env('DB_HOST') . ';dbname=' . env('DB_NAME') . ';charset=utf8mb4',
            env('DB_USER'), env('DB_PASS'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
        );
    }
    return $p;
}

function q(string $sql, array $args = []): PDOStatement
{
    $s = db()->prepare($sql);
    $s->execute($args);
    return $s;
}

/** Every stored setting, read with a single query the first time a setting is needed in the request. */
function &settings_store(): array
{
    static $s = null;
    if ($s === null) $s = q('SELECT k, v FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    return $s;
}

/** Reads a stored setting ('' when missing), or saves it when $set is given. */
function setting(string $k, ?string $set = null): string
{
    $s = &settings_store();
    if ($set !== null) {
        q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $set]);
        return $s[$k] = $set;
    }
    return (string)($s[$k] ?? '');
}

/** Stored value of $k, saving $make() first if it is missing. Two first requests at the same time keep the same value. */
function setting_init(string $k, callable $make): string
{
    $s = &settings_store();
    if (($s[$k] ?? '') !== '') return $s[$k];
    q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = IF(v = "", VALUES(v), v)', [$k, $make()]);
    return $s[$k] = (string)q('SELECT v FROM settings WHERE k = ?', [$k])->fetchColumn();
}

function setting_delete(string $k): void
{
    q('DELETE FROM settings WHERE k = ?', [$k]);
    $s = &settings_store();
    unset($s[$k]);
}

/** Form field text: trimmed, cut to the column length, null when empty. */
function clip(mixed $s, int $max): ?string
{
    $t = trim((string)$s);
    return $t === '' ? null : mb_substr($t, 0, $max);
}

/** Duration in months, worded for the French UI phrase « depuis plus ... »: d'un an, de 2 ans, d'un mois, de 18 mois. */
function months_phrase(int $m): string
{
    if ($m % 12 === 0) return $m === 12 ? 'd\'un an' : 'de ' . ($m / 12) . ' ans';
    return $m === 1 ? 'd\'un mois' : 'de ' . $m . ' mois';
}

function e(mixed $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Price typed by the user. Accepts a comma or a dot, spaces and the $ sign ("24,95", "24.95 $", "1 024,95").
 * Returns null when the field is empty, the price when valid, false when invalid (negative, too large for decimal(8,2), letters...). */
function parse_price(mixed $s): float|false|null
{
    $t = trim((string)$s);
    if ($t === '') return null;
    $t = str_replace(['$', ' ', "\u{00A0}", "\u{202F}"], '', $t);
    $t = str_replace(',', '.', $t);
    if (!preg_match('~^\d{1,6}(\.\d{1,2})?$~', $t)) return false;
    return (float)$t;
}

/** Error message for an invalid price. */
function price_error(mixed $s): string
{
    return 'Prix payé invalide : « ' . mb_substr(trim((string)$s), 0, 20) . ' ». Écris-le comme 24,95, sans signe moins. Rien n\'a été enregistré.';
}

function money(mixed $v): string
{
    return $v === null || $v === '' ? '' : number_format((float)$v, 2, ',', ' ') . "\u{202F}$";
}

/** Visitor's IP address. The CF-Connecting-IP header is only trusted with TRUST_CLOUDFLARE=1 in the environment file:
 * behind a Cloudflare Tunnel, Cloudflare sets it and REMOTE_ADDR is the tunnel. Anywhere else, anyone could forge it. */
function client_ip(): string
{
    $cf = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '';
    if (env('TRUST_CLOUDFLARE') === '1' && is_string($cf) && filter_var($cf, FILTER_VALIDATE_IP)) return $cf;
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

/** Text query parameter: '' when missing or not a string (?x[]=1 sends an array). */
function get_str(string $k): string
{
    $v = $_GET[$k] ?? '';
    return is_string($v) ? $v : '';
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function flash(?string $msg = null): ?string
{
    if ($msg !== null) { $_SESSION['flash'] = $msg; return null; }
    $m = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $m;
}

/* ---------- HTTP ---------- */

function http_request(string $url, array $opt = []): array
{
    $ch = curl_init($url);
    $headers = $opt['headers'] ?? [];
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => $opt['timeout'] ?? 20,
        CURLOPT_USERAGENT => $opt['ua'] ?? UA,
        CURLOPT_ENCODING => '',
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
    ]);
    if (isset($opt['json'])) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($opt['json'], JSON_UNESCAPED_UNICODE));
        $headers[] = 'Content-Type: application/json';
    } elseif (isset($opt['form'])) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($opt['form']));
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $type = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);
    return ['code' => $code, 'body' => $body === false ? null : $body, 'type' => $type];
}

/* ---------- Session and security ---------- */

function start_session(): void
{
    session_name('__Host-tchin');
    $life = 86400 * (int)conf('session_jours');
    session_set_cookie_params(['lifetime' => $life, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', (string)$life);
    session_start();
}

function csrf(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . csrf() . '">';
}

function check_csrf(): void
{
    $t = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '';
    $s = $_SESSION['csrf'] ?? '';
    if (!is_string($t) || $t === '' || $s === '' || !hash_equals($s, $t)) {
        // Call made by the JavaScript: readable JSON response, so the screen can offer to reload
        if (wants_json()) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Ta session est expirée. Recharge la page pour te reconnecter.', 'recharger' => true], JSON_UNESCAPED_UNICODE);
            exit;
        }
        http_response_code(400);
        exit('Jeton de sécurité invalide. Recharge la page.');
    }
}

function user(): ?array
{
    static $u = false;
    if ($u === false) {
        $u = empty($_SESSION['uid']) ? null : (q('SELECT id, username, is_admin, session_v, display_name, gender FROM users WHERE id = ?', [$_SESSION['uid']])->fetch() ?: null);
        // Stale session: password or passkeys changed since login
        if ($u && (int)($_SESSION['sv'] ?? 1) !== (int)$u['session_v']) $u = null;
    }
    return $u;
}

/** Invalidates all other sessions of the user (the current session stays valid if it belongs to them). */
function bump_sessions(int $uid): void
{
    q('UPDATE users SET session_v = session_v + 1, guest_token = NULL, guest_until = NULL WHERE id = ?', [$uid]);
    if ((int)($_SESSION['uid'] ?? 0) === $uid) {
        $_SESSION['sv'] = (int)q('SELECT session_v FROM users WHERE id = ?', [$uid])->fetchColumn();
    }
}

/** Opens a user's session after a successful login. */
function login_as(int $uid): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = $uid;
    $_SESSION['sv'] = (int)q('SELECT session_v FROM users WHERE id = ?', [$uid])->fetchColumn();
    $_SESSION['auth_at'] = time();
    unset($_SESSION['guest']);
}

/** True if the user authenticated (login or re-confirmation) less than "reconfirmer_min" minutes ago. */
function recent_auth(): bool
{
    return time() - (int)($_SESSION['auth_at'] ?? 0) <= 60 * (int)conf('reconfirmer_min');
}

/** Sensitive action: requires a recent authentication, otherwise redirects to /confirmer.
 * $back: page to return to after confirmation (/compte or /admin). */
function require_recent_auth(string $back): void
{
    if (recent_auth()) return;
    $_SESSION['reauth_back'] = $back;
    if (wants_json()) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Confirme d\'abord que c\'est bien toi.', 'reconfirmer' => '/confirmer'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    flash('Pour cette action, confirme d\'abord que c\'est bien toi.');
    redirect('/confirmer');
}

/** Page to return to after a successful re-confirmation (only /compte or /admin). */
function reauth_back(): string
{
    $b = (string)($_SESSION['reauth_back'] ?? '/compte');
    unset($_SESSION['reauth_back']);
    return in_array($b, ['/compte', '/admin'], true) ? $b : '/compte';
}

/** Hourly counter per user. Returns false when the limit is exceeded. */
function quota_ok(int $uid, string $k, int $max): bool
{
    $h = date('Y-m-d H:00:00');
    q('INSERT INTO quota (user_id, k, h, n) VALUES (?, ?, ?, 1) ON DUPLICATE KEY UPDATE n = n + 1', [$uid, $k, $h]);
    if (random_int(1, 50) === 1) q('DELETE FROM quota WHERE h < NOW() - INTERVAL 2 DAY');
    return (int)q('SELECT n FROM quota WHERE user_id = ? AND k = ? AND h = ?', [$uid, $k, $h])->fetchColumn() <= $max;
}

function require_login(): void
{
    if (!user()) redirect('/login');
}

function turnstile_ok(string $token): bool
{
    if ($token === '') return false;
    $r = http_request('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
        'form' => ['secret' => env('TURNSTILE_SECRET'), 'response' => $token, 'remoteip' => client_ip()],
        'timeout' => 10,
    ]);
    $j = json_decode((string)$r['body'], true);
    return ($j['success'] ?? false) === true;
}

/** How many times the password appears in known breaches (Have I Been Pwned, k-anonymity). -1 if unknown. */
function pwned_count(string $pw): int
{
    $h = strtoupper(sha1($pw));
    $r = http_request('https://api.pwnedpasswords.com/range/' . substr($h, 0, 5), ['headers' => ['Add-Padding: true'], 'timeout' => 8]);
    if ($r['code'] !== 200 || $r['body'] === null) return -1;
    foreach (explode("\n", $r['body']) as $line) {
        $p = explode(':', trim($line));
        if (count($p) === 2 && $p[0] === substr($h, 5)) return (int)$p[1];
    }
    return 0;
}

function password_problem(string $pw, string $username = ''): ?string
{
    $min = (int)conf('mdp_min');
    if (mb_strlen($pw) < $min) return "Le mot de passe doit avoir au moins $min caractères.";
    if ($username !== '' && stripos($pw, $username) !== false) return 'Le mot de passe ne doit pas contenir le nom d\'usager.';
    $n = pwned_count($pw);
    if ($n > 0) return 'Ce mot de passe apparaît ' . number_format($n, 0, ',', ' ') . ' fois dans des fuites connues. Choisis-en un autre.';
    if ($n < 0) return 'Impossible de vérifier le mot de passe contre les fuites pour l\'instant. Réessaie dans un moment.';
    return null;
}


function too_many_attempts(string $username): bool
{
    // Wrong API tokens (see src/api.php) have their own lock and do not block the web login
    $w = 'SELECT COUNT(*) FROM login_attempts WHERE ok = 0 AND username <> ? AND at > NOW() - INTERVAL ' . LOCK_MINUTES . ' MINUTE AND ';
    if ((int)q($w . 'ip = ?', [API_LOG_USER, client_ip()])->fetchColumn() >= MAX_ATTEMPTS) return true;
    return $username !== '' && (int)q($w . 'username = ?', [API_LOG_USER, $username])->fetchColumn() >= MAX_ATTEMPTS_USER;
}

/** Message shown while logins are blocked. */
function lock_message(): string
{
    return 'Trop de tentatives. Réessaie dans ' . LOCK_MINUTES . ' minutes.';
}

/** Checks a password and records the attempt in the login log. $hash null (unknown user) still spends the same time. */
function password_attempt(string $username, string $pw, ?string $hash): bool
{
    $ok = password_verify($pw, $hash ?? DUMMY_HASH) && $hash !== null;
    record_attempt($username, $ok);
    return $ok;
}

/** Argon2id hash with the default cost, verified when the username does not exist so that the answer takes the same time. */
const DUMMY_HASH = '$argon2id$v=19$m=65536,t=4,p=1$c29tZXNhbHRzb21lc2FsdA$4oCmIGR1bW15IGhhc2ggcGFkZGluZw';

function record_attempt(string $username, bool $ok): void
{
    q('INSERT INTO login_attempts (ip, username, ok) VALUES (?, ?, ?)', [client_ip(), mb_substr($username, 0, 60), $ok ? 1 : 0]);
    q('DELETE FROM login_attempts WHERE at < NOW() - INTERVAL ' . (int)conf('journal_jours') . ' DAY');
}

/** Header added by Cloudflare when the submitted credentials appear in a known breach. */
function cf_leaked(): bool
{
    $v = $_SERVER['HTTP_EXPOSED_CREDENTIAL_CHECK'] ?? '';
    return $v !== '' && $v !== '0';
}

function hash_pw(string $pw): string
{
    return password_hash($pw, PASSWORD_ARGON2ID);
}

/** Setting editable in the admin page, otherwise the value from the environment file. */
function cfg(string $setting, string $envKey, string $default = ''): string
{
    $v = setting($setting);
    return $v !== '' ? $v : (string)env($envKey, $default);
}

const MAX_USERS = 10;

function require_admin(): void
{
    require_login();
    if (empty(user()['is_admin'])) { http_response_code(403); exit('Accès réservé à l\'administration.'); }
}

require __DIR__ . '/config.php';
define('MAX_ATTEMPTS', (int)conf('max_tentatives'));
define('MAX_ATTEMPTS_USER', (int)conf('max_tentatives_usager'));
define('LOCK_MINUTES', (int)conf('blocage_min'));
/** Login log name of wrong API tokens (src/api.php). Not a valid username (no spaces allowed), so it never matches an account. */
const API_LOG_USER = 'api token';

/** First name of the logged-in user, for Lexie. */
function user_display(?array $u = null): string
{
    $u ??= user();
    if (!$u) return '';
    $n = trim((string)($u['display_name'] ?? ''));
    return $n !== '' ? $n : (string)$u['username'];
}
