<?php
// Lokasi file: includes/sidebar.php
// Navigasi sidebar kiri dengan submenu yang dapat dibuka dan ditutup

$prefix = getBaseUrlPrefix();
$activeMenu = $active_menu ?? 'dashboard';
$activeCategoryFilter = $active_category_filter ?? '';

$nexusLogoRelPath = 'assets/img/nexus.jpeg';
$nexusLogoDiskPath = __DIR__ . '/../' . $nexusLogoRelPath;

if (is_file($nexusLogoDiskPath)) {
  $logoUrl = $prefix . $nexusLogoRelPath;
} elseif (function_exists('getLogoUrl')) {
  $logoUrl = (string) getLogoUrl();
} else {
  $logoUrl = '';
}

$bidangDashboard = [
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

$isDokumenSubmenuOpen = ($activeMenu === 'dokumen_masuk' || $activeMenu === 'kategori_dokumen');
$isUserSubmenuOpen = ($activeMenu === 'user' || $activeMenu === 'hak_akses' || $activeMenu === 'profil');
?>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<aside class="sidebar" id="mainSidebar" aria-label="Navigasi Utama">
  <div class="sidebar-brand">
    <a href="<?= e($prefix) ?>dashboard.php" class="sidebar-brand-link">
      <?php if ($logoUrl !== ''): ?>
        <img src="<?= e($logoUrl) ?>" alt="Logo Nexus Niaga" class="sidebar-logo-img">
      <?php else: ?>
        <div class="sidebar-logo-badge">NN</div>
      <?php endif; ?>
      <div class="sidebar-brand-text">
        <span class="sidebar-title">NEXUS NIAGA</span>
        <span class="sidebar-subtitle">Administrasi Niaga</span>
      </div>
    </a>
    <button type="button" class="sidebar-close-btn" id="sidebarCloseBtn" aria-label="Tutup menu">&times;</button>
  </div>

  <nav class="sidebar-nav">
    <div class="sidebar-section-label">Menu Utama</div>

    <?php if (hasPermission('dashboard', 'view')): ?>
      <a href="<?= e($prefix) ?>dashboard.php" class="nav-item <?= $activeMenu === 'dashboard' ? 'active' : '' ?>">
        <span class="nav-icon">&#9635;</span>
        <span class="nav-text">Dashboard</span>
      </a>
    <?php endif; ?>

    <div class="sidebar-section-label">Manajemen Dokumen</div>

    <?php if (hasPermission('dokumen_masuk', 'view') || hasPermission('kategori_dokumen', 'view')): ?>
      <div class="nav-group <?= $isDokumenSubmenuOpen ? 'open' : '' ?>">
        <button type="button" class="nav-item nav-group-toggle" data-submenu-toggle="submenuDokumen" aria-expanded="<?= $isDokumenSubmenuOpen ? 'true' : 'false' ?>">
          <span class="nav-icon">&#128193;</span>
          <span class="nav-text">Dokumen &amp; Kategori</span>
          <span class="nav-arrow">&#9662;</span>
        </button>
        <div class="nav-submenu <?= $isDokumenSubmenuOpen ? 'open' : '' ?>" id="submenuDokumen">
          <?php if (hasPermission('dokumen_masuk', 'view')): ?>
            <a href="<?= e($prefix) ?>modules/dokumen/index.php" class="nav-subitem <?= ($activeMenu === 'dokumen_masuk' && $activeCategoryFilter === '') ? 'active' : '' ?>">
              <span>Dokumen Masuk</span>
            </a>
          <?php endif; ?>

          <?php if (hasPermission('kategori_dokumen', 'view')): ?>
            <a href="<?= e($prefix) ?>modules/kategori/index.php" class="nav-subitem <?= $activeMenu === 'kategori_dokumen' ? 'active' : '' ?>">
              <span>Kategori Dokumen</span>
            </a>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>

    <?php if (hasPermission('disposisi', 'view')): ?>
      <a href="<?= e($prefix) ?>modules/disposisi/index.php" class="nav-item <?= $activeMenu === 'disposisi' ? 'active' : '' ?>">
        <span class="nav-icon">&#128228;</span>
        <span class="nav-text">Disposisi</span>
      </a>
    <?php endif; ?>

    <?php if (hasPermission('dokumen_masuk', 'view')): ?>
      <div class="nav-group">
        <button type="button" class="nav-item nav-group-toggle" data-submenu-toggle="submenuBidang" aria-expanded="false">
          <span class="nav-icon">&#127991;</span>
          <span class="nav-text">Bidang Dokumen</span>
          <span class="nav-arrow">&#9662;</span>
        </button>
        <div class="nav-submenu" id="submenuBidang">
          <?php foreach ($bidangDashboard as $bidang): ?>
            <a
              href="<?= e($prefix) ?>modules/dokumen/index.php?kategori=<?= urlencode($bidang) ?>"
              class="nav-subitem <?= ($activeMenu === 'dokumen_masuk' && $activeCategoryFilter === $bidang) ? 'active' : '' ?>">
              <span><?= e($bidang) ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <div class="sidebar-section-label">Pengguna &amp; Akses</div>

    <div class="nav-group <?= $isUserSubmenuOpen ? 'open' : '' ?>">
      <button type="button" class="nav-item nav-group-toggle" data-submenu-toggle="submenuPengguna" aria-expanded="<?= $isUserSubmenuOpen ? 'true' : 'false' ?>">
        <span class="nav-icon">&#128100;</span>
        <span class="nav-text">Akun &amp; Hak Akses</span>
        <span class="nav-arrow">&#9662;</span>
      </button>
      <div class="nav-submenu <?= $isUserSubmenuOpen ? 'open' : '' ?>" id="submenuPengguna">
        <?php if (hasPermission('user', 'view')): ?>
          <a href="<?= e($prefix) ?>modules/user/index.php" class="nav-subitem <?= $activeMenu === 'user' ? 'active' : '' ?>">
            <span>Manajemen User</span>
          </a>
        <?php endif; ?>

        <?php if (hasPermission('hak_akses', 'view')): ?>
          <a href="<?= e($prefix) ?>modules/hak_akses/index.php" class="nav-subitem <?= $activeMenu === 'hak_akses' ? 'active' : '' ?>">
            <span>Hak Akses</span>
          </a>
        <?php endif; ?>

        <a href="<?= e($prefix) ?>modules/profil/index.php" class="nav-subitem <?= $activeMenu === 'profil' ? 'active' : '' ?>">
          <span>Profil Saya</span>
        </a>
      </div>
    </div>
  </nav>
</aside>