<?php
// API vetëm për klientët. Çdo klient sheh dhe ndryshon VETËM të dhënat e veta.
ob_start();
ini_set('display_errors', '0');
session_start();
require 'config.php';
header('Content-Type: application/json; charset=utf-8');

$method   = $_SERVER['REQUEST_METHOD'];
$resource = $_GET['resource'] ?? '';
$in       = json_decode(file_get_contents('php://input'), true) ?? [];

function out($data, $code = 200) {
    if (ob_get_length()) ob_clean();
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function required($in, $fields) {
    foreach ($fields as $f)
        if (!isset($in[$f]) || trim($in[$f]) === '') out(['error' => "Fusha '$f' është e detyrueshme."], 422);
}
function mid() {
    if (empty($_SESSION['member_id'])) out(['error' => 'Duhet të kyçesh.'], 401);
    return (int)$_SESSION['member_id'];
}

try {
    switch ($resource) {

    case 'plans':
        out($pdo->query("SELECT id, emri, cmimi, ditet FROM planet ORDER BY ditet")->fetchAll());

    case 'register':
        if ($method !== 'POST') out(['error' => 'Metodë e pavlefshme.'], 405);
        required($in, ['emri', 'mbiemri', 'email', 'fjalekalimi', 'plan_id']);
        if (!filter_var($in['email'], FILTER_VALIDATE_EMAIL)) out(['error' => 'Email i pavlefshëm.'], 422);
        if (strlen($in['fjalekalimi']) < 8) out(['error' => 'Fjalëkalimi duhet të ketë të paktën 8 karaktere.'], 422);
        $chk = $pdo->prepare("SELECT COUNT(*) FROM planet WHERE id=?");
        $chk->execute([$in['plan_id']]);
        if (!$chk->fetchColumn()) out(['error' => 'Plani nuk ekziston.'], 422);
        $ex = $pdo->prepare("SELECT COUNT(*) FROM anetaret WHERE email=?");
        $ex->execute([$in['email']]);
        if ($ex->fetchColumn()) out(['error' => 'Ky email ekziston tashmë. Nëse je klient ekzistues, kërkoji stafit të të hapë llogari.'], 409);
        // Anëtarësimi mbetet jo aktiv derisa stafi të regjistrojë pagesën
        $pdo->prepare("INSERT INTO anetaret (emri,mbiemri,email,telefoni,plan_id,fjalekalimi,data_regjistrimit,data_skadimit)
            VALUES (?,?,?,?,?,?,CURDATE(),DATE_SUB(CURDATE(), INTERVAL 1 DAY))")
            ->execute([trim($in['emri']), trim($in['mbiemri']), $in['email'], $in['telefoni'] ?? '', $in['plan_id'],
                       password_hash($in['fjalekalimi'], PASSWORD_DEFAULT)]);
        session_regenerate_id(true);
        $_SESSION['member_id'] = (int)$pdo->lastInsertId();
        out(['ok' => true], 201);

    case 'login':
        if ($method !== 'POST') out(['error' => 'Metodë e pavlefshme.'], 405);
        $st = $pdo->prepare("SELECT id, fjalekalimi FROM anetaret WHERE email=? AND fjalekalimi IS NOT NULL");
        $st->execute([$in['email'] ?? '']);
        $m = $st->fetch();
        if (!$m || !password_verify($in['password'] ?? '', $m['fjalekalimi'])) {
            usleep(500000); // ngadalëson provat e shpeshta
            out(['error' => 'Email ose fjalëkalim i gabuar.'], 401);
        }
        session_regenerate_id(true);
        $_SESSION['member_id'] = (int)$m['id'];
        out(['ok' => true]);

    case 'logout':
        unset($_SESSION['member_id']);
        out(['ok' => true]);

    case 'me':
        $id = mid();
        if ($method === 'PUT') {
            $pdo->prepare("UPDATE anetaret SET telefoni=? WHERE id=?")->execute([trim($in['telefoni'] ?? ''), $id]);
            out(['ok' => true]);
        }
        $st = $pdo->prepare("SELECT a.emri, a.mbiemri, a.email, a.telefoni, a.data_regjistrimit, a.data_skadimit,
                p.emri AS plani, p.cmimi, CONCAT(t.emri,' ',t.mbiemri) AS trajneri,
                IF(a.data_skadimit >= CURDATE(), 'Aktiv', 'Skaduar') AS statusi,
                GREATEST(DATEDIFF(a.data_skadimit, CURDATE()), 0) AS ditet_mbetura
            FROM anetaret a JOIN planet p ON p.id = a.plan_id
            LEFT JOIN trajneret t ON t.id = a.trajner_id WHERE a.id=?");
        $st->execute([$id]);
        $m = $st->fetch();
        if (!$m) { unset($_SESSION['member_id']); out(['error' => 'Llogaria nuk ekziston.'], 401); }
        out($m);

    case 'password':
        $id = mid();
        required($in, ['aktual', 'e_re']);
        if (strlen($in['e_re']) < 8) out(['error' => 'Fjalëkalimi i ri duhet të ketë të paktën 8 karaktere.'], 422);
        $st = $pdo->prepare("SELECT fjalekalimi FROM anetaret WHERE id=?");
        $st->execute([$id]);
        if (!password_verify($in['aktual'], (string)$st->fetchColumn())) out(['error' => 'Fjalëkalimi aktual është i gabuar.'], 422);
        $pdo->prepare("UPDATE anetaret SET fjalekalimi=? WHERE id=?")->execute([password_hash($in['e_re'], PASSWORD_DEFAULT), $id]);
        out(['ok' => true]);

    case 'payments':
        $st = $pdo->prepare("SELECT data_pageses, shuma, metoda FROM pagesat WHERE anetar_id=? ORDER BY data_pageses DESC, id DESC");
        $st->execute([mid()]);
        out($st->fetchAll());

    case 'checkins':
        $st = $pdo->prepare("SELECT koha FROM ardhjet WHERE anetar_id=? ORDER BY koha DESC LIMIT 30");
        $st->execute([mid()]);
        out($st->fetchAll());
    }
    out(['error' => 'Kërkesë e pavlefshme.'], 400);

} catch (PDOException $e) {
    $msg = $e->getCode() == 23000 ? 'Ky email ekziston tashmë.' : 'Gabim në server. Provo përsëri.';
    out(['error' => $msg], 500);
}
