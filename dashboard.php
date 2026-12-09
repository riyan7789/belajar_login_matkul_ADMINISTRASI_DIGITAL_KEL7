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
        'belum'   => ['Belum Dikerjakan',  'bg-danger-subtle text-danger-emphasis'],
        'sedang'  => ['Sedang Dikerjakan', 'bg-warning-subtle text-warning-emphasis'],
        'selesai' => ['Selesai',           'bg-success-subtle text-success-emphasis'],
    ];
    [$t, $c] = $m[$s] ?? $m['belum'];
    return "<span class='badge rounded-pill $c'>$t</span>";
}
function tgl($w) { return $w ? date('d M Y · H.i', strtotime($w)) : '-'; }
function kalender($bulan, $titik, $aktif, $tujuan) {
    $awal   = strtotime($bulan . '-01');
    $kosong = (int) date('w', $awal);
    $hari   = (int) date('t', $awal);
    $html   = '<table class="table table-borderless text-center align-middle mb-0 kal"><thead><tr>';
    foreach (['Min','Sen','Sel','Rab','Kam','Jum','Sab'] as $h) $html .= "<th class='small text-secondary fw-normal'>$h</th>";
    $html .= '</tr></thead><tbody><tr>';
    $n = 0;
    for ($i = 0; $i < $kosong; $i++) { $html .= '<td></td>'; $n++; }
    for ($d = 1; $d <= $hari; $d++) {
        $t = $bulan . '-' . sprintf('%02d', $d);
        if ($t === $aktif)                  $c = 'bg-primary text-white';
        elseif (in_array($t, $titik, true)) $c = 'fw-bold text-primary';
        else                                $c = '';
        $html .= "<td><a href='$tujuan&tgl=$t' class='d-inline-flex align-items-center justify-content-center rounded-circle text-decoration-none text-body $c' style='width:36px;height:36px'>$d</a></td>";
        $n++;
        if ($n % 7 == 0 && $d < $hari) $html .= '</tr><tr>';
    }
    while ($n % 7 != 0) { $html .= '<td></td>'; $n++; }
    return $html . '</tr></tbody></table>';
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
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
  html, body { overflow-x: hidden; max-width: 100%; }
  body { background: #f3f6fc; }
  .side { width: 220px; min-height: calc(100vh - 57px); }
  .banner { background: linear-gradient(120deg, #2563eb, #1e3a8a); }
  .cincin {
    width: 96px; height: 96px; border-radius: 50%; flex-shrink: 0;
    background: conic-gradient(#fff var(--p), rgba(255,255,255,.25) 0);
    display: flex; align-items: center; justify-content: center;
  }
  .cincin > div {
    width: 76px; height: 76px; border-radius: 50%; background: #2563eb; color: #fff;
    display: flex; align-items: center; justify-content: center; font-weight: bold;
  }
  .avatar-besar {
    width: 84px; height: 84px; border-radius: 22px; background: #e8f0ff; color: #2563eb;
    display: inline-flex; align-items: center; justify-content: center;
  }
  .bawah-nav a { font-size: 11px; color: #94a3b8; text-decoration: none; }
  .bawah-nav a.aktif { color: #2563eb; font-weight: bold; }
  .kotak-jawaban { white-space: pre-wrap; word-break: break-word; }
  .table-responsive-kal { max-width: 100%; overflow-x: auto; }

  @media (max-width: 575.98px) {
    table.kal td, table.kal th { padding: 2px 0 !important; }
    table.kal td a { width: 30px !important; height: 30px !important; font-size: 13px; }
    .navbar .btn { padding: .25rem .5rem; font-size: .8rem; }
    .card { max-width: 100%; }
    .main-area { padding: 1rem !important; }
    .banner .cincin { width: 80px; height: 80px; }
    .banner .cincin > div { width: 64px; height: 64px; font-size: 14px; }
  }
</style>
</head>
<body>

<nav class="navbar bg-white shadow-sm px-3 py-2 sticky-top">
  <div class="container-fluid p-0">
    <span class="navbar-brand text-primary fw-bold mb-0 d-flex align-items-center gap-2">
      <span class="badge bg-primary rounded-2 px-2 py-2">S</span> SMWTS
    </span>
    <div class="d-flex align-items-center gap-2">
      <?php if ($guru): ?>
        <a class="btn btn-light btn-sm" href="dashboard.php?menu=notifikasi">
          Notifikasi
          <?php if ($notifBelum): ?><span class="badge bg-danger"><?= $notifBelum ?></span><?php endif; ?>
        </a>
      <?php endif; ?>
      <a class="btn btn-danger btn-sm" href="logout.php">Logout</a>
    </div>
  </div>
</nav>

<div class="d-flex">

  <aside class="side bg-white border-end p-3 d-none d-md-block">
    <nav class="nav flex-column nav-pills gap-1">
      <?php foreach ($menuItems as $k => $label): ?>
        <a class="nav-link <?= $aktif === $k ? 'active' : 'text-dark' ?>" href="dashboard.php?menu=<?= $k ?>"><?= $label ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="card bg-light border-0 mt-4">
      <div class="card-body d-flex align-items-center gap-2 p-2">
        <span class="badge rounded-circle bg-primary p-2"><?= htmlspecialchars($inisial) ?></span>
        <div class="small">
          <strong><?= htmlspecialchars($_SESSION['nama']) ?></strong><br>
          <span class="text-secondary"><?= $guru ? 'Guru' : 'Siswa' ?></span>
        </div>
      </div>
    </div>
  </aside>

  <main class="main-area flex-grow-1 p-3 p-md-4 pb-5">

    <?php if ($flash): ?>
      <div class="alert alert-success py-2"><?= htmlspecialchars($flash) ?></div>
    <?php endif; ?>

<?php if (!$guru && $menu === 'beranda'): ?>
    <h1 class="h3 fw-bold">Halo, <?= htmlspecialchars($_SESSION['nama']) ?>!</h1>
    <p class="text-secondary">Yuk, selesaikan satu tugas hari ini.</p>

    <?php foreach ($pengingat as $p): ?>
      <div class="alert alert-danger py-2">
        Pengingat: <strong><?= htmlspecialchars($p['judul']) ?></strong> harus dikumpulkan sebelum <?= tgl($p['deadline']) ?>.
      </div>
    <?php endforeach; ?>

    <div class="card banner text-white border-0 mb-3">
      <div class="card-body p-4 d-flex justify-content-between align-items-center gap-3 flex-wrap">
        <div>
          <small class="opacity-75">LANJUTKAN HARI INI, <?= htmlspecialchars(strtoupper($_SESSION['nama'])) ?></small>
          <h2 class="h4 fw-bold mt-1">Sedikit lagi, kamu bisa!</h2>
          <small><?= $sel ?> dari <?= $tot ?> tugas selesai</small>
          <div class="progress bg-white bg-opacity-25 mt-2" style="height:8px;width:280px;max-width:100%">
            <div class="progress-bar bg-white" style="width:<?= $pct ?>%"></div>
          </div>
        </div>
        <div class="cincin" style="--p:<?= $pct ?>%"><div><?= $pct ?>%</div></div>
      </div>
    </div>

    <div class="row g-3 mb-3">
      <div class="col-4 col-md-4"><div class="card border-0 shadow-sm"><div class="card-body p-3">
        <small class="text-secondary">Total tugas</small><div class="h2 fw-bold mb-0"><?= $tot ?></div>
      </div></div></div>
      <div class="col-4 col-md-4"><div class="card border-0 shadow-sm"><div class="card-body p-3">
        <small class="text-secondary">Belum selesai</small><div class="h2 fw-bold mb-0"><?= $tot - $sel ?></div>
      </div></div></div>
      <div class="col-4 col-md-4"><div class="card border-0 shadow-sm"><div class="card-body p-3">
        <small class="text-secondary">Selesai</small><div class="h2 fw-bold mb-0"><?= $sel ?></div>
      </div></div></div>
    </div>

    <div class="row g-3">
      <div class="col-12 col-lg-7">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <h3 class="h6 fw-bold mb-0">Tugas Mendatang</h3>
            <a href="dashboard.php?menu=tugas" class="small fw-semibold">Lihat semua &rarr;</a>
          </div>
          <?php foreach ($mendatang as $t): ?>
            <a class="d-flex justify-content-between align-items-center gap-2 py-2 border-bottom text-decoration-none text-body"
               href="dashboard.php?menu=detail&id=<?= $t['id_tugas'] ?>">
              <div>
                <strong><?= htmlspecialchars($t['judul']) ?></strong><br>
                <small class="text-secondary"><?= htmlspecialchars($t['mapel']) ?> · <?= tgl($t['deadline']) ?></small>
              </div>
              <?= badge($t['status']) ?>
            </a>
          <?php endforeach; ?>
          <?php if (!$mendatang): ?><p class="text-secondary mb-0">Tidak ada tugas yang belum selesai.</p><?php endif; ?>
        </div></div>
      </div>
      <div class="col-12 col-lg-5">
        <div class="card border-0 shadow-sm h-100"><div class="card-body">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <a class="btn btn-light btn-sm" href="dashboard.php?menu=beranda&bulan=<?= $prevBulan ?>">&lsaquo;</a>
            <strong><?= date('F Y', strtotime($bulan . '-01')) ?></strong>
            <a class="btn btn-light btn-sm" href="dashboard.php?menu=beranda&bulan=<?= $nextBulan ?>">&rsaquo;</a>
          </div>
          <div class="table-responsive-kal">
            <?= kalender($bulan, $titik, '', "dashboard.php?menu=kalender&bulan=$bulan") ?>
          </div>
        </div></div>
      </div>
    </div>

<?php elseif (!$guru && $menu === 'tugas'): ?>
    <h1 class="h3 fw-bold">Daftar Tugas</h1>
    <p class="text-secondary">Atur prioritas, tuntaskan satu per satu.</p>

    <div class="row g-3 mb-3">
      <div class="col-12 col-md-6"><div class="card border-0 shadow-sm"><div class="card-body">
        <small class="text-secondary">Ringkasan progres</small>
        <h2 class="h4 fw-bold mt-1"><?= $sel ?> / <?= $tot ?> <span class="fs-6 fw-normal">tugas selesai</span></h2>
        <div class="progress" style="height:8px"><div class="progress-bar" style="width:<?= $pct ?>%"></div></div>
      </div></div></div>
      <div class="col-12 col-md-6"><div class="card banner text-white border-0 h-100"><div class="card-body">
        <small class="opacity-75">FOKUS HARI INI</small>
        <h3 class="h5 fw-bold mt-1"><?= count($belumList) ?> tugas belum dikerjakan</h3>
        <small><?= htmlspecialchars(implode(', ', array_slice(array_column($belumList, 'judul'), 0, 2))) ?></small>
      </div></div></div>
    </div>

    <form method="GET" action="dashboard.php" class="mb-3">
      <input type="hidden" name="menu" value="tugas">
      <input type="hidden" name="f" value="<?= htmlspecialchars($filter) ?>">
      <input type="text" class="form-control" name="q" value="<?= htmlspecialchars($cari) ?>" placeholder="Cari judul tugas">
    </form>

    <div class="mb-3 d-flex flex-wrap gap-2">
      <?php foreach (['semua' => 'Semua', 'belum' => 'Belum', 'sedang' => 'Sedang', 'selesai' => 'Selesai'] as $k => $l): ?>
        <a class="btn btn-sm <?= $filter === $k ? 'btn-primary' : 'btn-light' ?> rounded-pill"
           href="dashboard.php?menu=tugas&f=<?= $k ?>&q=<?= urlencode($cari) ?>"><?= $l ?></a>
      <?php endforeach; ?>
    </div>

    <div class="row g-3">
      <?php foreach ($tugasList as $t): ?>
        <div class="col-12 col-md-6 col-lg-4">
          <a class="card border-0 shadow-sm h-100 text-decoration-none text-body" href="dashboard.php?menu=detail&id=<?= $t['id_tugas'] ?>">
            <div class="card-body">
              <div class="d-flex justify-content-between align-items-start gap-2">
                <strong><?= htmlspecialchars($t['judul']) ?></strong>
                <?= badge($t['status']) ?>
              </div>
              <small class="text-secondary d-block mt-1"><?= htmlspecialchars($t['mapel']) ?></small>
              <small>Tenggat: <?= tgl($t['deadline']) ?></small>
            </div>
          </a>
        </div>
      <?php endforeach; ?>
      <?php if (!$tugasList): ?><p class="text-secondary">Tidak ada tugas yang cocok.</p><?php endif; ?>
    </div>

<?php elseif (!$guru && $menu === 'detail'): ?>
    <?php if (!$detail): ?>
      <p>Tugas tidak ditemukan.</p>
    <?php else:
      $sudahLewat = strtotime($detail['deadline']) < time();
    ?>
      <a href="dashboard.php?menu=tugas" class="text-decoration-none fw-semibold">&lsaquo; Kembali</a>
      <h1 class="h3 fw-bold mt-2"><?= htmlspecialchars($detail['judul']) ?></h1>
      <p class="text-secondary"><?= htmlspecialchars($detail['mapel']) ?> · Deadline <?= tgl($detail['deadline']) ?></p>

      <div class="row g-3">
        <div class="col-12 col-lg-7">
          <div class="card border-0 shadow-sm"><div class="card-body">
            <h3 class="h6 fw-bold">Deskripsi</h3>
            <p><?= nl2br(htmlspecialchars($detail['deskripsi'] ?? '')) ?></p>

            <h3 class="h6 fw-bold">Pengumpulan</h3>
            <?php if (!empty($detail['jawaban'])): ?>
              <p class="mb-1 fw-semibold">Jawaban kamu:</p>
              <div class="card bg-light border-0 mb-2"><div class="card-body kotak-jawaban"><?= htmlspecialchars($detail['jawaban']) ?></div></div>
              <small class="text-secondary">
                Dikumpulkan <?= tgl($detail['tanggal_selesai']) ?>
                <?php if ($detail['terlambat']): ?> · <span class="badge bg-danger">Terlambat</span><?php endif; ?>
              </small>
            <?php else: ?>
              <p class="text-secondary">Belum ada jawaban yang dikumpulkan.</p>
            <?php endif; ?>

            <?php if ($sudahLewat && empty($detail['jawaban'])): ?>
              <div class="alert alert-warning py-2 small mt-2">Deadline sudah lewat. Pengumpulan tetap bisa dilakukan, tetapi akan ditandai terlambat.</div>
            <?php endif; ?>

            <form method="POST" action="dashboard.php" class="mt-3">
              <input type="hidden" name="aksi" value="kumpul">
              <input type="hidden" name="id_tugas" value="<?= $detail['id_tugas'] ?>">
              <label class="form-label fw-semibold small">Tulis jawaban atau tempel link</label>
              <textarea class="form-control mb-3" name="jawaban" rows="5" placeholder="Tulis jawaban di sini, atau tempel link hasil pekerjaanmu"><?= htmlspecialchars($detail['jawaban'] ?? '') ?></textarea>
              <button class="btn btn-primary" type="submit">Kumpulkan</button>
            </form>
          </div></div>
        </div>

        <div class="col-12 col-lg-5">
          <div class="card border-0 shadow-sm"><div class="card-body">
            <h3 class="h6 fw-bold">Status pengerjaan</h3>
            <p><?= badge($detail['status']) ?></p>
            <form method="POST" action="dashboard.php">
              <input type="hidden" name="aksi" value="status">
              <input type="hidden" name="id_tugas" value="<?= $detail['id_tugas'] ?>">
              <label class="form-label fw-semibold small">Ubah status</label>
              <select class="form-select mb-3" name="status">
                <option value="belum"   <?= $detail['status'] === 'belum' ? 'selected' : '' ?>>Belum Dikerjakan</option>
                <option value="sedang"  <?= $detail['status'] === 'sedang' ? 'selected' : '' ?>>Sedang Dikerjakan</option>
                <option value="selesai" <?= $detail['status'] === 'selesai' ? 'selected' : '' ?>>Selesai</option>
              </select>
              <button class="btn btn-outline-primary" type="submit">Simpan Status</button>
            </form>
          </div></div>
        </div>
      </div>
    <?php endif; ?>

<?php elseif (!$guru && $menu === 'kalender'): ?>
    <h1 class="h3 fw-bold">Kalender</h1>
    <p class="text-secondary">Jangan lewatkan tanggal tugasmu.</p>
    <div class="row g-3">
      <div class="col-12 col-lg-7">
        <div class="card border-0 shadow-sm"><div class="card-body">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <a class="btn btn-light btn-sm" href="dashboard.php?menu=kalender&bulan=<?= $prevBulan ?>">&lsaquo; Sebelumnya</a>
            <strong><?= date('F Y', strtotime($bulan . '-01')) ?></strong>
            <a class="btn btn-light btn-sm" href="dashboard.php?menu=kalender&bulan=<?= $nextBulan ?>">Berikutnya &rsaquo;</a>
          </div>
          <div class="table-responsive-kal">
            <?= kalender($bulan, $titik, $tglAktif, "dashboard.php?menu=kalender&bulan=$bulan") ?>
          </div>
          <small class="text-secondary d-block mt-2">Angka biru tebal: ada tugas. Klik tanggal untuk melihat detail.</small>
        </div></div>
      </div>
      <div class="col-12 col-lg-5">
        <div class="card border-0 shadow-sm"><div class="card-body">
          <?php if ($tglAktif === ''): ?>
            <p class="text-secondary mb-0">Klik salah satu tanggal di kalender.</p>
          <?php else: ?>
            <h3 class="h6 fw-bold"><?= date('d F Y', strtotime($tglAktif)) ?></h3>
            <?php foreach ($tugasTgl as $t): ?>
              <div class="d-flex justify-content-between align-items-center gap-2 py-2 border-bottom">
                <div>
                  <strong><?= htmlspecialchars($t['judul']) ?></strong><br>
                  <small class="text-secondary"><?= htmlspecialchars($t['mapel']) ?> · <?= date('H.i', strtotime($t['deadline'])) ?></small>
                </div>
                <?= badge($t['status']) ?>
              </div>
            <?php endforeach; ?>
            <?php if (!$tugasTgl): ?><p class="text-secondary">Tidak ada tugas pada tanggal ini.</p><?php endif; ?>
          <?php endif; ?>
          <a href="dashboard.php?menu=tugas" class="d-block mt-3 fw-semibold">Semua tugas &rarr;</a>
        </div></div>
      </div>
    </div>

<?php elseif (!$guru && $menu === 'riwayat'): ?>
    <h1 class="h3 fw-bold">Riwayat Tugas</h1>
    <p class="text-secondary">Tugas yang sudah kamu kumpulkan.</p>
    <div class="card border-0 shadow-sm"><div class="card-body">
      <?php foreach ($riwayat as $r): ?>
        <div class="d-flex justify-content-between align-items-center gap-2 py-2 border-bottom">
          <div>
            <strong><?= htmlspecialchars($r['judul']) ?></strong><br>
            <small class="text-secondary"><?= htmlspecialchars($r['mapel']) ?></small>
          </div>
          <div class="text-end small">
            Dikumpulkan: <?= tgl($r['tanggal_selesai']) ?>
            <?php if ($r['terlambat']): ?><br><span class="badge bg-danger">Terlambat</span><?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
      <?php if (!$riwayat): ?><p class="text-secondary mb-0">Belum ada tugas yang dikumpulkan.</p><?php endif; ?>
    </div></div>

<?php elseif ($guru && $menu === 'beranda'): ?>
    <h1 class="h3 fw-bold">Halo, <?= htmlspecialchars($_SESSION['nama']) ?>!</h1>
    <p class="text-secondary">Siap untuk memantau kemajuan kelas.</p>

    <div class="card banner text-white border-0 mb-3">
      <div class="card-body p-4 d-flex justify-content-between align-items-center gap-3 flex-wrap">
        <div>
          <small class="opacity-75">PROGRES KELAS</small>
          <h2 class="h4 fw-bold mt-1"><?= $selG ?> pengerjaan tugas sudah selesai</h2>
          <small>Tingkat penyelesaian <?= $pctG ?>%</small>
          <div class="progress bg-white bg-opacity-25 mt-2" style="height:8px;width:280px;max-width:100%">
            <div class="progress-bar bg-white" style="width:<?= $pctG ?>%"></div>
          </div>
        </div>
        <div class="cincin" style="--p:<?= $pctG ?>%"><div><?= $pctG ?>%</div></div>
      </div>
    </div>

    <div class="row g-3 mb-3">
      <div class="col-4"><div class="card border-0 shadow-sm"><div class="card-body p-3">
        <small class="text-secondary">Tugas dibuat</small><div class="h2 fw-bold mb-0"><?= $jTugas ?></div>
      </div></div></div>
      <div class="col-4"><div class="card border-0 shadow-sm"><div class="card-body p-3">
        <small class="text-secondary">Jumlah siswa</small><div class="h2 fw-bold mb-0"><?= $jSiswa ?></div>
      </div></div></div>
      <div class="col-4"><div class="card border-0 shadow-sm"><div class="card-body p-3">
        <small class="text-secondary">Belum selesai</small><div class="h2 fw-bold mb-0 text-danger"><?= $totG - $selG ?></div>
      </div></div></div>
    </div>

    <div class="d-flex justify-content-between align-items-center mb-2">
      <h3 class="h6 fw-bold mb-0">Tugas Terbaru</h3>
      <a href="dashboard.php?menu=tugas" class="small fw-semibold">Kelola semua &rarr;</a>
    </div>
    <div class="row g-3">
      <?php foreach ($terbaru as $t):
        $p = $t['tot'] > 0 ? round($t['sel'] / $t['tot'] * 100) : 0; ?>
        <div class="col-12 col-md-6">
          <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <small class="text-primary fw-bold"><?= htmlspecialchars(strtoupper($t['mapel'])) ?></small>
            <h3 class="h6 fw-bold mt-1"><?= htmlspecialchars($t['judul']) ?></h3>
            <small class="text-secondary">Tenggat: <?= tgl($t['deadline']) ?></small>
            <div class="progress my-2" style="height:8px"><div class="progress-bar" style="width:<?= $p ?>%"></div></div>
            <small><?= $t['sel'] ?> dari <?= $t['tot'] ?> siswa selesai</small>
          </div></div>
        </div>
      <?php endforeach; ?>
      <?php if (!$terbaru): ?><p class="text-secondary">Belum ada tugas. Buka menu Tugas untuk membuat tugas pertama.</p><?php endif; ?>
    </div>

<?php elseif ($guru && $menu === 'tugas'): ?>
    <h1 class="h3 fw-bold">Kelola Tugas</h1>
    <p class="text-secondary">Buat tugas yang jelas dan terarah.</p>

    <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
      <form method="GET" action="dashboard.php" class="flex-grow-1">
        <input type="hidden" name="menu" value="tugas">
        <input type="text" class="form-control" name="q" value="<?= htmlspecialchars($cari) ?>" placeholder="Cari tugas yang kamu buat">
      </form>
      <a class="btn btn-primary" href="dashboard.php?menu=tambah">+ Tambah Tugas</a>
    </div>

    <div class="row g-3">
      <?php foreach ($daftarTugas as $t):
        $p = $t['tot'] > 0 ? round($t['sel'] / $t['tot'] * 100) : 0; ?>
        <div class="col-12 col-md-6 col-lg-4">
          <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-1">
              <small class="text-primary fw-bold"><?= htmlspecialchars(strtoupper($t['mapel'])) ?></small>
              <div class="d-flex gap-1">
                <a class="btn btn-light btn-sm" href="dashboard.php?menu=tambah&id=<?= $t['id_tugas'] ?>">Edit</a>
                <form method="POST" action="dashboard.php" onsubmit="return confirm('Hapus tugas ini?')" class="m-0">
                  <input type="hidden" name="aksi" value="hapus">
                  <input type="hidden" name="id_tugas" value="<?= $t['id_tugas'] ?>">
                  <button class="btn btn-danger btn-sm" type="submit">Hapus</button>
                </form>
              </div>
            </div>
            <h3 class="h6 fw-bold mt-2"><?= htmlspecialchars($t['judul']) ?></h3>
            <small class="text-secondary">Tenggat: <?= tgl($t['deadline']) ?></small>
            <div class="progress my-2" style="height:8px"><div class="progress-bar" style="width:<?= $p ?>%"></div></div>
            <small><?= $t['sel'] ?> dari <?= $t['tot'] ?> siswa selesai ·
              <a href="dashboard.php?menu=pantau&id=<?= $t['id_tugas'] ?>" class="fw-semibold">Pantau</a></small>
          </div></div>
        </div>
      <?php endforeach; ?>
      <?php if (!$daftarTugas): ?><p class="text-secondary">Belum ada tugas.</p><?php endif; ?>
    </div>

<?php elseif ($guru && $menu === 'tambah'): ?>
    <h1 class="h3 fw-bold"><?= $tugasEdit ? 'Edit Tugas' : 'Tambah Tugas' ?></h1>
    <p class="text-secondary">Tugas akan dibagikan ke semua siswa.</p>

    <?php if ($idUrl > 0 && !$tugasEdit): ?>
      <div class="alert alert-warning">Tugas tidak ditemukan.</div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm" style="max-width:720px"><div class="card-body">
      <form method="POST" action="dashboard.php">
        <input type="hidden" name="aksi" value="simpan_tugas">
        <input type="hidden" name="id_tugas" value="<?= (int) ($tugasEdit['id_tugas'] ?? 0) ?>">

        <label class="form-label fw-semibold small">Mata pelajaran</label>
        <select class="form-select mb-3" name="mapel">
          <?php foreach ($MAPEL as $m): ?>
            <option value="<?= htmlspecialchars($m) ?>" <?= ($tugasEdit['mapel'] ?? 'Umum') === $m ? 'selected' : '' ?>><?= htmlspecialchars($m) ?></option>
          <?php endforeach; ?>
        </select>

        <label class="form-label fw-semibold small">Judul tugas</label>
        <input type="text" class="form-control mb-3" name="judul" required value="<?= htmlspecialchars($tugasEdit['judul'] ?? '') ?>">

        <label class="form-label fw-semibold small">Deskripsi</label>
        <textarea class="form-control mb-3" name="deskripsi" rows="4"><?= htmlspecialchars($tugasEdit['deskripsi'] ?? '') ?></textarea>

        <div class="row g-3 mb-3">
          <div class="col-6">
            <label class="form-label fw-semibold small">Tanggal deadline</label>
            <input type="date" class="form-control" name="tanggal" required value="<?= $tugasEdit ? date('Y-m-d', strtotime($tugasEdit['deadline'])) : '' ?>">
          </div>
          <div class="col-6">
            <label class="form-label fw-semibold small">Jam deadline</label>
            <input type="time" class="form-control" name="jam" required value="<?= $tugasEdit ? date('H:i', strtotime($tugasEdit['deadline'])) : '' ?>">
          </div>
        </div>

        <div class="d-flex gap-2">
          <a class="btn btn-light" href="dashboard.php?menu=tugas">Batal</a>
          <button class="btn btn-primary" type="submit">Simpan Tugas</button>
        </div>
      </form>
    </div></div>

<?php elseif ($guru && $menu === 'pantau'): ?>
    <h1 class="h3 fw-bold">Pantauan Tugas Siswa</h1>
    <p class="text-secondary">Lihat perkembangan dan jawaban yang sudah dikumpulkan.</p>

    <?php if (!$tugasPantau): ?>
      <div class="card border-0 shadow-sm"><div class="card-body">Belum ada tugas untuk dipantau. Buat tugas dulu di menu Tugas.</div></div>
    <?php else:
      $tot  = count($siswaPantau);
      $sel  = count(array_filter($siswaPantau, fn($x) => $x['status'] === 'selesai'));
      $sed  = count(array_filter($siswaPantau, fn($x) => $x['status'] === 'sedang'));
      $bel  = count(array_filter($siswaPantau, fn($x) => $x['status'] === 'belum'));
      $pctP = $tot ? round($sel / $tot * 100) : 0;
    ?>
      <form method="GET" action="dashboard.php" class="mb-3">
        <input type="hidden" name="menu" value="pantau">
        <select class="form-select" name="id" onchange="this.form.submit()">
          <?php foreach ($pilihTugas as $pt): ?>
            <option value="<?= $pt['id_tugas'] ?>" <?= $pt['id_tugas'] == $idPantau ? 'selected' : '' ?>><?= htmlspecialchars($pt['judul']) ?></option>
          <?php endforeach; ?>
        </select>
      </form>

      <div class="card banner text-white border-0 mb-3"><div class="card-body p-4 d-flex justify-content-between align-items-center gap-3 flex-wrap">
        <div>
          <small class="opacity-75">TUGAS YANG DIPANTAU</small>
          <h2 class="h5 fw-bold mt-1"><?= htmlspecialchars($tugasPantau['judul']) ?></h2>
          <small><?= $sel ?> dari <?= $tot ?> siswa selesai · <?= $sed ?> sedang · <?= $bel ?> belum</small>
          <div class="progress bg-white bg-opacity-25 mt-2" style="height:8px;width:280px;max-width:100%">
            <div class="progress-bar bg-white" style="width:<?= $pctP ?>%"></div>
          </div>
        </div>
        <div class="cincin" style="--p:<?= $pctP ?>%"><div><?= $pctP ?>%</div></div>
      </div></div>

      <div class="card border-0 shadow-sm"><div class="card-body">
        <?php foreach ($siswaPantau as $s): ?>
          <div class="d-flex justify-content-between align-items-start gap-2 py-3 border-bottom">
            <div class="flex-grow-1">
              <strong><?= htmlspecialchars($s['nama']) ?></strong><br>
              <small class="text-secondary">Kelas <?= htmlspecialchars($s['kelas'] ?? '-') ?></small>
              <?php if (!empty($s['jawaban'])): ?>
                <div class="card bg-light border-0 mt-2"><div class="card-body py-2 small kotak-jawaban"><?= htmlspecialchars($s['jawaban']) ?></div></div>
                <small class="text-secondary">Dikumpulkan <?= tgl($s['tanggal_selesai']) ?></small>
              <?php endif; ?>
            </div>
            <div class="d-flex flex-column align-items-end gap-1">
              <?php if ($s['terlambat']): ?><span class="badge bg-danger">Terlambat</span><?php endif; ?>
              <?= badge($s['status']) ?>
            </div>
          </div>
        <?php endforeach; ?>
        <?php if (!$siswaPantau): ?><p class="text-secondary mb-0">Belum ada siswa terdaftar.</p><?php endif; ?>
      </div></div>
    <?php endif; ?>

<?php elseif ($guru && $menu === 'notifikasi'): ?>
    <h1 class="h3 fw-bold">Notifikasi</h1>
    <p class="text-secondary">Pemberitahuan saat siswa mengumpulkan tugas.</p>
    <div class="card border-0 shadow-sm"><div class="card-body">
      <?php foreach ($notifList as $n): ?>
        <div class="d-flex justify-content-between align-items-center gap-2 py-2 border-bottom">
          <span><?= htmlspecialchars($n['pesan']) ?></span>
          <small class="text-secondary text-nowrap"><?= tgl($n['waktu_kirim']) ?></small>
        </div>
      <?php endforeach; ?>
      <?php if (!$notifList): ?><p class="text-secondary mb-0">Belum ada notifikasi.</p><?php endif; ?>
    </div></div>

<?php elseif ($menu === 'profil'):
    $edit = isset($_GET['edit']);
    $statSelesai = !$guru ? (int) q1($conn, "SELECT COUNT(*) AS c FROM status_tugas WHERE id_siswa = ? AND status = 'selesai'", 'i', [$idP])['c'] : 0;
?>
    <div class="mx-auto" style="max-width:520px">
      <div class="text-center py-3">
        <div class="avatar-besar mb-3">
          <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></svg>
        </div>
        <h2 class="h4 fw-bold mb-2"><?= htmlspecialchars($pengguna['nama']) ?></h2>
        <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis px-3 py-2">
          <?= $guru
              ? 'Guru' . (!empty($pengguna['mapel_ajar']) ? ' · ' . htmlspecialchars($pengguna['mapel_ajar']) : '')
              : 'Siswa · ' . htmlspecialchars($pengguna['kelas'] ?? '-') ?>
        </span>
      </div>

      <?php if ($edit): ?>
        <div class="card border-0 shadow-sm"><div class="card-body">
          <h3 class="h6 fw-bold">Edit Profil</h3>
          <form method="POST" action="dashboard.php?menu=profil">
            <input type="hidden" name="aksi" value="profil">
            <label class="form-label fw-semibold small">Nama</label>
            <input type="text" class="form-control mb-3" name="nama" required value="<?= htmlspecialchars($pengguna['nama']) ?>">
            <label class="form-label fw-semibold small">Email</label>
            <input type="email" class="form-control mb-3" name="email" required value="<?= htmlspecialchars($pengguna['email']) ?>">
            <?php if ($guru): ?>
              <label class="form-label fw-semibold small">Mata pelajaran</label>
              <select class="form-select mb-3" name="mapel_ajar">
                <?php foreach ($MAPEL as $m): ?>
                  <option value="<?= htmlspecialchars($m) ?>" <?= ($pengguna['mapel_ajar'] ?? '') === $m ? 'selected' : '' ?>><?= htmlspecialchars($m) ?></option>
                <?php endforeach; ?>
              </select>
            <?php endif; ?>
            <div class="d-flex gap-2">
              <a class="btn btn-light" href="dashboard.php?menu=profil">Batal</a>
              <button class="btn btn-primary" type="submit">Simpan Perubahan</button>
            </div>
          </form>
        </div></div>
      <?php else: ?>
        <div class="card border-0 shadow-sm mb-3"><ul class="list-group list-group-flush">
          <li class="list-group-item"><small class="text-secondary d-block">Email</small><strong><?= htmlspecialchars($pengguna['email']) ?></strong></li>
          <?php if ($guru): ?>
            <li class="list-group-item"><small class="text-secondary d-block">NIP</small><strong><?= htmlspecialchars($pengguna['nip'] ?? '-') ?></strong></li>
            <li class="list-group-item"><small class="text-secondary d-block">Mata pelajaran</small><strong><?= htmlspecialchars($pengguna['mapel_ajar'] ?? '-') ?></strong></li>
          <?php else: ?>
            <li class="list-group-item"><small class="text-secondary d-block">NIS</small><strong><?= htmlspecialchars($pengguna['nis'] ?? '-') ?></strong></li>
            <li class="list-group-item"><small class="text-secondary d-block">Kelas</small><strong><?= htmlspecialchars($pengguna['kelas'] ?? '-') ?></strong></li>
          <?php endif; ?>
          <li class="list-group-item"><small class="text-secondary d-block">Sekolah</small><strong>SMA Negeri 5 Bandung</strong></li>
        </ul></div>

        <a class="btn btn-primary w-100 btn-lg mb-2" href="dashboard.php?menu=profil&edit=1">Edit Profil</a>
        <div class="row g-2">
          <?php if (!$guru): ?>
            <div class="col-6"><a class="btn btn-light w-100 text-primary fw-semibold" href="dashboard.php?menu=riwayat">Riwayat tugas</a></div>
          <?php endif; ?>
          <div class="<?= $guru ? 'col-12' : 'col-6' ?>"><a class="btn btn-danger-subtle w-100 text-danger fw-semibold" href="logout.php">Logout</a></div>
        </div>
      <?php endif; ?>
    </div>

<?php else: ?>
    <p>Halaman tidak tersedia.</p>
<?php endif; ?>

  </main>
</div>

<!-- Menu bawah untuk HP -->
<nav class="navbar fixed-bottom bg-white border-top d-md-none px-2 py-1">
  <div class="container-fluid justify-content-around bawah-nav">
    <?php
    $menuBawah = $guru
        ? ['beranda', 'tugas', 'pantau', 'profil']
        : ['beranda', 'tugas', 'kalender', 'profil'];
    foreach ($menuBawah as $k):
    ?>
      <a href="dashboard.php?menu=<?= $k ?>" class="d-flex flex-column align-items-center <?= $aktif === $k ? 'aktif' : '' ?>">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $ikon[$k] ?></svg>
        <?= $labelBawah[$k] ?>
      </a>
    <?php endforeach; ?>
  </div>
</nav>

</body>
</html>
