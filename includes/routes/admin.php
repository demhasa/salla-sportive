<?php
/** /api/admin?resource=... - everything here requires the admin role. */
declare(strict_types=1);

$admin = require_role('admin');
require_csrf();

$method = method();
$id = int_in($_GET, 'id');
$in = body();
$resource = (string)(is_string($_GET['resource'] ?? null) ? $_GET['resource'] : '');

/** Trainer id from the form: null when empty, an error when it does not exist. */
function trainer_field(array $in): ?int
{
    if (str($in, 'trainer_id') === '') return null;
    $id = int_in($in, 'trainer_id');
    if (!q('SELECT 1 FROM trainers WHERE id = ?', [$id])->fetchColumn()) {
        throw new ApiError('Trajneri nuk u gjet.', 422, ['field' => 'trainer_id']);
    }
    return $id;
}

/** Date filter for lists: adds conditions for ?from= and ?to= (both inclusive). */
function date_filter(string $column, array &$where, array &$params): void
{
    $from = str($_GET, 'from');
    $to = str($_GET, 'to');
    if (is_date($from)) { $where[] = "$column >= ?"; $params[] = $from; }
    if (is_date($to)) { $where[] = "$column < ? + INTERVAL 1 DAY"; $params[] = $to; }
}

switch ("$method $resource") {

// ---- Dashboard ---------------------------------------------------------
case 'GET stats':
    sync_statuses();
    $m = q('SELECT COALESCE(SUM(end_date >= CURDATE()), 0) AS active,
                   COALESCE(SUM(end_date < CURDATE()), 0) AS expired,
                   COALESCE(SUM(end_date IS NULL), 0) AS pending,
                   COALESCE(SUM(end_date BETWEEN CURDATE() AND CURDATE() + INTERVAL ' . EXPIRING_DAYS . ' DAY), 0) AS expiring
            FROM memberships')->fetch();
    $revenue = q("SELECT COALESCE(SUM(amount), 0) AS total, COUNT(*) AS n FROM payments
                  WHERE payment_date >= ? AND payment_date < ? + INTERVAL 1 MONTH", [date('Y-m-01'), date('Y-m-01')])->fetch();
    out([
        'active' => (int)$m['active'],
        'expired' => (int)$m['expired'],
        'pending' => (int)$m['pending'],
        'expiring' => (int)$m['expiring'],
        'visits_today' => (int)q('SELECT COUNT(*) FROM attendance WHERE entry_time >= CURDATE() AND entry_time < CURDATE() + INTERVAL 1 DAY')->fetchColumn(),
        'inside_now' => (int)q('SELECT COUNT(*) FROM attendance WHERE exit_time IS NULL AND entry_time > NOW() - INTERVAL ' . OPEN_VISIT_HOURS . ' HOUR')->fetchColumn(),
        'revenue_month' => $revenue['total'],
        'payments_month' => (int)$revenue['n'],
        'expiring_list' => q('SELECT u.id, u.name, u.phone, m.end_date, DATEDIFF(m.end_date, CURDATE()) AS days_left, p.name AS plan
                              FROM memberships m JOIN users u ON u.id = m.user_id LEFT JOIN membership_plans p ON p.id = m.plan_id
                              WHERE m.end_date BETWEEN CURDATE() AND CURDATE() + INTERVAL ' . EXPIRING_DAYS . ' DAY
                              ORDER BY m.end_date, u.name LIMIT 50')->fetchAll(),
        'recent_visits' => q('SELECT a.id, a.user_id, a.entry_time, a.exit_time, u.name FROM attendance a JOIN users u ON u.id = a.user_id
                              WHERE a.entry_time >= CURDATE() ORDER BY a.entry_time DESC, a.id DESC LIMIT 8')->fetchAll(),
    ]);

// ---- Members -----------------------------------------------------------
case 'GET members':
    if ($id) {
        $row = q('SELECT u.id, u.name, u.email, u.phone, u.created_at, (u.password IS NOT NULL) AS has_login,
                         m.plan_id, m.trainer_id, m.start_date, m.end_date, ' . STATUS_SQL . ' AS status,
                         p.name AS plan, p.price AS plan_price, t.name AS trainer
                  FROM users u JOIN memberships m ON m.user_id = u.id
                  LEFT JOIN membership_plans p ON p.id = m.plan_id LEFT JOIN trainers t ON t.id = m.trainer_id
                  WHERE u.id = ? AND u.role = \'client\'', [$id])->fetch();
        if (!$row) fail('Anëtari nuk u gjet.', 404);
        $row['days_left'] = days_left($row['end_date']);
        $row['visits_total'] = (int)q('SELECT COUNT(*) FROM attendance WHERE user_id = ?', [$id])->fetchColumn();
        $row['paid_total'] = q('SELECT COALESCE(SUM(amount), 0) FROM payments WHERE user_id = ?', [$id])->fetchColumn();
        $row['payments'] = q('SELECT y.id, y.amount, y.payment_method, y.payment_date, y.period_start, y.period_end, p.name AS plan
                              FROM payments y JOIN membership_plans p ON p.id = y.plan_id WHERE y.user_id = ? ORDER BY y.id DESC LIMIT 8', [$id])->fetchAll();
        $row['visits'] = q('SELECT id, entry_time, exit_time FROM attendance WHERE user_id = ? ORDER BY entry_time DESC, id DESC LIMIT 8', [$id])->fetchAll();
        out($row);
    }
    sync_statuses();
    [$limit, $offset, $page] = paging();
    $where = ["u.role = 'client'"];
    $params = [];
    if (($s = str($_GET, 'q')) !== '') {
        $where[] = '(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
        array_push($params, like($s), like($s), like($s));
    }
    $where[] = match (str($_GET, 'status')) {
        'active' => 'm.end_date >= CURDATE()',
        'expired' => 'm.end_date < CURDATE()',
        'pending' => 'm.end_date IS NULL',
        'expiring' => 'm.end_date BETWEEN CURDATE() AND CURDATE() + INTERVAL ' . EXPIRING_DAYS . ' DAY',
        default => '1 = 1',
    };
    if ($t = int_in($_GET, 'trainer_id')) { $where[] = 'm.trainer_id = ?'; $params[] = $t; }
    $from = 'FROM users u JOIN memberships m ON m.user_id = u.id
             LEFT JOIN membership_plans p ON p.id = m.plan_id LEFT JOIN trainers t ON t.id = m.trainer_id
             WHERE ' . implode(' AND ', $where);
    out([
        'total' => (int)q("SELECT COUNT(*) $from", $params)->fetchColumn(),
        'page' => $page, 'per_page' => $limit,
        'items' => q('SELECT u.id, u.name, u.email, u.phone, m.end_date, m.plan_id, ' . STATUS_SQL . " AS status,
                             GREATEST(COALESCE(DATEDIFF(m.end_date, CURDATE()), 0), 0) AS days_left, p.name AS plan, t.name AS trainer
                      $from ORDER BY u.id DESC LIMIT $limit OFFSET $offset", $params)->fetchAll(),
    ]);

case 'POST members':
    $name = name_field($in);
    $email = email_field($in);
    $phone = phone_field($in);
    $pw = raw_password($in, 'password');
    $pw = $pw === '' ? null : valid_password($pw);
    $trainer = trainer_field($in);
    // With a payment the membership starts at once; without one it stays pending.
    $payment = !empty($in['with_payment']) ? payment_fields($in) : null;
    $plan = $payment['plan']['id'] ?? (int_in($in, 'plan_id') ? find_plan(int_in($in, 'plan_id'))['id'] : null);
    $newId = transaction(function () use ($name, $email, $phone, $pw, $plan, $trainer, $payment): int {
        $newId = create_client($name, $email, $phone, $pw, $plan, $trainer);
        if ($payment) register_payment($newId, $payment);
        return $newId;
    });
    out(['id' => $newId], 201);

case 'PUT members':
    $name = name_field($in);
    $email = email_field($in);
    $phone = phone_field($in);
    $pw = raw_password($in, 'password');
    $hash = $pw === '' ? null : password_hash(valid_password($pw), PASSWORD_DEFAULT);
    $trainer = trainer_field($in);
    $plan = int_in($in, 'plan_id') ? find_plan(int_in($in, 'plan_id'))['id'] : null;
    $start = date_field($in, 'start_date', 'Fillimi', false);
    $end = date_field($in, 'end_date', 'Skadimi', false);
    if (($start === null) !== ($end === null)) fail('Plotëso të dyja datat, ose lëri të dyja bosh.', 422, ['field' => $start === null ? 'start_date' : 'end_date']);
    if ($end !== null && $end < $start) fail('Data e skadimit nuk mund të jetë para fillimit.', 422, ['field' => 'end_date']);
    if ($end !== null && $plan === null) fail('Zgjidh një plan për anëtarësimin.', 422, ['field' => 'plan_id']);
    transaction(function () use ($id, $name, $email, $phone, $hash, $trainer, $plan, $start, $end): void {
        $m = lock_membership($id);
        try {
            q('UPDATE users SET name = ?, email = ?, phone = ?, password = COALESCE(?, password) WHERE id = ?', [$name, $email, $phone, $hash, $id]);
        } catch (PDOException $e) {
            if (is_duplicate($e)) throw new ApiError('Ky email përdoret nga një llogari tjetër.', 409, ['field' => 'email']);
            throw $e;
        }
        q('UPDATE memberships SET plan_id = ?, trainer_id = ?, start_date = ?, end_date = ?, status = ? WHERE id = ?',
            [$plan, $trainer, $start, $end, status_for($end), $m['id']]);
    });
    out(['ok' => true]);

case 'DELETE members':
    delete_client($id);
    out(['ok' => true]);

// ---- Trainers ----------------------------------------------------------
case 'GET trainers':
    if ($id) {
        $t = q('SELECT id, name, email, phone, specialization, description, created_at FROM trainers WHERE id = ?', [$id])->fetch();
        if (!$t) fail('Trajneri nuk u gjet.', 404);
        $t['members'] = q('SELECT u.id, u.name, m.end_date, ' . STATUS_SQL . ' AS status, GREATEST(COALESCE(DATEDIFF(m.end_date, CURDATE()), 0), 0) AS days_left
                           FROM memberships m JOIN users u ON u.id = m.user_id WHERE m.trainer_id = ? ORDER BY u.name', [$id])->fetchAll();
        out($t);
    }
    out(q('SELECT t.id, t.name, t.email, t.phone, t.specialization, t.description,
                  (SELECT COUNT(*) FROM memberships m WHERE m.trainer_id = t.id) AS members
           FROM trainers t ORDER BY t.name')->fetchAll());

case 'POST trainers':
case 'PUT trainers':
    $row = [
        name_field($in), email_field($in, false), phone_field($in),
        text_field($in, 'specialization', 'Specializimi', 120), text_field($in, 'description', 'Përshkrimi', 1000),
    ];
    try {
        if ($method === 'POST') {
            q('INSERT INTO trainers (name, email, phone, specialization, description) VALUES (?, ?, ?, ?, ?)', $row);
            out(['id' => (int)db()->lastInsertId()], 201);
        }
        if (!q('SELECT 1 FROM trainers WHERE id = ?', [$id])->fetchColumn()) fail('Trajneri nuk u gjet.', 404);
        q('UPDATE trainers SET name = ?, email = ?, phone = ?, specialization = ?, description = ? WHERE id = ?', [...$row, $id]);
        out(['ok' => true]);
    } catch (PDOException $e) {
        if (is_duplicate($e)) fail('Ky email përdoret nga një trajner tjetër.', 409, ['field' => 'email']);
        throw $e;
    }

case 'DELETE trainers':
    if (!q('DELETE FROM trainers WHERE id = ?', [$id])->rowCount()) fail('Trajneri nuk u gjet.', 404);
    out(['ok' => true]); // members stay, without a trainer (ON DELETE SET NULL)

// ---- Plans: prices are data, not code ----------------------------------
case 'GET plans':
    out(q('SELECT p.id, p.name, p.duration_months, p.price, p.description,
                  (SELECT COUNT(*) FROM memberships m WHERE m.plan_id = p.id AND m.end_date >= CURDATE()) AS active_members
           FROM membership_plans p ORDER BY p.duration_months, p.id')->fetchAll());

case 'PUT plans':
    find_plan($id);
    q('UPDATE membership_plans SET name = ?, price = ?, description = ? WHERE id = ?',
        [text_field($in, 'name', 'Emri i planit', 80, 2), money_field($in, 'price', 'Çmimi'), text_field($in, 'description', 'Përshkrimi', 255), $id]);
    out(['ok' => true]);

// ---- Payments ----------------------------------------------------------
case 'GET payments':
    [$limit, $offset, $page] = paging();
    $where = ['1 = 1'];
    $params = [];
    if (($s = str($_GET, 'q')) !== '') {
        $where[] = '(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
        array_push($params, like($s), like($s), like($s));
    }
    if ($uid = int_in($_GET, 'user_id')) { $where[] = 'y.user_id = ?'; $params[] = $uid; }
    if (in_array($pm = str($_GET, 'payment_method'), PAYMENT_METHODS, true)) { $where[] = 'y.payment_method = ?'; $params[] = $pm; }
    date_filter('y.payment_date', $where, $params);
    $from = 'FROM payments y LEFT JOIN users u ON u.id = y.user_id JOIN membership_plans p ON p.id = y.plan_id WHERE ' . implode(' AND ', $where);
    $sum = q("SELECT COUNT(*) AS n, COALESCE(SUM(y.amount), 0) AS total $from", $params)->fetch();
    out([
        'total' => (int)$sum['n'], 'amount_total' => $sum['total'], 'page' => $page, 'per_page' => $limit,
        'items' => q("SELECT y.id, y.user_id, u.name, y.amount, y.payment_method, y.payment_date, y.period_start, y.period_end, p.name AS plan
                      $from ORDER BY y.payment_date DESC, y.id DESC LIMIT $limit OFFSET $offset", $params)->fetchAll(),
    ]);

case 'GET payment_preview': // what would this payment do? Same code as the real thing.
    $m = q("SELECT m.start_date, m.end_date FROM memberships m WHERE m.user_id = ?", [int_in($_GET, 'user_id')])->fetch();
    if (!$m) fail('Anëtari nuk u gjet.', 404);
    $date = date_field($_GET, 'payment_date', 'Data e pagesës');
    out(['current_end' => $m['end_date'], 'current_status' => status_for($m['end_date'])]
        + extend_membership($m['start_date'], $m['end_date'], $date, (int)find_plan(int_in($_GET, 'plan_id'))['duration_months']));

case 'POST payments':
    out(register_payment(int_in($in, 'user_id'), payment_fields($in)), 201);

case 'DELETE payments':
    cancel_payment($id);
    out(['ok' => true]);

// ---- Attendance --------------------------------------------------------
case 'GET attendance':
    [$limit, $offset, $page] = paging();
    $where = ['1 = 1'];
    $params = [];
    if (($s = str($_GET, 'q')) !== '') {
        $where[] = '(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
        array_push($params, like($s), like($s), like($s));
    }
    if ($uid = int_in($_GET, 'user_id')) { $where[] = 'a.user_id = ?'; $params[] = $uid; }
    date_filter('a.entry_time', $where, $params);
    $from = 'FROM attendance a JOIN users u ON u.id = a.user_id WHERE ' . implode(' AND ', $where);
    out([
        'total' => (int)q("SELECT COUNT(*) $from", $params)->fetchColumn(), 'page' => $page, 'per_page' => $limit,
        'items' => q('SELECT a.id, a.user_id, u.name, a.entry_time, a.exit_time,
                             (a.exit_time IS NULL AND a.entry_time > NOW() - INTERVAL ' . OPEN_VISIT_HOURS . " HOUR) AS inside
                      $from ORDER BY a.entry_time DESC, a.id DESC LIMIT $limit OFFSET $offset", $params)->fetchAll(),
    ]);

case 'POST attendance':
    out(register_entry(int_in($in, 'user_id')), 201);

case 'PUT attendance': // mark the exit
    if (!q('UPDATE attendance SET exit_time = ? WHERE id = ? AND exit_time IS NULL', [date('Y-m-d H:i:s'), $id])->rowCount()) {
        fail('Kjo vizitë është mbyllur tashmë.', 409);
    }
    out(['ok' => true]);

// ---- The admin's own account -------------------------------------------
case 'POST password':
    change_own_password($admin, $in);
    out(['ok' => true, 'csrf' => $_SESSION['csrf']]);
}
