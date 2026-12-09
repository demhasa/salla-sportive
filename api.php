<?php
// Buferi kap çdo karakter të tepërt (hapësira, BOM) nga skedarët e përfshirë
ob_start();
ini_set('display_errors', '0');
session_start();
require 'config.php';
header('Content-Type: application/json; charset=utf-8');

$method   = $_SERVER['REQUEST_METHOD'];
$resource = $_GET['resource'] ?? '';
$id       = isset($_GET['id']) ? (int)$_GET['id'] : 0;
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

try {
    // ---- Kyçja e administratorit ----
    if ($resource === 'auth') {
        if ($method === 'POST') {
            $st = $pdo->prepare("SELECT * FROM admins WHERE username=?");
            $st->execute([$in['username'] ?? '']);
            $a = $st->fetch();
            if (!$a || !password_verify($in['password'] ?? '', $a['fjalekalimi'])) {
                usleep(600000);
                out(['error' => 'Emri ose fjalëkalimi është gabim.'], 401);
            }
            session_regenerate_id(true);
            $_SESSION['admin'] = $a['username'];
            out(['admin' => $a['username']]);
        }
        if ($method === 'DELETE') { session_destroy(); out(['ok' => true]); }
        if (empty($_SESSION['admin'])) out(['error' => 'Nuk je kyçur.'], 401);
        out(['admin' => $_SESSION['admin']]);
    }
    if (empty($_SESSION['admin'])) out(['error' => 'Duhet të kyçesh.'], 401);

    switch ($resource) {

    case 'stats':
        out([
            'gjithsej' => (int)$pdo->query("SELECT COUNT(*) FROM anetaret")->fetchColumn(),
            'aktiv'    => (int)$pdo->query("SELECT COUNT(*) FROM anetaret WHERE data_skadimit >= CURDATE()")->fetchColumn(),
            'skaduar'  => (int)$pdo->query("SELECT COUNT(*) FROM anetaret WHERE data_skadimit < CURDATE()")->fetchColumn(),
            'trajnere' => (int)$pdo->query("SELECT COUNT(*) FROM trajneret")->fetchColumn(),
            'ardhje_sot' => (int)$pdo->query("SELECT COUNT(*) FROM ardhjet WHERE DATE(koha)=CURDATE()")->fetchColumn(),
            'te_ardhura_muaji' => (float)$pdo->query("SELECT COALESCE(SUM(shuma),0) FROM pagesat WHERE YEAR(data_pageses)=YEAR(CURDATE()) AND MONTH(data_pageses)=MONTH(CURDATE())")->fetchColumn(),
            'skadojne_se_shpejti' => $pdo->query("SELECT CONCAT(emri,' ',mbiemri) AS emri, data_skadimit FROM anetaret
                WHERE data_skadimit BETWEEN CURDATE() AND CURDATE() + INTERVAL 7 DAY ORDER BY data_skadimit")->fetchAll(),
        ]);

    case 'plans':
        out($pdo->query("SELECT * FROM planet ORDER BY ditet")->fetchAll());

    case 'members':
        if ($method === 'GET') {
            $q = '%' . ($_GET['q'] ?? '') . '%';
            $st = $pdo->prepare("SELECT a.id, a.emri, a.mbiemri, a.email, a.telefoni, a.plan_id, a.trajner_id, a.data_regjistrimit, a.data_skadimit, (a.fjalekalimi IS NOT NULL) AS ka_llogari, p.emri AS plani, CONCAT(t.emri,' ',t.mbiemri) AS trajneri,
                    IF(a.data_skadimit >= CURDATE(), 'Aktiv', 'Skaduar') AS statusi
                FROM anetaret a JOIN planet p ON p.id = a.plan_id
                LEFT JOIN trajneret t ON t.id = a.trajner_id
                WHERE a.emri LIKE ? OR a.mbiemri LIKE ? OR a.email LIKE ?
                ORDER BY a.id DESC");
            $st->execute([$q, $q, $q]);
            out($st->fetchAll());
        }
        if ($method === 'POST' || $method === 'PUT') {
            required($in, ['emri', 'mbiemri', 'email', 'plan_id']);
            if (!filter_var($in['email'], FILTER_VALIDATE_EMAIL)) out(['error' => 'Email i pavlefshëm.'], 422);
            $trajner = !empty($in['trajner_id']) ? (int)$in['trajner_id'] : null;
            $hash = null;
            if (!empty($in['fjalekalimi'])) {
                if (strlen($in['fjalekalimi']) < 8) out(['error' => 'Fjalëkalimi duhet të ketë të paktën 8 karaktere.'], 422);
                $hash = password_hash($in['fjalekalimi'], PASSWORD_DEFAULT);
            }

            if ($method === 'POST') {
                $d = $pdo->prepare("SELECT ditet FROM planet WHERE id=?");
                $d->execute([$in['plan_id']]);
                $ditet = (int)$d->fetchColumn();
                $st = $pdo->prepare("INSERT INTO anetaret (emri,mbiemri,email,telefoni,plan_id,trajner_id,fjalekalimi,data_regjistrimit,data_skadimit)
                    VALUES (?,?,?,?,?,?,?,CURDATE(),DATE_ADD(CURDATE(), INTERVAL ? DAY))");
                $st->execute([$in['emri'],$in['mbiemri'],$in['email'],$in['telefoni'] ?? '',$in['plan_id'],$trajner,$hash,$ditet]);
                $newId = $pdo->lastInsertId();
                // Pagesa e parë regjistrohet automatikisht
                $pdo->prepare("INSERT INTO pagesat (anetar_id,shuma,metoda,data_pageses)
                    SELECT ?, cmimi, 'Para në dorë', CURDATE() FROM planet WHERE id=?")->execute([$newId, $in['plan_id']]);
                out(['id' => $newId], 201);
            }
            $st = $pdo->prepare("UPDATE anetaret SET emri=?,mbiemri=?,email=?,telefoni=?,plan_id=?,trajner_id=? WHERE id=?");
            $st->execute([$in['emri'],$in['mbiemri'],$in['email'],$in['telefoni'] ?? '',$in['plan_id'],$trajner,$id]);
            if ($hash) $pdo->prepare("UPDATE anetaret SET fjalekalimi=? WHERE id=?")->execute([$hash, $id]);
            out(['ok' => true]);
        }
        if ($method === 'DELETE') {
            $pdo->prepare("DELETE FROM anetaret WHERE id=?")->execute([$id]);
            out(['ok' => true]);
        }
        break;

    case 'trainers':
        if ($method === 'GET') {
            out($pdo->query("SELECT t.*, COUNT(a.id) AS nr_anetaresh FROM trajneret t
                LEFT JOIN anetaret a ON a.trajner_id = t.id GROUP BY t.id ORDER BY t.emri")->fetchAll());
        }
        if ($method === 'POST' || $method === 'PUT') {
            required($in, ['emri', 'mbiemri']);
            if ($method === 'POST') {
                $pdo->prepare("INSERT INTO trajneret (emri,mbiemri,specialiteti,telefoni) VALUES (?,?,?,?)")
                    ->execute([$in['emri'],$in['mbiemri'],$in['specialiteti'] ?? '',$in['telefoni'] ?? '']);
                out(['id' => $pdo->lastInsertId()], 201);
            }
            $pdo->prepare("UPDATE trajneret SET emri=?,mbiemri=?,specialiteti=?,telefoni=? WHERE id=?")
                ->execute([$in['emri'],$in['mbiemri'],$in['specialiteti'] ?? '',$in['telefoni'] ?? '',$id]);
            out(['ok' => true]);
        }
        if ($method === 'DELETE') {
            $pdo->prepare("DELETE FROM trajneret WHERE id=?")->execute([$id]);
            out(['ok' => true]);
        }
        break;

    case 'checkins':
        if ($method === 'GET') {
            out($pdo->query("SELECT c.id, c.koha, CONCAT(a.emri,' ',a.mbiemri) AS anetari
                FROM ardhjet c JOIN anetaret a ON a.id = c.anetar_id
                ORDER BY c.koha DESC LIMIT 50")->fetchAll());
        }
        if ($method === 'POST') {
            required($in, ['anetar_id']);
            $st = $pdo->prepare("SELECT emri, data_skadimit >= CURDATE() AS aktiv FROM anetaret WHERE id=?");
            $st->execute([$in['anetar_id']]);
            $m = $st->fetch();
            if (!$m) out(['error' => 'Anëtari nuk u gjet.'], 404);
            if (!$m['aktiv']) out(['error' => $m['emri'] . ': anëtarësimi ka skaduar. Regjistro pagesë për të vazhduar.'], 422);
            $pdo->prepare("INSERT INTO ardhjet (anetar_id) VALUES (?)")->execute([$in['anetar_id']]);
            out(['ok' => true, 'emri' => $m['emri']], 201);
        }
        break;

    case 'payments':
        if ($method === 'GET') {
            out($pdo->query("SELECT pg.*, CONCAT(a.emri,' ',a.mbiemri) AS anetari
                FROM pagesat pg JOIN anetaret a ON a.id = pg.anetar_id
                ORDER BY pg.data_pageses DESC, pg.id DESC")->fetchAll());
        }
        if ($method === 'POST') {
            required($in, ['anetar_id', 'metoda']);
            $st = $pdo->prepare("SELECT p.cmimi, p.ditet FROM anetaret a JOIN planet p ON p.id=a.plan_id WHERE a.id=?");
            $st->execute([$in['anetar_id']]);
            $plan = $st->fetch();
            if (!$plan) out(['error' => 'Anëtari nuk u gjet.'], 404);

            $pdo->beginTransaction();
            $pdo->prepare("INSERT INTO pagesat (anetar_id,shuma,metoda,data_pageses) VALUES (?,?,?,CURDATE())")
                ->execute([$in['anetar_id'], $plan['cmimi'], $in['metoda']]);
            $pdo->prepare("UPDATE anetaret SET data_skadimit = DATE_ADD(GREATEST(data_skadimit, CURDATE()), INTERVAL ? DAY) WHERE id=?")
                ->execute([$plan['ditet'], $in['anetar_id']]);
            $pdo->commit();
            out(['ok' => true], 201);
        }
        break;
    }
    out(['error' => 'Kërkesë e pavlefshme.'], 400);

} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $msg = $e->getCode() == 23000 ? 'Ky email ekziston tashmë.' : 'Gabim në bazë: ' . $e->getMessage();
    out(['error' => $msg], 500);
}
