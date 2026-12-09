<?php
/**
 * End-to-end test of the HTTP API against a real MySQL/MariaDB server.
 *
 *   php tests/api.php
 *
 * Uses DB_HOST, DB_PORT, DB_USER and DB_PASSWORD from .env or the environment.
 * The database TEST_DB_NAME (default: salla_test) is dropped and created again,
 * so its name must end in "_test". The web server is started automatically.
 */
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';
ob_end_flush();

$dbName = env('TEST_DB_NAME', 'salla_test');
if (!preg_match('/^\w+_test$/', $dbName)) exit("TEST_DB_NAME must end in _test\n");
$port = (int)env('TEST_PORT', '8123');
$base = "http://127.0.0.1:$port";

$server = new PDO(sprintf('mysql:host=%s;port=%s', env('DB_HOST', '127.0.0.1'), env('DB_PORT', '3306')), env('DB_USER', 'root'), env('DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec("DROP DATABASE IF EXISTS `$dbName`");
$server->exec("CREATE DATABASE `$dbName` CHARACTER SET utf8mb4");
$vars = [
    'DB_NAME' => $dbName, 'APP_KEY' => bin2hex(random_bytes(32)), 'ANTHROPIC_API_KEY' => '',
    'ADMIN_NAME' => 'Test Admin', 'ADMIN_EMAIL' => 'admin@example.com', 'ADMIN_PASSWORD' => 'admin-pass-1',
];
foreach ($vars as $k => $v) putenv("$k=$v");
passthru('"' . PHP_BINARY . '" "' . APP_ROOT . '/bin/setup.php"', $code);
if ($code) exit(1);

$null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', APP_ROOT . '/public', APP_ROOT . '/api/index.php'],
    [1 => ['file', $null, 'w'], 2 => ['file', sys_get_temp_dir() . '/salla-test.log', 'w']], $pipes);
register_shutdown_function(fn() => proc_terminate($proc));
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);

/** A browser: keeps its own cookies and CSRF token. */
final class Browser
{
    public string $csrf = '';
    private CurlHandle $ch;
    private array $headers = [];

    public function __construct(private string $base)
    {
        $this->ch = curl_init();
        curl_setopt($this->ch, CURLOPT_COOKIEFILE, '');
        $this->csrf = $this->call('GET', '/api/auth')[1]['csrf'] ?? '';
    }

    /** @return array{0:int, 1:mixed, 2:string} status, decoded JSON, raw body */
    public function call(string $method, string $path, ?array $body = null, bool $csrf = true): array
    {
        $this->headers = [];
        $send = ['Content-Type: application/json'];
        if ($csrf) $send[] = 'X-CSRF-Token: ' . $this->csrf;
        curl_setopt_array($this->ch, [
            CURLOPT_URL => $this->base . $path, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_PATH_AS_IS => true, CURLOPT_HTTPHEADER => $send,
            CURLOPT_POSTFIELDS => $body === null ? '' : json_encode($body),
            CURLOPT_HEADERFUNCTION => function ($c, $line) { $this->headers[] = trim($line); return strlen($line); },
        ]);
        $raw = (string)curl_exec($this->ch);
        return [curl_getinfo($this->ch, CURLINFO_RESPONSE_CODE), json_decode($raw, true), $raw];
    }

    public function login(string $id, string $pw): array
    {
        $r = $this->call('POST', '/api/auth?resource=login', ['identifier' => $id, 'password' => $pw]);
        if ($r[0] === 200) $this->csrf = $this->call('GET', '/api/auth')[1]['csrf'];
        return $r;
    }

    public function cookies(): array
    {
        return curl_getinfo($this->ch, CURLINFO_COOKIELIST);
    }

    public function header(string $name): string
    {
        foreach ($this->headers as $h) if (stripos($h, "$name:") === 0) return trim(substr($h, strlen($name) + 1));
        return '';
    }
}

