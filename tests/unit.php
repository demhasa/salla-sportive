<?php
/** Rules that need no database. Run: php tests/unit.php */
declare(strict_types=1);

putenv('APP_KEY=' . str_repeat('t', 40));
require __DIR__ . '/../includes/bootstrap.php';
ob_end_flush();

$failed = 0;
function check(string $what, mixed $got, mixed $want): void
{
    global $failed;
    $ok = $got === $want;
    if (!$ok) $failed++;
    echo ($ok ? '  ok   ' : '  FAIL ') . $what . ($ok ? '' : ' - got ' . var_export($got, true) . ', expected ' . var_export($want, true)) . "\n";
}
function rejects(string $what, callable $fn): void
{
    try { $fn(); check($what, 'accepted', 'rejected'); } catch (ApiError) { check($what, 'rejected', 'rejected'); }
}

echo "Calendar months\n";
check('plain month', add_months('2026-03-10', 1), '2026-04-10');
check('31 Jan + 1 = 28 Feb', add_months('2026-01-31', 1), '2026-02-28');
check('31 Jan + 1 in a leap year', add_months('2028-01-31', 1), '2028-02-29');
check('30 Nov + 3 crosses the year', add_months('2026-11-30', 3), '2027-02-28');
check('December + 1', add_months('2026-12-15', 1), '2027-01-15');
check('29 Feb + 12', add_months('2028-02-29', 12), '2029-02-28');

echo "Membership extension\n";
$x = fn(?string $s, ?string $e, string $pay, int $n) => array_values(extend_membership($s, $e, $pay, $n));
check('active: continues from the end date', $x('2026-01-10', '2026-02-10', '2026-02-01', 1), ['2026-01-10', '2026-03-10', '2026-02-10']);
check('last valid day still counts as active', $x('2026-01-10', '2026-02-10', '2026-02-10', 3), ['2026-01-10', '2026-05-10', '2026-02-10']);
check('expired: starts from the payment date', $x('2026-01-10', '2026-02-10', '2026-02-11', 1), ['2026-02-11', '2026-03-11', '2026-02-11']);
check('never paid: starts from the payment date', $x(null, null, '2026-02-11', 12), ['2026-02-11', '2027-02-11', '2026-02-11']);

echo "Validation\n";
check('email is normalised', email_field(['email' => ' Arta@Example.COM ']), 'arta@example.com');
check('money accepts a comma', money_field(['a' => '25,5'], 'a', 'x'), '25.50');
check('array input becomes empty', str(['a' => ['x']], 'a'), '');
check('impossible date', is_date('2026-02-30'), false);
check('LIKE wildcards are escaped', like('50%_'), '%50\%\_%');
rejects('negative money', fn() => money_field(['a' => '-5'], 'a', 'x'));
rejects('exponent money', fn() => money_field(['a' => '1e5'], 'a', 'x'));
rejects('short password', fn() => valid_password('1234567'));
rejects('password over 72 bytes', fn() => valid_password(str_repeat('a', 73)));
rejects('phone with letters', fn() => phone_field(['phone' => '044abc123']));
rejects('bad email', fn() => email_field(['email' => 'arta@']));

echo $failed ? "\n$failed failed\n" : "\nAll passed\n";
exit($failed ? 1 : 0);
