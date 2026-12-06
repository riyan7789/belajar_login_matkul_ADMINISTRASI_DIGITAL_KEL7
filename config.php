<?php
session_start();

$db   = 'manajemen_tugas_siswa';
$conn = new mysqli('localhost', 'root', '', $db);
if ($conn->connect_error) {
    die('Koneksi gagal: ' . $conn->connect_error);
}
$conn->set_charset('utf8mb4');

define('MAX_GAGAL', 5);
define('MENIT_KUNCI', 15);

function e($teks) {
    return htmlspecialchars((string) $teks, ENT_QUOTES, 'UTF-8');
}