$failed = 0;
$passed = 0;
function ok(string $what, bool $ok, mixed $detail = null): void
{
    global $failed, $passed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? '  ok   ' : '  FAIL ') . $what . ($ok ? '' : '  ' . json_encode($detail, JSON_UNESCAPED_UNICODE)) . "\n";
}
$today = date('Y-m-d');
$day = fn(string $rel) => date('Y-m-d', strtotime($rel));

echo "\nRegistration and login\n";
$arta = new Browser($base);
$reg = ['name' => 'Arta Test', 'email' => 'arta@example.com', 'phone' => '+383 44 111 222', 'password' => 'arta-pass-1', 'password_confirm' => 'arta-pass-1'];
ok('passwords must match', $arta->call('POST', '/api/auth?resource=register', ['password_confirm' => 'x'] + $reg)[0] === 422);
ok('register without CSRF token is refused', $arta->call('POST', '/api/auth?resource=register', $reg, false)[0] === 419);
$r = $arta->call('POST', '/api/auth?resource=register', $reg + ['role' => 'admin']);
ok('client can register', $r[0] === 201 && $r[1]['redirect'] === '/client/dashboard', $r);
$artaId = (int)q("SELECT id FROM users WHERE email = 'arta@example.com'")->fetchColumn();
ok('"role": "admin" in the request is ignored', q('SELECT role FROM users WHERE id = ?', [$artaId])->fetchColumn() === 'client');
ok('password is stored as a hash', password_verify('arta-pass-1', (string)q('SELECT password FROM users WHERE id = ?', [$artaId])->fetchColumn()));
ok('the same email cannot register twice', (new Browser($base))->call('POST', '/api/auth?resource=register', ['email' => 'ARTA@example.com'] + $reg)[0] === 409);

$admin = new Browser($base);
$before = $admin->cookies();
$r = $admin->login('admin@example.com', 'admin-pass-1');
ok('admin can log in and is sent to the admin dashboard', $r[0] === 200 && $r[1]['redirect'] === '/admin/dashboard', $r);
ok('session id changes at login', $before !== $admin->cookies());
ok('session cookie is HttpOnly', str_contains($admin->cookies()[0] ?? '', '#HttpOnly_'));
$arta = new Browser($base);
ok('client can log in and is sent to the client dashboard', ($arta->login('arta@example.com', 'arta-pass-1')[1]['redirect'] ?? '') === '/client/dashboard');
ok('wrong password is refused', (new Browser($base))->login('arta@example.com', 'nope-nope')[0] === 401);
ok('unknown account gives the same answer', (new Browser($base))->login('nobody@example.com', 'nope-nope')[0] === 401);
ok('SQL injection in the login does nothing', (new Browser($base))->login("' OR 1=1 -- @x", "' OR 1=1 -- ")[0] === 401);

echo "\nAuthorization\n";
$anon = new Browser($base);
foreach (['stats', 'members', "members&id=$artaId", 'trainers', 'plans', 'payments', 'attendance', "payment_preview&user_id=$artaId&plan_id=1&payment_date=$today"] as $g) {
    ok("GET $g: visitor 401, client 403", $anon->call('GET', "/api/admin?resource=$g")[0] === 401 && $arta->call('GET', "/api/admin?resource=$g")[0] === 403);
}
$writes = [['POST', 'members'], ['PUT', "members&id=$artaId"], ['DELETE', "members&id=$artaId"], ['POST', 'trainers'], ['PUT', 'plans&id=1'],
           ['POST', 'payments'], ['DELETE', 'payments&id=1'], ['POST', 'attendance'], ['PUT', 'attendance&id=1'], ['POST', 'password']];
