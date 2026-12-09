<?php
// QR dinamik, hyrje/dalje, "tani në sallë" dhe statistikat e klientit (vetëm orët e hyrjes)
ob_start();
ini_set('display_errors', '0');
session_start();
require 'config.php';
header('Content-Type: application/json; charset=utf-8');

const QR_WINDOW = 30; // sekonda
$SECRET = hash('sha256', ($pass ?? '') . '|' . ($db ?? '') . '|salla-qr');

function out($data, $code = 200) {
    if (ob_get_length()) ob_clean();
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function sign($mid, $w) { global $SECRET; return substr(hash_hmac('sha256', $mid . '.' . $w, $SECRET), 0, 16); }
function member_id() {
    if (empty($_SESSION['member_id'])) out(['error' => 'Duhet të kyçesh si klient.'], 401);
    return (int)$_SESSION['member_id'];
}
function staff_only() {
    if (empty($_SESSION['admin'])) out(['error' => 'Vetëm për stafin. Kyçu si admin.'], 401);
}

function member_stats(PDO $pdo, int $mid): array {
    $today = $pdo->query("SELECT CURDATE()")->fetchColumn();
    $st = $pdo->prepare("SELECT DATE(koha) AS dita,
            (YEARWEEK(koha,1) = YEARWEEK(CURDATE(),1)) AS kjo,
            (YEARWEEK(koha,1) = YEARWEEK(CURDATE() - INTERVAL 7 DAY,1)) AS kaluar,
            TIMESTAMPDIFF(MINUTE, koha, dalja) AS min
        FROM ardhjet WHERE anetar_id=? AND koha >= CURDATE() - INTERVAL 60 DAY ORDER BY koha DESC");
    $st->execute([$mid]);
    $rows = $st->fetchAll();
    $s = ['vizita_kjo' => 0, 'minuta_kjo' => 0, 'vizita_kaluar' => 0, 'minuta_kaluar' => 0];
    $days = []; $closed = [];
    foreach ($rows as $r) {
        $days[$r['dita']] = true;
        if ($r['kjo']) {
            $s['vizita_kjo']++;
            if ($r['min'] !== null) { $s['minuta_kjo'] += (int)$r['min']; $closed[] = (int)$r['min']; }
        }
        if ($r['kaluar']) {
            $s['vizita_kaluar']++;
            if ($r['min'] !== null) $s['minuta_kaluar'] += (int)$r['min'];
        }
    }
    $s['mesatarja_min'] = $closed ? (int)round(array_sum($closed) / count($closed)) : null;
    $d = new DateTime($today);
    if (!isset($days[$d->format('Y-m-d')])) $d->modify('-1 day');
    $streak = 0;
    while (isset($days[$d->format('Y-m-d')])) { $streak++; $d->modify('-1 day'); }
    $s['streak'] = $streak;
    $s['dite_pa_ardhur'] = $rows ? (int)(new DateTime($today))->diff(new DateTime($rows[0]['dita']))->days : null;
    $s['_sot'] = $today;
    return $s;
}

// Mesazhi motivues nga rregulla të qarta (përdor vetëm hyrjet)
function coach_rules(array $s): string {
    if ($s['dite_pa_ardhur'] === null) return 'Mirë se erdhe! Hapi i parë është më i rëndësishmi. Eja sot dhe bëj vetëm 20 minuta.';
    if ($s['dite_pa_ardhur'] >= 2) return 'Na ke munguar! ' . $s['dite_pa_ardhur'] . ' ditë pa stërvitje nuk është problem. Kthehu sot me 20 minuta të lehta.';
    if ($s['mesatarja_min'] !== null && $s['mesatarja_min'] < 40 && $s['vizita_kjo'] >= 1)
        return 'Seancat e tua zgjasin rreth ' . $s['mesatarja_min'] . ' minuta. Provo ta zgjasësh me 10 minuta në vizitën e radhës.';
    if ($s['vizita_kjo'] > $s['vizita_kaluar'])
        return 'Këtë javë ke ardhur më shpesh se javën e kaluar (' . $s['vizita_kjo'] . ' kundrejt ' . $s['vizita_kaluar'] . '). Vazhdo kështu!';
    if ($s['streak'] >= 3) return 'Je në seri ' . $s['streak'] . ' ditësh radhazi! Mos e prish serinë.';
    return 'Po vazhdon mirë. Synimi i javës: të paktën 3 vizita.';
}

// OPSIONALE: nëse config.php ka $anthropic_key, AI e shkruan mesazhin. Dërgohen vetëm numra, pa emra.
function coach_ai(array $s, string $fallback): array {
    global $anthropic_key;
    if (empty($anthropic_key) || !function_exists('curl_init')) return [$fallback, 'rregulla'];
    $summary = "Vizita këtë javë: {$s['vizita_kjo']}; javën e kaluar: {$s['vizita_kaluar']}; minuta këtë javë: {$s['minuta_kjo']}; "
        . "kohëzgjatja mesatare e seancës: " . ($s['mesatarja_min'] ?? 'e panjohur') . " min; ditë radhazi: {$s['streak']}; "
        . "ditë pa ardhur: " . ($s['dite_pa_ardhur'] ?? 'asnjë vizitë e fundit') . ".";
    $body = json_encode([
        'model' => 'claude-sonnet-5-5', 'max_tokens' => 150,
        'system' => 'Je trajner motivues i një salle sportive. Shkruaj 1 deri 2 fjali në shqip, miqësore, pa faj, pa këshilla mjekësore dhe pa emra. Bazohu vetëm në të dhënat e dhëna.',
        'messages' => [['role' => 'user', 'content' => $summary]],
    ], JSON_UNESCAPED_UNICODE);
    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6,
        CURLOPT_HTTPHEADER => ['content-type: application/json', 'x-api-key: ' . $anthropic_key, 'anthropic-version: 2023-06-01']]);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($res === false || $code !== 200) return [$fallback, 'rregulla'];
    $t = trim(json_decode($res, true)['content'][0]['text'] ?? '');
    return $t !== '' ? [mb_substr($t, 0, 300), 'ai'] : [$fallback, 'rregulla'];
}

