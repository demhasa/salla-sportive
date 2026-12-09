<?php
/**
 * The business rules: how payments extend a membership and who may enter.
 * Every route (admin panel, QR scanner, member creation) goes through here.
 */
declare(strict_types=1);

const EXPIRING_DAYS = 7;              // "expiring soon" starts this many days before the end
const DUPLICATE_ENTRY_SECONDS = 300;  // a second manual entry within this time is a double click
const OPEN_VISIT_HOURS = 6;           // a visit without exit counts as "inside" for this long
const PAYMENT_METHODS = ['cash', 'bank_transfer', 'card'];

/** Live status. Based on the dates, so it is right even if nobody opened the app for days. */
const STATUS_SQL = "CASE WHEN m.end_date IS NULL THEN 'pending' WHEN m.end_date < CURDATE() THEN 'expired' ELSE 'active' END";

/**
 * Adds calendar months. 31 January + 1 month is the last day of February,
 * not 3 March as PHP's "+1 month" would give.
 */
function add_months(string $date, int $months): string
{
    [$y, $m, $d] = array_map('intval', explode('-', $date));
    $total = $y * 12 + ($m - 1) + $months;
    $y = intdiv($total, 12);
    $m = $total % 12 + 1;
    $last = (int)(new DateTimeImmutable(sprintf('%04d-%02d-01', $y, $m)))->format('t');
    return sprintf('%04d-%02d-%02d', $y, $m, min($d, $last));
}

/**
 * The rule for automatic extension:
 *  - membership still active on the payment date: continue from its end date;
 *  - expired (or never paid): start from the payment date.
 *
 * @return array{start_date:string, end_date:string, period_start:string}
 */
function extend_membership(?string $start, ?string $end, string $paymentDate, int $months): array
{
    $active = $end !== null && $end >= $paymentDate;
    $from = $active ? $end : $paymentDate;
    return [
        'start_date' => $active && $start !== null ? $start : $paymentDate,
        'end_date' => add_months($from, $months),
        'period_start' => $from,
    ];
}

function status_for(?string $end): string
{
    if ($end === null) return 'pending';
    return $end < date('Y-m-d') ? 'expired' : 'active';
}

/** Keeps the stored status column in step with the calendar (no cron job needed). */
function sync_statuses(): void
{
    q("UPDATE memberships SET status = 'expired' WHERE status = 'active' AND end_date < CURDATE()");
}

function days_left(?string $end): int
{
    if ($end === null) return 0;
    return max(0, (int)(new DateTimeImmutable(date('Y-m-d')))->diff(new DateTimeImmutable($end))->format('%r%a'));
}

