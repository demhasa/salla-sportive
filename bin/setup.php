<?php
/**
 * Creates the tables and an administrator account.
 *
 *   php bin/setup.php
 *
 * It uses the database from .env, so it can also prepare the production
 * database: put its credentials in .env (or in the environment) and run it.
 * Running it again is safe. If the e-mail already belongs to an administrator,
 * it sets a new password, which also helps when the password is forgotten.
 *
 * Without questions (scripts, CI): set ADMIN_NAME, ADMIN_EMAIL, ADMIN_PASSWORD.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require __DIR__ . '/../includes/bootstrap.php';
ob_end_flush();

function ask(string $question, string $env): string
{
    if (env($env) !== '') return env($env);
    echo "$question: ";
    return trim((string)fgets(STDIN));
}

try {
    app_key();
    echo 'Database: ' . env('DB_NAME') . ' on ' . env('DB_HOST', '127.0.0.1') . "\n";

    $sql = (string)preg_replace('/^\s*--.*$/m', '', (string)file_get_contents(APP_ROOT . '/database/schema.sql'));
    foreach (array_filter(array_map('trim', preg_split('/;\s*(?:\r?\n|$)/', $sql))) as $statement) db()->exec($statement);
    echo "Tables: ready\n\nAdministrator account\n";

    $name = name_field(['name' => ask('  Name', 'ADMIN_NAME')]);
    $email = email_field(['email' => ask('  E-mail', 'ADMIN_EMAIL')]);
    $password = valid_password(ask('  Password (8+ characters)', 'ADMIN_PASSWORD'));
    $hash = password_hash($password, PASSWORD_DEFAULT);

    $existing = q('SELECT id, role FROM users WHERE email = ?', [$email])->fetch();
    if ($existing && $existing['role'] !== 'admin') throw new ApiError('This e-mail belongs to a member. Use another one for the administrator.');
    if ($existing) q('UPDATE users SET name = ?, password = ? WHERE id = ?', [$name, $hash, $existing['id']]);
    else q("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'admin')", [$name, $email, $hash]);

    echo $existing ? "\nPassword updated.\n" : "\nDone. You can sign in now.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "\nSetup failed: " . $e->getMessage() . "\n");
    exit(1);
}
