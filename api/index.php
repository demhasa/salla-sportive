<?php
/**
 * Front controller: the only PHP file that is reachable from the web.
 *
 *   /api/auth    sign in, sign out, register, session state
 *   /api/admin   admin panel data          (role: admin)
 *   /api/client  a member's own data       (role: client)
 *   /api/qr      QR entry codes and scanner
 *   /admin/...   /client/...               pages, checked on the server
 *
 * On Vercel the static files in /public are served by the CDN. Locally:
 *   php -S localhost:8000 -t public api/index.php
 */
declare(strict_types=1);

$path = '/' . trim((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');

// Local development only: let PHP's built-in server deliver static files.
if (PHP_SAPI === 'cli-server' && getenv('VERCEL') === false) {
    $public = realpath(__DIR__ . '/../public');
    $file = realpath($public . ($path === '/' ? '/index.html' : rawurldecode($path)));
    if ($file !== false && is_file($file) && str_starts_with($file, $public . DIRECTORY_SEPARATOR)) return false;
}

require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/pages.php';

$apis = ['/api/auth' => 'auth', '/api/admin' => 'admin', '/api/client' => 'client', '/api/qr' => 'qr'];

try {
    if (isset($apis[$path])) {
        require __DIR__ . '/../includes/routes/' . $apis[$path] . '.php';
        fail('Kërkesë e pavlefshme.', 404);
    }
    if (str_starts_with($path, '/api')) fail('Kërkesë e pavlefshme.', 404);
    render_page($path);
} catch (ApiError $e) {
    fail($e->getMessage(), $e->status, $e->extra);
} catch (Throwable $e) {
    error_log('[salla] ' . $e::class . ': ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine());
    if (str_starts_with($path, '/api')) fail('Gabim në server. Provo përsëri pas pak.', 500);
    render_error(500, 'Gabim në server', 'Diçka nuk funksionoi. Provo përsëri pas pak.');
}
