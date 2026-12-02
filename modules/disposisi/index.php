<?php
// Lokasi file: modules/disposisi/index.php
// Menu Disposisi: ID otomatis DIS-3 angka, dropdown ID dokumen, pengirim, penerima, instruksi, tanggal otomatis, dan status disposisi

require_once __DIR__ . '/../../includes/auth.php';
requireLogin();
requirePermission('disposisi', 'view');

$active_menu = 'disposisi';
$page_title = 'Disposisi Dokumen';
$page_subtitle = 'Kelola ID Disposisi (DIS-xxx), Arahan, dan Status Tindak Lanjut';

$success_msg = '';
$error_msg = '';

$allowedStatusDisposisi = [
  'Diproses',
  'Diteruskan Kembali',
  'Selesai',
  'Ditolak',
];

function getStatusDisposisiBadgeClass(string $status): string
{
  switch ($status) {
    case 'Selesai':
      return 'badge-status status-selesai';
    case 'Ditolak':
      return 'badge-status status-ditolak';
    case 'Diteruskan Kembali':
      return 'badge-status status-diteruskan';
    case 'Diproses':
    default:
      return 'badge-status status-diproses';
  }
}

// Ambil daftar dokumen masuk untuk dropdown ID Dokumen
$daftarDokumen = [];
$resDok = $conn->query("SELECT id_dokumen, nama_dokumen, tanggal, status_dokumen FROM dokumen_masuk ORDER BY id_dokumen DESC");
if ($resDok) {
  while ($rowDok = $resDok->fetch_assoc()) {
    $daftarDokumen[] = $rowDok;
  }
}

$validDokumenIds = array_column($daftarDokumen, 'id_dokumen');

// Proses Hapus Disposisi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['aksi'] ?? '') === 'hapus') {
  requirePermission('disposisi', 'delete');
  $idHapus = trim((string) ($_POST['id_disposisi'] ?? ''));

  if ($idHapus === '') {
    $error_msg = 'ID disposisi tidak valid.';
  } else {
    $del = $conn->prepare("DELETE FROM disposisi WHERE id_disposisi = ?");
    if ($del) {
      $del->bind_param('s', $idHapus);
      if ($del->execute()) {
        if ($del->affected_rows > 0) {
          $success_msg = 'Disposisi ' . $idHapus . ' berhasil dihapus.';
        } else {
          $error_msg = 'Data disposisi tidak ditemukan.';
        }
      } else {
        $error_msg = 'Gagal menghapus data disposisi.';
      }
      $del->close();
    } else {
      $error_msg = 'Gagal menyiapkan query hapus disposisi.';
    }
  }
}

