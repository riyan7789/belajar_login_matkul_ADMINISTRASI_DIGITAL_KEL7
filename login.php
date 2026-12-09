<?php
require 'config.php';

if (isset($_SESSION['id_pengguna'])) { header('Location: dashboard.php'); exit; }

$error     = '';
$info      = isset($_GET['daftar']) ? 'Akun berhasil dibuat. Silakan login.' : '';
$rolePilih = (($_POST['role'] ?? '') === 'guru') ? 'guru' : 'siswa';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama  = trim($_POST['nama'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $sandi = $_POST['kata_sandi'] ?? '';

    if ($email === '' || $sandi === '') {
        $error = 'Email dan kata sandi wajib diisi.';
    } else {
        $st = $conn->prepare('SELECT * FROM pengguna WHERE email = ?');
        $st->bind_param('s', $email);
        $st->execute();
        $user = $st->get_result()->fetch_assoc();
        $st->close();

        if (!$user) {
            $error = 'Login gagal. Email atau kata sandi salah.';

        } elseif ($user['terkunci_sampai'] && strtotime($user['terkunci_sampai']) > time()) {
            $sisa  = ceil((strtotime($user['terkunci_sampai']) - time()) / 60);
            $error = "Akun terkunci sementara. Coba lagi dalam $sisa menit.";

        } elseif (!password_verify($sandi, $user['kata_sandi'])) {
            $gagal = $user['percobaan_gagal'] + 1;
            if ($gagal >= MAX_GAGAL) {
                $u = $conn->prepare('UPDATE pengguna SET percobaan_gagal = 0,
                     terkunci_sampai = DATE_ADD(NOW(), INTERVAL ' . MENIT_KUNCI . ' MINUTE)
                     WHERE id_pengguna = ?');
                $u->bind_param('i', $user['id_pengguna']);
                $error = 'Terlalu banyak percobaan gagal. Akun dikunci ' . MENIT_KUNCI . ' menit.';
            } else {
                $u = $conn->prepare('UPDATE pengguna SET percobaan_gagal = ? WHERE id_pengguna = ?');
                $u->bind_param('ii', $gagal, $user['id_pengguna']);
                $error = 'Login gagal. Sisa percobaan: ' . (MAX_GAGAL - $gagal) . '.';
            }
            $u->execute();
            $u->close();

        } elseif ($user['role'] !== $rolePilih) {
            $error = 'Akun ini terdaftar sebagai ' . ucfirst($user['role']) . '. Pilih peran yang sesuai.';

        } else {
            $r = $conn->prepare('UPDATE pengguna SET percobaan_gagal = 0, terkunci_sampai = NULL WHERE id_pengguna = ?');
            $r->bind_param('i', $user['id_pengguna']);
            $r->execute();
            $r->close();

            session_regenerate_id(true);
            $_SESSION['id_pengguna'] = $user['id_pengguna'];
            $_SESSION['nama']        = $nama !== '' ? $nama : $user['nama'];
            $_SESSION['role']        = $user['role'];
            header('Location: dashboard.php');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login - SMWTS</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
  html, body { overflow-x: hidden; max-width: 100%; }
  body { background: linear-gradient(160deg, #2563eb 0%, #1e3a8a 100%); min-height: 100vh; }
  .kartu-login { border-radius: 16px; }
  .logo-kotak {
    width: 56px; height: 56px; border-radius: 14px; background: #2563eb;
    color: #fff; display: flex; align-items: center; justify-content: center; margin: 0 auto 10px;
  }
  .btn-check:checked + .btn-pilih { background: #2563eb; color: #fff; border-color: #2563eb; }
  @media (max-width: 575.98px) {
    .kartu-login { margin: 0; border-radius: 0; min-height: 100vh; }
    body { background: #f5f8ff; }
  }
</style>
</head>
<body class="d-flex align-items-center justify-content-center p-3">

<div class="card kartu-login shadow border-0 w-100" style="max-width: 400px;">
  <div class="card-body p-4">

    <div class="text-center mb-3">
      <div class="logo-kotak">
        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
        </svg>
      </div>
      <h1 class="h4 fw-bold text-primary mb-1">SMWTS</h1>
      <p class="text-secondary small mb-0">Sistem Manajemen Waktu dan Tugas Siswa</p>
    </div>

    <?php if ($info): ?>
      <div class="alert alert-success py-2 small"><?= htmlspecialchars($info) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
      <div class="alert alert-danger py-2 small"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post" autocomplete="off">
      <p class="small fw-semibold mb-2">Masuk sebagai</p>
      <div class="btn-group w-100 mb-3" role="group">
        <input type="radio" class="btn-check" name="role" id="role-siswa" value="siswa" <?= $rolePilih === 'siswa' ? 'checked' : '' ?>>
        <label class="btn btn-outline-primary btn-pilih" for="role-siswa">Siswa</label>

        <input type="radio" class="btn-check" name="role" id="role-guru" value="guru" <?= $rolePilih === 'guru' ? 'checked' : '' ?>>
        <label class="btn btn-outline-primary btn-pilih" for="role-guru">Guru</label>
      </div>

      <div class="mb-3">
        <label for="nama" class="form-label small fw-semibold">Nama (opsional)</label>
        <input type="text" class="form-control" id="nama" name="nama" placeholder="Nama lengkap"
               value="<?= htmlspecialchars($_POST['nama'] ?? '') ?>">
      </div>

      <div class="mb-3">
        <label for="email" class="form-label small fw-semibold">Email</label>
        <input type="email" class="form-control" id="email" name="email" placeholder="nama@sekolah.id" required
               value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
      </div>

      <div class="mb-3">
        <label for="kata_sandi" class="form-label small fw-semibold">Kata sandi</label>
        <div class="input-group">
          <input type="password" class="form-control" id="kata_sandi" name="kata_sandi" placeholder="Kata sandi" required>
          <button class="btn btn-outline-secondary" type="button"
                  onclick="var p=document.getElementById('kata_sandi'); p.type = p.type === 'password' ? 'text' : 'password';">
            Lihat
          </button>
        </div>
      </div>

      <div class="d-grid">
        <button type="submit" name="login" class="btn btn-primary btn-lg">Login</button>
      </div>
    </form>

    <p class="text-center small mt-3 mb-0">
      Belum punya akun? <a href="daftar.php" class="fw-semibold">Daftar</a>
    </p>
    <p class="text-center small text-secondary mt-2 mb-0">Kelola waktumu, raih tujuanmu.</p>

  </div>
</div>

</body>
</html>