/** Creates a client with an unpaid membership. The role is fixed here on purpose. */
function create_client(string $name, string $email, string $phone, ?string $password, ?int $planId = null, ?int $trainerId = null): int
{
    return transaction(function () use ($name, $email, $phone, $password, $planId, $trainerId): int {
        try {
            q("INSERT INTO users (name, email, phone, password, role, created_at) VALUES (?, ?, ?, ?, 'client', ?)",
                [$name, $email, $phone, $password === null ? null : password_hash($password, PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
        } catch (PDOException $e) {
            if (is_duplicate($e)) throw new ApiError('Ky email është i regjistruar tashmë.', 409, ['field' => 'email']);
            throw $e;
        }
        $id = (int)db()->lastInsertId();
        q("INSERT INTO memberships (user_id, plan_id, trainer_id, status, created_at) VALUES (?, ?, ?, 'pending', ?)", [$id, $planId, $trainerId, date('Y-m-d H:i:s')]);
        return $id;
    });
}

/** Payments go first, so that revenue stays correct without keeping the person. */
function delete_client(int $userId): void
{
    transaction(function () use ($userId): void {
        lock_membership($userId);
        q('UPDATE payments SET user_id = NULL, membership_id = NULL WHERE user_id = ?', [$userId]);
        q("DELETE FROM users WHERE id = ? AND role = 'client'", [$userId]); // membership and attendance cascade
    });
}

function find_plan(int $id): array
{
    $p = q('SELECT id, name, duration_months, price FROM membership_plans WHERE id = ?', [$id])->fetch();
    if (!$p) throw new ApiError('Zgjidh një plan.', 422, ['field' => 'plan_id']);
    return $p;
}

/** Locks the membership so that two simultaneous requests cannot both change it. */
function lock_membership(int $userId): array
{
    $m = q("SELECT m.*, u.name FROM memberships m JOIN users u ON u.id = m.user_id
            WHERE m.user_id = ? AND u.role = 'client' FOR UPDATE", [$userId])->fetch();
    if (!$m) throw new ApiError('Anëtari nuk u gjet.', 404, ['field' => 'user_id']);
    return $m;
}

/** Validated payment fields, shared by "new payment" and "new member with payment". */
function payment_fields(array $in): array
{
    $plan = find_plan(int_in($in, 'plan_id'));
    $amount = money_field($in, 'amount', 'Shuma');
    $date = date_field($in, 'payment_date', 'Data e pagesës');
    if ($date > date('Y-m-d')) throw new ApiError('Data e pagesës nuk mund të jetë në të ardhmen.', 422, ['field' => 'payment_date']);
    $method = str($in, 'payment_method');
    if (!in_array($method, PAYMENT_METHODS, true)) throw new ApiError('Zgjidh mënyrën e pagesës.', 422, ['field' => 'payment_method']);
    $request = strtolower(str($in, 'request_id'));
    return [
        'plan' => $plan,
        'amount' => $amount,
        'payment_date' => $date,
        'payment_method' => $method,
        'request_id' => preg_match('/^[a-f0-9-]{36}$/', $request) ? $request : null,
    ];
}

/** Stores a payment and extends the membership: both happen, or neither. */
function register_payment(int $userId, array $p): array
{
    return transaction(function () use ($userId, $p): array {
        $m = lock_membership($userId);
        if ($p['request_id'] !== null) {
            $same = q('SELECT id, user_id FROM payments WHERE request_id = ?', [$p['request_id']])->fetch();
            if ($same) { // the same form was sent twice: answer again, charge once
                if ((int)$same['user_id'] !== $userId) throw new ApiError('Kjo pagesë është regjistruar tashmë.', 409);
                return ['id' => (int)$same['id'], 'name' => $m['name'], 'end_date' => $m['end_date']];
            }
        }
        $x = extend_membership($m['start_date'], $m['end_date'], $p['payment_date'], (int)$p['plan']['duration_months']);
        q('INSERT INTO payments (user_id, membership_id, plan_id, amount, payment_method, payment_date,
                                 period_start, period_end, previous_start, previous_end, request_id, created_at)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$userId, $m['id'], $p['plan']['id'], $p['amount'], $p['payment_method'], $p['payment_date'],
             $x['period_start'], $x['end_date'], $m['start_date'], $m['end_date'], $p['request_id'], date('Y-m-d H:i:s')]);
        $id = (int)db()->lastInsertId();
        q('UPDATE memberships SET plan_id = ?, start_date = ?, end_date = ?, status = ? WHERE id = ?',
            [$p['plan']['id'], $x['start_date'], $x['end_date'], status_for($x['end_date']), $m['id']]);
        return ['id' => $id, 'name' => $m['name'], 'end_date' => $x['end_date']];
    });
}

/**
 * Cancels a payment entered by mistake and puts the membership dates back.
 * Only the member's newest payment can be cancelled, and only while the dates
 * are still the ones it produced. Anything else would corrupt the history.
 */
function cancel_payment(int $paymentId): void
{
    transaction(function () use ($paymentId): void {
        $userId = q('SELECT user_id FROM payments WHERE id = ?', [$paymentId])->fetchColumn();
        if ($userId === false) throw new ApiError('Pagesa nuk u gjet.', 404);
        if ($userId === null) throw new ApiError('Anëtari i kësaj pagese është fshirë, prandaj pagesa nuk mund të anulohet.', 409);
        $m = lock_membership((int)$userId);
        $list = q('SELECT * FROM payments WHERE user_id = ? ORDER BY id DESC LIMIT 2', [$userId])->fetchAll();
        $p = $list[0] ?? null;
        if (!$p || (int)$p['id'] !== $paymentId) throw new ApiError('Mund të anulohet vetëm pagesa e fundit e anëtarit.', 409);
        if ($p['period_end'] === null || $p['period_end'] !== $m['end_date']) {
            throw new ApiError('Datat e anëtarësimit janë ndryshuar pas kësaj pagese, prandaj ajo nuk mund të anulohet.', 409);
        }
        $plan = $list[1]['plan_id'] ?? ($p['previous_end'] === null ? null : $m['plan_id']);
        q('UPDATE memberships SET plan_id = ?, start_date = ?, end_date = ?, status = ? WHERE id = ?',
            [$plan, $p['previous_start'], $p['previous_end'], status_for($p['previous_end']), $m['id']]);
        q('DELETE FROM payments WHERE id = ?', [$paymentId]);
    });
}

/** Throws unless the membership allows entry today. */
function assert_may_enter(array $m): void
{
    $today = date('Y-m-d');
    $why = null;
    if ($m['end_date'] === null) $why = 'anëtarësimi ende nuk është paguar.';
    elseif ($m['end_date'] < $today) $why = 'anëtarësimi ka skaduar më ' . implode('.', array_reverse(explode('-', $m['end_date']))) . '.';
    elseif ($m['start_date'] !== null && $m['start_date'] > $today) $why = 'anëtarësimi ende nuk ka filluar.';
    if ($why !== null) {
        throw new ApiError("Hyrja nuk lejohet: $why", 422, ['denied' => true, 'name' => $m['name'], 'user_id' => (int)$m['user_id']]);
    }
}

function last_visit(int $userId): array|false
{
    return q('SELECT id, exit_time, TIMESTAMPDIFF(SECOND, entry_time, NOW()) AS since_entry,
                     TIMESTAMPDIFF(SECOND, COALESCE(exit_time, entry_time), NOW()) AS since_last
              FROM attendance WHERE user_id = ? ORDER BY entry_time DESC, id DESC LIMIT 1', [$userId])->fetch();
}

function insert_entry(array $m): int
{
    $now = date('Y-m-d H:i:s');
    q('INSERT INTO attendance (user_id, membership_id, entry_time, created_at) VALUES (?, ?, ?, ?)', [$m['user_id'], $m['id'], $now, $now]);
    return (int)db()->lastInsertId();
}

/** Entry registered by staff. Expired members are refused here, on the server. */
function register_entry(int $userId): array
{
    return transaction(function () use ($userId): array {
        $m = lock_membership($userId);
        assert_may_enter($m);
        $last = last_visit($userId);
        if ($last && (int)$last['since_entry'] < DUPLICATE_ENTRY_SECONDS) {
            throw new ApiError($m['name'] . ': hyrja u regjistrua pak më parë.', 409, ['name' => $m['name']]);
        }
        return ['id' => insert_entry($m), 'name' => $m['name'], 'days_left' => days_left($m['end_date']), 'end_date' => $m['end_date']];
    });
}
