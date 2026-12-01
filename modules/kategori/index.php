<?php
// Lokasi file: modules/kategori/index.php
// Menu Kategori Dokumen: ID otomatis KTG-3 digit, nama kategori, dan dropdown deskripsi berwarna

require_once __DIR__ . '/../../includes/auth.php';
requireLogin();
requirePermission('kategori_dokumen', 'view');

$active_menu = 'kategori_dokumen';
$page_title = 'Kategori Dokumen';
$page_subtitle = 'Kelola ID Kategori (KTG-xxx) & Tingkat Deskripsi Dokumen';

$success_msg = '';
$error_msg = '';
$allowedDeskripsi = ['Penting', 'Tidak Penting', 'Biasa'];

function getDeskripsiBadgeClass(string $deskripsi): string
{
    switch ($deskripsi) {
        case 'Penting':
            return 'badge-desc badge-desc-penting';
        case 'Tidak Penting':
            return 'badge-desc badge-desc-tidak-penting';
        default:
            return 'badge-desc badge-desc-biasa';
    }
}

// Proses Hapus Kategori
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['aksi'] ?? '') === 'hapus') {
    requirePermission('kategori_dokumen', 'delete');
    $idHapus = trim((string) ($_POST['id_kategori'] ?? ''));

    if ($idHapus === '') {
        $error_msg = 'ID kategori tidak valid.';
    } else {
        // Cek apakah kategori sudah dipakai pada dokumen_masuk
        $cekPakai = $conn->prepare("SELECT COUNT(*) AS jml FROM dokumen_masuk WHERE id_kategori = ?");
        $cekPakai->bind_param('s', $idHapus);
        $cekPakai->execute();
        $resPakai = $cekPakai->get_result();
        $rowPakai = $resPakai ? $resPakai->fetch_assoc() : null;
        $cekPakai->close();

        if ((int) ($rowPakai['jml'] ?? 0) > 0) {
            $error_msg = 'Kategori tidak dapat dihapus karena sudah digunakan oleh data dokumen masuk.';
        } else {
            $del = $conn->prepare("DELETE FROM kategori_dokumen WHERE id_kategori = ?");
            $del->bind_param('s', $idHapus);
            if ($del->execute()) {
                $success_msg = 'Kategori ' . $idHapus . ' berhasil dihapus.';
            } else {
                $error_msg = 'Gagal menghapus kategori.';
            }
            $del->close();
        }
    }
}

// Proses Simpan (Tambah Baru atau Update)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['aksi'] ?? '') === 'simpan') {
    $idEdit = trim((string) ($_POST['id_edit'] ?? ''));
    $namaKategori = trim((string) ($_POST['nama_kategori'] ?? ''));
    $deskripsi = trim((string) ($_POST['deskripsi'] ?? 'Biasa'));

    if (!in_array($deskripsi, $allowedDeskripsi, true)) {
        $deskripsi = 'Biasa';
    }

    if ($namaKategori === '') {
        $error_msg = 'Nama kategori dokumen wajib diisi.';
    } elseif (mb_strlen($namaKategori, 'UTF-8') > 100) {
        $error_msg = 'Nama kategori dokumen maksimal 100 karakter.';
    } else {
        if ($idEdit !== '') {
            requirePermission('kategori_dokumen', 'edit');

            $cekNama = $conn->prepare("SELECT id_kategori FROM kategori_dokumen WHERE nama_kategori = ? AND id_kategori <> ? LIMIT 1");
            $cekNama->bind_param('ss', $namaKategori, $idEdit);
            $cekNama->execute();
            $resNama = $cekNama->get_result();
            $duplikat = $resNama && $resNama->num_rows > 0;
            $cekNama->close();

            if ($duplikat) {
                $error_msg = 'Nama kategori dokumen sudah terdaftar.';
            } else {
                $upd = $conn->prepare("UPDATE kategori_dokumen SET nama_kategori = ?, deskripsi = ? WHERE id_kategori = ?");
                $upd->bind_param('sss', $namaKategori, $deskripsi, $idEdit);
                if ($upd->execute()) {
                    $success_msg = 'Kategori ' . $idEdit . ' berhasil diperbarui.';
                } else {
                    $error_msg = 'Gagal memperbarui kategori dokumen.';
                }
                $upd->close();
            }
        } else {
            requirePermission('kategori_dokumen', 'add');

            $cekNama = $conn->prepare("SELECT id_kategori FROM kategori_dokumen WHERE nama_kategori = ? LIMIT 1");
            $cekNama->bind_param('s', $namaKategori);
            $cekNama->execute();
            $resNama = $cekNama->get_result();
            $duplikat = $resNama && $resNama->num_rows > 0;
            $cekNama->close();

            if ($duplikat) {
                $error_msg = 'Nama kategori dokumen sudah terdaftar.';
            } else {
                $kodeBaru = generateKodeOtomatis($conn, 'kategori_dokumen', 'id_kategori', 'KTG-');
                $ins = $conn->prepare("INSERT INTO kategori_dokumen (id_kategori, nama_kategori, deskripsi) VALUES (?, ?, ?)");
                $ins->bind_param('sss', $kodeBaru, $namaKategori, $deskripsi);
                if ($ins->execute()) {
                    $success_msg = 'Kategori baru ' . $kodeBaru . ' berhasil ditambahkan.';
                } else {
                    $error_msg = 'Gagal menambahkan kategori dokumen baru.';
                }
                $ins->close();
            }
        }
    }
}

