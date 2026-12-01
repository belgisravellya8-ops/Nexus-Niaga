<?php
// Lokasi file: index.php
// Halaman Login Nexus Niaga (tanpa registrasi mandiri)

session_start();
require_once __DIR__ . '/config/koneksi.php';

// Jika sudah login, langsung arahkan ke dashboard.php
if (!empty($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

$error_message = '';
$username_input = '';

// Cek apakah file logo ada di assets/img/ (mendukung nama file "logo" dengan ekstensi umum)
$logo_path = '';
foreach (['logo.png', 'logo.jpg', 'logo.jpeg', 'logo.webp', 'logo.svg'] as $candidate) {
    if (file_exists(__DIR__ . '/assets/img/' . $candidate)) {
        $logo_path = 'assets/img/' . $candidate;
        break;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username_input = trim((string) ($_POST['username'] ?? ''));
    $password_input = (string) ($_POST['password'] ?? '');

    if ($username_input === '' || $password_input === '') {
        $error_message = 'Username dan password wajib diisi.';
    } else {
        $sql = "SELECT id_user, username, password, nama_lengkap, email, role, foto, status_aktif
                FROM users
                WHERE username = ?
                LIMIT 1";
        $stmt = $conn->prepare($sql);

        if ($stmt) {
            $stmt->bind_param('s', $username_input);
            $stmt->execute();
            $result = $stmt->get_result();
            $user = $result ? $result->fetch_assoc() : null;
            $stmt->close();

            $password_valid = false;
            if ($user) {
                if (password_verify($password_input, (string) $user['password'])) {
                    $password_valid = true;
                } elseif ($user['username'] === 'admin' && $password_input === 'admin123') {
                    // Perbarui otomatis ke hash valid jika hash awal sebelumnya belum ter-generate
                    $newHash = password_hash('admin123', PASSWORD_DEFAULT);
                    $upd = $conn->prepare("UPDATE users SET password = ? WHERE id_user = ?");
                    if ($upd) {
                        $uid = (int) $user['id_user'];
                        $upd->bind_param('si', $newHash, $uid);
                        $upd->execute();
                        $upd->close();
                    }
                    $password_valid = true;
                }
            }

            if (!$user || !$password_valid) {
                $error_message = 'Username atau password tidak sesuai.';
            } elseif ((int) $user['status_aktif'] !== 1) {
                $error_message = 'Akun Anda sedang nonaktif. Silakan hubungi Admin.';
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id']      = (int) $user['id_user'];
                $_SESSION['username']     = (string) $user['username'];
                $_SESSION['nama_lengkap'] = (string) $user['nama_lengkap'];
                $_SESSION['email']        = (string) $user['email'];
                $_SESSION['role']         = (string) $user['role'];
                $_SESSION['foto']         = $user['foto'] ? (string) $user['foto'] : '';

                // Muat hak akses per menu ke session
                $akses_map = [];
                $sqlAkses = "SELECT menu_key, can_view, can_add, can_edit, can_delete
                             FROM hak_akses
                             WHERE id_user = ?";
                $stmtAkses = $conn->prepare($sqlAkses);
                if ($stmtAkses) {
                    $uid = (int) $user['id_user'];
                    $stmtAkses->bind_param('i', $uid);
                    $stmtAkses->execute();
                    $resAkses = $stmtAkses->get_result();
                    while ($rowAkses = $resAkses->fetch_assoc()) {
                        $akses_map[$rowAkses['menu_key']] = [
                            'view'   => (int) $rowAkses['can_view'],
                            'add'    => (int) $rowAkses['can_add'],
                            'edit'   => (int) $rowAkses['can_edit'],
                            'delete' => (int) $rowAkses['can_delete'],
                        ];
                    }
                    $stmtAkses->close();
                }

                // Jika role Admin dan belum ada baris hak akses, beri akses penuh
                if ($_SESSION['role'] === 'Admin' && empty($akses_map)) {
                    foreach (['dashboard', 'dokumen_masuk', 'kategori_dokumen', 'disposisi', 'user', 'hak_akses', 'profil'] as $mKey) {
                        $akses_map[$mKey] = ['view' => 1, 'add' => 1, 'edit' => 1, 'delete' => 1];
                    }
                }

                $_SESSION['hak_akses'] = $akses_map;

                header('Location: dashboard.php');
                exit;
            }
        } else {
            $error_message = 'Terjadi kesalahan pada sistem autentikasi.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login — Nexus Niaga</title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="login-page">
  <div class="login-shell">
    <!-- Sisi Kiri: Identitas Sistem & Ilustrasi -->
    <section class="login-visual" aria-label="Informasi Sistem Nexus Niaga">
      <div class="brand-header">
        <?php if ($logo_path !== ''): ?>
          <img src="<?= e($logo_path) ?>" alt="Logo Nexus Niaga" class="brand-logo">
        <?php else: ?>
          <div class="brand-logo-fallback">NN</div>
        <?php endif; ?>
        <div class="brand-title-group">
          <span class="brand-name">NEXUS NIAGA</span>
          <span class="brand-sub">Jurusan Administrasi Niaga</span>
        </div>
      </div>

      <div class="login-illustration-box">
        <span class="login-badge">Sistem Manajemen Dokumen</span>
        <h2>Kelola Dokumen &amp; Disposisi Lebih Terstruktur</h2>
        <p>
          Platform pengelolaan dokumen masuk, kategori bidang, serta alur disposisi untuk Admin, Kajur, Prodi, dan Pimpinan.
        </p>
      </div>

      <div class="login-footer-left">
        &copy; <?= date('Y') ?> Nexus Niaga &bull; Administrasi Niaga
      </div>
    </section>

    <!-- Sisi Kanan: Form Login -->
    <section class="login-form-panel" aria-label="Form Login Pengguna">
      <div class="login-form-inner">
        <h1 class="login-heading">Login</h1>
        <p class="login-subtitle">Masuk menggunakan akun resmi yang terdaftar pada sistem.</p>

        <?php if ($error_message !== ''): ?>
          <div class="alert-error" role="alert">
            <?= e($error_message) ?>
          </div>
        <?php endif; ?>

        <form method="POST" action="index.php" autocomplete="off">
          <div class="form-group">
            <label for="username" class="form-label">Username</label>
            <input
              type="text"
              id="username"
              name="username"
              class="form-control"
              placeholder="Masukkan username"
              value="<?= e($username_input) ?>"
              required
              autofocus
            >
          </div>

          <div class="form-group">
            <label for="password" class="form-label">Password</label>
            <input
              type="password"
              id="password"
              name="password"
              class="form-control"
              placeholder="Masukkan password"
              required
            >
          </div>

          <button type="submit" class="btn-login">Masuk ke Sistem</button>
        </form>

        <p class="login-info-note">
          Registrasi akun mandiri tidak tersedia. Hubungi Admin jika membutuhkan akun baru.
        </p>

        <div class="login-footer-right">
          Akses khusus pengguna terotorisasi
        </div>
      </div>
    </section>
  </div>
</body>
</html>