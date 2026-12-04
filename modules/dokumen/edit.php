<?php
// Lokasi file: modules/dokumen/edit.php
// Halaman khusus Edit Dokumen Masuk berdasarkan parameter ?id=DOK-xxx

require_once __DIR__ . '/../../includes/auth.php';
requireLogin();
requirePermission('dokumen_masuk', 'edit');

$active_menu = 'dokumen_masuk';
$page_title = 'Edit Dokumen Masuk';
$page_subtitle = 'Perbarui Data Dokumen Masuk (DOK-xxx)';

$idDokumen = trim((string) ($_GET['id'] ?? $_POST['id_dokumen'] ?? ''));
if ($idDokumen === '') {
    $_SESSION['flash_error'] = 'ID dokumen tidak ditemukan untuk diedit.';
    header('Location: index.php');
    exit;
}

$allowedStatusDokumen = [
    'Diperiksa',
    'Diproses',
];

$daftarProdi = [
    'D-III Administrasi Bisnis (Ahli Madya / A.Md.A.B)',
    'D-IV Manajemen Pemasaran',
    'D-IV Bahasa Inggris untuk Komunikasi Bisnis dan Profesional',
    'D-IV Bahasa Inggris untuk Industri Pariwisata',
    'D-IV Pengelolaan Arsip dan Rekaman Informasi',
    'D-IV Usaha Perjalanan Wisata',
];

$daftarSemester = [
    'Semester 1',
    'Semester 2',
    'Semester 3',
    'Semester 4',
    'Semester 5',
    'Semester 6',
    'Semester 7',
    'Semester 8',
];

function getHariIndoFromDate(string $tanggal): string
{
    $hariMap = [
        'Sunday'    => 'Minggu',
        'Monday'    => 'Senin',
        'Tuesday'   => 'Selasa',
        'Wednesday' => 'Rabu',
        'Thursday'  => 'Kamis',
        'Friday'    => 'Jumat',
        'Saturday'  => 'Sabtu',
    ];

    $dt = DateTime::createFromFormat('Y-m-d', $tanggal);
    if ($dt && $dt->format('Y-m-d') === $tanggal) {
        return $hariMap[$dt->format('l')] ?? (function_exists('getHariIndonesia') ? getHariIndonesia() : 'Senin');
    }

    return function_exists('getHariIndonesia') ? getHariIndonesia() : $hariMap[date('l')];
}

function buildWewenangGabungan(string $wewenangText, string $prodiDipilih, string $semesterDipilih = ''): string
{
    $parts = [];
    $wewenangClean = trim($wewenangText);
    $prodiClean = trim($prodiDipilih);
    $semesterClean = trim($semesterDipilih);

    if ($wewenangClean !== '') {
        $parts[] = $wewenangClean;
    }

    if ($prodiClean !== '' && strpos($wewenangClean, $prodiClean) === false) {
        $parts[] = 'Prodi: ' . $prodiClean;
    }

    if ($semesterClean !== '' && stripos($wewenangClean, $semesterClean) === false) {
        $parts[] = $semesterClean;
    }

    return implode(' | ', $parts);
}

/**
 * Mengurai string wewenang gabungan menjadi prodi, semester, dan catatan wewenang terpisah
 */
function parseWewenangProdiSemesterEdit(string $wewenang): array
{
    $prodi = '';
    $semester = '';
    $wewenangBersihParts = [];

    $segments = explode(' | ', $wewenang);
    foreach ($segments as $seg) {
        $trimSeg = trim($seg);
        if ($trimSeg === '') {
            continue;
        }

        if (stripos($trimSeg, 'Prodi:') === 0) {
            $valProdi = trim(substr($trimSeg, 6));
            if ($valProdi !== '') {
                $prodi = $valProdi;
            }
            continue;
        }

        if (preg_match('/^Semester\s+\d+$/i', $trimSeg) || in_array(strtolower($trimSeg), ['ganjil', 'genap'], true)) {
            $semester = $trimSeg;
            continue;
        }

        $wewenangBersihParts[] = $trimSeg;
    }

    return [
        'prodi'    => $prodi,
        'semester' => $semester,
        'wewenang' => implode(' | ', $wewenangBersihParts),
    ];
}