try {
    $resource = $_GET['resource'] ?? '';
    $in = json_decode(file_get_contents('php://input'), true) ?? [];

    switch ($resource) {

    // ---- Klienti: kodi QR që ndryshon çdo 30 sekonda ----
    case 'token':
        $mid = member_id();
        $w = intdiv(time(), QR_WINDOW);
        out(['token' => "SALLA.$mid.$w." . sign($mid, $w), 'expires_in' => QR_WINDOW - (time() % QR_WINDOW), 'window' => QR_WINDOW]);

    // ---- Klienti: statistikat e javës dhe mesazhi motivues ----
    case 'stats':
        $mid = member_id();
        $s = member_stats($pdo, $mid);
        $key = $s['_sot'] . '|' . $s['vizita_kjo'] . '|' . $s['dite_pa_ardhur'];
        if (($_SESSION['coach']['key'] ?? '') !== $key) {
            [$txt, $src] = coach_ai($s, coach_rules($s));
            $_SESSION['coach'] = ['key' => $key, 'tekst' => $txt, 'burimi' => $src];
        }
        unset($s['_sot']);
        $s['mesazhi'] = $_SESSION['coach']['tekst'];
        $s['burimi'] = $_SESSION['coach']['burimi'];
        out($s);

    // ---- Stafi: skano QR (hyrje ose dalje) ----
    case 'scan':
        staff_only();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['error' => 'Metodë e pavlefshme.'], 405);
        $t = trim($in['token'] ?? '');
        if (!preg_match('/^SALLA\.(\d+)\.(\d+)\.([a-f0-9]{16})$/', $t, $m)) out(['ok' => false, 'mesazh' => 'Ky nuk është kod i sallës.'], 422);
        $mid = (int)$m[1]; $w = (int)$m[2];
        if (!hash_equals(sign($mid, $w), $m[3])) out(['ok' => false, 'mesazh' => 'Kod i falsifikuar.'], 422);
        if (abs(intdiv(time(), QR_WINDOW) - $w) > 1) out(['ok' => false, 'mesazh' => 'Kodi ka skaduar. Kërkoji klientit ta rifreskojë.'], 422);

        $st = $pdo->prepare("SELECT a.emri, a.mbiemri, p.emri AS plani, (a.data_skadimit >= CURDATE()) AS aktiv,
                GREATEST(DATEDIFF(a.data_skadimit, CURDATE()), 0) AS ditet
            FROM anetaret a JOIN planet p ON p.id = a.plan_id WHERE a.id=?");
        $st->execute([$mid]);
        $a = $st->fetch();
        if (!$a) out(['ok' => false, 'mesazh' => 'Anëtari nuk ekziston.'], 404);
        $info = ['emri' => $a['emri'] . ' ' . $a['mbiemri'], 'plani' => $a['plani'], 'ditet' => (int)$a['ditet']];

        $st = $pdo->prepare("SELECT id, dalja, TIMESTAMPDIFF(SECOND, COALESCE(dalja, koha), NOW()) AS pas, TIMESTAMPDIFF(MINUTE, koha, NOW()) AS min
            FROM ardhjet WHERE anetar_id=? ORDER BY id DESC LIMIT 1");
        $st->execute([$mid]);
        $last = $st->fetch();
        if ($last && (int)$last['pas'] < 8) out(['ok' => false, 'mesazh' => 'Sapo u skanua. Prit pak.'] + $info, 429);

        if ($last && $last['dalja'] === null && (int)$last['min'] < 360) {
            $pdo->prepare("UPDATE ardhjet SET dalja = NOW() WHERE id=?")->execute([$last['id']]);
            out(['ok' => true, 'veprimi' => 'dalje', 'minuta' => (int)$last['min']] + $info);
        }
        if (!$a['aktiv']) out(['ok' => false, 'veprimi' => 'refuzuar', 'mesazh' => 'Anëtarësimi ka skaduar.'] + $info);
        $pdo->prepare("INSERT INTO ardhjet (anetar_id) VALUES (?)")->execute([$mid]);
        out(['ok' => true, 'veprimi' => 'hyrje'] + $info);

    // ---- Stafi: kush është brenda tani ----
    case 'live':
        staff_only();
        $brenda = $pdo->query("SELECT CONCAT(a.emri,' ',a.mbiemri) AS emri, TIMESTAMPDIFF(MINUTE, c.koha, NOW()) AS min
            FROM ardhjet c JOIN anetaret a ON a.id = c.anetar_id
            WHERE c.dalja IS NULL AND c.koha > NOW() - INTERVAL 6 HOUR ORDER BY c.koha DESC")->fetchAll();
        $sot = (int)$pdo->query("SELECT COUNT(*) FROM ardhjet WHERE DATE(koha) = CURDATE()")->fetchColumn();
        out(['brenda' => $brenda, 'sot' => $sot]);
    }
    out(['error' => 'Kërkesë e pavlefshme.'], 400);
} catch (PDOException $e) {
    $msg = (strpos($e->getMessage(), 'dalja') !== false) ? 'Baza duhet përditësuar: ekzekuto migration_qr.sql.' : 'Gabim në server.';
    out(['error' => $msg], 500);
}
