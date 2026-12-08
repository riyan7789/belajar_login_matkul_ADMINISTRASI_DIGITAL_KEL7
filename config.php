<?php
session_start();

if (($_SERVER['HTTP_HOST'] ?? '') === 'localhost' || ($_SERVER['HTTP_HOST'] ?? '') === '127.0.0.1') {
    // Database lokal (XAMPP)
    $host     = 'localhost';
    $user     = 'root';
    $password = '';
    $db       = 'manajemen_tugas_siswa';
} else {
    // Database InfinityFree (online)
    $host     = 'sql212.infinityfree.com';
    $user     = 'if0_43644502';
    $password = 'BEyRwiyoBL8rv';
    $db       = 'if0_43644502_SMWTS';
}

try {
    $conn = new mysqli($host, $user, $password, $db);
    $conn->set_charset('utf8mb4');
} catch (Throwable $ex) {
    die('Koneksi gagal: ' . $ex->getMessage());
}

define('MAX_GAGAL', 5);
define('MENIT_KUNCI', 15);

function e($teks) {
    return htmlspecialchars((string) $teks, ENT_QUOTES, 'UTF-8');
}
