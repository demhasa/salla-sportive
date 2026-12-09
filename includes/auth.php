<?php
/**
 * Sign-in state, CSRF, role checks and throttling.
 *
 * Every protected route calls require_role() itself. Hiding a page or a button
 * in the frontend is never treated as protection.
 */
declare(strict_types=1);

/** Changes together with the password, which signs out all other sessions. */
function password_stamp(?string $hash): string
{
    return hash_hmac('sha256', (string)$hash, app_key());
}

function login_user(array $user): void
{
    session_boot();
    session_regenerate_id(true);
    $_SESSION = [
        'uid' => (int)$user['id'],
        'stamp' => password_stamp($user['password']),
        'since' => time(),
        'csrf' => bin2hex(random_bytes(32)),
    ];
}

function logout_user(): void
{
    session_boot();
    $_SESSION = [];
    session_destroy();
    setcookie('salla_sid', '', [
        'expires' => 1, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax',
    ]);
}

/** The signed-in user, read fresh from the database, or null. */
function current_user(): ?array
{
    session_boot();
    if (empty($_SESSION['uid'])) return null;
    $u = q('SELECT id, name, email, username, phone, password, role, created_at FROM users WHERE id = ?', [$_SESSION['uid']])->fetch();
    if (!$u || !hash_equals(password_stamp($u['password']), (string)($_SESSION['stamp'] ?? ''))) {
        $_SESSION = ['csrf' => bin2hex(random_bytes(32))];
        return null;
    }
    return $u;
}

/**
 * Stops the request unless the user is signed in with one of the roles.
 * A future receptionist role only has to be added to the lists at the callers.
 */
function require_role(string ...$roles): array
{
    $u = current_user();
    if (!$u) throw new ApiError('Sesioni ka skaduar. Kyçu përsëri.', 401);
    if (!in_array($u['role'], $roles, true)) throw new ApiError('Nuk ke leje për këtë veprim.', 403);
    return $u;
}

/** Every request that changes something must carry the session's CSRF token. */
function require_csrf(): void
{
    if (in_array(method(), ['GET', 'HEAD'], true)) return;
    session_boot();
    $sent = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ($sent === '' || !hash_equals((string)$_SESSION['csrf'], $sent)) {
        throw new ApiError('Faqja ka qëndruar hapur gjatë. Rifreskoje dhe provo përsëri.', 419);
    }
}

function home_for(string $role): string
{
    return $role === 'admin' ? '/admin/dashboard' : '/client/dashboard';
}

/**
 * Counts an attempt and stops with 429 when there were more than $max within
 * the window. Returns the row id so that a successful attempt can be forgotten.
 */
function throttle(string $action, string $key, int $max, int $seconds): int
{
    $now = time();
    $bucket = hash_hmac('sha256', $action . '|' . $key, app_key());
    q('INSERT INTO login_attempts (bucket, attempted_at) VALUES (?, ?)', [$bucket, $now]);
    $id = (int)db()->lastInsertId();
    $row = q('SELECT COUNT(*) AS n, MIN(attempted_at) AS oldest FROM login_attempts WHERE bucket = ? AND attempted_at > ?', [$bucket, $now - $seconds])->fetch();
    if (random_int(1, 50) === 1) q('DELETE FROM login_attempts WHERE attempted_at < ?', [$now - 86400]);
    if ((int)$row['n'] > $max) {
        throttle_forget($id); // a blocked try does not prolong the block
        $wait = max(1, (int)ceil(((int)$row['oldest'] + $seconds - $now) / 60));
        header('Retry-After: ' . $wait * 60);
        throw new ApiError("Shumë përpjekje. Provo përsëri pas $wait " . ($wait === 1 ? 'minute.' : 'minutash.'), 429);
    }
    return $id;
}

function throttle_forget(int ...$ids): void
{
    foreach ($ids as $id) q('DELETE FROM login_attempts WHERE id = ?', [$id]);
}

/** Changes the user's own password; the current one is always required. */
function change_own_password(array $user, array $in): void
{
    $attempt = throttle('password', (string)$user['id'], 8, 900);
    if (!password_verify(raw_password($in, 'current_password'), (string)$user['password'])) {
        throw new ApiError('Fjalëkalimi aktual nuk është i saktë.', 422, ['field' => 'current_password']);
    }
    throttle_forget($attempt);
    $new = valid_password(raw_password($in, 'new_password'), 'new_password');
    if ($new !== raw_password($in, 'new_password_confirm')) {
        throw new ApiError('Fjalëkalimet nuk përputhen.', 422, ['field' => 'new_password_confirm']);
    }
    $hash = password_hash($new, PASSWORD_DEFAULT);
    q('UPDATE users SET password = ? WHERE id = ?', [$hash, $user['id']]);
    login_user(['id' => $user['id'], 'password' => $hash]); // this session stays, others end
}
