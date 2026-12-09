<?php
/**
 * /api/qr?resource=...
 *   token, stats   for clients: entry code (new every 30 s) and weekly figures
 *   scan, live     for staff: entry/exit by QR and who is in the gym now
 */
declare(strict_types=1);

const QR_WINDOW = 30; // seconds

function qr_sign(int $uid, int $window): string
{
    return substr(hash_hmac('sha256', "qr|$uid|$window", app_key()), 0, 16);
}

function member_stats(int $uid): array
{
    $rows = q('SELECT DATE(entry_time) AS day,
                      (YEARWEEK(entry_time, 1) = YEARWEEK(CURDATE(), 1)) AS this_week,
                      (YEARWEEK(entry_time, 1) = YEARWEEK(CURDATE() - INTERVAL 7 DAY, 1)) AS last_week,
                      TIMESTAMPDIFF(MINUTE, entry_time, exit_time) AS minutes
               FROM attendance WHERE user_id = ? AND entry_time >= CURDATE() - INTERVAL 60 DAY ORDER BY entry_time DESC', [$uid])->fetchAll();
    $s = ['visits_this' => 0, 'visits_last' => 0, 'minutes_this' => 0, 'minutes_last' => 0];
    $days = [];
    $closed = [];
    foreach ($rows as $r) {
        $days[$r['day']] = true;
        foreach (['this', 'last'] as $w) {
            if (!$r[$w . '_week']) continue;
            $s["visits_$w"]++;
            if ($r['minutes'] !== null) $s["minutes_$w"] += (int)$r['minutes'];
        }
        if ($r['this_week'] && $r['minutes'] !== null) $closed[] = (int)$r['minutes'];
    }
    $s['average_minutes'] = $closed ? (int)round(array_sum($closed) / count($closed)) : null;

    $today = new DateTimeImmutable(date('Y-m-d'));
    $d = isset($days[$today->format('Y-m-d')]) ? $today : $today->modify('-1 day');
    for ($streak = 0; isset($days[$d->format('Y-m-d')]); $d = $d->modify('-1 day')) $streak++;
    $s['streak'] = $streak;
    $s['days_absent'] = $rows ? (int)$today->diff(new DateTimeImmutable($rows[0]['day']))->days : null;
    return $s;
}

/** Motivational message from simple rules. Uses visits only. */
function coach_rules(array $s): string
{
    if ($s['days_absent'] === null) return 'Mirë se erdhe! Hapi i parë është më i rëndësishmi. Eja sot dhe bëj vetëm 20 minuta.';
    if ($s['days_absent'] >= 2) return "Na ke munguar! {$s['days_absent']} ditë pa stërvitje nuk është problem. Kthehu sot me 20 minuta të lehta.";
    if ($s['average_minutes'] !== null && $s['average_minutes'] < 40) return "Seancat e tua zgjasin rreth {$s['average_minutes']} minuta. Provo t'i zgjasësh me 10 minuta në vizitën e radhës.";
    if ($s['visits_this'] > $s['visits_last']) return "Këtë javë ke ardhur më shpesh se javën e kaluar ({$s['visits_this']} kundrejt {$s['visits_last']}). Vazhdo kështu!";
    if ($s['streak'] >= 3) return "Ke ardhur {$s['streak']} ditë radhazi. Mos e prish serinë!";
    return 'Po vazhdon mirë. Synimi i javës: të paktën 3 vizita.';
}

/** Optional: with ANTHROPIC_API_KEY, Claude writes the message. Only numbers are sent. */
function coach_ai(array $s): ?string
{
    $key = env('ANTHROPIC_API_KEY');
    if ($key === '' || !function_exists('curl_init')) return null;
    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6,
        CURLOPT_HTTPHEADER => ['content-type: application/json', 'x-api-key: ' . $key, 'anthropic-version: 2023-06-01'],
        CURLOPT_POSTFIELDS => json_encode([
            'model' => 'claude-sonnet-5-5',
            'max_tokens' => 150,
            'system' => 'Je trajner motivues i një salle sportive. Shkruaj 1 deri 2 fjali në shqip, miqësore, pa faj, pa këshilla mjekësore dhe pa emra. Bazohu vetëm në të dhënat e dhëna.',
            'messages' => [['role' => 'user', 'content' =>
                "Vizita këtë javë: {$s['visits_this']}; javën e kaluar: {$s['visits_last']}; minuta këtë javë: {$s['minutes_this']}; "
                . 'kohëzgjatja mesatare: ' . ($s['average_minutes'] ?? 'e panjohur') . " min; ditë radhazi: {$s['streak']}; "
                . 'ditë pa ardhur: ' . ($s['days_absent'] ?? 'asnjë vizitë e fundit') . '.']],
        ], JSON_UNESCAPED_UNICODE),
    ]);
    $res = curl_exec($ch);
    if ($res === false || curl_getinfo($ch, CURLINFO_HTTP_CODE) !== 200) return null;
    foreach (json_decode((string)$res, true)['content'] ?? [] as $block) {
        if (($block['type'] ?? '') === 'text' && trim($block['text']) !== '') return mb_substr(trim($block['text']), 0, 300);
    }
    return null;
}

