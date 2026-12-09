<?php
/**
 * /api/auth
 *   GET                         session state and CSRF token
 *   POST   ?resource=login      one form for admins and clients
 *   POST   ?resource=register   creates a client, never an admin
 *   POST   ?resource=logout
 */
declare(strict_types=1);

if (method() === 'GET') {
    $u = current_user();
    out(['csrf' => $_SESSION['csrf'], 'role' => $u['role'] ?? null, 'redirect' => $u ? home_for($u['role']) : null]);
}

if (method() !== 'POST') fail('Metodë e pavlefshme.', 405);
require_csrf();
$in = body();

switch ($_GET['resource'] ?? '') {

case 'login':
    $id = strtolower(str($in, 'identifier'));
    $pw = raw_password($in, 'password');
    if ($id === '' || $pw === '') fail('Shkruaj email-in (ose përdoruesin) dhe fjalëkalimin.');

    $attempts = [
        throttle('login-ip', client_ip(), 40, 900),
        throttle('login-pair', client_ip() . '|' . $id, 5, 900),
        throttle('login-account', $id, 30, 900),
    ];

    $column = str_contains($id, '@') ? 'email' : 'username';
    $u = q("SELECT id, password, role FROM users WHERE $column = ?", [$id])->fetch();
    // An unknown account costs the same time as a wrong password.
    $known = $u && $u['password'] !== null;
    if (!$known) password_hash('x', PASSWORD_DEFAULT);
    if (!$known || !password_verify($pw, $u['password'])) {
        fail('Email-i (ose përdoruesi) ose fjalëkalimi nuk është i saktë.', 401);
    }

    throttle_forget(...$attempts);
    if (password_needs_rehash($u['password'], PASSWORD_DEFAULT)) {
        $u['password'] = password_hash($pw, PASSWORD_DEFAULT);
        q('UPDATE users SET password = ? WHERE id = ?', [$u['password'], $u['id']]);
    }
    login_user($u);
    out(['role' => $u['role'], 'redirect' => home_for($u['role'])]);

case 'register':
    $name = name_field($in);
    $email = email_field($in);
    $phone = phone_field($in, true);
    $pw = valid_password(raw_password($in, 'password'));
    if ($pw !== raw_password($in, 'password_confirm')) {
        fail('Fjalëkalimet nuk përputhen.', 422, ['field' => 'password_confirm']);
    }
    throttle('register', client_ip(), 10, 3600);

    $id = create_client($name, $email, $phone, $pw); // any "role" in the request is ignored
    login_user(q('SELECT id, password FROM users WHERE id = ?', [$id])->fetch());
    out(['role' => 'client', 'redirect' => home_for('client')], 201);

case 'logout':
    logout_user();
    out(['ok' => true]);
}
