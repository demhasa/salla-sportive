<?php
/**
 * The HTML pages behind a login. The role is checked here, before any markup
 * is sent. All data is loaded afterwards from the (also protected) API.
 */
declare(strict_types=1);

function e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function icon(string $name): string
{
    return '<svg class="i" aria-hidden="true"><use href="/icons/sprite.svg#' . $name . '"></use></svg>';
}

function redirect(string $to): never
{
    if (ob_get_length()) ob_clean();
    security_headers();
    header('Location: ' . $to, true, 302);
    exit;
}

function render_page(string $path): never
{
    $pages = [
        '/admin/dashboard' => ['admin', 'admin', 'Paneli'],
        '/admin/scanner' => ['admin', 'scanner', 'Skaneri QR'],
        '/client/dashboard' => ['client', 'client', 'Llogaria ime'],
    ];
    if ($path === '/admin') redirect('/admin/dashboard');
    if ($path === '/client') redirect('/client/dashboard');
    if (!isset($pages[$path])) render_error(404, 'Faqja nuk u gjet', 'Kontrollo adresën ose kthehu në fillim.');

    [$role, $view, $title] = $pages[$path];
    $user = current_user();
    if (!$user) redirect('/');
    if ($user['role'] !== $role) redirect(home_for($user['role']));

    $csrf = $_SESSION['csrf'];
    if (ob_get_length()) ob_clean();
    security_headers();
    header('Content-Type: text/html; charset=utf-8');
    require __DIR__ . "/views/$view.php";
    exit;
}

function render_error(int $status, string $title, string $text): never
{
    if (ob_get_length()) ob_clean();
    http_response_code($status);
    security_headers();
    header('Content-Type: text/html; charset=utf-8');
    page_head($title);
    echo '<body class="message-page"><main><img src="/icons/mark.svg" alt="" width="72" height="72"><h1>' . e($title) . '</h1><p>' . e($text)
        . '</p><a class="btn primary" href="/">Kthehu në fillim</a></main></body></html>';
    exit;
}

function page_head(string $title, string $csrf = '', string $theme = '#141517'): void
{
    ?><!DOCTYPE html>
<html lang="sq">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e($title) ?> · Salla Sportive</title>
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="<?= e($theme) ?>">
<?php if ($csrf !== ''): ?><meta name="csrf" content="<?= e($csrf) ?>">
<?php endif ?>
<link rel="manifest" href="/manifest.json">
<link rel="icon" href="/icons/mark.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
<link rel="preload" href="/fonts/archivo.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/css/style.css">
</head>
<?php
}
