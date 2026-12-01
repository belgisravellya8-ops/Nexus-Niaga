<?php
// Lokasi file: modules/profil/index.php
// Halaman Profil Pengguna: ubah biodata, foto profil, dan password akun sendiri

require_once __DIR__ . '/../../includes/auth.php';
requireLogin();
requirePermission('profil', 'view');

$active_menu = 'profil';
$page_title = 'Profil Saya';
$page_subtitle = 'Kelola Informasi Akun, Foto Profil, dan Password';

$userId = (int) $_SESSION['user_id'];
$success_msg = '';
$error_msg = '';

// Ambil data profil terbaru dari database
$stmt = $conn->prepare("SELECT id_user, username, password, nama_lengkap, email, role, foto FROM users WHERE id_user = ? LIMIT 1");
$stmt->bind_param('i', $userId);
$stmt->execute();
$res = $stmt->get_result();
$profil = $res ? $res->fetch_assoc() : null;
$stmt->close();

if (!$profil) {
    header('Location: ../../logout.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = (string) ($_POST['aksi'] ?? '');

    if ($aksi === 'update_profil') {
        requirePermission('profil', 'edit');

        $namaLengkap = trim((string) ($_POST['nama_lengkap'] ?? ''));
        $usernameBaru = trim((string) ($_POST['username'] ?? ''));
        $emailBaru = trim((string) ($_POST['email'] ?? ''));

        if ($namaLengkap === '' || $usernameBaru === '' || $emailBaru === '') {
            $error_msg = 'Nama lengkap, username, dan email wajib diisi.';
        } elseif (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $usernameBaru)) {
            $error_msg = 'Username hanya boleh berisi huruf, angka, titik, underscore, atau strip (3-50 karakter).';
        } elseif (!filter_var($emailBaru, FILTER_VALIDATE_EMAIL)) {
            $error_msg = 'Format email tidak valid.';
        } else {
            // Cek duplikasi username atau email milik user lain
            $cekDup = $conn->prepare("SELECT id_user FROM users WHERE (username = ? OR email = ?) AND id_user <> ? LIMIT 1");
            $cekDup->bind_param('ssi', $usernameBaru, $emailBaru, $userId);
            $cekDup->execute();
            $resDup = $cekDup->get_result();
            $adaDup = $resDup && $resDup->num_rows > 0;
            $cekDup->close();

            if ($adaDup) {
                $error_msg = 'Username atau email sudah digunakan oleh pengguna lain.';
            } else {
                $namaFileFoto = $profil['foto'] ? (string) $profil['foto'] : null;

                // Proses upload foto profil jika ada file baru dipilih
                if (!empty($_FILES['foto_profil']['name']) && (int) $_FILES['foto_profil']['error'] !== UPLOAD_ERR_NO_FILE) {
                    $errCode = (int) $_FILES['foto_profil']['error'];
                    $fileSize = (int) ($_FILES['foto_profil']['size'] ?? 0);
                    $tmpName = (string) ($_FILES['foto_profil']['tmp_name'] ?? '');

                    if ($errCode !== UPLOAD_ERR_OK) {
                        $error_msg = 'Gagal mengunggah foto profil.';
                    } elseif ($fileSize > 2 * 1024 * 1024) {
                        $error_msg = 'Ukuran foto profil maksimal 2 MB.';
                    } else {
                        $finfo = new finfo(FILEINFO_MIME_TYPE);
                        $mime = $finfo->file($tmpName);
                        $allowedMime = [
                            'image/jpeg' => 'jpg',
                            'image/png'  => 'png',
                            'image/webp' => 'webp',
                        ];

                        if (!isset($allowedMime[$mime])) {
                            $error_msg = 'Format foto harus JPG, PNG, atau WEBP.';
                        } else {
                            $uploadDir = __DIR__ . '/../../uploads/profil/';
                            if (!is_dir($uploadDir)) {
                                mkdir($uploadDir, 0775, true);
                            }

                            $ext = $allowedMime[$mime];
                            $newFileName = 'profil_' . $userId . '_' . time() . '.' . $ext;
                            $destPath = $uploadDir . $newFileName;

                            if (!move_uploaded_file($tmpName, $destPath)) {
                                $error_msg = 'Gagal menyimpan file foto ke folder uploads/profil.';
                            } else {
                                if ($namaFileFoto) {
                                    $oldPath = $uploadDir . basename($namaFileFoto);
                                    if (file_exists($oldPath)) {
                                        @unlink($oldPath);
                                    }
                                }
                                $namaFileFoto = $newFileName;
                            }
                        }
                    }
                }

                if ($error_msg === '') {
                    $upd = $conn->prepare("UPDATE users SET nama_lengkap = ?, username = ?, email = ?, foto = ? WHERE id_user = ?");
                    $upd->bind_param('ssssi', $namaLengkap, $usernameBaru, $emailBaru, $namaFileFoto, $userId);
                    if ($upd->execute()) {
                        $_SESSION['nama_lengkap'] = $namaLengkap;
                        $_SESSION['username'] = $usernameBaru;
                        $_SESSION['email'] = $emailBaru;
                        $_SESSION['foto'] = $namaFileFoto ?? '';

                        $profil['nama_lengkap'] = $namaLengkap;
                        $profil['username'] = $usernameBaru;
                        $profil['email'] = $emailBaru;
                        $profil['foto'] = $namaFileFoto;
                        $success_msg = 'Profil berhasil diperbarui.';
                    } else {
                        $error_msg = 'Gagal menyimpan perubahan profil ke database.';
                    }
                    $upd->close();
                }
            }
        }
    } elseif ($aksi === 'ganti_password') {
        requirePermission('profil', 'edit');

        $passwordLama = (string) ($_POST['password_lama'] ?? '');
        $passwordBaru = (string) ($_POST['password_baru'] ?? '');
        $konfirmasiPassword = (string) ($_POST['konfirmasi_password'] ?? '');

        if ($passwordLama === '' || $passwordBaru === '' || $konfirmasiPassword === '') {
            $error_msg = 'Semua kolom password wajib diisi.';
        } elseif (!password_verify($passwordLama, (string) $profil['password'])) {
            $error_msg = 'Password lama tidak sesuai.';
        } elseif (strlen($passwordBaru) < 6) {
            $error_msg = 'Password baru minimal 6 karakter.';
        } elseif ($passwordBaru !== $konfirmasiPassword) {
            $error_msg = 'Konfirmasi password baru tidak cocok.';
        } else {
            $newHash = password_hash($passwordBaru, PASSWORD_DEFAULT);
            $updPass = $conn->prepare("UPDATE users SET password = ? WHERE id_user = ?");
            $updPass->bind_param('si', $newHash, $userId);
            if ($updPass->execute()) {
                $profil['password'] = $newHash;
                $success_msg = 'Password berhasil diperbarui.';
            } else {
                $error_msg = 'Gagal memperbarui password.';
            }
            $updPass->close();
        }
    }
}

