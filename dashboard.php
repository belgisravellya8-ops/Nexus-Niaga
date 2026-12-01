<?php
// Lokasi file: dashboard.php
// Halaman utama setelah login: profil user di atas, statistik aktual, dan 9 kategori/bidang terfilter

require_once __DIR__ . '/includes/auth.php';
requireLogin();
requirePermission('dashboard', 'view');

$active_menu = 'dashboard';
$page_title = 'Dashboard';
$page_subtitle = 'Ringkasan Bidang Dokumen & Aktivitas — Nexus Niaga';

$bidangList = [
    'Kurikulum',
    'OBA/OBE',
    'Akademik',
    'Kemahasiswaan',
    'Kerja Sama',
    'SDM dan Kepegawaian',
    'Penelitian dan Publikasi',
    'Administrasi Umum',
    'Akreditasi',
];

// Hitung jumlah dokumen per kategori/bidang secara aktual dari database
$countByKategori = array_fill_keys($bidangList, 0);
$totalDokumen = 0;

$sqlCount = "SELECT k.nama_kategori, COUNT(d.id_dokumen) AS total
             FROM kategori_dokumen k
             LEFT JOIN dokumen_masuk d ON d.id_kategori = k.id_kategori
             GROUP BY k.id_kategori, k.nama_kategori";
$resCount = $conn->query($sqlCount);
if ($resCount) {
    while ($row = $resCount->fetch_assoc()) {
        $namaKat = (string) $row['nama_kategori'];
        $jml = (int) $row['total'];
        $totalDokumen += $jml;
        if (array_key_exists($namaKat, $countByKategori)) {
            $countByKategori[$namaKat] = $jml;
        }
    }
}

$totalDisposisi = 0;
$resDisp = $conn->query("SELECT COUNT(*) AS total FROM disposisi");
if ($resDisp && ($rDisp = $resDisp->fetch_assoc())) {
    $totalDisposisi = (int) $rDisp['total'];
}

$totalKategori = 0;
$resKat = $conn->query("SELECT COUNT(*) AS total FROM kategori_dokumen");
if ($resKat && ($rKat = $resKat->fetch_assoc())) {
    $totalKategori = (int) $rKat['total'];
}

$namaUser = (string) ($_SESSION['nama_lengkap'] ?? 'Pengguna');
$usernameUser = (string) ($_SESSION['username'] ?? '');
$emailUser = (string) ($_SESSION['email'] ?? '');
$roleUser = (string) ($_SESSION['role'] ?? 'User');
$fotoUserUrl = getUserPhotoUrl($_SESSION['foto'] ?? '');
$initialsUser = getInitials($namaUser);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard — Nexus Niaga</title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
  <div class="app-wrapper">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <div class="main-container">
      <?php require_once __DIR__ . '/includes/topbar.php'; ?>

      <main class="content-area">
        <!-- Profil Pengguna di Bagian Atas Dashboard -->
        <section class="dashboard-user-card" aria-label="Profil Pengguna Aktif">
          <div class="dashboard-user-left">
            <?php if ($fotoUserUrl !== ''): ?>
              <img src="<?= e($fotoUserUrl) ?>" alt="Foto <?= e($namaUser) ?>" class="dashboard-user-avatar">
            <?php else: ?>
              <div class="dashboard-user-avatar"><?= e($initialsUser) ?></div>
            <?php endif; ?>

            <div>
              <span class="dashboard-user-tag">Role: <?= e($roleUser) ?></span>
              <h2 class="dashboard-user-name"><?= e($namaUser) ?></h2>
              <p class="dashboard-user-meta">
                Username: <strong><?= e($usernameUser) ?></strong> &bull; Email: <?= e($emailUser) ?>
              </p>
            </div>
          </div>

          <div class="dashboard-user-actions">
            <a href="modules/profil/index.php" class="btn-light-pill">Kelola Profil</a>
            <?php if (hasPermission('dokumen_masuk', 'view')): ?>
              <a href="modules/dokumen/index.php" class="btn-light-pill">Semua Dokumen</a>
            <?php endif; ?>
          </div>
        </section>

        <!-- Statistik Aktual dari Database -->
        <section class="stats-grid" aria-label="Statistik Sistem">
          <div class="stat-card">
            <div class="stat-label">Total Dokumen Masuk</div>
            <div class="stat-value"><?= $totalDokumen ?></div>
          </div>
          <div class="stat-card">
            <div class="stat-label">Total Disposisi</div>
            <div class="stat-value"><?= $totalDisposisi ?></div>
          </div>
          <div class="stat-card">
            <div class="stat-label">Kategori Terdaftar</div>
            <div class="stat-value"><?= $totalKategori ?></div>
          </div>
        </section>

        <!-- 9 Kategori / Bidang Dokumen (Klik langsung ke Dokumen terfilter) -->
        <section aria-label="Kategori Bidang Dokumen">
          <div class="section-header-row">
            <h2 class="section-heading">Kategori Bidang Dokumen</h2>
            <span class="section-caption">Klik bidang untuk membuka daftar dokumen sesuai kategori</span>
          </div>

          <div class="category-grid">
            <?php foreach ($bidangList as $bidang): ?>
              <?php $jumlahDok = $countByKategori[$bidang] ?? 0; ?>
              <a
                href="modules/dokumen/index.php?kategori=<?= urlencode($bidang) ?>"
                class="category-card"
              >
                <div class="category-card-top">
                  <span class="category-card-title"><?= e($bidang) ?></span>
                  <span class="category-card-count"><?= $jumlahDok ?> Dokumen</span>
                </div>
                <div class="category-card-bottom">
                  <span>Filter otomatis kategori <?= e($bidang) ?></span>
                  <span class="category-card-cta">Buka &rarr;</span>
                </div>
              </a>
            <?php endforeach; ?>
          </div>
        </section>
      </main>
    </div>
  </div>

  <script src="assets/js/app.js"></script>
</body>
</html>