foreach ($writes as [$m, $g]) {
    ok("$m $g: client 403", $arta->call($m, "/api/admin?resource=$g", ['user_id' => $artaId, 'plan_id' => 1])[0] === 403);
}
ok('client cannot use the scanner', $arta->call('POST', '/api/qr?resource=scan', ['token' => 'x'])[0] === 403 && $arta->call('GET', '/api/qr?resource=live')[0] === 403);
ok('admin has no client API', $admin->call('GET', '/api/client?resource=me')[0] === 403);
ok('admin write without CSRF token is refused', $admin->call('POST', '/api/admin?resource=trainers', ['name' => 'X Y'], false)[0] === 419);
$r = $anon->call('GET', '/admin/dashboard');
ok('admin page: visitor goes to login', $r[0] === 302 && $anon->header('Location') === '/' && $r[2] === '', $r);
$arta->call('GET', '/admin/dashboard');
ok('admin page: client goes to the own dashboard', $arta->header('Location') === '/client/dashboard');
$admin->call('GET', '/client/dashboard');
ok('client page: admin goes to the own dashboard', $admin->header('Location') === '/admin/dashboard');
ok('admin page opens for the admin', $admin->call('GET', '/admin/dashboard')[0] === 200);
ok('pages are never cached', str_contains($admin->header('Cache-Control'), 'no-store'));
$arta->call('GET', '/api/client?resource=me');
ok('API responses are never cached', str_contains($arta->header('Cache-Control'), 'no-store'));
foreach (['/.env', '/includes/auth.php', '/database/schema.sql', '/../.env', '/%2e%2e/.env.example', '/config.php'] as $p) {
    ok("$p is not served", $anon->call('GET', $p)[0] === 404);
}

echo "\nTrainers and plans\n";
$r = $admin->call('POST', '/api/admin?resource=trainers', ['name' => 'Besnik Test', 'email' => 'besnik@example.com', 'phone' => '044 222 333', 'specialization' => 'Forcë', 'description' => 'Test']);
$tid = $r[1]['id'] ?? 0;
ok('add trainer', $r[0] === 201, $r);
ok('edit trainer', $admin->call('PUT', "/api/admin?resource=trainers&id=$tid", ['name' => 'Besnik Trajneri', 'specialization' => 'Fuqi'])[0] === 200);
ok('change a plan price', $admin->call('PUT', '/api/admin?resource=plans&id=1', ['name' => 'Mujor', 'price' => '30', 'description' => ''])[0] === 200
    && $admin->call('GET', '/api/admin?resource=plans')[1][0]['price'] === '30.00');

echo "\nMembers\n";
$r = $admin->call('POST', '/api/admin?resource=members', ['name' => 'Dren Test', 'email' => 'dren@example.com', 'phone' => '', 'trainer_id' => $tid, 'password' => 'dren-pass-1']);
$dren = $r[1]['id'] ?? 0;
ok('add member without payment: pending', $r[0] === 201 && $admin->call('GET', "/api/admin?resource=members&id=$dren")[1]['status'] === 'pending', $r);
$r = $admin->call('POST', '/api/admin?resource=members', ['name' => 'Era Test', 'email' => 'era@example.com', 'with_payment' => true, 'plan_id' => 2, 'amount' => '65', 'payment_method' => 'card', 'payment_date' => $today]);
$era = $r[1]['id'] ?? 0;
$p = $admin->call('GET', "/api/admin?resource=members&id=$era")[1];
ok('add member with payment: active for 3 months', $p['status'] === 'active' && $p['end_date'] === add_months($today, 3) && $p['paid_total'] === '65.00', $p);
$n = (int)q('SELECT COUNT(*) FROM users')->fetchColumn();
$r = $admin->call('POST', '/api/admin?resource=members', ['name' => 'Half Test', 'email' => 'half@example.com', 'with_payment' => true, 'plan_id' => 2, 'amount' => 'abc', 'payment_method' => 'card', 'payment_date' => $today]);
ok('a bad payment does not leave half a member', $r[0] === 422 && $n === (int)q('SELECT COUNT(*) FROM users')->fetchColumn(), $r);
ok('edit member and assign trainer', $admin->call('PUT', "/api/admin?resource=members&id=$artaId", ['name' => 'Arta Testi', 'email' => 'arta@example.com', 'phone' => '044 999 888', 'trainer_id' => $tid])[0] === 200
    && $admin->call('GET', "/api/admin?resource=members&id=$artaId")[1]['trainer'] === 'Besnik Trajneri');