$fotoPreviewUrl = getUserPhotoUrl($profil['foto'] ?? '');
$initialsProfil = getInitials((string) $profil['nama_lengkap']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Profil Saya — Nexus Niaga</title>
  <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
  <div class="app-wrapper">
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>

    <div class="main-container">
      <?php require_once __DIR__ . '/../../includes/topbar.php'; ?>

      <main class="content-area">
        <?php if ($success_msg !== ''): ?>
          <div class="alert-success" role="alert"><?= e($success_msg) ?></div>
        <?php endif; ?>

        <?php if ($error_msg !== ''): ?>
          <div class="alert-error" role="alert"><?= e($error_msg) ?></div>
        <?php endif; ?>

        <div class="grid-2-col">
          <!-- Form Biodata & Foto Profil -->
          <section class="panel-card" aria-label="Informasi & Foto Profil">
            <h2 class="panel-title">Informasi Profil &amp; Foto</h2>

            <div class="profile-preview-box">
              <?php if ($fotoPreviewUrl !== ''): ?>
                <img src="<?= e($fotoPreviewUrl) ?>" alt="Foto Profil" class="profile-preview-img">
              <?php else: ?>
                <div class="profile-preview-img"><?= e($initialsProfil) ?></div>
              <?php endif; ?>

              <div>
                <span class="badge-role"><?= e((string) $profil['role']) ?></span>
                <h3 style="font-size:17px;color:var(--maroon-dark);margin-top:6px;"><?= e((string) $profil['nama_lengkap']) ?></h3>
                <p style="font-size:13px;color:var(--text-muted);">@<?= e((string) $profil['username']) ?> &bull; <?= e((string) $profil['email']) ?></p>
              </div>
            </div>

            <form method="POST" enctype="multipart/form-data">
              <input type="hidden" name="aksi" value="update_profil">

              <div class="form-group">
                <label for="nama_lengkap" class="form-label">Nama Lengkap</label>
                <input
                  type="text"
                  id="nama_lengkap"
                  name="nama_lengkap"
                  class="form-control"
                  value="<?= e((string) $profil['nama_lengkap']) ?>"
                  required
                >
              </div>

              <div class="form-group">
                <label for="username" class="form-label">Username</label>
                <input
                  type="text"
                  id="username"
                  name="username"
                  class="form-control"
                  value="<?= e((string) $profil['username']) ?>"
                  required
                >
              </div>

              <div class="form-group">
                <label for="email" class="form-label">Email</label>
                <input
                  type="email"
                  id="email"
                  name="email"
                  class="form-control"
                  value="<?= e((string) $profil['email']) ?>"
                  required
                >
              </div>

              <div class="form-group">
                <label for="foto_profil" class="form-label">Foto Profil (Opsional)</label>
                <input
                  type="file"
                  id="foto_profil"
                  name="foto_profil"
                  class="form-control"
                  accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                >
                <small class="form-help">Format JPG, PNG, atau WEBP. Maksimal 2 MB.</small>
              </div>

              <button type="submit" class="btn-primary-solid">Simpan Perubahan Profil</button>
            </form>
          </section>

          <!-- Form Ganti Password -->
          <section class="panel-card" aria-label="Ganti Password">
            <h2 class="panel-title">Keamanan &amp; Ganti Password</h2>

            <form method="POST">
              <input type="hidden" name="aksi" value="ganti_password">

              <div class="form-group">
                <label for="password_lama" class="form-label">Password Lama</label>
                <input
                  type="password"
                  id="password_lama"
                  name="password_lama"
                  class="form-control"
                  placeholder="Masukkan password saat ini"
                  required
                >
              </div>

              <div class="form-group">
                <label for="password_baru" class="form-label">Password Baru</label>
                <input
                  type="password"
                  id="password_baru"
                  name="password_baru"
                  class="form-control"
                  placeholder="Minimal 6 karakter"
                  required
                >
              </div>

              <div class="form-group">
                <label for="konfirmasi_password" class="form-label">Konfirmasi Password Baru</label>
                <input
                  type="password"
                  id="konfirmasi_password"
                  name="konfirmasi_password"
                  class="form-control"
                  placeholder="Ulangi password baru"
                  required
                >
              </div>

              <button type="submit" class="btn-primary-solid">Perbarui Password</button>
            </form>
          </section>
        </div>
      </main>
    </div>
  </div>

  <script src="../../assets/js/app.js"></script>
</body>
</html>