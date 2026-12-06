<?php
require 'config.php';

if (!isset($_SESSION['id_pengguna'])) {
    header('Location: login.php');
    exit;
}

$idP    = (int) $_SESSION['id_pengguna'];
$role   = $_SESSION['role'] ?? 'siswa';
$isGuru = ($role === 'guru');
$menu   = $_GET['menu'] ?? 'beranda';

function ambilSatu($conn, $sql, $tipe = '', $param = []) {
    $st = $conn->prepare($sql);
    if ($tipe !== '') $st->bind_param($tipe, ...$param);
    $st->execute();
    $hasil = $st->get_result()->fetch_assoc();
    $st->close();
    return $hasil;
}

function ambilSemua($conn, $sql, $tipe = '', $param = []) {
    $st = $conn->prepare($sql);
    if ($tipe !== '') $st->bind_param($tipe, ...$param);
    $st->execute();
    $hasil = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    return $hasil;
}

function jalankan($conn, $sql, $tipe = '', $param = []) {
    $st = $conn->prepare($sql);
    if ($tipe !== '') $st->bind_param($tipe, ...$param);
    $ok = $st->execute();
    $st->close();
    return $ok;
}

function label_status($s) {
    $map = [
        'belum'   => ['Belum Dikerjakan', '#fee2e2', '#b91c1c'],
        'sedang'  => ['Sedang Dikerjakan', '#fef3c7', '#92400e'],
        'selesai' => ['Selesai',           '#dcfce7', '#166534'],
    ];
    [$teks, $bg, $fg] = $map[$s] ?? $map['belum'];
    return "<span class='badge' style='background:$bg;color:$fg'>$teks</span>";
}

function tgl($waktu) {
    return date('d-m-Y H:i', strtotime($waktu));
}

$flash = $_SESSION['flash'] ?? '';
unset($_SESSION['flash']);

// ===== PROSES FORM =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'profil') {
        $nama  = trim($_POST['nama'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $cek   = ambilSatu($conn, "SELECT id_pengguna FROM pengguna WHERE email = ? AND id_pengguna <> ?", 'si', [$email, $idP]);

        if ($nama === '' || $email === '') {
            $_SESSION['flash'] = 'Nama dan email wajib diisi.';
        } elseif ($cek) {
            $_SESSION['flash'] = 'Email sudah dipakai akun lain.';
        } else {
            jalankan($conn, "UPDATE pengguna SET nama = ?, email = ? WHERE id_pengguna = ?", 'ssi', [$nama, $email, $idP]);
            $_SESSION['nama'] = $nama;
            $_SESSION['flash'] = 'Profil berhasil diperbarui.';
        }
        header('Location: dashboard.php?menu=profil');
        exit;
    }

    if ($aksi === 'status' && !$isGuru) {
        $idT    = (int) $_POST['id_tugas'];
        $status = $_POST['status'] ?? 'belum';
        if (!in_array($status, ['belum', 'sedang', 'selesai'], true)) $status = 'belum';

        $lama  = ambilSatu($conn, "SELECT status FROM status_tugas WHERE id_tugas = ? AND id_siswa = ?", 'ii', [$idT, $idP]);
        $waktu = ($status === 'selesai') ? date('Y-m-d H:i:s') : null;

        jalankan($conn,
            "UPDATE status_tugas SET status = ?, tanggal_selesai = ? WHERE id_tugas = ? AND id_siswa = ?",
            'ssii', [$status, $waktu, $idT, $idP]);

        if ($status === 'selesai' && ($lama['status'] ?? '') !== 'selesai') {
            $info = ambilSatu($conn, "SELECT judul, id_guru FROM tugas WHERE id_tugas = ?", 'i', [$idT]);
            if ($info) {
                $isi = $_SESSION['nama'] . ' menyelesaikan tugas "' . $info['judul'] . '"';
                jalankan($conn,
                    "INSERT INTO notifikasi (id_penerima, pesan, jenis) VALUES (?, ?, 'tugas_selesai')",
                    'is', [$info['id_guru'], $isi]);
            }
        }

        $_SESSION['flash'] = 'Status tugas diperbarui.';
        header("Location: dashboard.php?menu=detail&id=$idT");
        exit;
    }

    if ($aksi === 'simpan_tugas' && $isGuru) {
        $idEdit  = (int) ($_POST['id_tugas'] ?? 0);
        $judul   = trim($_POST['judul'] ?? '');
        $deskrip = trim($_POST['deskripsi'] ?? '');
        $tanggal = $_POST['tanggal'] ?? '';
        $jam     = $_POST['jam'] ?? '';

        if ($judul === '' || $tanggal === '' || $jam === '') {
            $_SESSION['flash'] = 'Judul, tanggal, dan jam wajib diisi.';
            header('Location: dashboard.php?menu=tambah' . ($idEdit ? "&id=$idEdit" : ''));
            exit;
        }

        $deadline = $tanggal . ' ' . $jam . ':00';

        if ($idEdit > 0) {
            jalankan($conn,
                "UPDATE tugas SET judul = ?, deskripsi = ?, deadline = ? WHERE id_tugas = ? AND id_guru = ?",
                'sssii', [$judul, $deskrip, $deadline, $idEdit, $idP]);
            $_SESSION['flash'] = 'Tugas berhasil diperbarui.';
        } else {
            jalankan($conn,
                "INSERT INTO tugas (judul, deskripsi, deadline, id_guru) VALUES (?, ?, ?, ?)",
                'sssi', [$judul, $deskrip, $deadline, $idP]);
            $idBaru = $conn->insert_id;

            jalankan($conn,
                "INSERT INTO status_tugas (id_tugas, id_siswa, status)
                 SELECT ?, id_pengguna, 'belum' FROM pengguna WHERE role = 'siswa'",
                'i', [$idBaru]);
            $_SESSION['flash'] = 'Tugas berhasil dibuat dan dibagikan ke siswa.';
        }
        header('Location: dashboard.php?menu=tugas');
        exit;
    }

    if ($aksi === 'hapus' && $isGuru) {
        jalankan($conn, "DELETE FROM tugas WHERE id_tugas = ? AND id_guru = ?", 'ii', [(int) $_POST['id_tugas'], $idP]);
        $_SESSION['flash'] = 'Tugas dihapus.';
        header('Location: dashboard.php?menu=tugas');
        exit;
    }
}

