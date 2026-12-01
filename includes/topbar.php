<?php
// Lokasi file: includes/topbar.php
// Topbar atas dengan tombol toggle sidebar, tanggal aktif, profil pengguna, dan tombol logout berkonfirmasi

$prefix = getBaseUrlPrefix();
$namaUser = (string) ($_SESSION['nama_lengkap'] ?? 'Pengguna');
$roleUser = (string) ($_SESSION['role'] ?? 'User');
$fotoUserUrl = getUserPhotoUrl($_SESSION['foto'] ?? '');
$initialsUser = getInitials($namaUser);
$tanggalSekarang = getHariIndonesia() . ', ' . date('d F Y');
$pageTitle = $page_title ?? 'Dashboard';
$pageSubtitle = $page_subtitle ?? 'Sistem Manajemen Dokumen Nexus Niaga';
?>
<header class="topbar">
  <div class="topbar-left">
    <button type="button" class="topbar-toggle-btn" id="sidebarToggleBtn" aria-label="Buka atau tutup menu">
      &#9776;
    </button>
    <div class="topbar-title-wrap">
      <h1 class="topbar-title"><?= e($pageTitle) ?></h1>
      <p class="topbar-subtitle"><?= e($pageSubtitle) ?></p>
    </div>
  </div>

  <div class="topbar-right">
    <span class="topbar-date"><?= e($tanggalSekarang) ?></span>

    <a href="<?= e($prefix) ?>modules/profil/index.php" class="topbar-profile-chip" title="Kelola Profil Saya">
      <?php if ($fotoUserUrl !== ''): ?>
        <img src="<?= e($fotoUserUrl) ?>" alt="Foto <?= e($namaUser) ?>" class="topbar-avatar-img">
      <?php else: ?>
        <span class="topbar-avatar-initials"><?= e($initialsUser) ?></span>
      <?php endif; ?>
      <span class="topbar-profile-info">
        <span class="topbar-profile-name"><?= e($namaUser) ?></span>
        <span class="topbar-profile-role"><?= e($roleUser) ?></span>
      </span>
    </a>

    <button
      type="button"
      class="btn-logout-trigger"
      id="btnLogoutConfirm"
      data-logout-url="<?= e($prefix) ?>logout.php"
      title="Keluar dari sistem"
    >
      Logout
    </button>
  </div>
</header>

<!-- Modal Pop-Up Konfirmasi Sebelum Logout -->
<div class="modal-backdrop" id="logoutModal" role="dialog" aria-modal="true" aria-labelledby="logoutModalTitle" aria-hidden="true">
  <div class="modal-card">
    <div class="modal-header">
      <h2 id="logoutModalTitle">Konfirmasi Logout</h2>
      <button type="button" class="modal-close" id="cancelLogoutCross" aria-label="Tutup modal">&times;</button>
    </div>
    <div class="modal-body">
      <p>Apakah Anda yakin ingin keluar dari <strong>Nexus Niaga</strong>? Anda perlu login kembali untuk mengakses sistem.</p>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn-secondary-soft" id="cancelLogoutBtn">Batal</button>
      <a href="<?= e($prefix) ?>logout.php" class="btn-danger-solid" id="confirmLogoutLink">Ya, Logout</a>
    </div>
  </div>
</div>