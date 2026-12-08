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
<style>
* { box-sizing: border-box; }
body { margin: 0; font-family: Arial, Helvetica, sans-serif; background: #e9eef8; color: #0f172a; }

.wadah { min-height: 100vh; display: flex; justify-content: center; align-items: center; padding: 20px; }

.layar {
  width: 390px; max-width: 100%; background: #f5f8ff; border-radius: 28px;
  padding: 28px 24px 26px; box-shadow: 0 20px 50px rgba(15, 23, 42, 0.12);
}

@media (max-width: 480px) {
  body { background: #f5f8ff; }
  .wadah { padding: 0; align-items: stretch; }
  .layar { width: 100%; min-height: 100vh; border-radius: 0; box-shadow: none; padding: 24px 20px; }
}

.atas { display: flex; align-items: center; gap: 12px; margin-bottom: 26px; }
.kembali {
  width: 36px; height: 36px; border-radius: 10px; background: #fff;
  display: flex; align-items: center; justify-content: center;
  color: #1e293b; text-decoration: none; font-size: 22px;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
}
.merek { display: flex; align-items: center; gap: 10px; font-weight: bold; color: #1d4ed8; font-size: 22px; }
.merek .ikon {
  width: 38px; height: 38px; border-radius: 11px; background: #2563eb;
  display: flex; align-items: center; justify-content: center; color: #fff;
}

h1 { font-size: 26px; margin: 0 0 6px; }
.sub { color: #64748b; font-size: 13px; margin: 0 0 22px; }

.label { display: block; font-size: 12px; font-weight: bold; color: #334155; margin: 16px 0 6px; }

.pilih { display: flex; background: #e6edfa; border-radius: 12px; padding: 4px; gap: 4px; }
.opsi { flex: 1; }
.opsi input { display: none; }
.opsi span {
  display: flex; align-items: center; justify-content: center; gap: 6px;
  padding: 10px; border-radius: 9px; font-size: 14px; color: #2563eb; cursor: pointer;
}
.opsi input:checked + span { background: #ffffff; font-weight: bold; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08); }

.isian {
  display: flex; align-items: center; gap: 10px;
  background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px;
  padding: 0 14px; height: 50px;
}
.isian svg { flex-shrink: 0; color: #64748b; }
.isian input {
  flex: 1; min-width: 0; border: none; outline: none; background: transparent;
  font-size: 14px; font-family: inherit;
}
.isian:focus-within { border-color: #2563eb; }
.mata { background: none; border: none; padding: 0; cursor: pointer; color: #64748b; display: flex; }

.tombol {
  width: 100%; height: 50px; margin-top: 22px; border: none; border-radius: 12px;
  background: #2563eb; color: #ffffff; font-size: 15px; font-weight: bold; cursor: pointer;
}
.tombol:hover { background: #1d4ed8; }

.error { background: #fee2e2; color: #b91c1c; padding: 10px 12px; border-radius: 10px; font-size: 13px; margin-bottom: 14px; }
.ok { background: #dcfce7; color: #166534; padding: 10px 12px; border-radius: 10px; font-size: 13px; margin-bottom: 14px; }

.daftar { text-align: center; font-size: 13px; color: #475569; margin: 22px 0 0; }
.daftar a { color: #2563eb; font-weight: bold; }
.tagline { text-align: center; font-size: 12px; color: #94a3b8; margin: 26px 0 0; }
</style>
</head>
<body>
<div class="wadah">
<div class="layar">

    <div class="atas">
        <a class="kembali" href="index.php">&lsaquo;</a>
        <div class="merek">
            <span class="ikon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
                </svg>
            </span>
            SMWTS
        </div>
    </div>

    <h1>Selamat Datang!</h1>
    <p class="sub">Masuk dan mulai hari yang lebih teratur.</p>

    <?php if ($info): ?><div class="ok"><?= htmlspecialchars($info) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

    <form method="post" autocomplete="off">
        <span class="label">Masuk sebagai</span>
        <div class="pilih">
            <label class="opsi">
                <input type="radio" name="role" value="siswa" <?= $rolePilih === 'siswa' ? 'checked' : '' ?>>
                <span>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></svg>
                    Siswa
                </span>
            </label>
            <label class="opsi">
                <input type="radio" name="role" value="guru" <?= $rolePilih === 'guru' ? 'checked' : '' ?>>
                <span>
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3 3-5 6-5s6 2 6 5"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M21 20c0-2-1-4-3-5"/></svg>
                    Guru
                </span>
            </label>
        </div>

        <span class="label">Nama (opsional)</span>
        <div class="isian">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></svg>
            <input type="text" name="nama" placeholder="Nama lengkap" value="<?= htmlspecialchars($_POST['nama'] ?? '') ?>">
        </div>

        <span class="label">Email</span>
        <div class="isian">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
            <input type="email" name="email" placeholder="nama@sekolah.id" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
        </div>

        <span class="label">Kata sandi</span>
        <div class="isian">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
            <input type="password" id="kata_sandi" name="kata_sandi" placeholder="Kata sandi" required>
            <button type="button" class="mata" onclick="var p=document.getElementById('kata_sandi'); p.type = p.type === 'password' ? 'text' : 'password';" aria-label="Tampilkan kata sandi">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
        </div>

        <button class="tombol" type="submit" name="login">Login</button>
    </form>

    <p class="daftar">Belum punya akun? <a href="daftar.php">Daftar</a></p>
    <p class="tagline">Kelola waktumu, raih tujuanmu.</p>

</div>
</div>
</body>
</html>
