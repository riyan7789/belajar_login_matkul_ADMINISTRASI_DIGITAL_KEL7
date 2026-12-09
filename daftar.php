<?php
require 'config.php';

$error     = '';
$rolePilih = (($_POST['role'] ?? '') === 'guru') ? 'guru' : 'siswa';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama  = trim($_POST['nama'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $sandi = $_POST['kata_sandi'] ?? '';

    if ($nama === '' || $email === '') {
        $error = 'Nama dan email wajib diisi.';
    } elseif (strlen($sandi) < 6) {
        $error = 'Kata sandi minimal 6 karakter.';
    } else {
        $hash = password_hash($sandi, PASSWORD_DEFAULT);
        try {
            $st = $conn->prepare('INSERT INTO pengguna (nama, email, kata_sandi, role) VALUES (?, ?, ?, ?)');
            $st->bind_param('ssss', $nama, $email, $hash, $rolePilih);
            $st->execute();
            $st->close();
            header('Location: login.php?daftar=1');
            exit;
        } catch (mysqli_sql_exception $ex) {
            $error = $ex->getCode() == 1062
                ? 'Email sudah terdaftar. Silakan login.'
                : 'Gagal membuat akun.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Daftar - SMWTS</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
  html, body { overflow-x: hidden; max-width: 100%; }
  body { background: linear-gradient(160deg, #2563eb 0%, #1e3a8a 100%); min-height: 100vh; }
  .kartu-daftar { border-radius: 16px; }
  .logo-kotak {
    width: 56px; height: 56px; border-radius: 14px; background: #2563eb;
    color: #fff; display: flex; align-items: center; justify-content: center; margin: 0 auto 10px;
  }
  .btn-check:checked + .btn-pilih { background: #2563eb; color: #fff; border-color: #2563eb; }
  @media (max-width: 575.98px) {
    .kartu-daftar { margin: 0; border-radius: 0; min-height: 100vh; }
    body { background: #f5f8ff; }
  }
</style>
</head>
<body class="d-flex align-items-center justify-content-center p-3">

<div class="card kartu-daftar shadow border-0 w-100" style="max-width: 400px;">
  <div class="card-body p-4">

    <div class="text-center mb-3">
      <div class="logo-kotak">
        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
        </svg>
      </div>
      <h1 class="h4 fw-bold text-primary mb-1">Buat Akun</h1>
      <p class="text-secondary small mb-0">Daftar dan mulai atur tugasmu.</p>
    </div>

    <?php if ($error): ?>
      <div class="alert alert-danger py-2 small"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post" autocomplete="off">
      <p class="small fw-semibold mb-2">Daftar sebagai</p>
      <div class="btn-group w-100 mb-3" role="group">
        <input type="radio" class="btn-check" name="role" id="role-siswa" value="siswa" <?= $rolePilih === 'siswa' ? 'checked' : '' ?>>
        <label class="btn btn-outline-primary btn-pilih" for="role-siswa">Siswa</label>

        <input type="radio" class="btn-check" name="role" id="role-guru" value="guru" <?= $rolePilih === 'guru' ? 'checked' : '' ?>>
        <label class="btn btn-outline-primary btn-pilih" for="role-guru">Guru</label>
      </div>

      <div class="mb-3">
        <label for="nama" class="form-label small fw-semibold">Nama lengkap</label>
        <input type="text" class="form-control" id="nama" name="nama" placeholder="Nama lengkap" required
               value="<?= htmlspecialchars($_POST['nama'] ?? '') ?>">
      </div>

      <div class="mb-3">
        <label for="email" class="form-label small fw-semibold">Email</label>
        <input type="email" class="form-control" id="email" name="email" placeholder="nama@sekolah.id" required
               value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
      </div>

      <div class="mb-3">
        <label for="kata_sandi" class="form-label small fw-semibold">Kata sandi (min. 6 karakter)</label>
        <div class="input-group">
          <input type="password" class="form-control" id="kata_sandi" name="kata_sandi" placeholder="Kata sandi" required>
          <button class="btn btn-outline-secondary" type="button"
                  onclick="var p=document.getElementById('kata_sandi'); p.type = p.type === 'password' ? 'text' : 'password';">
            Lihat
          </button>
        </div>
      </div>

      <div class="d-grid">
        <button type="submit" name="daftar" class="btn btn-primary btn-lg">Daftar</button>
      </div>
    </form>

    <p class="text-center small mt-3 mb-0">
      Sudah punya akun? <a href="login.php" class="fw-semibold">Login</a>
    </p>

  </div>
</div>

</body>
</html>
