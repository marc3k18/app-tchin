<?php
declare(strict_types=1);
// Route tests: who can open which page, over HTTP, against PHP's built-in server.
// They WRITE to the database, so they refuse to run unless DB_NAME ends in "_test" (CI uses tchin_test).
// Usage: TCHIN_ENV_FILE=/path/to/test.env php tests/routes.php   (exits with code 1 on any failure)
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/saq.php';
require __DIR__ . '/../src/views.php';
require __DIR__ . '/../src/push.php';
require __DIR__ . '/../src/webauthn.php';
require __DIR__ . '/../src/changelog.php';
require __DIR__ . '/../src/api.php';
if (!str_ends_with((string)env('DB_NAME'), '_test')) {
    fwrite(STDERR, "Refused: DB_NAME must end in _test, these tests write to the database.\n");
    exit(1);
}

$cases = 0; $failures = 0;
function check(string $name, bool $ok): void
{
    global $cases, $failures;
    $cases++;
    if (!$ok) { $failures++; echo "  FAIL: $name\n"; }
}

// ---------- Data ----------
foreach (['movements', 'login_attempts', 'quota', 'bottles', 'users'] as $t) q("DELETE FROM $t");
q('DELETE FROM settings WHERE k IN ("vapid_priv", "vapid_pub")');
q('INSERT INTO users (id, username, is_admin, pass_hash) VALUES (1, "boss", 1, "x"), (2, "friend", 0, "x")');
$guestTok = str_repeat('ab', 16);
q('UPDATE users SET guest_token = ?, guest_until = NOW() + INTERVAL 1 HOUR WHERE id = 1', [$guestTok]);
$add = fn(int $id, string $name, int $qty, ?int $level = null, ?int $liked = null) =>
    q('INSERT INTO bottles (id, name, family, qty, level, liked, price_paid, saq_price) VALUES (?, ?, "Gin", ?, ?, ?, 31.37, 33.41)', [$id, $name, $qty, $level, $liked]);
$add(1, 'Full', 2);
$add(2, 'Finished', 0);
$add(3, 'Last quarter', 1, 25);
$add(4, 'Disliked', 0, null, -1);
$add(5, 'Twin', 0);
$add(6, 'twin ', 1);

// ---------- Server ----------
$dir = sys_get_temp_dir() . '/tchin-routes-' . bin2hex(random_bytes(6));
mkdir($dir, 0700);
$port = random_int(20000, 50000);
$srv = proc_open([PHP_BINARY, '-d', "session.save_path=$dir", '-S', "127.0.0.1:$port", __DIR__ . '/router.php'],
    [1 => ['file', "$dir/server.log", 'w'], 2 => ['file', "$dir/server.log", 'a']], $pipes, __DIR__ . '/../public');
register_shutdown_function(function () use ($srv, $dir): void {
    proc_terminate($srv);
    array_map('unlink', glob("$dir/*") ?: []);
    rmdir($dir);
});

/** GET (or POST with $body). Returns [status, headers, body]. Redirects are not followed. */
function http(string $path, string $sid = '', ?array $body = null): array
{
    global $port;
    $c = curl_init("http://127.0.0.1:$port$path");
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => $sid !== '' ? ["Cookie: __Host-tchin=$sid"] : []]);
    if ($body !== null) curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($body));
    $r = (string)curl_exec($c);
    $n = (int)curl_getinfo($c, CURLINFO_HEADER_SIZE);
    return [(int)curl_getinfo($c, CURLINFO_RESPONSE_CODE), substr($r, 0, $n), substr($r, $n)];
}
/** Writes a session file for the server and returns its id. */
function sess(array $data): string
{
    global $dir;
    $id = bin2hex(random_bytes(16));
    $s = '';
    foreach ($data as $k => $v) $s .= $k . '|' . serialize($v);
    file_put_contents("$dir/sess_$id", $s);
    return $id;
}
$to = fn(array $r, string $path): bool => $r[0] === 302 && preg_match('~^location: (https?://[^/]+)?' . preg_quote($path, '~') . '\s*$~mi', $r[1]) === 1;

for ($i = 0; $i < 50 && http('/sante')[0] !== 200; $i++) usleep(100_000);
check('/sante', http('/sante')[2] === 'ok');

$csrf = str_repeat('c', 64);
$admin = sess(['uid' => 1, 'sv' => 1, 'auth_at' => time(), 'csrf' => $csrf]);
$user = sess(['uid' => 2, 'sv' => 1, 'auth_at' => time(), 'csrf' => $csrf]);
$guest = sess(['guest' => ['uid' => 1, 'tok' => $guestTok], 'csrf' => $csrf]);
$private = ['/acheter', '/stats', '/favoris', '/compte', '/ajouter', '/export', '/recherche?q=full', '/prix/1', '/admin'];

// ---------- Visitor ----------
foreach (['/', '/b/1', '/cocktails', ...$private] as $p) check("visitor $p goes to login", $to(http($p), '/login'));
check('login page has a heading', str_contains(http('/login')[2], '<h1'));

// ---------- Guest ----------
foreach (['/', '/b/1', '/cocktails'] as $p) {
    [$code, , $html] = http($p, $guest);
    check("guest $p", $code === 200);
    check("guest $p shows no price", !str_contains($html, '31,37') && !str_contains($html, '33,41'));
}
foreach ($private as $p) check("guest $p is refused", $to(http($p, $guest), '/'));
http('/qty', $guest, ['_csrf' => $csrf, 'id' => 1, 'd' => -1]);
check('guest cannot change a quantity', (int)q('SELECT qty FROM bottles WHERE id = 1')->fetchColumn() === 2);

// ---------- User, admin ----------
foreach (['/', '/b/1', '/cocktails', '/acheter', '/stats', '/favoris', '/compte', '/ajouter'] as $p) {
    [$code, , $html] = http($p, $user);
    check("user $p", $code === 200 && str_contains($html, '</html>') && preg_match('~<h1[ >]~', $html) === 1);
}
check('user /admin is refused', http('/admin', $user)[0] !== 200);
check('admin /admin', http('/admin', $admin)[0] === 200);
check('admin POST without CSRF is refused', http('/admin/journal/vider', $admin, [])[0] === 400);
check('current page is announced', str_contains(http('/acheter', $user)[2], 'href="/acheter" class="on" aria-current="page"'));

// ---------- To buy: the page and the API agree ----------
$html = http('/acheter', $user)[2];
preg_match_all('~class="card buy">.*?href="/b/(\d+)"~s', $html, $m);
$page = array_map('intval', $m[1]); sort($page);
$inv = api_inventory();
$api = array_column(array_filter($inv['bottles'], fn($b) => $b['to_buy']), 'id'); sort($api);
check('to buy on the page', $page === [2, 3]);
check('to buy in the API', $api === $page && $inv['summary']['to_buy'] === 2);

// ---------- Guest link closed with the sessions ----------
check('guest link opens', $to(http("/invite/$guestTok"), '/'));
bump_sessions(1);
check('guest session closed after a password change', $to(http('/', $guest), '/login'));
check('guest link closed after a password change', http("/invite/$guestTok")[0] === 404);
check('admin session closed too', $to(http('/', $admin), '/login'));

// ---------- VAPID key: stored once, public key computed from it ----------
$pub = vapid_public();
check('vapid public key', strlen(b64u_dec($pub)) === 65 && vapid_public() === $pub);

echo "$cases cases, $failures failure(s)\n";
if ($failures) echo file_get_contents("$dir/server.log");
exit($failures ? 1 : 0);
