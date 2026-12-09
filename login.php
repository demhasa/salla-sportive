<?php
// Kyçje e vetme: provon së pari adminin (përdorues), pastaj klientin (email).
ob_start();
ini_set('display_errors', '0');
session_start();
require 'config.php';
header('Content-Type: application/json; charset=utf-8');

function out($data, $code = 200) {
    if (ob_get_length()) ob_clean();
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['error' => 'Metodë e pavlefshme.'], 405);
    $in = json_decode(file_get_contents('php://input'), true) ?? [];
    $id = trim($in['identifier'] ?? '');
    $pw = $in['password'] ?? '';
    if ($id === '' || $pw === '') out(['error' => 'Plotëso email-in ose përdoruesin dhe fjalëkalimin.'], 422);

    // 1) Admin
    $st = $pdo->prepare("SELECT username, fjalekalimi FROM admins WHERE username=?");
    $st->execute([$id]);
    $a = $st->fetch();
    if ($a && password_verify($pw, $a['fjalekalimi'])) {
        session_regenerate_id(true);
        unset($_SESSION['member_id']);
        $_SESSION['admin'] = $a['username'];
        out(['role' => 'admin']);
    }

    // 2) Klient
    $st = $pdo->prepare("SELECT id, fjalekalimi FROM anetaret WHERE email=? AND fjalekalimi IS NOT NULL");
    $st->execute([$id]);
    $m = $st->fetch();
    if ($m && password_verify($pw, $m['fjalekalimi'])) {
        session_regenerate_id(true);
        unset($_SESSION['admin']);
        $_SESSION['member_id'] = (int)$m['id'];
        out(['role' => 'member']);
    }

    usleep(600000); // ngadalëson hamendësimin e fjalëkalimeve
    out(['error' => 'Email-i ose përdoruesi, ose fjalëkalimi, është i gabuar.'], 401);
} catch (PDOException $e) {
    out(['error' => 'Gabim në server. Provo përsëri.'], 500);
}