ok('email of another member is refused', $admin->call('PUT', "/api/admin?resource=members&id=$artaId", ['name' => 'Arta Testi', 'email' => 'era@example.com'])[0] === 409);
ok('trainer shows the number of members', (int)$admin->call('GET', '/api/admin?resource=trainers')[1][0]['members'] === 2);
foreach (['Arta' => 1, 'era@exa' => 1, '999 888' => 1, '%' => 0] as $s => $want) {
    ok("search \"$s\" finds $want", $admin->call('GET', '/api/admin?resource=members&q=' . rawurlencode((string)$s))[1]['total'] === $want);
}
ok('the admin account cannot be read or deleted as a member', $admin->call('DELETE', '/api/admin?resource=members&id=1')[0] === 404 && $admin->call('GET', '/api/admin?resource=members&id=1')[0] === 404);

echo "\nPayments extend the membership\n";
$pay = fn(int $uid, int $plan, string $date, array $more = []) => $admin->call('POST', '/api/admin?resource=payments', $more + ['user_id' => $uid, 'plan_id' => $plan, 'amount' => '30', 'payment_method' => 'cash', 'payment_date' => $date]);
$set = fn(int $uid, ?string $s, ?string $e) => q('UPDATE memberships SET start_date = ?, end_date = ?, status = ? WHERE user_id = ?', [$s, $e, status_for($e), $uid]);
$end = fn(int $uid) => q('SELECT end_date FROM memberships WHERE user_id = ?', [$uid])->fetchColumn();
foreach ([1 => [1, 'monthly'], 2 => [3, 'quarterly'], 3 => [12, 'annual']] as $plan => [$months, $label]) {
    $set($dren, $day('-10 days'), $day('+5 days'));
    $pay($dren, $plan, $today);
    ok("$label, active: +$months from the current end date", $end($dren) === add_months($day('+5 days'), $months), $end($dren));
    $set($dren, $day('-60 days'), $day('-20 days'));
    $preview = $admin->call('GET', "/api/admin?resource=payment_preview&user_id=$dren&plan_id=$plan&payment_date=$today")[1];
    $pay($dren, $plan, $today);
    ok("$label, expired: +$months from the payment date, as the preview said", $end($dren) === add_months($today, $months) && $preview['end_date'] === $end($dren), $end($dren));
}
$set($dren, null, null);
$same = ['request_id' => '11111111-2222-3333-4444-555555555555'];
$a = $pay($dren, 1, $today, $same);
$b = $pay($dren, 1, $today, $same);
ok('the same form sent twice is charged once', $a[1]['id'] === $b[1]['id'] && $end($dren) === add_months($today, 1));
ok('future payment date is refused', $pay($dren, 1, $day('+1 day'))[0] === 422);
ok('unknown method, plan or member is refused', $pay($dren, 1, $today, ['payment_method' => 'gold'])[0] === 422 && $pay($dren, 99, $today)[0] === 422 && $pay(9999, 1, $today)[0] === 404);
$c = $pay($dren, 3, $today)[1]['id'];
ok('an older payment cannot be cancelled', $admin->call('DELETE', "/api/admin?resource=payments&id={$a[1]['id']}")[0] === 409);
ok('cancelling the newest payment restores the date', $admin->call('DELETE', "/api/admin?resource=payments&id=$c")[0] === 200 && $end($dren) === add_months($today, 1));
$r = $admin->call('GET', "/api/admin?resource=payments&user_id=$era&from=$today&to=$today")[1];
ok('filter payments by member and date', $r['total'] === 1 && $r['amount_total'] === '65.00', $r);
ok('search payments', $admin->call('GET', '/api/admin?resource=payments&q=Dren')[1]['total'] === 7);

