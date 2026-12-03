<?php
// Lokasi file: dashboard.php
// Halaman utama setelah login: profil user di atas, statistik aktual, dan 9 kategori/bidang terfilter

require_once __DIR__ . '/includes/auth.php';
requireLogin();
requirePermission('dashboard', 'view');

$active_menu = 'dashboard';
$page_title = 'Dashboard';
$page_subtitle = 'Ringkasan Bidang Dokumen & Aktivitas — Nexus Niaga';

/**
 * Mencari path aset gambar di assets/img/ atau assets/
 */
function findDashboardAsset(array $candidates): string
{
  $dirs = [
    ['fs' => __DIR__ . '/assets/img/', 'web' => 'assets/img/'],
    ['fs' => __DIR__ . '/assets/', 'web' => 'assets/'],
  ];

  foreach ($dirs as $dir) {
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

$bidangConfigs = [
  [
    'nama'  => 'Kurikulum',
    'icon'  => findDashboardAsset(['book.jpeg', 'book.jpg', 'book.png']),
    'emoji' => '📚',
    'tone'  => 'tone-kurikulum',
  ],
  [
    'nama'  => 'OBA/OBE',
    'icon'  => findDashboardAsset(['oba.jpeg', 'oba.jpg', 'oba.png']),
    'emoji' => '📄',
    'tone'  => 'tone-oba',
  ],
  [
    'nama'  => 'Akademik',
    'icon'  => findDashboardAsset(['toga.jpeg', 'toga.jpg', 'toga.png']),
    'emoji' => '🎓',
    'tone'  => 'tone-akademik',
  ],
  [
    'nama'  => 'Kemahasiswaan',
    'icon'  => findDashboardAsset(['people.jpeg', 'people.jpg', 'people.png']),
    'emoji' => '👥',
    'tone'  => 'tone-kemahasiswaan',
  ],
  [
    'nama'  => 'Kerja Sama',
    'icon'  => findDashboardAsset(['briefcase.jpeg', 'briefcase.jpg', 'briefcase.png']),
    'emoji' => '💼',
    'tone'  => 'tone-kerjasama',
  ],
  [
    'nama'  => 'SDM dan Kepegawaian',
    'icon'  => findDashboardAsset(['graph.jpeg', 'graph.jpg', 'graph.png']),
    'emoji' => '📈',
    'tone'  => 'tone-sdm',
  ],
  [
    'nama'  => 'Penelitian dan Publikasi',
    'icon'  => findDashboardAsset(['toa.jpeg', 'toa.jpg', 'toa.png']),
    'emoji' => '📢',
    'tone'  => 'tone-penelitian',
  ],
  [
    'nama'  => 'Administrasi Umum',
    'icon'  => findDashboardAsset(['judge.jpeg', 'judge.jpg', 'judge.png']),
    'emoji' => '⚖️',
    'tone'  => 'tone-administrasi',
  ],
  [
    'nama'  => 'Akreditasi',
    'icon'  => findDashboardAsset(['setting.jpeg', 'setting.jpg', 'setting.png']),
    'emoji' => '⚙️',
    'tone'  => 'tone-akreditasi',
  ],
];

$bannerBuildingUrl = findDashboardAsset([
  'gedung.jpeg',
  'gedung.jpg',
  'gedung.png',
  'gedung.webp',
]);

$bidangList = array_column($bidangConfigs, 'nama');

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
  <link rel="stylesheet" href="assets/css/style.css?v=3">
</head>

<body>
  <div class="app-wrapper">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <div class="main-container">
      <?php require_once __DIR__ . '/includes/topbar.php'; ?>

      <main class="content-area">
        <!-- Profil Pengguna di Bagian Atas Dashboard -->
        <section class="dashboard-user-card" aria-label="Profil Pengguna Aktif">
          <?php if ($bannerBuildingUrl !== ''): ?>
            <img
              src="<?= e($bannerBuildingUrl) ?>"
              alt="Gedung Jurusan Administrasi Niaga Polinema"
              class="dashboard-banner-photo"
              aria-hidden="true">
            <div class="dashboard-banner-fade" aria-hidden="true"></div>
          <?php endif; ?>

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
            <div class="section-heading-group">
              <span class="section-accent-bar" aria-hidden="true"></span>
              <h2 class="section-heading">Kategori Bidang Dokumen</h2>
            </div>
            <span class="section-caption">Klik bidang untuk membuka daftar dokumen sesuai kategori</span>
          </div>

          <div class="category-grid">
            <?php foreach ($bidangConfigs as $item): ?>
              <?php
              $bidang = $item['nama'];
              $jumlahDok = $countByKategori[$bidang] ?? 0;
              ?>
              <a
                href="modules/dokumen/index.php?kategori=<?= urlencode($bidang) ?>"
                class="category-card <?= e($item['tone']) ?>">
                <div class="category-card-icon-box" aria-hidden="true">
                  <?php if ($item['icon'] !== ''): ?>
                    <img
                      src="<?= e($item['icon']) ?>"
                      alt=""
                      class="category-card-icon-img">
                  <?php else: ?>
                    <span class="category-card-emoji"><?= e($item['emoji']) ?></span>
                  <?php endif; ?>
                </div>

                <div class="category-card-body">
                  <div class="category-card-top">
                    <span class="category-card-title"><?= e($bidang) ?></span>
                    <span class="category-card-count"><?= $jumlahDok ?> Dokumen</span>
                  </div>
                  <div class="category-card-bottom">
                    <span>Filter otomatis kategori <?= e($bidang) ?></span>
                    <span class="category-card-cta">Buka &rarr;</span>
                  </div>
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