$menuSiswa = ['beranda', 'tugas', 'detail', 'kalender', 'riwayat', 'profil'];
$menuGuru  = ['beranda', 'tugas', 'tambah', 'pantau', 'notifikasi', 'profil'];
if (!in_array($menu, $isGuru ? $menuGuru : $menuSiswa, true)) $menu = 'beranda';

$daftarMenu = $isGuru
    ? ['beranda' => 'Beranda', 'tugas' => 'Kelola Tugas', 'pantau' => 'Pantau Siswa', 'notifikasi' => 'Notifikasi', 'profil' => 'Profil']
    : ['beranda' => 'Beranda', 'tugas' => 'Tugas', 'kalender' => 'Kalender', 'profil' => 'Profil'];

$menuAktif = ['detail' => 'tugas', 'tambah' => 'tugas', 'riwayat' => 'profil'][$menu] ?? $menu;

$dataProfil = ambilSatu($conn, "SELECT email, nis, kelas, nip FROM pengguna WHERE id_pengguna = ?", 'i', [$idP]);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard - SMWTS</title>
<link rel="stylesheet" href="style.css">
<style>
.app { display: flex; min-height: 100vh; }
.side { width: 210px; background: #fff; border-right: 1px solid #e2e8f0; padding: 18px 12px; }
.side .brand { font-weight: bold; color: #1d4ed8; font-size: 18px; padding: 0 10px 16px; }
.side a { display: block; padding: 9px 12px; color: #334155; text-decoration: none; border-radius: 8px; margin-bottom: 4px; font-size: 14px; }
.side a.on { background: #dbeafe; color: #1d4ed8; font-weight: bold; }
.main { flex: 1; padding: 24px 30px; }
.top { display: flex; justify-content: space-between; margin-bottom: 18px; font-size: 14px; }
.kartu { background: #fff; border-radius: 12px; padding: 18px; box-shadow: 0 1px 3px rgba(0,0,0,.07); margin-bottom: 16px; }
.grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 16px; }
.item { display: flex; justify-content: space-between; align-items: center; padding: 10px 0; border-bottom: 1px solid #f1f5f9; gap: 10px; }
.item:last-child { border-bottom: none; }
.badge { padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: bold; white-space: nowrap; }
.progress { height: 8px; background: #e2e8f0; border-radius: 4px; overflow: hidden; margin: 8px 0; }
.progress span { display: block; height: 100%; background: #1d4ed8; }
.btn { background: #1d4ed8; color: #fff; border: none; padding: 9px 16px; border-radius: 8px; text-decoration: none; font-size: 14px; cursor: pointer; display: inline-block; }
.btn.abu { background: #e2e8f0; color: #334155; }
.btn.merah { background: #dc2626; }
.flash { background: #dcfce7; color: #166534; padding: 10px; border-radius: 8px; margin-bottom: 14px; font-size: 14px; }
.angka { font-size: 26px; font-weight: bold; margin-top: 4px; }
table.kal { width: 100%; border-collapse: collapse; text-align: center; }
table.kal th, table.kal td { padding: 6px 4px; border: 1px solid #f1f5f9; font-size: 13px; vertical-align: top; height: 62px; }
.hari { background: #dbeafe; border-radius: 4px; font-size: 11px; padding: 2px 3px; margin-top: 2px; text-align: left; }
</style>
</head>
<body>
<div class="app">

<aside class="side">
    <div class="brand">SMWTS</div>
    <?php foreach ($daftarMenu as $kunci => $label): ?>
        <a href="dashboard.php?menu=<?= $kunci ?>" class="<?= $menuAktif === $kunci ? 'on' : '' ?>"><?= $label ?></a>
    <?php endforeach; ?>
    <a href="logout.php" style="color:#b91c1c">Logout</a>
</aside>

<main class="main">
    <div class="top">
        <span>Portal <?= $isGuru ? 'Guru' : 'Siswa' ?> SMWTS</span>
        <span><?= e($_SESSION['nama']) ?></span>
    </div>

    <?php if ($flash): ?>
        <div class="flash"><?= e($flash) ?></div>
    <?php endif; ?>

<?php if ($menu === 'beranda' && !$isGuru):
    $ring = ambilSatu($conn,
        "SELECT COUNT(*) AS tot, SUM(status = 'selesai') AS sel FROM status_tugas WHERE id_siswa = ?",
        'i', [$idP]);
    $tot    = (int) $ring['tot'];
    $sel    = (int) $ring['sel'];
    $persen = $tot > 0 ? round($sel / $tot * 100) : 0;

    $pengingat = ambilSemua($conn,
        "SELECT t.id_tugas, t.judul, t.deadline
         FROM tugas t JOIN status_tugas s ON s.id_tugas = t.id_tugas
         WHERE s.id_siswa = ? AND s.status <> 'selesai'
           AND t.deadline BETWEEN NOW() AND NOW() + INTERVAL 1 DAY
         ORDER BY t.deadline", 'i', [$idP]);
?>
    <h2>Halo, <?= e($_SESSION['nama']) ?>!</h2>
    <p>Yuk, selesaikan satu tugas hari ini.</p>

    <?php if ($pengingat): ?>
        <div class="kartu" style="border-left:4px solid #dc2626">
            <strong>Pengingat: deadline dalam 24 jam</strong>
            <?php foreach ($pengingat as $p): ?>
                <div class="item">
                    <a href="dashboard.php?menu=detail&id=<?= $p['id_tugas'] ?>"><?= e($p['judul']) ?></a>
                    <span><?= tgl($p['deadline']) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="grid">
        <div class="kartu">Total tugas<div class="angka"><?= $tot ?></div></div>
        <div class="kartu">Belum selesai<div class="angka"><?= $tot - $sel ?></div></div>
        <div class="kartu">Selesai<div class="angka"><?= $sel ?></div></div>
    </div>
    <div class="kartu">
        <strong>Progres: <?= $persen ?>%</strong>
        <div class="progress"><span style="width:<?= $persen ?>%"></span></div>
    </div>

<?php elseif ($menu === 'tugas' && !$isGuru):
    $filter = $_GET['f'] ?? 'semua';
    $cari   = trim($_GET['q'] ?? '');

    $semua = ambilSemua($conn,
        "SELECT t.id_tugas, t.judul, t.deadline, s.status
         FROM tugas t JOIN status_tugas s ON s.id_tugas = t.id_tugas
         WHERE s.id_siswa = ? ORDER BY t.deadline", 'i', [$idP]);

    $daftar = array_filter($semua, function ($t) use ($filter, $cari) {
        $cocokStatus = ($filter === 'semua') || ($t['status'] === $filter);
        $cocokCari   = ($cari === '') || stripos($t['judul'], $cari) !== false;
        return $cocokStatus && $cocokCari;
    });
?>
    <h2>Daftar Tugas</h2>

    <form method="GET" action="dashboard.php">
        <input type="hidden" name="menu" value="tugas">
        <input type="text" name="q" value="<?= e($cari) ?>" placeholder="Cari judul tugas">
        <?php foreach (['semua' => 'Semua', 'belum' => 'Belum', 'sedang' => 'Sedang', 'selesai' => 'Selesai'] as $k => $l): ?>
            <a class="btn <?= $filter === $k ? '' : 'abu' ?>"
               href="dashboard.php?menu=tugas&f=<?= $k ?>&q=<?= urlencode($cari) ?>"><?= $l ?></a>
        <?php endforeach; ?>
    </form>

    <div class="grid" style="margin-top:16px">
        <?php foreach ($daftar as $t): ?>
            <a class="kartu" style="text-decoration:none;color:inherit" href="dashboard.php?menu=detail&id=<?= $t['id_tugas'] ?>">
                <strong><?= e($t['judul']) ?></strong><br>
                <?= label_status($t['status']) ?><br>
                <small>Deadline: <?= tgl($t['deadline']) ?></small>
            </a>
        <?php endforeach; ?>
        <?php if (!$daftar): ?><p>Tidak ada tugas yang cocok.</p><?php endif; ?>
    </div>

<?php elseif ($menu === 'detail' && !$isGuru):
    $idT = (int) ($_GET['id'] ?? 0);
    $t = ambilSatu($conn,
        "SELECT t.*, s.status FROM tugas t
         JOIN status_tugas s ON s.id_tugas = t.id_tugas AND s.id_siswa = ?
         WHERE t.id_tugas = ?", 'ii', [$idP, $idT]);
?>
    <?php if (!$t): ?>
        <p>Tugas tidak ditemukan.</p>
    <?php else: ?>
        <h2><?= e($t['judul']) ?></h2>
        <p>Deadline: <?= tgl($t['deadline']) ?></p>
        <div class="kartu">
            <p><?= nl2br(e($t['deskripsi'])) ?></p>
            <p>Status saat ini: <?= label_status($t['status']) ?></p>

            <form method="POST" action="dashboard.php">
                <input type="hidden" name="aksi" value="status">
                <input type="hidden" name="id_tugas" value="<?= $idT ?>">
                <label>Ubah status</label><br>
                <select name="status">
                    <option value="belum"   <?= $t['status'] === 'belum' ? 'selected' : '' ?>>Belum Dikerjakan</option>
                    <option value="sedang"  <?= $t['status'] === 'sedang' ? 'selected' : '' ?>>Sedang Dikerjakan</option>
                    <option value="selesai" <?= $t['status'] === 'selesai' ? 'selected' : '' ?>>Selesai</option>
                </select>
                <button class="btn" type="submit">Simpan Status</button>
            </form>
        </div>
    <?php endif; ?>

<?php elseif ($menu === 'kalender' && !$isGuru):
    $bulan = $_GET['bulan'] ?? date('Y-m');
    if (!preg_match('/^\d{4}-\d{2}$/', $bulan)) $bulan = date('Y-m');

    $awal       = strtotime($bulan . '-01');
    $jumlahHari = (int) date('t', $awal);
    $kosong     = (int) date('w', $awal);
    $prev       = date('Y-m', strtotime($bulan . '-01 -1 month'));
    $next       = date('Y-m', strtotime($bulan . '-01 +1 month'));

    $rows = ambilSemua($conn,
        "SELECT DATE(t.deadline) AS tgl, t.judul
         FROM tugas t JOIN status_tugas s ON s.id_tugas = t.id_tugas
         WHERE s.id_siswa = ? AND DATE_FORMAT(t.deadline, '%Y-%m') = ?", 'is', [$idP, $bulan]);

    $peta = [];
    foreach ($rows as $r) $peta[$r['tgl']][] = $r['judul'];
?>
    <h2>Kalender</h2>
    <div class="kartu">
        <div class="item" style="border:none">
            <a class="btn abu" href="dashboard.php?menu=kalender&bulan=<?= $prev ?>">‹ Sebelumnya</a>
            <strong><?= date('F Y', $awal) ?></strong>
            <a class="btn abu" href="dashboard.php?menu=kalender&bulan=<?= $next ?>">Berikutnya ›</a>
        </div>
        <table class="kal">
            <tr><th>Min</th><th>Sen</th><th>Sel</th><th>Rab</th><th>Kam</th><th>Jum</th><th>Sab</th></tr>
            <tr>
            <?php
                $hitung = 0;
                for ($i = 0; $i < $kosong; $i++) { echo '<td></td>'; $hitung++; }
                for ($d = 1; $d <= $jumlahHari; $d++) {
                    $tglStr = $bulan . '-' . sprintf('%02d', $d);
                    echo "<td><strong>$d</strong>";
                    if (isset($peta[$tglStr])) {
                        foreach ($peta[$tglStr] as $j) echo "<div class='hari'>" . e($j) . "</div>";
                    }
                    echo "</td>";
                    $hitung++;
                    if ($hitung % 7 == 0 && $d < $jumlahHari) echo "</tr><tr>";
                }
                while ($hitung % 7 != 0) { echo '<td></td>'; $hitung++; }
            ?>
            </tr>
        </table>
    </div>

<?php elseif ($menu === 'riwayat' && !$isGuru):
    $riwayat = ambilSemua($conn,
        "SELECT t.judul, s.tanggal_selesai
         FROM tugas t JOIN status_tugas s ON s.id_tugas = t.id_tugas
         WHERE s.id_siswa = ? AND s.status = 'selesai'
         ORDER BY s.tanggal_selesai DESC", 'i', [$idP]);
?>
    <h2>Riwayat Tugas</h2>
    <div class="kartu">
        <?php foreach ($riwayat as $r): ?>
            <div class="item">
                <strong><?= e($r['judul']) ?></strong>
                <small>Selesai: <?= tgl($r['tanggal_selesai']) ?></small>
            </div>
        <?php endforeach; ?>
        <?php if (!$riwayat): ?><p>Belum ada tugas yang selesai.</p><?php endif; ?>
    </div>

<?php elseif ($menu === 'beranda' && $isGuru):
    $jTugas    = (int) ambilSatu($conn, "SELECT COUNT(*) AS c FROM tugas WHERE id_guru = ?", 'i', [$idP])['c'];
    $jSiswa    = (int) ambilSatu($conn, "SELECT COUNT(*) AS c FROM pengguna WHERE role = 'siswa'")['c'];
    $notifBaru = (int) ambilSatu($conn, "SELECT COUNT(*) AS c FROM notifikasi WHERE id_penerima = ? AND dibaca = 0", 'i', [$idP])['c'];

    $progres = ambilSatu($conn,
        "SELECT COUNT(*) AS tot, SUM(s.status = 'selesai') AS sel
         FROM status_tugas s JOIN tugas t ON t.id_tugas = s.id_tugas
         WHERE t.id_guru = ?", 'i', [$idP]);
    $totS   = (int) $progres['tot'];
    $selS   = (int) $progres['sel'];
    $persen = $totS > 0 ? round($selS / $totS * 100) : 0;

    $terbaru = ambilSemua($conn,
        "SELECT t.judul, t.deadline, COUNT(s.id_status) AS tot, SUM(s.status = 'selesai') AS sel
         FROM tugas t LEFT JOIN status_tugas s ON s.id_tugas = t.id_tugas
         WHERE t.id_guru = ?
         GROUP BY t.id_tugas, t.judul, t.deadline
         ORDER BY t.deadline DESC LIMIT 5", 'i', [$idP]);
?>
    <h2>Halo, <?= e($_SESSION['nama']) ?>!</h2>
    <p>Siap untuk memantau kemajuan kelas.</p>

    <div class="grid">
        <div class="kartu">Tugas dibuat<div class="angka"><?= $jTugas ?></div></div>
        <div class="kartu">Jumlah siswa<div class="angka"><?= $jSiswa ?></div></div>
        <div class="kartu">Notifikasi baru<div class="angka"><?= $notifBaru ?></div></div>
    </div>
    <div class="kartu">
        <strong>Tingkat penyelesaian: <?= $persen ?>%</strong>
        <div class="progress"><span style="width:<?= $persen ?>%"></span></div>
    </div>

    <h3>Tugas Terbaru</h3>
    <div class="grid">
        <?php foreach ($terbaru as $t):
            $pct = (int) $t['tot'] > 0 ? round((int) $t['sel'] / (int) $t['tot'] * 100) : 0;
        ?>
            <div class="kartu">
                <strong><?= e($t['judul']) ?></strong><br>
                <small>Deadline: <?= tgl($t['deadline']) ?></small>
                <div class="progress"><span style="width:<?= $pct ?>%"></span></div>
                <small><?= (int) $t['sel'] ?> dari <?= (int) $t['tot'] ?> siswa selesai</small>
            </div>
        <?php endforeach; ?>
        <?php if (!$terbaru): ?><p>Belum ada tugas. Buka menu Kelola Tugas.</p><?php endif; ?>
    </div>

<?php elseif ($menu === 'tugas' && $isGuru):
    $daftarGuru = ambilSemua($conn,
        "SELECT t.id_tugas, t.judul, t.deadline, COUNT(s.id_status) AS tot, SUM(s.status = 'selesai') AS sel
         FROM tugas t LEFT JOIN status_tugas s ON s.id_tugas = t.id_tugas
         WHERE t.id_guru = ?
         GROUP BY t.id_tugas, t.judul, t.deadline
         ORDER BY t.deadline", 'i', [$idP]);
?>
    <h2>Kelola Tugas</h2>
    <p><a class="btn" href="dashboard.php?menu=tambah">+ Tambah Tugas</a></p>

    <div class="grid">
        <?php foreach ($daftarGuru as $t):
            $pct = (int) $t['tot'] > 0 ? round((int) $t['sel'] / (int) $t['tot'] * 100) : 0;
        ?>
            <div class="kartu">
                <strong><?= e($t['judul']) ?></strong><br>
                <small>Deadline: <?= tgl($t['deadline']) ?></small>
                <div class="progress"><span style="width:<?= $pct ?>%"></span></div>
                <small><?= (int) $t['sel'] ?> dari <?= (int) $t['tot'] ?> siswa selesai</small>
                <div style="margin-top:10px">
                    <a class="btn abu" href="dashboard.php?menu=tambah&id=<?= $t['id_tugas'] ?>">Edit</a>
                    <a class="btn abu" href="dashboard.php?menu=pantau&id=<?= $t['id_tugas'] ?>">Pantau</a>
                    <form method="POST" action="dashboard.php" style="display:inline" onsubmit="return confirm('Hapus tugas ini?')">
                        <input type="hidden" name="aksi" value="hapus">
                        <input type="hidden" name="id_tugas" value="<?= $t['id_tugas'] ?>">
                        <button class="btn merah" type="submit">Hapus</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if (!$daftarGuru): ?><p>Belum ada tugas.</p><?php endif; ?>
    </div>

<?php elseif ($menu === 'tambah' && $isGuru):
    $idForm = (int) ($_GET['id'] ?? 0);
    $edit   = $idForm > 0 ? ambilSatu($conn,
        "SELECT * FROM tugas WHERE id_tugas = ? AND id_guru = ?", 'ii', [$idForm, $idP]) : null;
?>
    <h2><?= $edit ? 'Edit Tugas' : 'Tambah Tugas' ?></h2>
    <div class="kartu" style="max-width:600px">
        <form method="POST" action="dashboard.php">
            <input type="hidden" name="aksi" value="simpan_tugas">
            <input type="hidden" name="id_tugas" value="<?= $idForm ?>">

            <label>Judul tugas</label><br>
            <input type="text" name="judul" required value="<?= e($edit['judul'] ?? '') ?>" style="width:100%"><br><br>

            <label>Deskripsi</label><br>
            <textarea name="deskripsi" rows="4" style="width:100%"><?= e($edit['deskripsi'] ?? '') ?></textarea><br><br>

            <label>Tanggal deadline</label><br>
            <input type="date" name="tanggal" required value="<?= $edit ? date('Y-m-d', strtotime($edit['deadline'])) : '' ?>"><br><br>

            <label>Jam deadline</label><br>
            <input type="time" name="jam" required value="<?= $edit ? date('H:i', strtotime($edit['deadline'])) : '' ?>"><br><br>

            <button class="btn" type="submit">Simpan Tugas</button>
            <a class="btn abu" href="dashboard.php?menu=tugas">Batal</a>
        </form>
    </div>

<?php elseif ($menu === 'pantau' && $isGuru):
    $idT   = (int) ($_GET['id'] ?? 0);
    $tugas = $idT > 0 ? ambilSatu($conn,
        "SELECT * FROM tugas WHERE id_tugas = ? AND id_guru = ?", 'ii', [$idT, $idP]) : null;
?>
    <h2>Pantau Siswa</h2>
    <?php if (!$tugas): ?>
        <p>Pilih tugas dari menu Kelola Tugas, lalu klik Pantau.</p>
    <?php else:
        $daftarSiswa = ambilSemua($conn,
            "SELECT p.nama, p.kelas, s.status
             FROM status_tugas s JOIN pengguna p ON p.id_pengguna = s.id_siswa
             WHERE s.id_tugas = ? ORDER BY p.nama", 'i', [$idT]);
        $total   = count($daftarSiswa);
        $selesai = count(array_filter($daftarSiswa, fn($x) => $x['status'] === 'selesai'));
        $pct     = $total > 0 ? round($selesai / $total * 100) : 0;
    ?>
        <p><strong><?= e($tugas['judul']) ?></strong></p>
        <div class="kartu">
            <strong><?= $selesai ?> dari <?= $total ?> siswa selesai</strong>
            <div class="progress"><span style="width:<?= $pct ?>%"></span></div>
        </div>
        <div class="kartu">
            <?php foreach ($daftarSiswa as $s): ?>
                <div class="item">
                    <div><strong><?= e($s['nama']) ?></strong><br><small>Kelas <?= e($s['kelas']) ?></small></div>
                    <?= label_status($s['status']) ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

<?php elseif ($menu === 'notifikasi' && $isGuru):
    $notif = ambilSemua($conn,
        "SELECT pesan, waktu_kirim, dibaca FROM notifikasi
         WHERE id_penerima = ? ORDER BY waktu_kirim DESC", 'i', [$idP]);
    jalankan($conn, "UPDATE notifikasi SET dibaca = 1 WHERE id_penerima = ?", 'i', [$idP]);
?>
    <h2>Notifikasi</h2>
    <div class="kartu">
        <?php foreach ($notif as $n): ?>
            <div class="item">
                <span><?= e($n['pesan']) ?></span>
                <small><?= tgl($n['waktu_kirim']) ?></small>
            </div>
        <?php endforeach; ?>
        <?php if (!$notif): ?><p>Belum ada notifikasi.</p><?php endif; ?>
    </div>

<?php elseif ($menu === 'profil'): ?>
    <h2>Profil</h2>
    <div class="kartu" style="max-width:600px">
        <div class="item"><span>Peran</span><strong><?= $isGuru ? 'Guru' : 'Siswa' ?></strong></div>
        <?php if ($isGuru): ?>
            <div class="item"><span>NIP</span><strong><?= e($dataProfil['nip']) ?></strong></div>
        <?php else: ?>
            <div class="item"><span>NIS</span><strong><?= e($dataProfil['nis']) ?></strong></div>
            <div class="item"><span>Kelas</span><strong><?= e($dataProfil['kelas']) ?></strong></div>
        <?php endif; ?>
    </div>
    <div class="kartu" style="max-width:600px">
        <h3 style="margin-top:0">Edit Profil</h3>
        <form method="POST" action="dashboard.php">
            <input type="hidden" name="aksi" value="profil">
            <label>Nama</label><br>
            <input type="text" name="nama" required value="<?= e($_SESSION['nama']) ?>" style="width:100%"><br><br>
            <label>Email</label><br>
            <input type="email" name="email" required value="<?= e($dataProfil['email']) ?>" style="width:100%"><br><br>
            <button class="btn" type="submit">Simpan Perubahan</button>
        </form>
    </div>
    <p><a class="btn merah" href="logout.php">Logout</a></p>

<?php else: ?>
    <p>Halaman tidak tersedia.</p>
<?php endif; ?>

</main>
</div>
</body>
</html>