// Proses Simpan (Tambah Baru atau Update)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['aksi'] ?? '') === 'simpan') {
  $idEdit = trim((string) ($_POST['id_edit'] ?? ''));

  if ($idEdit !== '') {
    requirePermission('disposisi', 'edit');
  } else {
    requirePermission('disposisi', 'add');
  }

  $idDokumen = trim((string) ($_POST['id_dokumen'] ?? ''));
  $pengirim = trim((string) ($_POST['pengirim'] ?? ''));
  $penerima = trim((string) ($_POST['penerima'] ?? ''));
  $instruksi = trim((string) ($_POST['instruksi'] ?? ''));
  $tanggalDisposisi = trim((string) ($_POST['tanggal_disposisi'] ?? date('Y-m-d')));
  $statusDisposisi = trim((string) ($_POST['status_disposisi'] ?? 'Diproses'));

  if (!in_array($statusDisposisi, $allowedStatusDisposisi, true)) {
    $statusDisposisi = 'Diproses';
  }

  $tglObj = DateTime::createFromFormat('Y-m-d', $tanggalDisposisi);
  $tglValid = $tglObj && $tglObj->format('Y-m-d') === $tanggalDisposisi;

  if ($idDokumen === '' || !in_array($idDokumen, $validDokumenIds, true)) {
    $error_msg = 'Silakan pilih ID Dokumen yang valid dari daftar dokumen masuk.';
  } elseif ($pengirim === '' || $penerima === '' || $instruksi === '') {
    $error_msg = 'Pengirim, penerima, dan instruksi/isi arahan wajib diisi.';
  } elseif (!$tglValid) {
    $error_msg = 'Format tanggal disposisi tidak valid.';
  } else {
    $userIdInput = (int) ($_SESSION['user_id'] ?? 0);

    if ($idEdit !== '') {
      $upd = $conn->prepare("UPDATE disposisi
                                  SET id_dokumen = ?, pengirim = ?, penerima = ?, instruksi = ?, tanggal_disposisi = ?, status_disposisi = ?
                                  WHERE id_disposisi = ?");
      if ($upd) {
        $upd->bind_param(
          'sssssss',
          $idDokumen,
          $pengirim,
          $penerima,
          $instruksi,
          $tanggalDisposisi,
          $statusDisposisi,
          $idEdit
        );

        if ($upd->execute()) {
          $success_msg = 'Disposisi ' . $idEdit . ' berhasil diperbarui.';
        } else {
          $error_msg = 'Gagal memperbarui data disposisi.';
        }
        $upd->close();
      } else {
        $error_msg = 'Gagal menyiapkan query update disposisi.';
      }
    } else {
      $kodeBaru = generateKodeOtomatis($conn, 'disposisi', 'id_disposisi', 'DIS-');
      $ins = $conn->prepare("INSERT INTO disposisi
                                  (id_disposisi, id_dokumen, pengirim, penerima, instruksi, tanggal_disposisi, status_disposisi, id_user_input)
                                  VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
      if ($ins) {
        $ins->bind_param(
          'sssssssi',
          $kodeBaru,
          $idDokumen,
          $pengirim,
          $penerima,
          $instruksi,
          $tanggalDisposisi,
          $statusDisposisi,
          $userIdInput
        );

        if ($ins->execute()) {
          $success_msg = 'Disposisi baru ' . $kodeBaru . ' berhasil ditambahkan.';
        } else {
          $error_msg = 'Gagal menambahkan data disposisi baru.';
        }
        $ins->close();
      } else {
        $error_msg = 'Gagal menyiapkan query tambah disposisi.';
      }
    }
  }
}

// Mode Edit jika parameter ?edit=DIS-xxx dikirim
$editData = null;
if (!empty($_GET['edit']) && hasPermission('disposisi', 'edit')) {
  $idParam = trim((string) $_GET['edit']);
  $stmtEdit = $conn->prepare("SELECT id_disposisi, id_dokumen, pengirim, penerima, instruksi, tanggal_disposisi, status_disposisi
                                FROM disposisi
                                WHERE id_disposisi = ?
                                LIMIT 1");
  if ($stmtEdit) {
    $stmtEdit->bind_param('s', $idParam);
    $stmtEdit->execute();
    $resEdit = $stmtEdit->get_result();
    $editData = $resEdit ? $resEdit->fetch_assoc() : null;
    $stmtEdit->close();
  }
}

$nextKodePreview = generateKodeOtomatis($conn, 'disposisi', 'id_disposisi', 'DIS-');
$formIdDisplay = $editData ? (string) $editData['id_disposisi'] : $nextKodePreview;
$formIdDokumen = $editData ? (string) $editData['id_dokumen'] : ($daftarDokumen[0]['id_dokumen'] ?? '');
$formPengirim = $editData ? (string) $editData['pengirim'] : (string) ($_SESSION['nama_lengkap'] ?? '');
$formPenerima = $editData ? (string) $editData['penerima'] : '';
$formInstruksi = $editData ? (string) $editData['instruksi'] : '';
$formTanggal = $editData ? (string) $editData['tanggal_disposisi'] : date('Y-m-d');
$formStatus = $editData ? (string) $editData['status_disposisi'] : 'Diproses';

// Filter pencarian & status
$filterSearch = trim((string) ($_GET['q'] ?? ''));
$filterStatus = trim((string) ($_GET['status'] ?? ''));

$whereClauses = [];
$params = [];
$types = '';

if ($filterSearch !== '') {
  $whereClauses[] = "(dp.id_disposisi LIKE ? OR dp.id_dokumen LIKE ? OR dm.nama_dokumen LIKE ? OR dp.pengirim LIKE ? OR dp.penerima LIKE ? OR dp.instruksi LIKE ?)";
  $likeQ = '%' . $filterSearch . '%';
  array_push($params, $likeQ, $likeQ, $likeQ, $likeQ, $likeQ, $likeQ);
  $types .= 'ssssss';
}

if ($filterStatus !== '' && in_array($filterStatus, $allowedStatusDisposisi, true)) {
  $whereClauses[] = "dp.status_disposisi = ?";
  $params[] = $filterStatus;
  $types .= 's';
}

$sqlList = "SELECT dp.id_disposisi, dp.id_dokumen, dm.nama_dokumen, dp.pengirim, dp.penerima,
                   dp.instruksi, dp.tanggal_disposisi, dp.status_disposisi, dp.created_at
            FROM disposisi dp
            LEFT JOIN dokumen_masuk dm ON dm.id_dokumen = dp.id_dokumen";

if (!empty($whereClauses)) {
  $sqlList .= " WHERE " . implode(' AND ', $whereClauses);
}

$sqlList .= " ORDER BY dp.id_disposisi DESC";

$daftarDisposisi = [];
if (!empty($params)) {
  $stmtList = $conn->prepare($sqlList);
  if ($stmtList) {
    $stmtList->bind_param($types, ...$params);
    $stmtList->execute();
    $resList = $stmtList->get_result();
    while ($row = $resList->fetch_assoc()) {
      $daftarDisposisi[] = $row;
    }
    $stmtList->close();
  }
} else {
  $resList = $conn->query($sqlList);
  if ($resList) {
    while ($row = $resList->fetch_assoc()) {
      $daftarDisposisi[] = $row;
    }
  }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Disposisi — Nexus Niaga</title>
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
          <!-- Form Tambah / Edit Disposisi -->
          <?php if (($editData && hasPermission('disposisi', 'edit')) || (!$editData && hasPermission('disposisi', 'add'))): ?>
            <section class="panel-card" aria-label="Form Disposisi">
              <h2 class="panel-title"><?= $editData ? 'Edit Disposisi' : 'Tambah Disposisi' ?></h2>

              <?php if (empty($daftarDokumen)): ?>
                <div class="alert-error">
                  Belum ada data di <strong>Dokumen Masuk</strong>. Silakan input dokumen masuk terlebih dahulu sebelum membuat disposisi.
                </div>
              <?php endif; ?>

              <form method="POST" action="index.php">
                <input type="hidden" name="aksi" value="simpan">
                <input type="hidden" name="id_edit" value="<?= e($editData ? (string) $editData['id_disposisi'] : '') ?>">

                <div class="form-group">
                  <label for="id_disposisi_preview" class="form-label">ID Disposisi (Otomatis)</label>
                  <input
                    type="text"
                    id="id_disposisi_preview"
                    class="form-control"
                    value="<?= e($formIdDisplay) ?>"
                    readonly>
                  <small class="form-help">Format otomatis DIS-3 angka.</small>
                </div>

                <div class="form-group">
                  <label for="id_dokumen" class="form-label">ID Dokumen (Dari Dokumen Masuk)</label>
                  <select id="id_dokumen" name="id_dokumen" class="form-control" required <?= empty($daftarDokumen) ? 'disabled' : '' ?>>
                    <option value="">-- Pilih Dokumen --</option>
                    <?php foreach ($daftarDokumen as $dok): ?>
                      <?php $dokIdVal = (string) $dok['id_dokumen']; ?>
                      <option value="<?= e($dokIdVal) ?>" <?= $formIdDokumen === $dokIdVal ? 'selected' : '' ?>>
                        <?= e($dokIdVal) ?> — <?= e((string) $dok['nama_dokumen']) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="form-group">
                  <label for="pengirim" class="form-label">Pengirim</label>
                  <input
                    type="text"
                    id="pengirim"
                    name="pengirim"
                    class="form-control"
                    placeholder="Contoh: Kajur / Admin"
                    value="<?= e($formPengirim) ?>"
                    required>
                </div>

                <div class="form-group">
                  <label for="penerima" class="form-label">Penerima</label>
                  <input
                    type="text"
                    id="penerima"
                    name="penerima"
                    class="form-control"
                    placeholder="Contoh: Prodi / Pimpinan"
                    value="<?= e($formPenerima) ?>"
                    required>
                </div>

                <div class="form-group">
                  <label for="instruksi" class="form-label">Instruksi / Isi Arahan</label>
                  <textarea
                    id="instruksi"
                    name="instruksi"
                    rows="3"
                    class="form-control"
                    placeholder="Tuliskan instruksi atau isi arahan disposisi..."
                    required><?= e($formInstruksi) ?></textarea>
                </div>

                <div class="form-group">
                  <label for="tanggal_disposisi" class="form-label">Tanggal Disposisi (Otomatis)</label>
                  <input
                    type="date"
                    id="tanggal_disposisi"
                    name="tanggal_disposisi"
                    class="form-control"
                    value="<?= e($formTanggal) ?>"
                    required>
                  <small class="form-help">Terisi otomatis sesuai tanggal hari ini.</small>
                </div>

                <div class="form-group">
                  <label for="status_disposisi" class="form-label">Status Disposisi</label>
                  <select id="status_disposisi" name="status_disposisi" class="form-control" required>
                    <?php foreach ($allowedStatusDisposisi as $opsiStatus): ?>
                      <option value="<?= e($opsiStatus) ?>" <?= $formStatus === $opsiStatus ? 'selected' : '' ?>>
                        <?= e($opsiStatus) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="action-group">
                  <button type="submit" class="btn-primary-solid" <?= empty($daftarDokumen) ? 'disabled' : '' ?>>
                    <?= $editData ? 'Simpan Perubahan' : 'Simpan Disposisi' ?>
                  </button>
                  <?php if ($editData): ?>
                    <a href="index.php" class="btn-secondary-soft">Batal Edit</a>
                  <?php endif; ?>
                </div>
              </form>
            </section>
          <?php endif; ?>

          <!-- Tabel Daftar Disposisi -->
          <section class="panel-card" aria-label="Daftar Disposisi">
            <h2 class="panel-title">Daftar Disposisi (<?= count($daftarDisposisi) ?>)</h2>

            <form method="GET" action="index.php" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:16px;">
              <input
                type="text"
                name="q"
                class="form-control"
                style="flex:1;min-width:180px;"
                placeholder="Cari ID disposisi, ID dokumen, pengirim, penerima, arahan..."
                value="<?= e($filterSearch) ?>">
              <select name="status" class="form-control" style="width:auto;min-width:165px;">
                <option value="">Semua Status</option>
                <?php foreach ($allowedStatusDisposisi as $opsiStatus): ?>
                  <option value="<?= e($opsiStatus) ?>" <?= $filterStatus === $opsiStatus ? 'selected' : '' ?>>
                    <?= e($opsiStatus) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <button type="submit" class="btn-primary-solid">Filter</button>
              <?php if ($filterSearch !== '' || $filterStatus !== ''): ?>
                <a href="index.php" class="btn-secondary-soft">Reset</a>
              <?php endif; ?>
            </form>

            <div class="table-responsive">
              <table class="data-table">
                <thead>
                  <tr>
                    <th>ID Disposisi</th>
                    <th>Dokumen</th>
                    <th>Pengirim &rarr; Penerima</th>
                    <th>Instruksi / Arahan</th>
                    <th>Tanggal</th>
                    <th>Status</th>
                    <th>Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if (empty($daftarDisposisi)): ?>
                    <tr>
                      <td colspan="7" style="text-align:center;color:var(--text-muted);padding:20px;">
                        Belum ada data disposisi yang sesuai.
                      </td>
                    </tr>
                  <?php else: ?>
                    <?php foreach ($daftarDisposisi as $disp): ?>
                      <?php $stVal = (string) $disp['status_disposisi']; ?>
                      <tr>
                        <td><span class="badge-kode"><?= e((string) $disp['id_disposisi']) ?></span></td>
                        <td>
                          <strong><?= e((string) $disp['id_dokumen']) ?></strong>
                          <?php if (!empty($disp['nama_dokumen'])): ?>
                            <br><span style="font-size:12px;color:var(--text-muted);"><?= e((string) $disp['nama_dokumen']) ?></span>
                          <?php endif; ?>
                        </td>
                        <td>
                          <?= e((string) $disp['pengirim']) ?> &rarr; <strong><?= e((string) $disp['penerima']) ?></strong>
                        </td>
                        <td style="max-width:240px;"><?= e((string) $disp['instruksi']) ?></td>
                        <td style="white-space:nowrap;"><?= e((string) $disp['tanggal_disposisi']) ?></td>
                        <td>
                          <span class="<?= e(getStatusDisposisiBadgeClass($stVal)) ?>">
                            <?= e($stVal) ?>
                          </span>
                        </td>
                        <td>
                          <div class="action-group">
                            <?php if (hasPermission('disposisi', 'edit')): ?>
                              <a href="index.php?edit=<?= urlencode((string) $disp['id_disposisi']) ?>" class="btn-action-edit">Edit</a>
                            <?php endif; ?>
                            <?php if (hasPermission('disposisi', 'delete')): ?>
                              <form method="POST" action="index.php" class="form-hapus-disposisi" data-id="<?= e((string) $disp['id_disposisi']) ?>" style="display:inline;">
                                <input type="hidden" name="aksi" value="hapus">
                                <input type="hidden" name="id_disposisi" value="<?= e((string) $disp['id_disposisi']) ?>">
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

  <script>
    document.querySelectorAll('.form-hapus-disposisi').forEach(function(form) {
      form.addEventListener('submit', function(event) {
        const idDisp = form.getAttribute('data-id') || '';
        if (!window.confirm('Yakin ingin menghapus disposisi ' + idDisp + '?')) {
          event.preventDefault();
        }
      });
    });
  </script>
  <script src="../../assets/js/app.js"></script>
</body>

</html>