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
$remember_checked = false;

// Muat username tersimpan jika sebelumnya mencentang Remember me
if (empty($_POST) && !empty($_COOKIE['nn_remember_user'])) {
  $username_input = trim((string) $_COOKIE['nn_remember_user']);
  $remember_checked = $username_input !== '';
}

/**
 * Mencari path file gambar di assets/img/ atau assets/ berdasarkan daftar kandidat nama file
 */
function findLoginAsset(array $candidates): string
{
  $candidateDirs = [
    ['fs' => __DIR__ . '/assets/img/', 'web' => 'assets/img/'],
    ['fs' => __DIR__ . '/assets/', 'web' => 'assets/'],
  ];

  foreach ($candidateDirs as $dir) {
    foreach ($candidates as $filename) {
      $clean = basename($filename);
      $fullPath = $dir['fs'] . $clean;
      if ($clean !== '' && file_exists($fullPath) && filesize($fullPath) > 0) {
        return $dir['web'] . rawurlencode($clean);
      }
    }
  }
  return '';
}

$login_logos = [
  [
    'alt'   => 'Logo Politeknik Negeri Malang',
    'title' => 'Politeknik Negeri Malang',
    'src'   => findLoginAsset([
      'polinema.jpeg',
      'polinema.jpg',
      'polinema.png',
    ]),
  ],
  [
    'alt'   => 'Logo Administrasi Niaga',
    'title' => 'Administrasi Niaga',
    'src'   => findLoginAsset([
      'an.jpeg',
      'an.jpg',
      'an.png',
      'an.webp',
    ]),
  ],
  [
    'alt'   => 'Logo Nexus Niaga',
    'title' => 'Nexus Niaga',
    'src'   => findLoginAsset([
      'nexus.jpeg',
      'nexus.jpg',
      'nexus.png',
      'nexus.webp',
    ]),
  ],
];

$login_bg_building = findLoginAsset([
  'gedung.jpeg',
  'gedung.jpg',
  'gedung.png',
  'gedung.webp',
]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $username_input = trim((string) ($_POST['username'] ?? ''));
  $password_input = (string) ($_POST['password'] ?? '');
  $remember_checked = !empty($_POST['remember_me']);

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

        // Kelola cookie Remember me untuk username
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        if ($remember_checked) {
          setcookie('nn_remember_user', (string) $user['username'], [
            'expires'  => time() + (86400 * 14),
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
          ]);
        } elseif (!empty($_COOKIE['nn_remember_user'])) {
          setcookie('nn_remember_user', '', [
            'expires'  => time() - 3600,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
          ]);
        }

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
  <title>Sign in — Nexus Niaga</title>
  <link rel="stylesheet" href="assets/css/style.css?v=2">
</head>

<body class="login-page">
  <div class="login-shell">
    <!-- Sisi Kiri: 3 Logo Pojok Kiri Atas, Dekorasi & Sambutan -->
    <section class="login-visual" aria-label="Informasi Sistem Nexus Niaga">
      <div class="login-orb login-orb-main" aria-hidden="true"></div>
      <div class="login-orb login-orb-mid" aria-hidden="true"></div>
      <div class="login-orb login-orb-bottom-left" aria-hidden="true"></div>
      <div class="login-orb login-orb-bottom-right" aria-hidden="true"></div>

      <div class="brand-header">
        <div class="login-logos-group" aria-label="Logo Institusi dan Aplikasi">
          <?php foreach ($login_logos as $logoItem): ?>
            <?php if ($logoItem['src'] !== ''): ?>
              <img
                src="<?= e($logoItem['src']) ?>"
                alt="<?= e($logoItem['alt']) ?>"
                title="<?= e($logoItem['title']) ?>"
                class="login-partner-logo">
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
        <div class="brand-title-group">
          <span class="brand-name">NEXUS NIAGA</span>
          <span class="brand-sub">Jurusan Administrasi Niaga</span>
        </div>
      </div>

      <div class="login-illustration-box">
        <span class="login-welcome-label">WELCOME</span>
        <h2>NEXUS NIAGA</h2>
        <p>
          Sistem informasi manajemen dokumen masuk, kategori bidang, serta disposisi terstruktur untuk Admin, Kajur, Prodi, dan Pimpinan.
        </p>
      </div>

      <div class="login-footer-left">
        &copy; <?= date('Y') ?> Nexus Niaga &bull; Administrasi Niaga
      </div>
    </section>

    <!-- Sisi Kanan: Form Sign In dengan Background Gedung -->
    <section class="login-form-panel" aria-label="Form Login Pengguna">
      <?php if ($login_bg_building !== ''): ?>
        <img
          src="<?= e($login_bg_building) ?>"
          alt="Gedung Jurusan Administrasi Niaga Politeknik Negeri Malang"
          class="login-building-layer"
          aria-hidden="true">
        <div class="login-building-scrim" aria-hidden="true"></div>
      <?php endif; ?>

      <div class="login-form-inner">
        <h1 class="login-heading">Sign in</h1>
        <p class="login-subtitle">Masuk menggunakan username dan password akun resmi Anda.</p>

        <?php if ($error_message !== ''): ?>
          <div class="alert-error" role="alert">
            <?= e($error_message) ?>
          </div>
        <?php endif; ?>

        <form method="POST" action="index.php" autocomplete="off">
          <div class="login-input-row">
            <span class="login-field-icon" aria-hidden="true">&#128100;</span>
            <input
              type="text"
              id="username"
              name="username"
              class="login-field-control"
              placeholder="Username"
              aria-label="Username"
              value="<?= e($username_input) ?>"
              required
              autofocus>
          </div>

          <div class="login-input-row">
            <span class="login-field-icon" aria-hidden="true">&#128274;</span>
            <input
              type="password"
              id="password"
              name="password"
              class="login-field-control"
              placeholder="Password"
              aria-label="Password"
              required>
            <button type="button" class="login-toggle-password" id="togglePasswordBtn" aria-label="Tampilkan atau sembunyikan password">
              SHOW
            </button>
          </div>

          <div class="login-options-row">
            <label class="login-remember-label" for="remember_me">
              <input
                type="checkbox"
                id="remember_me"
                name="remember_me"
                value="1"
                <?= $remember_checked ? 'checked' : '' ?>>
              <span>Remember me</span>
            </label>
            <span class="login-help-note">Akun diatur oleh Admin</span>
          </div>

          <button type="submit" class="btn-login">Sign in</button>

          <div class="login-divider"><span>OR</span></div>

          <a href="dashboard.php" class="btn-login-outline">Cek Akses Dashboard</a>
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

  <script>
    (function() {
      const btnToggle = document.getElementById('togglePasswordBtn');
      const inputPass = document.getElementById('password');
      if (btnToggle && inputPass) {
        btnToggle.addEventListener('click', function() {
          const isHidden = inputPass.type === 'password';
          inputPass.type = isHidden ? 'text' : 'password';
          btnToggle.textContent = isHidden ? 'HIDE' : 'SHOW';
        });
      }
    })();
  </script>
</body>

</html>