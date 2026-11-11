<?php
declare(strict_types=1);

/* ================= Santé (Uptime Kuma) =================
 * Avant tout le reste : aucune session, aucun cookie. Le chargement de bootstrap.php
 * lit déjà la base, donc il est dans le try pour répondre 503 si MariaDB ne répond pas. */
if ((rtrim((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/') ?: '/') === '/sante') {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        require __DIR__ . '/../src/bootstrap.php';
        $ok = (int)db()->query('SELECT 1')->fetchColumn() === 1;
    } catch (Throwable $ex) {
        error_log('Tchin /sante : ' . $ex->getMessage());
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

/* ================= Aiguillage =================
 * Les routes sont dans src/routes/. L'ordre compte seulement autour du contrôle de connexion :
 * publics et connexion avant, tout le reste après. */
require __DIR__ . '/../src/routes/publics.php';

start_session();
$post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
if ($post) check_csrf();


require __DIR__ . '/../src/routes/connexion.php';

/* ================= Tout le reste exige une connexion (ou un lien invité) ================= */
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

require __DIR__ . '/../src/routes/compte.php';
require __DIR__ . '/../src/routes/bar.php';
require __DIR__ . '/../src/routes/fiche.php';
require __DIR__ . '/../src/routes/lexie.php';
require __DIR__ . '/../src/routes/favoris.php';
require __DIR__ . '/../src/routes/stats.php';

/* ---------- Administration ---------- */
if (str_starts_with($path, '/admin')) {
    require __DIR__ . '/../src/admin.php';
}

http_response_code(404);
page('Introuvable', '<p class="empty">Page introuvable. <a href="/">Retour au bar</a>.</p>');