echo "\nAttendance\n";
$enter = fn(int $uid) => $admin->call('POST', '/api/admin?resource=attendance', ['user_id' => $uid]);
$set($artaId, null, null);
ok('unpaid member cannot enter', $enter($artaId)[0] === 422);
$set($artaId, $day('-31 days'), $day('-1 day'));
$r = $enter($artaId);
ok('expired member cannot enter', $r[0] === 422 && $r[1]['denied'] === true && (int)q('SELECT COUNT(*) FROM attendance WHERE user_id = ?', [$artaId])->fetchColumn() === 0);
q("UPDATE memberships SET status = 'active' WHERE user_id = ?", [$artaId]);
ok('a wrong status column does not open the door', $enter($artaId)[0] === 422);
$set($artaId, $day('-30 days'), $today);
ok('entry is allowed on the last day', $enter($artaId)[0] === 201);
ok('double click does not register twice', $enter($artaId)[0] === 409);
ok('valid member can enter', $enter($era)[0] === 201);
$r = $admin->call('GET', "/api/admin?resource=attendance&from=$today&to=$today")[1];
ok("today's attendance", $r['total'] === 2 && (int)$r['items'][0]['inside'] === 1, $r);
ok('filter attendance by date and member', $admin->call('GET', '/api/admin?resource=attendance&to=' . $day('-1 day'))[1]['total'] === 0 && $admin->call('GET', "/api/admin?resource=attendance&user_id=$era")[1]['total'] === 1);
$visit = $r['items'][0]['id'];
ok('register the exit, once', $admin->call('PUT', "/api/admin?resource=attendance&id=$visit")[0] === 200 && $admin->call('PUT', "/api/admin?resource=attendance&id=$visit")[0] === 409);

echo "\nQR entry\n";
$drenB = new Browser($base);
$drenB->login('dren@example.com', 'dren-pass-1');
$scan = fn(string $t) => $admin->call('POST', '/api/qr?resource=scan', ['token' => $t]);
$token = $drenB->call('GET', '/api/qr?resource=token')[1]['token'];
ok('a code changed to another member is refused', $scan((string)preg_replace('/^SALLA\.\d+/', "SALLA.$era", $token))[0] === 422);
ok('entry by QR', ($scan($token)[1]['action'] ?? '') === 'entry');
ok('immediate second scan is refused', $scan($token)[0] === 409);
q('UPDATE attendance SET entry_time = entry_time - INTERVAL 45 MINUTE WHERE user_id = ?', [$dren]);
$r = $scan($drenB->call('GET', '/api/qr?resource=token')[1]['token']);
ok('second scan registers the exit', ($r[1]['action'] ?? '') === 'exit' && $r[1]['minutes'] === 45, $r);
q('UPDATE attendance SET entry_time = entry_time - INTERVAL 1 HOUR, exit_time = exit_time - INTERVAL 1 HOUR WHERE user_id = ?', [$dren]);
$set($dren, $day('-40 days'), $day('-2 days'));
$r = $scan($drenB->call('GET', '/api/qr?resource=token')[1]['token']);
ok('expired member is refused by the scanner too', $r[0] === 422 && ($r[1]['denied'] ?? false) === true, $r);

