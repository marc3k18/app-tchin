<?php
declare(strict_types=1);
// Router for PHP's built-in server, used by tests/routes.php only: static files as is, everything else through the app.
if (PHP_SAPI !== 'cli-server') exit;
$public = __DIR__ . '/../public';
$file = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($file !== '/' && !str_ends_with($file, '.php') && is_file($public . $file)) return false;
require $public . '/index.php';
