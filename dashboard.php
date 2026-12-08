<?php
require 'config.php';

if (!isset($_SESSION['id_pengguna'])) { header('Location: login.php'); exit; }

$idP   = (int) $_SESSION['id_pengguna'];
$guru  = (($_SESSION['role'] ?? '') === 'guru');
$menu  = $_GET['menu'] ?? 'beranda';
$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

// ===== FUNGSI BANTU =====
function q1($c, $sql, $t = '', $p = []) {
    $s = $c->prepare($sql);
    if ($t !== '') $s->bind_param($t, ...$p);
    $s->execute();
    $r = $s->get_result()->fetch_assoc();
    $s->close();
    return $r;
}
function qa($c, $sql, $t = '', $p = []) {
    $s = $c->prepare($sql);
    if ($t !== '') $s->bind_param($t, ...$p);
    $s->execute();
    $r = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $r;
}
function ex($c, $sql, $t = '', $p = []) {
    $s = $c->prepare($sql);
    if ($t !== '') $s->bind_param($t, ...$p);
    $ok = $s->execute();
    $s->close();
    return $ok;
}
function pindah($url) { header("Location: $url"); exit; }
function badge($s) {
    $m = [
        'belum'   => ['Belum Dikerjakan',  '#fee2e2', '#b91c1c'],
        'sedang'  => ['Sedang Dikerjakan', '#fef3c7', '#92400e'],
        'selesai' => ['Selesai',           '#dcfce7', '#166534'],
    ];
    [$t, $bg, $fg] = $m[$s] ?? $m['belum'];
    return "<span class='badge' style='background:$bg;color:$fg'>$t</span>";
}
function tgl($w) { return $w ? date('d M Y · H.i', strtotime($w)) : '-'; }
function kalender($bulan, $titik, $aktif, $tujuan) {
    $awal   = strtotime($bulan . '-01');
    $kosong = (int) date('w', $awal);
    $hari   = (int) date('t', $awal);
    $html   = '<table class="kal"><tr>';
    foreach (['Min','Sen','Sel','Rab','Kam','Jum','Sab'] as $h) $html .= "<th>$h</th>";
    $html .= '</tr><tr>';
    $n = 0;
    for ($i = 0; $i < $kosong; $i++) { $html .= '<td></td>'; $n++; }
    for ($d = 1; $d <= $hari; $d++) {
        $t   = $bulan . '-' . sprintf('%02d', $d);
        $cls = [];
        if (in_array($t, $titik, true)) $cls[] = 'ada';
        if ($t === $aktif)              $cls[] = 'pilih';
        $c = $cls ? " class='" . implode(' ', $cls) . "'" : '';
        $html .= "<td$c><a href='$tujuan&tgl=$t'>$d</a></td>";
        $n++;
        if ($n % 7 == 0 && $d < $hari) $html .= '</tr><tr>';
    }
    while ($n % 7 != 0) { $html .= '<td></td>'; $n++; }
    return $html . '</tr></table>';
}

