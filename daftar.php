<?php
require 'config.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $role  = (($_POST['role'] ?? '') === 'guru') ? 'guru' : 'siswa';
    $nama  = trim($_POST['nama'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $sandi = $_POST['kata_sandi'] ?? '';

    if ($nama === '' || $email === '' || strlen($sandi) < 6) {
        $error = 'Nama dan email wajib diisi, kata sandi minimal 6 karakter.';
    } else {
        $hash = password_hash($sandi, PASSWORD_DEFAULT);
        $st   = $conn->prepare('INSERT INTO pengguna (nama, email, kata_sandi, role) VALUES (?, ?, ?, ?)');
        $st->bind_param('ssss', $nama, $email, $hash, $role);

        try {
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
<link rel="stylesheet" href="style.css">
</head>
<body>
<div class="center">
  <div class="card">
    <h1>Daftar Akun</h1>

    <?php if ($error): ?><div class="error"><?= e($error) ?></div><?php endif; ?>

    <form method="post" autocomplete="off">
      <label>Saya adalah</label>
      <label><input type="radio" name="role" value="siswa" checked> Siswa</label>
      <label><input type="radio" name="role" value="guru"> Guru</label>

      <label for="nama">Nama</label>
      <input type="text" id="nama" name="nama" required value="<?= e($_POST['nama'] ?? '') ?>">

      <label for="email">Email</label>
      <input type="email" id="email" name="email" required value="<?= e($_POST['email'] ?? '') ?>">

      <label for="kata_sandi">Kata Sandi (min. 6 karakter)</label>
      <input type="password" id="kata_sandi" name="kata_sandi" required>

      <button type="submit">Daftar</button>
    </form>
    <div class="link">Sudah punya akun? <a href="login.php">Login</a></div>
  </div>
</div>
</body>
</html>
