<?php
/**
 * Loaded first by every PHP entry point: environment, error handling,
 * timezone and the database connection.
 */
declare(strict_types=1);

ob_start(); // swallows stray output (BOM, notices) so JSON stays valid
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

define('APP_ROOT', dirname(__DIR__));

require __DIR__ . '/env.php';
require __DIR__ . '/http.php';
require __DIR__ . '/session.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/validate.php';
require __DIR__ . '/membership.php';

load_env(APP_ROOT . '/.env');
date_default_timezone_set(env('APP_TIMEZONE', 'Europe/Tirane'));

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 8,
        ];
        if (env_bool('DB_SSL')) {
            $options[PDO::MYSQL_ATTR_SSL_CA] = ssl_ca_file();
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', env('DB_HOST', '127.0.0.1'), (int)env('DB_PORT', '3306'), env('DB_NAME')),
            env('DB_USER'),
            env('DB_PASSWORD'),
            $options
        );
        // CURDATE() and NOW() must agree with PHP, wherever the server is.
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    }
    return $pdo;
}

/** CA certificate for TLS connections. Never falls back to an unverified one. */
function ssl_ca_file(): string
{
    $ca = env('DB_SSL_CA');
    if ($ca !== '') {
        if (!str_contains($ca, 'BEGIN CERTIFICATE')) {
            if (is_file($ca)) return $ca;
            throw new RuntimeException('DB_SSL_CA is neither a certificate nor an existing file.');
        }
        $ca = str_replace('\n', "\n", $ca); // allows a one-line value in .env
        $file = sys_get_temp_dir() . '/salla-ca-' . hash('sha256', $ca) . '.pem';
        if (!is_file($file)) file_put_contents($file, $ca, LOCK_EX);
        return $file;
    }
    $known = [openssl_get_cert_locations()['default_cert_file'] ?? '', '/etc/pki/tls/certs/ca-bundle.crt', '/etc/ssl/certs/ca-certificates.crt', (string)ini_get('openssl.cafile')];
    foreach ($known as $file) {
        if ($file !== '' && is_file($file)) return $file;
    }
    throw new RuntimeException('DB_SSL is on but no CA bundle was found. Set DB_SSL_CA.');
}

/** Runs a prepared statement and returns it. */
function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

/** Runs $fn in a transaction. Joins the current one if there already is one. */
function transaction(callable $fn): mixed
{
    $pdo = db();
    if ($pdo->inTransaction()) return $fn();
    $pdo->beginTransaction();
    try {
        $result = $fn();
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function is_duplicate(PDOException $e): bool
{
    return (int)($e->errorInfo[1] ?? 0) === 1062;
}

/** Secret used for signatures and keyed hashes. */
function app_key(): string
{
    $key = env('APP_KEY');
    if (strlen($key) < 32) throw new RuntimeException('APP_KEY must be set to at least 32 random characters.');
    return $key;
}