function hapusFileDokumenJikaAda(string $fileName, string $uploadDir): void
{
    $cleanName = basename(trim($fileName));
    if ($cleanName === '' || $cleanName === '-' || $cleanName === '.') {
        return;
    }

    $fullPath = rtrim($uploadDir, '/\\') . DIRECTORY_SEPARATOR . $cleanName;
    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}

function handleUploadDokumen(array $fileInput, string $uploadDir, string &$errMsg): ?string
{
    if (!isset($fileInput['error']) || (int) $fileInput['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ((int) $fileInput['error'] !== UPLOAD_ERR_OK) {
        $errMsg = 'Terjadi kesalahan saat mengunggah file dokumen.';
        return null;
    }

    $maxBytes = 10 * 1024 * 1024; // 10 MB
    if ((int) ($fileInput['size'] ?? 0) > $maxBytes) {
        $errMsg = 'Ukuran file dokumen maksimal 10 MB.';
        return null;
    }

    $allowedExt = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'webp', 'txt'];
    $origName = basename((string) ($fileInput['name'] ?? 'dokumen'));
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

    if (!in_array($ext, $allowedExt, true)) {
        $errMsg = 'Format file tidak diizinkan. Gunakan PDF, Word, Excel, PowerPoint, gambar, atau TXT.';
        return null;
    }

    if (!is_dir($uploadDir)) {
        if (!mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
            $errMsg = 'Folder penyimpanan uploads/dokumen tidak dapat dibuat.';
            return null;
        }
    }

    $safeBase = preg_replace('/[^A-Za-z0-9_-]/', '_', pathinfo($origName, PATHINFO_FILENAME));
    $safeBase = trim((string) $safeBase, '_');
    if ($safeBase === '') {
        $safeBase = 'dokumen';
    }

    $newFileName = date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '_' . $safeBase . '.' . $ext;
    $destPath = rtrim($uploadDir, '/\\') . DIRECTORY_SEPARATOR . $newFileName;

    if (!move_uploaded_file((string) $fileInput['tmp_name'], $destPath)) {
        $errMsg = 'Gagal memindahkan file yang diunggah ke folder tujuan.';
        return null;
    }

    return $newFileName;
}

