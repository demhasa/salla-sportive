<?php
/**
 * Configuration comes from environment variables. Locally they are read from
 * the .env file; on Vercel they are set in Project Settings.
 */
declare(strict_types=1);

/** Reads KEY=value lines. Variables that already exist always win. */
function load_env(string $file): void
{
    if (!is_file($file)) return;
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line, " \t\r\n\u{FEFF}");
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
        [$key, $value] = array_map('trim', explode('=', $line, 2));
        if (preg_match('/^(["\'])(.*)\1/', $value, $m)) {
            $value = $m[2];
        } else {
            $value = rtrim((string)preg_replace('/(^|\s)#.*$/', '', $value)); // trailing comment
        }
        if (getenv($key) === false) putenv("$key=$value");
    }
}

function env(string $key, string $default = ''): string
{
    $v = getenv($key);
    return $v === false || $v === '' ? $default : $v;
}

function env_bool(string $key): bool
{
    return in_array(strtolower(env($key)), ['1', 'true', 'yes', 'on'], true);
}

function on_vercel(): bool
{
    return env('VERCEL') === '1';
}
