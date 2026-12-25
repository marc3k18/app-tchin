<?php
declare(strict_types=1);

/* ================= Health check (/sante, polled by the monitoring server) =================
 * Before anything else: no session, no cookie. Loading bootstrap.php already
 * reads the database, so it sits inside the try to answer 503 when MariaDB is down. */
if ((rtrim((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/') ?: '/') === '/sante') {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        require __DIR__ . '/../src/bootstrap.php';
        $ok = (int)db()->query('SELECT 1')->fetchColumn() === 1;
    } catch (Throwable $ex) {
        error_log('Tchin /sante: ' . $ex->getMessage());
        $ok = false;
    }
    http_response_code($ok ? 200 : 503);
    exit($ok ? 'ok' : 'base de données injoignable');
}

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/saq.php';
require __DIR__ . '/../src/gemini.php';
require __DIR__ . '/../src/views.php';
require __DIR__ . '/../src/changelog.php';
require __DIR__ . '/../src/webauthn.php';
require __DIR__ . '/../src/scan.php';
require __DIR__ . '/../src/lexie.php';
require __DIR__ . '/../src/push.php';
require __DIR__ . '/../src/api.php';

function json_out(array $d, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_in(): array
{
    $j = json_decode((string)file_get_contents('php://input'), true);
    return is_array($j) ? $j : [];
}

$path = rtrim((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/') ?: '/';

/* ================= Routing =================
 * Routes live in src/routes/. Order only matters around the login check:
 * public files, the token API and authentication before it, everything else after. */
require __DIR__ . '/../src/routes/public.php';
require __DIR__ . '/../src/routes/api.php';

start_session();
$post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
if ($post) check_csrf();


require __DIR__ . '/../src/routes/auth.php';

/* ================= Everything else requires a login (or a guest link) ================= */
$guest = false;
if (!user() && !empty($_SESSION['guest'])) {
    $g = $_SESSION['guest'];
    $valid = is_array($g) && q('SELECT 1 FROM users WHERE id = ? AND guest_token = ? AND guest_until > NOW()', [(int)($g['uid'] ?? 0), (string)($g['tok'] ?? '')])->fetchColumn();
    if (!$valid) { unset($_SESSION['guest']); redirect('/login'); }
    $guest = true;
    $allowed = $post ? ['/lexie', '/lexie/nouveau'] : ['/', '/cocktails', '/barmaide-img'];
    if (!in_array($path, $allowed, true) && ($post || !preg_match('~^/b/\d+$~', $path))) redirect('/');
    $uid = 0;
} else {
    unset($_SESSION['guest']);
    require_login();
    $uid = (int)user()['id'];
}

require __DIR__ . '/../src/routes/account.php';
require __DIR__ . '/../src/routes/bar.php';
require __DIR__ . '/../src/routes/bottle.php';
require __DIR__ . '/../src/routes/lexie.php';
require __DIR__ . '/../src/routes/favorites.php';
require __DIR__ . '/../src/routes/stats.php';

/* ---------- Admin ---------- */
if (str_starts_with($path, '/admin')) {
    require __DIR__ . '/../src/admin.php';
}

http_response_code(404);
page('Introuvable', '<p class="empty">Page introuvable. <a href="/">Retour au bar</a>.</p>');