// ===== PROSES FORM =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'profil') {
        $nama  = trim($_POST['nama'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $mapel = trim($_POST['mapel_ajar'] ?? '');
        $cek   = q1($conn, "SELECT id_pengguna FROM pengguna WHERE email = ? AND id_pengguna <> ?", 'si', [$email, $idP]);
        if ($nama === '' || $email === '') {
            $_SESSION['flash'] = 'Nama dan email wajib diisi.';
        } elseif ($cek) {
            $_SESSION['flash'] = 'Email sudah dipakai akun lain.';
        } else {
            ex($conn, "UPDATE pengguna SET nama = ?, email = ?, mapel_ajar = ? WHERE id_pengguna = ?",
               'sssi', [$nama, $email, $guru ? $mapel : null, $idP]);
            $_SESSION['nama']  = $nama;
            $_SESSION['flash'] = 'Profil berhasil diperbarui.';
        }
        pindah('dashboard.php?menu=profil');
    }

    if ($aksi === 'kumpul' && !$guru) {
        $idT     = (int) $_POST['id_tugas'];
        $jawaban = trim($_POST['jawaban'] ?? '');
        $info    = q1($conn, "SELECT judul, id_guru, deadline FROM tugas WHERE id_tugas = ?", 'i', [$idT]);

        if (!$info) {
            $_SESSION['flash'] = 'Tugas tidak ditemukan.';
            pindah('dashboard.php?menu=tugas');
        }
        if ($jawaban === '') {
            $_SESSION['flash'] = 'Jawaban tidak boleh kosong.';
            pindah("dashboard.php?menu=detail&id=$idT");
        }

        $lama     = q1($conn, "SELECT tanggal_selesai FROM status_tugas WHERE id_tugas = ? AND id_siswa = ?", 'ii', [$idT, $idP]);
        $sekarang = date('Y-m-d H:i:s');
        $telat    = strtotime($sekarang) > strtotime($info['deadline']) ? 1 : 0;

        ex($conn,
            "UPDATE status_tugas SET status = 'selesai', jawaban = ?, tanggal_selesai = ?, terlambat = ?
             WHERE id_tugas = ? AND id_siswa = ?",
            'ssiii', [$jawaban, $sekarang, $telat, $idT, $idP]);

        if (empty($lama['tanggal_selesai'])) {
            $isi = $_SESSION['nama'] . ' mengumpulkan tugas "' . $info['judul'] . '"' . ($telat ? ' (terlambat)' : '');
            ex($conn, "INSERT INTO notifikasi (id_penerima, pesan, jenis) VALUES (?, ?, 'tugas_kumpul')",
               'is', [$info['id_guru'], $isi]);
        }

        $_SESSION['flash'] = $telat ? 'Tugas dikumpulkan, tetapi ditandai terlambat.' : 'Tugas berhasil dikumpulkan.';
        pindah("dashboard.php?menu=detail&id=$idT");
    }

    if ($aksi === 'status' && !$guru) {
        $idT = (int) $_POST['id_tugas'];
        $st  = in_array($_POST['status'] ?? '', ['belum','sedang','selesai'], true) ? $_POST['status'] : 'belum';
        ex($conn, "UPDATE status_tugas SET status = ? WHERE id_tugas = ? AND id_siswa = ?", 'sii', [$st, $idT, $idP]);
        $_SESSION['flash'] = 'Status tugas diperbarui.';
        pindah("dashboard.php?menu=detail&id=$idT");
    }

    if ($aksi === 'simpan_tugas' && $guru) {
        $id      = (int) ($_POST['id_tugas'] ?? 0);
        $mapel   = trim($_POST['mapel'] ?? 'Umum');
        $judul   = trim($_POST['judul'] ?? '');
        $desk    = trim($_POST['deskripsi'] ?? '');
        $tanggal = $_POST['tanggal'] ?? '';
        $jam     = $_POST['jam'] ?? '';
        if ($judul === '' || $tanggal === '' || $jam === '') {
            $_SESSION['flash'] = 'Judul, tanggal, dan jam wajib diisi.';
            pindah('dashboard.php?menu=tambah' . ($id ? "&id=$id" : ''));
        }
        $dl = "$tanggal $jam:00";
        if ($id > 0) {
            ex($conn, "UPDATE tugas SET mapel = ?, judul = ?, deskripsi = ?, deadline = ? WHERE id_tugas = ? AND id_guru = ?",
               'ssssii', [$mapel, $judul, $desk, $dl, $id, $idP]);
            $_SESSION['flash'] = 'Tugas berhasil diperbarui.';
        } else {
            ex($conn, "INSERT INTO tugas (mapel, judul, deskripsi, deadline, id_guru) VALUES (?, ?, ?, ?, ?)",
               'ssssi', [$mapel, $judul, $desk, $dl, $idP]);
            $baru = $conn->insert_id;
            ex($conn, "INSERT INTO status_tugas (id_tugas, id_siswa, status)
                       SELECT ?, id_pengguna, 'belum' FROM pengguna WHERE role = 'siswa'", 'i', [$baru]);
            $_SESSION['flash'] = 'Tugas dibuat dan dibagikan ke semua siswa.';
        }
        pindah('dashboard.php?menu=tugas');
    }

    if ($aksi === 'hapus' && $guru) {
        ex($conn, "DELETE FROM tugas WHERE id_tugas = ? AND id_guru = ?", 'ii', [(int) $_POST['id_tugas'], $idP]);
        $_SESSION['flash'] = 'Tugas dihapus.';
        pindah('dashboard.php?menu=tugas');
    }
}

// ===== MENU =====
$halaman = $guru
    ? ['beranda','tugas','tambah','pantau','profil','notifikasi']
    : ['beranda','tugas','detail','kalender','profil','riwayat'];
if (!in_array($menu, $halaman, true)) $menu = 'beranda';

$menuItems = $guru
    ? ['beranda' => 'Beranda', 'tugas' => 'Tugas', 'pantau' => 'Pantau Siswa', 'profil' => 'Profil']
    : ['beranda' => 'Beranda', 'tugas' => 'Tugas', 'kalender' => 'Kalender', 'profil' => 'Profil'];
$aktif = ['detail' => 'tugas', 'tambah' => 'tugas', 'riwayat' => 'profil', 'notifikasi' => ''][$menu] ?? $menu;

// Ikon untuk menu bawah (HP)
$ikon = [
    'beranda'   => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/>',
    'tugas'     => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4h6v3H9zM9 12h6M9 16h6"/>',
    'kalender'  => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
    'pantau'    => '<circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3 3-5 6-5s6 2 6 5"/><circle cx="17" cy="9" r="2.5"/>',
    'profil'    => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
];
$labelBawah = ['beranda' => 'Beranda', 'tugas' => 'Tugas', 'kalender' => 'Kalender', 'pantau' => 'Pantau', 'profil' => 'Profil'];

$pengguna   = q1($conn, "SELECT * FROM pengguna WHERE id_pengguna = ?", 'i', [$idP]);
$inisial    = strtoupper(substr($_SESSION['nama'], 0, 1));
$notifBelum = $guru
    ? (int) q1($conn, "SELECT COUNT(*) AS c FROM notifikasi WHERE id_penerima = ? AND dibaca = 0", 'i', [$idP])['c']
    : 0;

$bulan = $_GET['bulan'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $bulan)) $bulan = date('Y-m');
$tglAktif = $_GET['tgl'] ?? '';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglAktif)) $tglAktif = '';
$filter = $_GET['f'] ?? 'semua';
$cari   = trim($_GET['q'] ?? '');
$idUrl  = (int) ($_GET['id'] ?? 0);
$prevBulan = date('Y-m', strtotime($bulan . '-01 -1 month'));
$nextBulan = date('Y-m', strtotime($bulan . '-01 +1 month'));