// Ambil data dokumen yang akan diedit
$dokData = null;
$stmtGet = $conn->prepare("SELECT id_dokumen, nama_dokumen, hari, tanggal, waktu, id_kategori,
                               file_dokumen, penerima, wewenang, status_dokumen
                        FROM dokumen_masuk
                        WHERE id_dokumen = ?
                        LIMIT 1");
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

// Ambil daftar kategori dokumen
$daftarKategori = [];
$resKat = $conn->query("SELECT * FROM kategori_dokumen ORDER BY id_kategori ASC");
if ($resKat) {
    while ($rowKat = $resKat->fetch_assoc()) {
        $idKatVal = (string) ($rowKat['id_kategori'] ?? '');
        $labelKat = (string) ($rowKat['nama_kategori'] ?? $rowKat['kategori_dokumen'] ?? $rowKat['nama'] ?? $idKatVal);
        $descKat  = (string) ($rowKat['deskripsi'] ?? '');
        if ($idKatVal !== '') {
            $daftarKategori[] = [
                'id_kategori'    => $idKatVal,
                'label_kategori' => $labelKat,
                'deskripsi'      => $descKat,
            ];
        }
    }
}
$validKategoriIds = array_column($daftarKategori, 'id_kategori');

$uploadDokumenDir = __DIR__ . '/../../uploads/dokumen';
$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['aksi'] ?? '') === 'update') {
    $namaDokumen     = trim((string) ($_POST['nama_dokumen'] ?? ''));
    $tanggalInput    = trim((string) ($_POST['tanggal'] ?? (string) $dokData['tanggal']));
    $waktuInput      = trim((string) ($_POST['waktu'] ?? (string) $dokData['waktu']));
    $idKategori      = trim((string) ($_POST['id_kategori'] ?? ''));
    $penerima        = trim((string) ($_POST['penerima'] ?? ''));
    $prodiDipilih    = trim((string) ($_POST['prodi_terkait'] ?? ''));
    $semesterDipilih = trim((string) ($_POST['semester_terkait'] ?? ''));
    $wewenangRaw     = trim((string) ($_POST['wewenang'] ?? ''));
    $statusDokumen   = trim((string) ($_POST['status_dokumen'] ?? 'Diperiksa'));

    if (!in_array($statusDokumen, $allowedStatusDokumen, true)) {
        $statusDokumen = 'Diperiksa';
    }

    if ($prodiDipilih !== '' && !in_array($prodiDipilih, $daftarProdi, true)) {
        $prodiDipilih = '';
    }

    if ($semesterDipilih !== '' && !in_array($semesterDipilih, $daftarSemester, true)) {
        $semesterDipilih = '';
    }

    $tglObj = DateTime::createFromFormat('Y-m-d', $tanggalInput);
    $tglValid = $tglObj && $tglObj->format('Y-m-d') === $tanggalInput;

    if (preg_match('/^\d{2}:\d{2}$/', $waktuInput)) {
        $waktuInput .= ':00';
    }
    $waktuValid = (bool) preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/', $waktuInput);

    $wewenangFinal = buildWewenangGabungan($wewenangRaw, $prodiDipilih, $semesterDipilih);
    $hariOtomatis  = getHariIndoFromDate($tglValid ? $tanggalInput : (string) $dokData['tanggal']);

    $uploadErr = '';
    $uploadedFileName = handleUploadDokumen($_FILES['file_dokumen'] ?? [], $uploadDokumenDir, $uploadErr);

    if ($namaDokumen === '') {
        $error_msg = 'Nama dokumen wajib diisi.';
    } elseif (!$tglValid) {
        $error_msg = 'Format tanggal dokumen tidak valid.';
    } elseif (!$waktuValid) {
        $error_msg = 'Format waktu dokumen tidak valid.';
    } elseif ($idKategori === '' || !in_array($idKategori, $validKategoriIds, true)) {
        $error_msg = 'Silakan pilih kategori dokumen yang valid dari menu Kategori Dokumen.';
    } elseif ($penerima === '') {
        $error_msg = 'Penerima dokumen wajib diisi.';
    } elseif ($wewenangFinal === '') {
        $error_msg = 'Wewenang, pilihan Program Studi, atau Semester wajib diisi.';
    } elseif ($uploadErr !== '') {
        $error_msg = $uploadErr;
    } else {
        $existingFile = (string) ($dokData['file_dokumen'] ?? '-');
        $finalFileName = $uploadedFileName !== null
            ? $uploadedFileName
            : ($existingFile !== '' ? $existingFile : '-');

        $upd = $conn->prepare("UPDATE dokumen_masuk
                              SET nama_dokumen = ?, hari = ?, tanggal = ?, waktu = ?, id_kategori = ?,
                                  file_dokumen = ?, penerima = ?, wewenang = ?, status_dokumen = ?
                              WHERE id_dokumen = ?");
        if ($upd) {
            $upd->bind_param(
                'ssssssssss',
                $namaDokumen,
                $hariOtomatis,
                $tanggalInput,
                $waktuInput,
                $idKategori,
                $finalFileName,
                $penerima,
                $wewenangFinal,
                $statusDokumen,
                $idDokumen
            );

            if ($upd->execute()) {
                if ($uploadedFileName !== null && $existingFile !== $uploadedFileName) {
                    hapusFileDokumenJikaAda($existingFile, $uploadDokumenDir);
                }
                $_SESSION['flash_success'] = 'Dokumen masuk ' . $idDokumen . ' berhasil diperbarui.';
                header('Location: index.php');
                exit;
            } else {
                if ($uploadedFileName !== null) {
                    hapusFileDokumenJikaAda($uploadedFileName, $uploadDokumenDir);
                }
                $error_msg = 'Gagal memperbarui data dokumen masuk.';
            }
            $upd->close();
        } else {
            $error_msg = 'Gagal menyiapkan query update dokumen masuk.';
        }
    }
}

$parsedExisting = parseWewenangProdiSemesterEdit((string) ($dokData['wewenang'] ?? ''));

$formNamaDokumen = (string) ($_POST['nama_dokumen'] ?? $dokData['nama_dokumen']);
$formTanggal     = (string) ($_POST['tanggal'] ?? $dokData['tanggal']);
$formWaktu       = (string) ($_POST['waktu'] ?? $dokData['waktu']);
$formHariDisplay = getHariIndoFromDate($formTanggal);
$formIdKategori  = (string) ($_POST['id_kategori'] ?? $dokData['id_kategori']);
$formProdi       = (string) ($_POST['prodi_terkait'] ?? $parsedExisting['prodi']);
$formSemester    = (string) ($_POST['semester_terkait'] ?? $parsedExisting['semester']);
$formPenerima    = (string) ($_POST['penerima'] ?? $dokData['penerima']);
$formWewenang    = (string) ($_POST['wewenang'] ?? $parsedExisting['wewenang']);
$formStatusDok   = (string) ($_POST['status_dokumen'] ?? $dokData['status_dokumen']);
$formFileDokumen = (string) ($dokData['file_dokumen'] ?? '-');
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Dokumen Masuk — Nexus Niaga</title>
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

                <section class="panel-card" aria-label="Form Edit Dokumen Masuk" style="max-width:720px;">
                    <h2 class="panel-title">Edit Dokumen Masuk (<?= e($idDokumen) ?>)</h2>

                    <form method="POST" action="edit.php?id=<?= urlencode($idDokumen) ?>" enctype="multipart/form-data">
                        <input type="hidden" name="aksi" value="update">
                        <input type="hidden" name="id_dokumen" value="<?= e($idDokumen) ?>">

                        <div class="form-group">
                            <label for="id_dokumen_display" class="form-label">ID Dokumen Masuk</label>
                            <input
                                type="text"
                                id="id_dokumen_display"
                                class="form-control"
                                value="<?= e($idDokumen) ?>"
                                readonly>
                        </div>

                        <div class="form-group">
                            <label for="nama_dokumen" class="form-label">Nama Dokumen</label>
                            <input
                                type="text"
                                id="nama_dokumen"
                                name="nama_dokumen"
                                class="form-control"
                                value="<?= e($formNamaDokumen) ?>"
                                required>
                        </div>

                        <div class="form-group">
                            <label for="hari_display" class="form-label">Hari (Otomatis)</label>
                            <input
                                type="text"
                                id="hari_display"
                                class="form-control"
                                value="<?= e($formHariDisplay) ?>"
                                readonly>
                        </div>

                        <div class="form-group">
                            <label for="tanggal" class="form-label">Tanggal</label>
                            <input
                                type="date"
                                id="tanggal"
                                name="tanggal"
                                class="form-control"
                                value="<?= e($formTanggal) ?>"
                                required>
                        </div>

                        <div class="form-group">
                            <label for="waktu" class="form-label">Waktu</label>
                            <input
                                type="time"
                                id="waktu"
                                name="waktu"
                                step="1"
                                class="form-control"
                                value="<?= e($formWaktu) ?>"
                                required>
                        </div>

                        <div class="form-group">
                            <label for="id_kategori" class="form-label">Kategori Dokumen</label>
                            <select id="id_kategori" name="id_kategori" class="form-control" required>
                                <option value="">-- Pilih Kategori Dokumen --</option>
                                <?php foreach ($daftarKategori as $kat): ?>
                                    <?php $katIdVal = (string) $kat['id_kategori']; ?>
                                    <option value="<?= e($katIdVal) ?>" <?= $formIdKategori === $katIdVal ? 'selected' : '' ?>>
                                        <?= e($katIdVal) ?> — <?= e((string) $kat['label_kategori']) ?>
                                        <?= $kat['deskripsi'] !== '' ? ' (' . e((string) $kat['deskripsi']) . ')' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="prodi_terkait" class="form-label">Program Studi (6 Prodi)</label>
                            <select id="prodi_terkait" name="prodi_terkait" class="form-control">
                                <option value="">-- Pilih Program Studi Terkait --</option>
                                <?php foreach ($daftarProdi as $prodi): ?>
                                    <option value="<?= e($prodi) ?>" <?= $formProdi === $prodi ? 'selected' : '' ?>>
                                        <?= e($prodi) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="form-help">Akan digabungkan otomatis ke keterangan wewenang jika dipilih.</small>
                        </div>

                        <div class="form-group">
                            <label for="semester_terkait" class="form-label">Semester</label>
                            <select id="semester_terkait" name="semester_terkait" class="form-control">
                                <option value="">-- Pilih Semester --</option>
                                <?php foreach ($daftarSemester as $smt): ?>
                                    <option value="<?= e($smt) ?>" <?= $formSemester === $smt ? 'selected' : '' ?>>
                                        <?= e($smt) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="form-help">Akan digabungkan otomatis ke keterangan wewenang jika dipilih.</small>
                        </div>

                        <div class="form-group">
                            <label for="file_dokumen" class="form-label">File Dokumen</label>
                            <input
                                type="file"
                                id="file_dokumen"
                                name="file_dokumen"
                                class="form-control">
                            <?php if ($formFileDokumen !== '' && $formFileDokumen !== '-'): ?>
                                <small class="form-help">
                                    File saat ini (kosongkan jika tidak ingin mengganti):
                                    <a href="../../uploads/dokumen/<?= rawurlencode(basename($formFileDokumen)) ?>" target="_blank" rel="noopener noreferrer">
                                        <?= e(basename($formFileDokumen)) ?>
                                    </a>
                                </small>
                            <?php endif; ?>
                        </div>

                        <div class="form-group">
                            <label for="penerima" class="form-label">Penerima</label>
                            <input
                                type="text"
                                id="penerima"
                                name="penerima"
                                class="form-control"
                                value="<?= e($formPenerima) ?>"
                                required>
                        </div>

                        <div class="form-group">
                            <label for="wewenang" class="form-label">Wewenang</label>
                            <textarea
                                id="wewenang"
                                name="wewenang"
                                rows="3"
                                class="form-control"
                                required><?= e($formWewenang) ?></textarea>
                        </div>

                        <div class="form-group">
                            <label for="status_dokumen" class="form-label">Status Dokumen</label>
                            <select id="status_dokumen" name="status_dokumen" class="form-control" required>
                                <?php foreach ($allowedStatusDokumen as $opsiStatus): ?>
                                    <option value="<?= e($opsiStatus) ?>" <?= $formStatusDok === $opsiStatus ? 'selected' : '' ?>>
                                        <?= e($opsiStatus) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="action-group">
                            <button type="submit" class="btn-primary-solid">Simpan Perubahan</button>
                            <a href="index.php" class="btn-secondary-soft">Kembali ke Daftar</a>
                        </div>
                    </form>
                </section>
            </main>
        </div>
    </div>

    <script>
        (function() {
            const tanggalInput = document.getElementById('tanggal');
            const hariDisplay = document.getElementById('hari_display');
            const namaHari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

            if (tanggalInput && hariDisplay) {
                tanggalInput.addEventListener('change', function() {
                    if (!tanggalInput.value) return;
                    const parts = tanggalInput.value.split('-');
                    if (parts.length === 3) {
                        const dt = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
                        if (!Number.isNaN(dt.getTime())) {
                            hariDisplay.value = namaHari[dt.getDay()] || hariDisplay.value;
                        }
                    }
                });
            }
        })();
    </script>
    <script src="../../assets/js/app.js"></script>
</body>

</html>