switch (method() . ' ' . (is_string($_GET['resource'] ?? null) ? $_GET['resource'] : '')) {

case 'GET token':
    $uid = (int)require_role('client')['id'];
    $w = intdiv(time(), QR_WINDOW);
    out(['token' => "SALLA.$uid.$w." . qr_sign($uid, $w), 'expires_in' => QR_WINDOW - time() % QR_WINDOW, 'window' => QR_WINDOW]);

case 'GET stats':
    $uid = (int)require_role('client')['id'];
    $s = member_stats($uid);
    $key = date('Y-m-d') . '|' . $s['visits_this'] . '|' . $s['days_absent'];
    if (($_SESSION['coach']['key'] ?? '') !== $key) {
        $ai = coach_ai($s);
        $_SESSION['coach'] = ['key' => $key, 'message' => $ai ?? coach_rules($s), 'ai' => $ai !== null];
    }
    out($s + ['message' => $_SESSION['coach']['message'], 'ai' => $_SESSION['coach']['ai']]);

case 'POST scan':
    require_role('admin');
    require_csrf();
    if (!preg_match('/^SALLA\.(\d{1,9})\.(\d{1,12})\.([a-f0-9]{16})$/', str(body(), 'token'), $t)) fail('Ky nuk është kod i sallës.');
    $uid = (int)$t[1];
    $w = (int)$t[2];
    if (!hash_equals(qr_sign($uid, $w), $t[3])) fail('Kodi nuk është i vlefshëm.');
    if (abs(intdiv(time(), QR_WINDOW) - $w) > 1) fail('Kodi ka skaduar. Kërkoji klientit kodin e ri.');

    out(transaction(function () use ($uid): array {
        $m = lock_membership($uid);
        $info = ['name' => $m['name'], 'days_left' => days_left($m['end_date'])];
        $last = last_visit($uid);
        if ($last && (int)$last['since_last'] < 8) throw new ApiError('Sapo u skanua. Prit pak.', 409, $info);
        // Someone who is inside may always leave, even if the membership ended meanwhile.
        if ($last && $last['exit_time'] === null && (int)$last['since_entry'] < OPEN_VISIT_HOURS * 3600) {
            q('UPDATE attendance SET exit_time = ? WHERE id = ?', [date('Y-m-d H:i:s'), $last['id']]);
            return ['action' => 'exit', 'minutes' => intdiv((int)$last['since_entry'], 60)] + $info;
        }
        assert_may_enter($m);
        insert_entry($m);
        return ['action' => 'entry'] + $info;
    }));

case 'GET live':
    require_role('admin');
    out([
        'inside' => q('SELECT u.name, TIMESTAMPDIFF(MINUTE, a.entry_time, NOW()) AS minutes FROM attendance a JOIN users u ON u.id = a.user_id
                       WHERE a.exit_time IS NULL AND a.entry_time > NOW() - INTERVAL ' . OPEN_VISIT_HOURS . ' HOUR ORDER BY a.entry_time DESC')->fetchAll(),
        'today' => (int)q('SELECT COUNT(*) FROM attendance WHERE entry_time >= CURDATE() AND entry_time < CURDATE() + INTERVAL 1 DAY')->fetchColumn(),
    ]);
}