// ===== DATA SISWA =====
if (!$guru) {
    $ring = q1($conn, "SELECT COUNT(*) AS tot, COALESCE(SUM(status = 'selesai'), 0) AS sel
                       FROM status_tugas WHERE id_siswa = ?", 'i', [$idP]);
    $tot = (int) $ring['tot'];
    $sel = (int) $ring['sel'];
    $pct = $tot ? round($sel / $tot * 100) : 0;

    $semua = qa($conn, "SELECT t.id_tugas, t.judul, t.mapel, t.deskripsi, t.deadline, s.status
                        FROM tugas t JOIN status_tugas s ON s.id_tugas = t.id_tugas
                        WHERE s.id_siswa = ? ORDER BY t.deadline", 'i', [$idP]);

    $belumList = array_values(array_filter($semua, fn($x) => $x['status'] !== 'selesai'));
    $mendatang = array_slice($belumList, 0, 4);

    $pengingat = array_filter($belumList, function ($x) {
        $w = strtotime($x['deadline']);
        return $w >= time() && $w <= time() + 86400;
    });

    $tugasList = array_values(array_filter($semua, fn($x) =>
        ($filter === 'semua' || $x['status'] === $filter) &&
        ($cari === '' || stripos($x['judul'], $cari) !== false)));

    $titik = array_column(qa($conn,
        "SELECT DATE(t.deadline) AS tgl FROM tugas t JOIN status_tugas s ON s.id_tugas = t.id_tugas
         WHERE s.id_siswa = ? AND DATE_FORMAT(t.deadline, '%Y-%m') = ?", 'is', [$idP, $bulan]), 'tgl');

    $tugasTgl = $tglAktif !== '' ? qa($conn,
        "SELECT t.judul, t.mapel, t.deadline, s.status FROM tugas t
         JOIN status_tugas s ON s.id_tugas = t.id_tugas
         WHERE s.id_siswa = ? AND DATE(t.deadline) = ? ORDER BY t.deadline", 'is', [$idP, $tglAktif]) : [];

    $detail = $idUrl ? q1($conn, "SELECT t.*, s.status, s.jawaban, s.tanggal_selesai, s.terlambat
                                  FROM tugas t
                                  JOIN status_tugas s ON s.id_tugas = t.id_tugas AND s.id_siswa = ?
                                  WHERE t.id_tugas = ?", 'ii', [$idP, $idUrl]) : null;

    $riwayat = qa($conn, "SELECT t.judul, t.mapel, s.tanggal_selesai, s.terlambat FROM tugas t
                          JOIN status_tugas s ON s.id_tugas = t.id_tugas
                          WHERE s.id_siswa = ? AND s.status = 'selesai' ORDER BY s.tanggal_selesai DESC", 'i', [$idP]);
}

// ===== DATA GURU =====
if ($guru) {
    $jTugas = (int) q1($conn, "SELECT COUNT(*) AS c FROM tugas WHERE id_guru = ?", 'i', [$idP])['c'];
    $jSiswa = (int) q1($conn, "SELECT COUNT(*) AS c FROM pengguna WHERE role = 'siswa'")['c'];
    $prog   = q1($conn, "SELECT COUNT(*) AS tot, COALESCE(SUM(s.status = 'selesai'), 0) AS sel
                         FROM status_tugas s JOIN tugas t ON t.id_tugas = s.id_tugas WHERE t.id_guru = ?", 'i', [$idP]);
    $totG = (int) $prog['tot'];
    $selG = (int) $prog['sel'];
    $pctG = $totG ? round($selG / $totG * 100) : 0;

    $daftarTugas = qa($conn, "SELECT t.id_tugas, t.mapel, t.judul, t.deadline,
                                     COUNT(s.id_status) AS tot, COALESCE(SUM(s.status = 'selesai'), 0) AS sel
                              FROM tugas t LEFT JOIN status_tugas s ON s.id_tugas = t.id_tugas
                              WHERE t.id_guru = ?
                              GROUP BY t.id_tugas, t.mapel, t.judul, t.deadline
                              ORDER BY t.deadline", 'i', [$idP]);
    $daftarTugas = array_values(array_filter($daftarTugas, fn($x) =>
        $cari === '' || stripos($x['judul'], $cari) !== false));
    $terbaru = array_slice($daftarTugas, 0, 2);

    $tugasEdit = ($menu === 'tambah' && $idUrl)
        ? q1($conn, "SELECT * FROM tugas WHERE id_tugas = ? AND id_guru = ?", 'ii', [$idUrl, $idP]) : null;

    $pilihTugas  = qa($conn, "SELECT id_tugas, judul FROM tugas WHERE id_guru = ? ORDER BY deadline", 'i', [$idP]);
    $idPantau    = $idUrl ?: (int) ($pilihTugas[0]['id_tugas'] ?? 0);
    $tugasPantau = $idPantau ? q1($conn, "SELECT * FROM tugas WHERE id_tugas = ? AND id_guru = ?",
                                  'ii', [$idPantau, $idP]) : null;
    $siswaPantau = $tugasPantau ? qa($conn,
        "SELECT p.nama, p.kelas, s.status, s.jawaban, s.tanggal_selesai, s.terlambat
         FROM status_tugas s
         JOIN pengguna p ON p.id_pengguna = s.id_siswa
         WHERE s.id_tugas = ? ORDER BY p.nama", 'i', [$idPantau]) : [];

    $notifList = qa($conn, "SELECT pesan, waktu_kirim, dibaca FROM notifikasi
                            WHERE id_penerima = ? ORDER BY waktu_kirim DESC", 'i', [$idP]);
    if ($menu === 'notifikasi') {
        ex($conn, "UPDATE notifikasi SET dibaca = 1 WHERE id_penerima = ?", 'i', [$idP]);
    }
}

$MAPEL = ['Matematika','Fisika','Kimia','Biologi','Bahasa Indonesia','Bahasa Inggris','Sejarah','Umum'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>SMWTS - <?= $guru ? 'Guru' : 'Siswa' ?></title>
<style>
* { box-sizing: border-box; }
body { margin: 0; font-family: Arial, Helvetica, sans-serif; background: #f3f6fc; color: #0f172a; font-size: 14px; }
a { color: inherit; text-decoration: none; }

.app { display: flex; min-height: 100vh; }

/* Sidebar (laptop) */
.side { width: 230px; background: #fff; border-right: 1px solid #e5eaf3; padding: 22px 16px; display: flex; flex-direction: column; }
.brand { display: flex; align-items: center; gap: 10px; font-size: 20px; font-weight: bold; color: #1d4ed8; padding: 0 8px 26px; }
.logo { width: 34px; height: 34px; border-radius: 9px; background: #1d4ed8; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 18px; }
.menu a { display: block; padding: 12px 14px; border-radius: 10px; margin-bottom: 4px; color: #334155; font-size: 15px; }
.menu a:hover { background: #f1f5f9; }
.menu a.on { background: #e0ecff; color: #1d4ed8; font-weight: bold; }
.side-bawah { margin-top: auto; display: flex; gap: 10px; align-items: center; background: #f5f8ff; border-radius: 12px; padding: 12px; }
.side-bawah small { color: #64748b; }

/* Menu bawah (HP) */
.bawah { display: none; }

/* Main */
.main { flex: 1; padding: 24px 32px; min-width: 0; }
.topbar { display: flex; justify-content: space-between; align-items: center; background: #fff; border-radius: 12px; padding: 12px 18px; margin-bottom: 24px; box-shadow: 0 1px 2px rgba(0,0,0,.05); }
.portal { font-weight: bold; color: #1d4ed8; display: flex; align-items: center; gap: 8px; }
.kanan { display: flex; gap: 12px; align-items: center; }
.notif { background: #f1f5f9; padding: 8px 12px; border-radius: 10px; font-size: 13px; }
.notif b { background: #dc2626; color: #fff; border-radius: 999px; padding: 1px 7px; font-size: 11px; margin-left: 4px; }
.av { width: 36px; height: 36px; border-radius: 50%; background: #1d4ed8; color: #fff; display: inline-flex; align-items: center; justify-content: center; font-weight: bold; }

h1 { font-size: 26px; margin: 0 0 4px; }
.sub { color: #64748b; margin: 0 0 22px; font-size: 14px; }

.kartu { background: #fff; border-radius: 14px; padding: 20px; box-shadow: 0 1px 2px rgba(0,0,0,.05); margin-bottom: 18px; }
.k2 { display: grid; grid-template-columns: 2fr 1fr; gap: 18px; }
.k3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 18px; margin-bottom: 18px; }
.kgrid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 18px; }
.kgrid .kartu { margin-bottom: 0; }
.kartu-link { display: block; }
.kartu-link:hover { box-shadow: 0 6px 18px rgba(29,78,216,.12); }

.stat small { color: #64748b; font-size: 13px; }
.stat b { display: block; font-size: 30px; margin-top: 6px; }

.banner { background: linear-gradient(120deg, #2563eb, #1e3a8a); color: #fff; border-radius: 16px; padding: 26px 30px; display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; gap: 20px; }
.banner small { opacity: .85; letter-spacing: .5px; }
.banner h2 { margin: 6px 0 8px; font-size: 24px; }
.banner .bar { background: rgba(255,255,255,.3); }
.banner .bar span { background: #fff; }
.cincin { width: 112px; height: 112px; border-radius: 50%; flex-shrink: 0;
          background: conic-gradient(#fff var(--p), rgba(255,255,255,.25) 0); display: flex; align-items: center; justify-content: center; }
.cincin div { width: 90px; height: 90px; border-radius: 50%; background: #2563eb; display: flex; align-items: center; justify-content: center; font-weight: bold; font-size: 20px; }

.bar { height: 8px; background: #e5eaf3; border-radius: 999px; overflow: hidden; margin: 10px 0; }
.bar span { display: block; height: 100%; background: #1d4ed8; border-radius: 999px; }

.badge { padding: 4px 10px; border-radius: 999px; font-size: 12px; font-weight: bold; white-space: nowrap; }
.telat { background: #fee2e2; color: #b91c1c; padding: 3px 9px; border-radius: 999px; font-size: 12px; font-weight: bold; }

.baris { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 14px 0; border-bottom: 1px solid #eef2f7; }
.baris:last-child { border-bottom: none; }
.kanan-baris { display: flex; gap: 8px; align-items: center; }

.tombol { display: inline-block; background: #1d4ed8; color: #fff; padding: 10px 16px; border-radius: 10px; border: none; cursor: pointer; font-size: 14px; text-decoration: none; font-family: inherit; }
.tombol:hover { background: #1e40af; }
.tombol.abu { background: #e5eaf3; color: #1e293b; }
.tombol.abu:hover { background: #cbd5e1; }
.tombol.merah { background: #dc2626; }
.tombol.merah:hover { background: #b91c1c; }
.tombol.kecil { padding: 6px 12px; font-size: 13px; }

.chip { display: inline-block; padding: 8px 16px; border-radius: 999px; background: #e5eaf3; margin-right: 6px; font-size: 13px; color: #334155; }
.chip.on { background: #1d4ed8; color: #fff; }

.cari { width: 100%; padding: 11px 14px; border: 1px solid #cbd5e1; border-radius: 10px; font-size: 14px; margin-bottom: 14px; font-family: inherit; }

.flash { background: #dcfce7; color: #166534; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; }

.kotak-jawaban { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; white-space: pre-wrap; word-break: break-word; font-size: 14px; }

form.isi label { display: block; font-weight: bold; margin: 14px 0 6px; font-size: 13px; color: #334155; }
form.isi input, form.isi select, form.isi textarea {
  width: 100%; padding: 11px 12px; border: 1px solid #cbd5e1; border-radius: 10px; font: inherit; background: #fff;
}
form.isi input:focus, form.isi select:focus, form.isi textarea:focus { outline: none; border-color: #2563eb; }
.dua { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
.aksi-form { display: flex; gap: 10px; margin-top: 18px; }

/* Kalender */
table.kal { width: 100%; border-collapse: collapse; text-align: center; }
table.kal th { padding: 10px 4px; color: #64748b; font-size: 13px; }
table.kal td { height: 60px; border-top: 1px solid #eef2f7; vertical-align: middle; }
table.kal td a { display: block; padding: 8px; border-radius: 50%; width: 36px; height: 36px; line-height: 20px; margin: auto; }
table.kal td.ada a::after { content: ""; display: block; width: 6px; height: 6px; border-radius: 50%; background: #2563eb; margin: 2px auto 0; }
table.kal td.pilih a { background: #1d4ed8; color: #fff; }
table.kal td.pilih a::after { display: none; }
.nav-bulan { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; }

/* ===== PROFIL (gaya Figma) ===== */
.profil-hal { max-width: 460px; margin: 0 auto; }
.profil-atas { text-align: center; padding: 10px 0 18px; }
.avatar-besar { width: 84px; height: 84px; border-radius: 22px; background: #e8f0ff; color: #2563eb;
                display: inline-flex; align-items: center; justify-content: center; margin-bottom: 14px; }
.profil-atas h2 { font-size: 22px; margin: 0 0 8px; }
.pill { display: inline-block; background: #e0ecff; color: #1d4ed8; padding: 5px 14px; border-radius: 999px; font-size: 12px; font-weight: bold; }
.kartu-info { background: #fff; border-radius: 16px; padding: 4px 18px; box-shadow: 0 1px 2px rgba(0,0,0,.05); margin-bottom: 18px; }
.info-baris { padding: 14px 0; border-bottom: 1px solid #eef2f7; }
.info-baris:last-child { border-bottom: none; }
.info-baris small { display: block; color: #64748b; font-size: 12px; margin-bottom: 4px; }
.info-baris strong { font-size: 14px; word-break: break-word; }
.tombol-lebar { display: block; text-align: center; background: #2563eb; color: #fff; padding: 14px; border-radius: 14px; font-weight: bold; font-size: 15px; margin-bottom: 12px; }
.dua-tombol { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.tombol-putih { display: block; text-align: center; padding: 13px; border-radius: 14px; font-weight: bold; font-size: 14px; background: #fff; box-shadow: 0 1px 2px rgba(0,0,0,.05); }
.tombol-putih.biru { color: #2563eb; }
.tombol-putih.merah { color: #dc2626; background: #fef2f2; }

/* ===== TAMPILAN HP ===== */
@media (max-width: 900px) {
  .side { display: none; }
  .app { display: block; }
  .main { padding: 14px 14px 96px; }
  .topbar { padding: 10px 12px; margin-bottom: 16px; }
  .portal { font-size: 13px; }
  .notif { font-size: 12px; padding: 6px 9px; }
  h1 { font-size: 22px; }
  .k2, .k3, .dua, .kgrid { grid-template-columns: 1fr; }
  .banner { flex-direction: column; align-items: flex-start; padding: 20px; }
  .banner .bar { width: 100% !important; }
  .cincin { width: 90px; height: 90px; }
  .cincin div { width: 72px; height: 72px; font-size: 16px; }
  table.kal td { height: 44px; font-size: 12px; }
  table.kal td a { width: 30px; height: 30px; line-height: 16px; padding: 6px 0; }

  .bawah {
    display: flex;
    position: fixed;
    left: 0; right: 0; bottom: 0;
    background: #fff;
    border-top: 1px solid #e5eaf3;
    justify-content: space-around;
    padding: 8px 4px 12px;
    z-index: 50;
  }
  .bawah a {
    display: flex; flex-direction: column; align-items: center; gap: 4px;
    font-size: 11px; color: #94a3b8; min-width: 62px;
  }
  .bawah a.on { color: #2563eb; font-weight: bold; }
}
</style>
</head>
<body>
<div class="app">

<aside class="side">
    <div class="brand"><span class="logo">S</span> SMWTS</div>
    <nav class="menu">
        <?php foreach ($menuItems as $k => $label): ?>
            <a href="dashboard.php?menu=<?= $k ?>" class="<?= $aktif === $k ? 'on' : '' ?>"><?= $label ?></a>
        <?php endforeach; ?>
    </nav>
    <div class="side-bawah">
        <span class="av" style="width:34px;height:34px"><?= e($inisial) ?></span>
        <div>
            <strong><?= e($_SESSION['nama']) ?></strong><br>
            <small><?= $guru ? 'Guru' : 'Siswa' ?></small>
        </div>
    </div>
</aside>

<main class="main">
    <div class="topbar">
        <div class="portal"><span class="logo" style="width:28px;height:28px;font-size:14px">S</span>
            Portal <?= $guru ? 'Guru' : 'Siswa' ?> SMWTS</div>
        <div class="kanan">
            <?php if ($guru): ?>
                <a class="notif" href="dashboard.php?menu=notifikasi">Notifikasi<?php if ($notifBelum): ?><b><?= $notifBelum ?></b><?php endif; ?></a>
            <?php endif; ?>
            <a class="tombol merah kecil" href="logout.php">Logout</a>
        </div>
    </div>

    <?php if ($flash): ?><div class="flash"><?= e($flash) ?></div><?php endif; ?>

<?php if (!$guru && $menu === 'beranda'): ?>
    <h1>Halo, <?= e($_SESSION['nama']) ?>!</h1>
    <p class="sub">Yuk, selesaikan satu tugas hari ini.</p>

    <?php foreach ($pengingat as $p): ?>
        <div class="flash" style="background:#fee2e2;color:#b91c1c">
            Pengingat: <strong><?= e($p['judul']) ?></strong> harus dikumpulkan sebelum <?= tgl($p['deadline']) ?>.
        </div>
    <?php endforeach; ?>

    <div class="banner">
        <div>
            <small>LANJUTKAN HARI INI, <?= e(strtoupper($_SESSION['nama'])) ?></small>
            <h2>Sedikit lagi, kamu bisa!</h2>
            <small><?= $sel ?> dari <?= $tot ?> tugas selesai</small>
            <div class="bar" style="width:360px;max-width:100%"><span style="width:<?= $pct ?>%"></span></div>
        </div>
        <div class="cincin" style="--p:<?= $pct ?>%"><div><?= $pct ?>%</div></div>
    </div>

    <div class="k3">
        <div class="kartu stat"><small>Total tugas</small><b><?= $tot ?></b></div>
        <div class="kartu stat"><small>Belum selesai</small><b><?= $tot - $sel ?></b></div>
        <div class="kartu stat"><small>Selesai</small><b><?= $sel ?></b></div>
    </div>

    <div class="k2">
        <div class="kartu">
            <div class="baris" style="border:none;padding-top:0">
                <h3 style="margin:0">Tugas Mendatang</h3>
                <a href="dashboard.php?menu=tugas" style="color:#1d4ed8;font-weight:bold;font-size:13px">Lihat semua &rarr;</a>
            </div>
            <?php foreach ($mendatang as $t): ?>
                <a class="baris kartu-link" href="dashboard.php?menu=detail&id=<?= $t['id_tugas'] ?>">
                    <div>
                        <strong><?= e($t['judul']) ?></strong><br>
                        <small style="color:#64748b"><?= e($t['mapel']) ?> · <?= tgl($t['deadline']) ?></small>
                    </div>
                    <?= badge($t['status']) ?>
                </a>
            <?php endforeach; ?>
            <?php if (!$mendatang): ?><p>Tidak ada tugas yang belum selesai.</p><?php endif; ?>
        </div>
        <div class="kartu">
            <div class="nav-bulan">
                <a class="tombol abu kecil" href="dashboard.php?menu=beranda&bulan=<?= $prevBulan ?>">&lsaquo;</a>
                <strong><?= date('F Y', strtotime($bulan . '-01')) ?></strong>
                <a class="tombol abu kecil" href="dashboard.php?menu=beranda&bulan=<?= $nextBulan ?>">&rsaquo;</a>
            </div>
            <?= kalender($bulan, $titik, '', "dashboard.php?menu=kalender&bulan=$bulan") ?>
        </div>
    </div>

<?php elseif (!$guru && $menu === 'tugas'): ?>
    <h1>Daftar Tugas</h1>
    <p class="sub">Atur prioritas, tuntaskan satu per satu.</p>

    <div class="k2" style="margin-bottom:18px">
        <div class="kartu">
            <small style="color:#64748b">Ringkasan progres</small>
            <h2 style="margin:6px 0"><?= $sel ?> / <?= $tot ?> <span style="font-size:14px;font-weight:normal">tugas selesai</span></h2>
            <div class="bar"><span style="width:<?= $pct ?>%"></span></div>
        </div>
        <div class="banner" style="margin:0">
            <div>
                <small>FOKUS HARI INI</small>
                <h3 style="margin:6px 0"><?= count($belumList) ?> tugas belum dikerjakan</h3>
                <small><?= e(implode(', ', array_slice(array_column($belumList, 'judul'), 0, 2))) ?></small>
            </div>
        </div>
    </div>

    <form method="GET" action="dashboard.php">
        <input type="hidden" name="menu" value="tugas">
        <input type="hidden" name="f" value="<?= e($filter) ?>">
        <input class="cari" type="text" name="q" value="<?= e($cari) ?>" placeholder="Cari judul tugas">
    </form>
    <div style="margin-bottom:18px">
        <?php foreach (['semua' => 'Semua', 'belum' => 'Belum', 'sedang' => 'Sedang', 'selesai' => 'Selesai'] as $k => $l): ?>
            <a class="chip <?= $filter === $k ? 'on' : '' ?>"
               href="dashboard.php?menu=tugas&f=<?= $k ?>&q=<?= urlencode($cari) ?>"><?= $l ?></a>
        <?php endforeach; ?>
    </div>

    <div class="kgrid">
        <?php foreach ($tugasList as $t): ?>
            <a class="kartu kartu-link" href="dashboard.php?menu=detail&id=<?= $t['id_tugas'] ?>">
                <div class="baris" style="border:none;padding:0">
                    <strong><?= e($t['judul']) ?></strong>
                    <?= badge($t['status']) ?>
                </div>
                <small style="color:#64748b"><?= e($t['mapel']) ?></small><br>
                <small>Tenggat: <?= tgl($t['deadline']) ?></small>
            </a>
        <?php endforeach; ?>
        <?php if (!$tugasList): ?><p>Tidak ada tugas yang cocok.</p><?php endif; ?>
    </div>

<?php elseif (!$guru && $menu === 'detail'): ?>
    <?php if (!$detail): ?>
        <p>Tugas tidak ditemukan.</p>
    <?php else:
        $sudahLewat = strtotime($detail['deadline']) < time();
    ?>
        <a href="dashboard.php?menu=tugas" style="color:#1d4ed8;font-weight:bold">&lsaquo; Kembali</a>
        <h1 style="margin-top:10px"><?= e($detail['judul']) ?></h1>
        <p class="sub"><?= e($detail['mapel']) ?> · Deadline <?= tgl($detail['deadline']) ?></p>

        <div class="k2">
            <div class="kartu">
                <h3 style="margin-top:0">Deskripsi</h3>
                <p><?= nl2br(e($detail['deskripsi'])) ?></p>

                <h3>Pengumpulan</h3>
                <?php if (!empty($detail['jawaban'])): ?>
                    <p><strong>Jawaban kamu:</strong></p>
                    <div class="kotak-jawaban"><?= e($detail['jawaban']) ?></div>
                    <p style="color:#64748b;font-size:13px">
                        Dikumpulkan <?= tgl($detail['tanggal_selesai']) ?>
                        <?php if ($detail['terlambat']): ?> · <span class="telat">Terlambat</span><?php endif; ?>
                    </p>
                <?php else: ?>
                    <p style="color:#64748b">Belum ada jawaban yang dikumpulkan.</p>
                <?php endif; ?>

                <?php if ($sudahLewat && empty($detail['jawaban'])): ?>
                    <p style="color:#b91c1c;font-size:13px">Deadline sudah lewat. Pengumpulan tetap bisa dilakukan, tetapi akan ditandai terlambat.</p>
                <?php endif; ?>

                <form method="POST" action="dashboard.php" class="isi" style="margin-top:14px">
                    <input type="hidden" name="aksi" value="kumpul">
                    <input type="hidden" name="id_tugas" value="<?= $detail['id_tugas'] ?>">
                    <label>Tulis jawaban atau tempel link</label>
                    <textarea name="jawaban" rows="5" placeholder="Tulis jawaban di sini, atau tempel link hasil pekerjaanmu"><?= e($detail['jawaban'] ?? '') ?></textarea>
                    <div class="aksi-form">
                        <button class="tombol" type="submit">Kumpulkan</button>
                    </div>
                </form>
            </div>

            <div class="kartu">
                <h3 style="margin-top:0">Status pengerjaan</h3>
                <p><?= badge($detail['status']) ?></p>
                <form method="POST" action="dashboard.php" class="isi">
                    <input type="hidden" name="aksi" value="status">
                    <input type="hidden" name="id_tugas" value="<?= $detail['id_tugas'] ?>">
                    <label>Ubah status</label>
                    <select name="status">
                        <option value="belum"   <?= $detail['status'] === 'belum' ? 'selected' : '' ?>>Belum Dikerjakan</option>
                        <option value="sedang"  <?= $detail['status'] === 'sedang' ? 'selected' : '' ?>>Sedang Dikerjakan</option>
                        <option value="selesai" <?= $detail['status'] === 'selesai' ? 'selected' : '' ?>>Selesai</option>
                    </select>
                    <div class="aksi-form"><button class="tombol abu" type="submit">Simpan Status</button></div>
                </form>
            </div>
        </div>
    <?php endif; ?>

<?php elseif (!$guru && $menu === 'kalender'): ?>
    <h1>Kalender</h1>
    <p class="sub">Jangan lewatkan tanggal tugasmu.</p>
    <div class="k2">
        <div class="kartu">
            <div class="nav-bulan">
                <a class="tombol abu kecil" href="dashboard.php?menu=kalender&bulan=<?= $prevBulan ?>">&lsaquo; Sebelumnya</a>
                <strong><?= date('F Y', strtotime($bulan . '-01')) ?></strong>
                <a class="tombol abu kecil" href="dashboard.php?menu=kalender&bulan=<?= $nextBulan ?>">Berikutnya &rsaquo;</a>
            </div>
            <?= kalender($bulan, $titik, $tglAktif, "dashboard.php?menu=kalender&bulan=$bulan") ?>
            <p style="color:#64748b;font-size:12px">Titik biru: ada tugas. Klik tanggal untuk melihat detail.</p>
        </div>
        <div class="kartu">
            <?php if ($tglAktif === ''): ?>
                <p>Klik salah satu tanggal di kalender.</p>
            <?php else: ?>
                <h3 style="margin-top:0"><?= date('d F Y', strtotime($tglAktif)) ?></h3>
                <?php foreach ($tugasTgl as $t): ?>
                    <div class="baris">
                        <div>
                            <strong><?= e($t['judul']) ?></strong><br>
                            <small style="color:#64748b"><?= e($t['mapel']) ?> · <?= date('H.i', strtotime($t['deadline'])) ?></small>
                        </div>
                        <?= badge($t['status']) ?>
                    </div>
                <?php endforeach; ?>
                <?php if (!$tugasTgl): ?><p>Tidak ada tugas pada tanggal ini.</p><?php endif; ?>
            <?php endif; ?>
            <p style="margin-top:20px"><a href="dashboard.php?menu=tugas" style="color:#1d4ed8;font-weight:bold">Semua tugas &rarr;</a></p>
        </div>
    </div>

<?php elseif (!$guru && $menu === 'riwayat'): ?>
    <h1>Riwayat Tugas</h1>
    <p class="sub">Tugas yang sudah kamu kumpulkan.</p>
    <div class="kartu">
        <?php foreach ($riwayat as $r): ?>
            <div class="baris">
                <div>
                    <strong><?= e($r['judul']) ?></strong><br>
                    <small style="color:#64748b"><?= e($r['mapel']) ?></small>
                </div>
                <div>
                    <small>Dikumpulkan: <?= tgl($r['tanggal_selesai']) ?></small>
                    <?php if ($r['terlambat']): ?> <span class="telat">Terlambat</span><?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if (!$riwayat): ?><p>Belum ada tugas yang dikumpulkan.</p><?php endif; ?>
    </div>

<?php elseif ($guru && $menu === 'beranda'): ?>
    <h1>Halo, <?= e($_SESSION['nama']) ?>!</h1>
    <p class="sub">Siap untuk memantau kemajuan kelas.</p>

    <div class="banner">
        <div>
            <small>PROGRES KELAS</small>
            <h2><?= $selG ?> pengerjaan tugas sudah selesai</h2>
            <small>Tingkat penyelesaian <?= $pctG ?>%</small>
            <div class="bar" style="width:360px;max-width:100%"><span style="width:<?= $pctG ?>%"></span></div>
        </div>
        <div class="cincin" style="--p:<?= $pctG ?>%"><div><?= $pctG ?>%</div></div>
    </div>

    <div class="k3">
        <div class="kartu stat"><small>Tugas dibuat</small><b><?= $jTugas ?></b></div>
        <div class="kartu stat"><small>Jumlah siswa</small><b><?= $jSiswa ?></b></div>
        <div class="kartu stat"><small>Belum selesai</small><b style="color:#b91c1c"><?= $totG - $selG ?></b></div>
    </div>

    <div class="baris" style="border:none;padding:0 0 12px">
        <h3 style="margin:0">Tugas Terbaru</h3>
        <a href="dashboard.php?menu=tugas" style="color:#1d4ed8;font-weight:bold;font-size:13px">Kelola semua &rarr;</a>
    </div>
    <div class="kgrid">
        <?php foreach ($terbaru as $t):
            $p = $t['tot'] > 0 ? round($t['sel'] / $t['tot'] * 100) : 0; ?>
            <div class="kartu">
                <small style="color:#1d4ed8;font-weight:bold"><?= e(strtoupper($t['mapel'])) ?></small>
                <h3 style="margin:6px 0"><?= e($t['judul']) ?></h3>
                <small>Tenggat: <?= tgl($t['deadline']) ?></small>
                <div class="bar"><span style="width:<?= $p ?>%"></span></div>
                <small><?= $t['sel'] ?> dari <?= $t['tot'] ?> siswa selesai</small>
            </div>
        <?php endforeach; ?>
        <?php if (!$terbaru): ?><p>Belum ada tugas. Buka menu Tugas untuk membuat tugas pertama.</p><?php endif; ?>
    </div>

<?php elseif ($guru && $menu === 'tugas'): ?>
    <h1>Kelola Tugas</h1>
    <p class="sub">Buat tugas yang jelas dan terarah.</p>

    <form method="GET" action="dashboard.php">
        <input type="hidden" name="menu" value="tugas">
        <input class="cari" type="text" name="q" value="<?= e($cari) ?>" placeholder="Cari tugas yang kamu buat">
    </form>
    <p><a class="tombol" href="dashboard.php?menu=tambah">+ Tambah Tugas</a></p>

    <div class="kgrid" style="margin-top:18px">
        <?php foreach ($daftarTugas as $t):
            $p = $t['tot'] > 0 ? round($t['sel'] / $t['tot'] * 100) : 0; ?>
            <div class="kartu">
                <div class="baris" style="border:none;padding:0">
                    <small style="color:#1d4ed8;font-weight:bold"><?= e(strtoupper($t['mapel'])) ?></small>
                    <span class="kanan-baris">
                        <a class="tombol abu kecil" href="dashboard.php?menu=tambah&id=<?= $t['id_tugas'] ?>">Edit</a>
                        <form method="POST" action="dashboard.php" onsubmit="return confirm('Hapus tugas ini?')" style="margin:0">
                            <input type="hidden" name="aksi" value="hapus">
                            <input type="hidden" name="id_tugas" value="<?= $t['id_tugas'] ?>">
                            <button class="tombol merah kecil" type="submit">Hapus</button>
                        </form>
                    </span>
                </div>
                <h3 style="margin:8px 0"><?= e($t['judul']) ?></h3>
                <small>Tenggat: <?= tgl($t['deadline']) ?></small>
                <div class="bar"><span style="width:<?= $p ?>%"></span></div>
                <small><?= $t['sel'] ?> dari <?= $t['tot'] ?> siswa selesai ·
                    <a href="dashboard.php?menu=pantau&id=<?= $t['id_tugas'] ?>" style="color:#1d4ed8;font-weight:bold">Pantau</a></small>
            </div>
        <?php endforeach; ?>
        <?php if (!$daftarTugas): ?><p>Belum ada tugas.</p><?php endif; ?>
    </div>

<?php elseif ($guru && $menu === 'tambah'): ?>
    <h1><?= $tugasEdit ? 'Edit Tugas' : 'Tambah Tugas' ?></h1>
    <p class="sub">Tugas akan dibagikan ke semua siswa.</p>

    <div class="kartu" style="max-width:720px">
        <?php if ($idUrl > 0 && !$tugasEdit): ?>
            <p>Tugas tidak ditemukan.</p>
        <?php endif; ?>
        <form method="POST" action="dashboard.php" class="isi">
            <input type="hidden" name="aksi" value="simpan_tugas">
            <input type="hidden" name="id_tugas" value="<?= (int) ($tugasEdit['id_tugas'] ?? 0) ?>">

            <label>Mata pelajaran</label>
            <select name="mapel">
                <?php foreach ($MAPEL as $m): ?>
                    <option value="<?= e($m) ?>" <?= ($tugasEdit['mapel'] ?? 'Umum') === $m ? 'selected' : '' ?>><?= e($m) ?></option>
                <?php endforeach; ?>
            </select>

            <label>Judul tugas</label>
            <input type="text" name="judul" required value="<?= e($tugasEdit['judul'] ?? '') ?>">

            <label>Deskripsi</label>
            <textarea name="deskripsi" rows="4"><?= e($tugasEdit['deskripsi'] ?? '') ?></textarea>

            <div class="dua">
                <div>
                    <label>Tanggal deadline</label>
                    <input type="date" name="tanggal" required value="<?= $tugasEdit ? date('Y-m-d', strtotime($tugasEdit['deadline'])) : '' ?>">
                </div>
                <div>
                    <label>Jam deadline</label>
                    <input type="time" name="jam" required value="<?= $tugasEdit ? date('H:i', strtotime($tugasEdit['deadline'])) : '' ?>">
                </div>
            </div>

            <div class="aksi-form">
                <a class="tombol abu" href="dashboard.php?menu=tugas">Batal</a>
                <button class="tombol" type="submit">Simpan Tugas</button>
            </div>
        </form>
    </div>

<?php elseif ($guru && $menu === 'pantau'): ?>
    <h1>Pantauan Tugas Siswa</h1>
    <p class="sub">Lihat perkembangan dan jawaban yang sudah dikumpulkan.</p>

    <?php if (!$tugasPantau): ?>
        <div class="kartu"><p>Belum ada tugas untuk dipantau. Buat tugas dulu di menu Tugas.</p></div>
    <?php else:
        $tot  = count($siswaPantau);
        $sel  = count(array_filter($siswaPantau, fn($x) => $x['status'] === 'selesai'));
        $sed  = count(array_filter($siswaPantau, fn($x) => $x['status'] === 'sedang'));
        $bel  = count(array_filter($siswaPantau, fn($x) => $x['status'] === 'belum'));
        $pctP = $tot ? round($sel / $tot * 100) : 0;
    ?>
        <form method="GET" action="dashboard.php" style="margin-bottom:16px">
            <input type="hidden" name="menu" value="pantau">
            <select name="id" onchange="this.form.submit()" style="padding:10px;border-radius:10px;border:1px solid #cbd5e1;min-width:280px;max-width:100%">
                <?php foreach ($pilihTugas as $pt): ?>
                    <option value="<?= $pt['id_tugas'] ?>" <?= $pt['id_tugas'] == $idPantau ? 'selected' : '' ?>><?= e($pt['judul']) ?></option>
                <?php endforeach; ?>
            </select>
        </form>

        <div class="banner">
            <div>
                <small>TUGAS YANG DIPANTAU</small>
                <h2 style="margin:6px 0"><?= e($tugasPantau['judul']) ?></h2>
                <small><?= $sel ?> dari <?= $tot ?> siswa selesai · <?= $sed ?> sedang · <?= $bel ?> belum</small>
                <div class="bar" style="width:360px;max-width:100%"><span style="width:<?= $pctP ?>%"></span></div>
            </div>
            <div class="cincin" style="--p:<?= $pctP ?>%"><div><?= $pctP ?>%</div></div>
        </div>

        <div class="kartu">
            <?php foreach ($siswaPantau as $s): ?>
                <div class="baris" style="align-items:flex-start">
                    <div style="flex:1">
                        <strong><?= e($s['nama']) ?></strong><br>
                        <small style="color:#64748b">Kelas <?= e($s['kelas']) ?></small>
                        <?php if (!empty($s['jawaban'])): ?>
                            <div class="kotak-jawaban" style="margin-top:8px"><?= e($s['jawaban']) ?></div>
                            <small style="color:#64748b">Dikumpulkan <?= tgl($s['tanggal_selesai']) ?></small>
                        <?php endif; ?>
                    </div>
                    <div class="kanan-baris">
                        <?php if ($s['terlambat']): ?><span class="telat">Terlambat</span><?php endif; ?>
                        <?= badge($s['status']) ?>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php if (!$siswaPantau): ?><p>Belum ada siswa terdaftar.</p><?php endif; ?>
        </div>
    <?php endif; ?>

<?php elseif ($guru && $menu === 'notifikasi'): ?>
    <h1>Notifikasi</h1>
    <p class="sub">Pemberitahuan saat siswa mengumpulkan tugas.</p>
    <div class="kartu">
        <?php foreach ($notifList as $n): ?>
            <div class="baris">
                <span><?= e($n['pesan']) ?></span>
                <small style="color:#64748b"><?= tgl($n['waktu_kirim']) ?></small>
            </div>
        <?php endforeach; ?>
        <?php if (!$notifList): ?><p>Belum ada notifikasi.</p><?php endif; ?>
    </div>

<?php elseif ($menu === 'profil'):
    $edit = isset($_GET['edit']);
    $statSelesai = !$guru ? (int) q1($conn, "SELECT COUNT(*) AS c FROM status_tugas WHERE id_siswa = ? AND status = 'selesai'", 'i', [$idP])['c'] : 0;
?>
    <div class="profil-hal">
        <?php if ($flash === '' && false): ?><?php endif; ?>

        <div class="profil-atas">
            <div class="avatar-besar">
                <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></svg>
            </div>
            <h2><?= e($pengguna['nama']) ?></h2>
            <span class="pill">
                <?= $guru
                    ? 'Guru' . (!empty($pengguna['mapel_ajar']) ? ' · ' . e($pengguna['mapel_ajar']) : '')
                    : 'Siswa · ' . e($pengguna['kelas']) ?>
            </span>
        </div>

        <?php if ($edit): ?>
            <div class="kartu-info" style="padding:18px">
                <h3 style="margin-top:0">Edit Profil</h3>
                <form method="POST" action="dashboard.php?menu=profil" class="isi">
                    <input type="hidden" name="aksi" value="profil">
                    <label>Nama</label>
                    <input type="text" name="nama" required value="<?= e($pengguna['nama']) ?>">
                    <label>Email</label>
                    <input type="email" name="email" required value="<?= e($pengguna['email']) ?>">
                    <?php if ($guru): ?>
                        <label>Mata pelajaran</label>
                        <select name="mapel_ajar">
                            <?php foreach ($MAPEL as $m): ?>
                                <option value="<?= e($m) ?>" <?= ($pengguna['mapel_ajar'] ?? '') === $m ? 'selected' : '' ?>><?= e($m) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                    <div class="aksi-form">
                        <a class="tombol abu" href="dashboard.php?menu=profil">Batal</a>
                        <button class="tombol" type="submit">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        <?php else: ?>
            <div class="kartu-info">
                <div class="info-baris">
                    <small>Email</small>
                    <strong><?= e($pengguna['email']) ?></strong>
                </div>
                <?php if ($guru): ?>
                    <div class="info-baris">
                        <small>NIP</small>
                        <strong><?= e($pengguna['nip']) ?></strong>
                    </div>
                    <div class="info-baris">
                        <small>Mata pelajaran</small>
                        <strong><?= e($pengguna['mapel_ajar'] ?? '-') ?></strong>
                    </div>
                <?php else: ?>
                    <div class="info-baris">
                        <small>NIS</small>
                        <strong><?= e($pengguna['nis']) ?></strong>
                    </div>
                    <div class="info-baris">
                        <small>Kelas</small>
                        <strong><?= e($pengguna['kelas']) ?></strong>
                    </div>
                <?php endif; ?>
                <div class="info-baris">
                    <small>Sekolah</small>
                    <strong>SMA Negeri 5 Bandung</strong>
                </div>
            </div>

            <a class="tombol-lebar" href="dashboard.php?menu=profil&edit=1">&#9998;&nbsp; Edit Profil</a>

            <div class="dua-tombol">
                <?php if (!$guru): ?>
                    <a class="tombol-putih biru" href="dashboard.php?menu=riwayat">Riwayat tugas</a>
                <?php endif; ?>
                <a class="tombol-putih merah" href="logout.php" <?= $guru ? 'style="grid-column:1 / -1"' : '' ?>>Logout</a>
            </div>
        <?php endif; ?>
    </div>

<?php else: ?>
    <p>Halaman tidak tersedia.</p>
<?php endif; ?>

</main>
</div>

<!-- Menu bawah untuk HP -->
<nav class="bawah">
    <?php
    $menuBawah = $guru
        ? ['beranda', 'tugas', 'pantau', 'profil']
        : ['beranda', 'tugas', 'kalender', 'profil'];
    foreach ($menuBawah as $k):
    ?>
        <a href="dashboard.php?menu=<?= $k ?>" class="<?= $aktif === $k ? 'on' : '' ?>">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $ikon[$k] ?></svg>
            <?= $labelBawah[$k] ?>
        </a>
    <?php endforeach; ?>
</nav>

</body>
</html>
