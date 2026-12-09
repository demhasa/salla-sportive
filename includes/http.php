<?php
/** Requests, responses and security headers. */
declare(strict_types=1);

/** An expected problem that is shown to the user (validation, conflict...). */
final class ApiError extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422, public readonly array $extra = [])
    {
        parent::__construct($message);
    }
}

/** Sends JSON and stops. */
function out(mixed $data, int $status = 200): never
{
    if (ob_get_length()) ob_clean();
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    security_headers();
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function fail(string $message, int $status = 422, array $extra = []): never
{
    out(['error' => $message] + $extra, $status);
}

/** Headers for every dynamic response. Nothing dynamic may ever be cached. */
function security_headers(): void
{
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(self), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
    header_remove('X-Powered-By');
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

/**
 * The visitor's address, for throttling. Vercel overwrites X-Real-IP itself, so
 * it can be trusted there; anywhere else a client could forge that header.
 */
function client_ip(): string
{
    if (on_vercel() && !empty($_SERVER['HTTP_X_REAL_IP'])) return (string)$_SERVER['HTTP_X_REAL_IP'];
    return (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

function method(): string
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
}

/** The JSON body as an array. */
function body(): array
{
    static $body = null;
    if ($body === null) {
        $raw = json_decode((string)file_get_contents('php://input'), true);
        $body = is_array($raw) ? $raw : [];
    }
    return $body;
}

/** A trimmed string from user input. Arrays and other types become ''. */
function str(array $in, string $key): string
{
    $v = $in[$key] ?? '';
    return is_string($v) || is_int($v) || is_float($v) ? trim((string)$v) : '';
}

/** A positive whole number from user input, or 0. */
function int_in(array $in, string $key): int
{
    $v = str($in, $key);
    return ctype_digit($v) && strlen($v) < 10 ? (int)$v : 0;
}

/** [limit, offset, page] for lists. Always integers, so safe inside SQL. */
function paging(int $perPage = 20): array
{
    $page = min(100000, max(1, int_in($_GET, 'page')));
    return [$perPage, ($page - 1) * $perPage, $page];
}

/** LIKE pattern in which % and _ typed by the user are ordinary characters. */
function like(string $s): string
{
    return '%' . addcslashes($s, '%_\\') . '%';
}