echo "\nClient area\n";
$me = $arta->call('GET', "/api/client?resource=me&id=$era&user_id=$era")[1];
ok('a client only gets the own profile, whatever the URL says', $me['email'] === 'arta@example.com' && !isset($me['password']), $me);
ok('trainer, days left and "expiring soon"', $me['trainer'] === 'Besnik Trajneri' && $me['days_left'] === 0 && $me['expiring_soon'] === true, $me);
$r = $drenB->call('GET', "/api/client?resource=payments&user_id=$era")[1];
ok('own payments only', $r['total'] === 7 && $r['amount_total'] === '210.00', $r);
ok('own visits only', $arta->call('GET', "/api/client?resource=attendance&user_id=$era")[1]['total'] === 1);
$arta->call('PUT', "/api/client?resource=me&id=$era", ['phone' => '+383 49 000 111', 'name' => 'Hacker', 'role' => 'admin', 'id' => $era, 'user_id' => $era]);
$me = q('SELECT name, phone, role FROM users WHERE id = ?', [$artaId])->fetch();
ok('only the own phone number changes', $me === ['name' => 'Arta Testi', 'phone' => '+383 49 000 111', 'role' => 'client'] && q('SELECT phone FROM users WHERE id = ?', [$era])->fetchColumn() === '', $me);
$other = new Browser($base);
$other->login('arta@example.com', 'arta-pass-1');
$change = fn(string $current) => $arta->call('POST', '/api/client?resource=password', ['current_password' => $current, 'new_password' => 'arta-pass-2', 'new_password_confirm' => 'arta-pass-2']);
ok('password change needs the current password', $change('wrong-one')[0] === 422);
$r = $change('arta-pass-1');
$arta->csrf = $r[1]['csrf'] ?? '';
ok('password change works and this session stays', $r[0] === 200 && $arta->call('PUT', '/api/client?resource=me', ['phone' => '+383 49 000 112'])[0] === 200, $r);
ok('other sessions are signed out', $other->call('GET', '/api/client?resource=me')[0] === 401);
ok('the old password stops working', (new Browser($base))->login('arta@example.com', 'arta-pass-1')[0] === 401 && (new Browser($base))->login('arta@example.com', 'arta-pass-2')[0] === 200);

echo "\nStatistics come from the database\n";
$s = $admin->call('GET', '/api/admin?resource=stats')[1];
$real = q('SELECT SUM(amount) FROM payments WHERE payment_date >= ?', [date('Y-m-01')])->fetchColumn();
ok('active 2, expired 1, expiring 1', [$s['active'], $s['expired'], $s['expiring']] === [2, 1, 1], $s);
ok('revenue of the month', $s['revenue_month'] === $real, $s);
ok('visits today', $s['visits_today'] === (int)q('SELECT COUNT(*) FROM attendance WHERE DATE(entry_time) = CURDATE()')->fetchColumn(), $s);

echo "\nDeleting\n";
ok('delete member', $admin->call('DELETE', "/api/admin?resource=members&id=$dren")[0] === 200);
ok('revenue stays, the person is gone', $admin->call('GET', '/api/admin?resource=stats')[1]['revenue_month'] === $real
    && !q('SELECT 1 FROM attendance WHERE user_id = ?', [$dren])->fetchColumn() && !q('SELECT 1 FROM payments WHERE user_id = ?', [$dren])->fetchColumn());
ok('the deleted member is signed out', $drenB->call('GET', '/api/client?resource=me')[0] === 401);
ok('delete trainer, members stay', $admin->call('DELETE', "/api/admin?resource=trainers&id=$tid")[0] === 200 && $admin->call('GET', "/api/admin?resource=members&id=$artaId")[1]['trainer'] === null);

echo "\nLogout and throttling\n";
$admin->call('POST', '/api/auth?resource=logout');
ok('logout ends the session', $admin->call('GET', '/api/admin?resource=stats')[0] === 401);
q('DELETE FROM login_attempts');
$guess = new Browser($base);
for ($i = 0, $codes = []; $i < 6; $i++) $codes[] = $guess->login('admin@example.com', "guess-$i")[0];
ok('the 6th wrong password is blocked', $codes === [401, 401, 401, 401, 401, 429], $codes);
ok('then even the right password has to wait', (new Browser($base))->login('admin@example.com', 'admin-pass-1')[0] === 429);

echo $failed ? "\n$failed failed, $passed passed\n" : "\nAll $passed passed\n";
exit($failed ? 1 : 0);
