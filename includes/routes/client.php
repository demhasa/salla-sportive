<?php
/**
 * /api/client?resource=... - a member's own data.
 *
 * The user id comes only from the session. No route here reads an id from the
 * request, so there is nothing a member could change to reach someone else.
 */
declare(strict_types=1);

$me = require_role('client');
require_csrf();

$uid = (int)$me['id'];
$in = body();

switch (method() . ' ' . (is_string($_GET['resource'] ?? null) ? $_GET['resource'] : '')) {

case 'GET me':
    $m = q('SELECT m.start_date, m.end_date, ' . STATUS_SQL . ' AS status, p.name AS plan, p.duration_months,
                   t.name AS trainer, t.specialization AS trainer_specialization, t.phone AS trainer_phone
            FROM memberships m LEFT JOIN membership_plans p ON p.id = m.plan_id LEFT JOIN trainers t ON t.id = m.trainer_id
            WHERE m.user_id = ?', [$uid])->fetch() ?: ['status' => 'pending', 'end_date' => null];
    $days = days_left($m['end_date']);
    out([
        'name' => $me['name'], 'email' => $me['email'], 'phone' => $me['phone'], 'created_at' => $me['created_at'],
        'days_left' => $days,
        'expiring_soon' => $m['status'] === 'active' && $days <= EXPIRING_DAYS,
    ] + $m);

case 'PUT me': // only the phone number can be changed here
    $phone = phone_field($in, true);
    q('UPDATE users SET phone = ? WHERE id = ?', [$phone, $uid]);
    out(['phone' => $phone]);

case 'POST password':
    change_own_password($me, $in);
    out(['ok' => true, 'csrf' => $_SESSION['csrf']]);

case 'GET payments':
    [$limit, $offset, $page] = paging();
    $sum = q('SELECT COUNT(*) AS n, COALESCE(SUM(amount), 0) AS total FROM payments WHERE user_id = ?', [$uid])->fetch();
    out([
        'total' => (int)$sum['n'], 'amount_total' => $sum['total'], 'page' => $page, 'per_page' => $limit,
        'items' => q("SELECT y.payment_date, y.amount, y.payment_method, y.period_start, y.period_end, p.name AS plan
                      FROM payments y JOIN membership_plans p ON p.id = y.plan_id
                      WHERE y.user_id = ? ORDER BY y.payment_date DESC, y.id DESC LIMIT $limit OFFSET $offset", [$uid])->fetchAll(),
    ]);

case 'GET attendance':
    [$limit, $offset, $page] = paging();
    out([
        'total' => (int)q('SELECT COUNT(*) FROM attendance WHERE user_id = ?', [$uid])->fetchColumn(), 'page' => $page, 'per_page' => $limit,
        'items' => q("SELECT entry_time, exit_time FROM attendance WHERE user_id = ? ORDER BY entry_time DESC, id DESC LIMIT $limit OFFSET $offset", [$uid])->fetchAll(),
    ]);
}