// Mode Edit jika parameter ?edit=KTG-xxx dikirim
$editData = null;
if (!empty($_GET['edit']) && hasPermission('kategori_dokumen', 'edit')) {
    $idParam = trim((string) $_GET['edit']);
    $stmtEdit = $conn->prepare("SELECT id_kategori, nama_kategori, deskripsi FROM kategori_dokumen WHERE id_kategori = ? LIMIT 1");
    $stmtEdit->bind_param('s', $idParam);
    $stmtEdit->execute();
    $resEdit = $stmtEdit->get_result();
    $editData = $resEdit ? $resEdit->fetch_assoc() : null;
    $stmtEdit->close();
}

$nextKodePreview = generateKodeOtomatis($conn, 'kategori_dokumen', 'id_kategori', 'KTG-');
$formIdDisplay = $editData ? (string) $editData['id_kategori'] : $nextKodePreview;
$formNama = $editData ? (string) $editData['nama_kategori'] : '';
$formDeskripsi = $editData ? (string) $editData['deskripsi'] : 'Biasa';

// Ambil seluruh daftar kategori
$daftarKategori = [];
$resList = $conn->query("SELECT id_kategori, nama_kategori, deskripsi, created_at FROM kategori_dokumen ORDER BY id_kategori ASC");
if ($resList) {
    while ($row = $resList->fetch_assoc()) {
        $daftarKategori[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Kategori Dokumen — Nexus Niaga</title>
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
          <!-- Form Tambah / Edit Kategori -->
          <?php if (($editData && hasPermission('kategori_dokumen', 'edit')) || (!$editData && hasPermission('kategori_dokumen', 'add'))): ?>
            <section class="panel-card" aria-label="Form Kategori Dokumen">
              <h2 class="panel-title"><?= $editData ? 'Edit Kategori Dokumen' : 'Tambah Kategori Dokumen' ?></h2>

              <form method="POST" action="index.php">
                <input type="hidden" name="aksi" value="simpan">
                <input type="hidden" name="id_edit" value="<?= e($editData ? (string) $editData['id_kategori'] : '') ?>">

                <div class="form-group">
                  <label for="id_kategori_preview" class="form-label">ID Kategori (Otomatis)</label>
                  <input
                    type="text"
                    id="id_kategori_preview"
                    class="form-control"
                    value="<?= e($formIdDisplay) ?>"
                    readonly
                  >
                  <small class="form-help">Format otomatis KTG-3 digit.</small>
                </div>

                <div class="form-group">
                  <label for="nama_kategori" class="form-label">Kategori Dokumen</label>
                  <input
                    type="text"
                    id="nama_kategori"
                    name="nama_kategori"
                    class="form-control"
                    placeholder="Contoh: Kurikulum / Surat Tugas"
                    value="<?= e($formNama) ?>"
                    required
                  >
                </div>

                <div class="form-group">
                  <label for="deskripsi" class="form-label">Deskripsi</label>
                  <select id="deskripsi" name="deskripsi" class="form-control" required>
                    <?php foreach ($allowedDeskripsi as $opsiDesc): ?>
                      <option value="<?= e($opsiDesc) ?>" <?= $formDeskripsi === $opsiDesc ? 'selected' : '' ?>>
                        <?= e($opsiDesc) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                  <small class="form-help">Pilihan: Penting, Tidak Penting, atau Biasa (dibedakan warnanya).</small>
                </div>

                <div class="action-group">
                  <button type="submit" class="btn-primary-solid">
                    <?= $editData ? 'Simpan Perubahan' : 'Simpan Kategori' ?>
                  </button>
                  <?php if ($editData): ?>
                    <a href="index.php" class="btn-secondary-soft">Batal Edit</a>
                  <?php endif; ?>
                </div>
              </form>
            </section>
          <?php endif; ?>

          <!-- Tabel Daftar Kategori Dokumen -->
          <section class="panel-card" aria-label="Daftar Kategori Dokumen">
            <h2 class="panel-title">Daftar Kategori Dokumen (<?= count($daftarKategori) ?>)</h2>

            <div class="table-responsive">
              <table class="data-table">
                <thead>
                  <tr>
                    <th>ID Kategori</th>
                    <th>Kategori Dokumen</th>
                    <th>Deskripsi</th>
                    <th>Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if (empty($daftarKategori)): ?>
                    <tr>
                      <td colspan="4" style="text-align:center;color:var(--text-muted);padding:20px;">
                        Belum ada data kategori dokumen.
                      </td>
                    </tr>
                  <?php else: ?>
                    <?php foreach ($daftarKategori as $kat): ?>
                      <?php $descVal = (string) $kat['deskripsi']; ?>
                      <tr>
                        <td><span class="badge-kode"><?= e((string) $kat['id_kategori']) ?></span></td>
                        <td><strong><?= e((string) $kat['nama_kategori']) ?></strong></td>
                        <td>
                          <span class="<?= e(getDeskripsiBadgeClass($descVal)) ?>">
                            <?= e($descVal) ?>
                          </span>
                        </td>
                        <td>
                          <div class="action-group">
                            <?php if (hasPermission('kategori_dokumen', 'edit')): ?>
                              <a href="index.php?edit=<?= urlencode((string) $kat['id_kategori']) ?>" class="btn-action-edit">Edit</a>
                            <?php endif; ?>
                            <?php if (hasPermission('kategori_dokumen', 'delete')): ?>
                              <form method="POST" action="index.php" onsubmit="return confirm('Yakin ingin menghapus kategori <?= e((string) $kat['id_kategori']) ?>?');" style="display:inline;">
                                <input type="hidden" name="aksi" value="hapus">
                                <input type="hidden" name="id_kategori" value="<?= e((string) $kat['id_kategori']) ?>">
                                <button type="submit" class="btn-action-delete">Hapus</button>
                              </form>
                            <?php endif; ?>
                          </div>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </section>
        </div>
      </main>
    </div>
  </div>

  <script src="../../assets/js/app.js"></script>
</body>
</html>