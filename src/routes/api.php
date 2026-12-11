<?php
declare(strict_types=1);

/* Routes: read-only inventory API (see src/api.php), served before the session starts: no cookie is sent.
 * Included by public/index.php, inside its scope: $path.
 * GET /api/inventory            every bottle, finished ones included
 * GET /api/inventory?stock=1    only the bottles in stock
 * A wrong token is written to the login log (user "api token") and locks that IP out of the API like a failed login,
 * without counting against the web login. */

if ($path === '/api/inventory') {
    header('Cache-Control: no-store');
    $token = api_token();
    if ($token === null) { http_response_code(404); exit; }
    if (api_locked()) json_out(['error' => 'too many attempts'], 429);
    if (!api_authorized($token, (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''))) {
        record_attempt(API_LOG_USER, false);
        header('WWW-Authenticate: Bearer');
        json_out(['error' => 'unauthorized'], 401);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        header('Allow: GET');
        json_out(['error' => 'method not allowed'], 405);
    }
    if (!quota_ok(0, 'api', API_HOURLY_LIMIT)) json_out(['error' => 'hourly limit reached'], 429);
    json_out(api_inventory(get_str('stock') === '1'));
}
