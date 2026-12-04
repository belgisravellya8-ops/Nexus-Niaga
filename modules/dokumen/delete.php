<?php
// Lokasi file: modules/dokumen/delete.php
// Halaman khusus konfirmasi & proses Hapus Dokumen Masuk berdasarkan parameter ?id=DOK-xxx

require_once __DIR__ . '/../../includes/auth.php';
requireLogin();
requirePermission('dokumen_masuk', 'delete');

$active_menu = 'dokumen_masuk';
$page_title = 'Hapus Dokumen Masuk';
$page_subtitle = 'Konfirmasi Penghapusan Data Dokumen Masuk';

$idDokumen = trim((string) ($_GET['id'] ?? $_POST['id_dokumen'] ?? ''));
if ($idDokumen === '') {
    $_SESSION['flash_error'] = 'ID dokumen tidak ditemukan untuk dihapus.';
    header('Location: index.php');
    exit;
}

function parseMetaHapus(string $wewenang): array
{
    $prodi = '-';
    $semester = '-';

    foreach (explode(' | ', $wewenang) as $seg) {
        $trimSeg = trim($seg);
        if ($trimSeg === '') {
            continue;
        }
        if (stripos($trimSeg, 'Prodi:') === 0) {
            $val = trim(substr($trimSeg, 6));
            if ($val !== '') {
                $prodi = $val;
            }
        } elseif (preg_match('/^Semester\s+\d+$/i', $trimSeg) || in_array(strtolower($trimSeg), ['ganjil', 'genap'], true)) {
            $semester = $trimSeg;
        }
    }

    return ['prodi' => $prodi, 'semester' => $semester];
}

$stmtGet = $conn->prepare("SELECT id_dokumen, nama_dokumen, hari, tanggal, waktu, id_kategori,
                               file_dokumen, penerima, wewenang, status_dokumen
                        FROM dokumen_masuk
                        WHERE id_dokumen = ?
                        LIMIT 1");
$dokData = null;
if ($stmtGet) {
    $stmtGet->bind_param('s', $idDokumen);
    $stmtGet->execute();
    $resGet = $stmtGet->get_result();
    $dokData = $resGet ? $resGet->fetch_assoc() : null;
    $stmtGet->close();
}

if (!$dokData) {
    $_SESSION['flash_error'] = 'Data dokumen masuk ' . $idDokumen . ' tidak ditemukan.';
    header('Location: index.php');
    exit;
}

$metaHapus = parseMetaHapus((string) ($dokData['wewenang'] ?? ''));
$uploadDokumenDir = __DIR__ . '/../../uploads/dokumen';
$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['aksi'] ?? '') === 'konfirmasi_hapus') {
    $fileLama = (string) ($dokData['file_dokumen'] ?? '');

    $del = $conn->prepare("DELETE FROM dokumen_masuk WHERE id_dokumen = ?");
    if ($del) {
        $del->bind_param('s', $idDokumen);
        if ($del->execute()) {
            if ($del->affected_rows > 0) {
                $cleanName = basename(trim($fileLama));
                if ($cleanName !== '' && $cleanName !== '-' && $cleanName !== '.') {
                    $fullPath = $uploadDokumenDir . DIRECTORY_SEPARATOR . $cleanName;
                    if (is_file($fullPath)) {
                        @unlink($fullPath);
                    }
                }
                $_SESSION['flash_success'] = 'Dokumen masuk ' . $idDokumen . ' berhasil dihapus.';
                header('Location: index.php');
                exit;
            } else {
                $error_msg = 'Data dokumen tidak ditemukan saat proses penghapusan.';
            }
        } else {
            $error_msg = 'Gagal menghapus dokumen masuk (pastikan data tidak sedang terhubung dengan disposisi).';
        }
        $del->close();
    } else {
        $error_msg = 'Gagal menyiapkan query hapus dokumen masuk.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hapus Dokumen Masuk — Nexus Niaga</title>
    <link rel="stylesheet" href="../../assets/css/style.css?v=3">
</head>

<body>
    <div class="app-wrapper">
        <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>

        <div class="main-container">
            <?php require_once __DIR__ . '/../../includes/topbar.php'; ?>

            <main class="content-area">
                <?php if ($error_msg !== ''): ?>
                    <div class="alert-error" role="alert"><?= e($error_msg) ?></div>
                <?php endif; ?>

                <section class="panel-card" aria-label="Konfirmasi Hapus Dokumen Masuk" style="max-width:600px;">
                    <h2 class="panel-title">Konfirmasi Hapus Dokumen Masuk</h2>

                    <div class="alert-error" style="margin-bottom:18px;">
                        Apakah Anda yakin ingin menghapus dokumen berikut secara permanen? Tindakan ini tidak dapat dibatalkan.
                    </div>

                    <div style="margin-bottom:20px;font-size:14px;line-height:1.7;">
                        <div><strong>ID Dokumen:</strong> <?= e((string) $dokData['id_dokumen']) ?></div>
                        <div><strong>Nama Dokumen:</strong> <?= e((string) $dokData['nama_dokumen']) ?></div>
                        <div><strong>Waktu Masuk:</strong> <?= e((string) $dokData['hari']) ?>, <?= e((string) $dokData['tanggal']) ?> (<?= e((string) $dokData['waktu']) ?>)</div>
                        <div><strong>Kategori:</strong> <?= e((string) $dokData['id_kategori']) ?></div>
                        <div><strong>Prodi:</strong> <?= e($metaHapus['prodi']) ?></div>
                        <div><strong>Semester:</strong> <?= e($metaHapus['semester']) ?></div>
                        <div><strong>Penerima:</strong> <?= e((string) $dokData['penerima']) ?></div>
                        <div><strong>Status:</strong> <?= e((string) $dokData['status_dokumen']) ?></div>
                    </div>

                    <form method="POST" action="delete.php?id=<?= urlencode($idDokumen) ?>">
                        <input type="hidden" name="aksi" value="konfirmasi_hapus">
                        <input type="hidden" name="id_dokumen" value="<?= e($idDokumen) ?>">

                        <div class="action-group">
                            <button type="submit" class="btn-action-delete" style="padding:10px 18px;font-size:13px;">Ya, Hapus Dokumen</button>
                            <a href="index.php" class="btn-secondary-soft">Batal &amp; Kembali</a>
                        </div>
                    </form>
                </section>
            </main>
        </div>
    </div>

    <script src="../../assets/js/app.js"></script>
</body>

</html>