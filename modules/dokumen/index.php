<?php
// Lokasi file: modules/dokumen/index.php
// Halaman utama Dokumen Masuk: Daftar data, filter/pencarian, ekspor, dan form tambah (Create)

require_once __DIR__ . '/../../includes/auth.php';
requireLogin();
requirePermission('dokumen_masuk', 'view');

$active_menu = 'dokumen_masuk';
$page_title = 'Dokumen Masuk';
$page_subtitle = 'Kelola ID Dokumen (DOK-xxx), Kategori, 6 Prodi, Semester, File, dan Status Dokumen';

$success_msg = '';
$error_msg = '';

if (!empty($_SESSION['flash_success'])) {
    $success_msg = (string) $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}

if (!empty($_SESSION['flash_error'])) {
    $error_msg = (string) $_SESSION['flash_error'];
    unset($_SESSION['flash_error']);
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

function getStatusDokumenBadgeClass(string $status): string
{
    return $status === 'Diproses'
        ? 'badge-status status-diproses'
        : 'badge-status status-diperiksa';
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
function parseWewenangProdiSemester(string $wewenang): array
{
    $prodi = '-';
    $semester = '-';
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

    $wewenangBersih = implode(' | ', $wewenangBersihParts);

    return [
        'prodi'    => $prodi,
        'semester' => $semester,
        'wewenang' => $wewenangBersih !== '' ? $wewenangBersih : '-',
    ];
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

// Ambil daftar kategori dokumen untuk dropdown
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
$kategoriLabelMap = [];
foreach ($daftarKategori as $katItem) {
    $kategoriLabelMap[$katItem['id_kategori']] = $katItem['label_kategori'];
}

// Ambil daftar tahun unik dari kolom tanggal dokumen_masuk
$daftarTahun = [];
$resTahun = $conn->query("SELECT DISTINCT YEAR(tanggal) AS tahun FROM dokumen_masuk WHERE tanggal IS NOT NULL ORDER BY tahun DESC");
if ($resTahun) {
    while ($rowThn = $resTahun->fetch_assoc()) {
        $thnVal = (string) ($rowThn['tahun'] ?? '');
        if (preg_match('/^\d{4}$/', $thnVal)) {
            $daftarTahun[] = $thnVal;
        }
    }
}
$tahunSekarang = date('Y');
if (!in_array($tahunSekarang, $daftarTahun, true)) {
    array_unshift($daftarTahun, $tahunSekarang);
}

$uploadDokumenDir = __DIR__ . '/../../uploads/dokumen';

// Proses Tambah Dokumen Masuk Baru (CREATE)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['aksi'] ?? '') === 'tambah') {
    requirePermission('dokumen_masuk', 'add');

    $namaDokumen     = trim((string) ($_POST['nama_dokumen'] ?? ''));
    $tanggalInput    = trim((string) ($_POST['tanggal'] ?? date('Y-m-d')));
    $waktuInput      = trim((string) ($_POST['waktu'] ?? date('H:i:s')));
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
    $hariOtomatis  = getHariIndoFromDate($tglValid ? $tanggalInput : date('Y-m-d'));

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
        $userIdInput = (int) ($_SESSION['user_id'] ?? 0);
        $kodeBaru = generateKodeOtomatis($conn, 'dokumen_masuk', 'id_dokumen', 'DOK-');
        $finalFileName = $uploadedFileName !== null ? $uploadedFileName : '-';

        $ins = $conn->prepare("INSERT INTO dokumen_masuk
                              (id_dokumen, nama_dokumen, hari, tanggal, waktu, id_kategori,
                               file_dokumen, penerima, wewenang, status_dokumen, id_user_input)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($ins) {
            $ins->bind_param(
                'ssssssssssi',
                $kodeBaru,
                $namaDokumen,
                $hariOtomatis,
                $tanggalInput,
                $waktuInput,
                $idKategori,
                $finalFileName,
                $penerima,
                $wewenangFinal,
                $statusDokumen,
                $userIdInput
            );

            if ($ins->execute()) {
                $success_msg = 'Dokumen masuk baru ' . $kodeBaru . ' berhasil ditambahkan.';
            } else {
                if ($uploadedFileName !== null) {
                    $tempPath = $uploadDokumenDir . DIRECTORY_SEPARATOR . basename($uploadedFileName);
                    if (is_file($tempPath)) {
                        @unlink($tempPath);
                    }
                }
                $error_msg = 'Gagal menambahkan dokumen masuk baru.';
            }
            $ins->close();
        } else {
            $error_msg = 'Gagal menyiapkan query tambah dokumen masuk.';
        }
    }
}

$nextKodePreview = generateKodeOtomatis($conn, 'dokumen_masuk', 'id_dokumen', 'DOK-');
$tanggalDefault  = date('Y-m-d');
$hariDefault     = getHariIndoFromDate($tanggalDefault);

// Filter pencarian, kategori, prodi, semester, tahun & status
$filterSearch   = trim((string) ($_GET['q'] ?? ''));
$filterKategori = trim((string) ($_GET['kategori'] ?? ''));
$filterProdi    = trim((string) ($_GET['prodi'] ?? ''));
$filterSemester = trim((string) ($_GET['semester'] ?? ''));
$filterTahun    = trim((string) ($_GET['tahun'] ?? ''));
$filterStatus   = trim((string) ($_GET['status'] ?? ''));

$whereClauses = [];
$params = [];
$types = '';

if ($filterSearch !== '') {
    $whereClauses[] = "(id_dokumen LIKE ? OR nama_dokumen LIKE ? OR penerima LIKE ? OR wewenang LIKE ? OR id_kategori LIKE ?)";
    $likeQ = '%' . $filterSearch . '%';
    array_push($params, $likeQ, $likeQ, $likeQ, $likeQ, $likeQ);
    $types .= 'sssss';
}

if ($filterKategori !== '') {
    $matchedIds = [];
    foreach ($daftarKategori as $katItem) {
        if (
            strcasecmp($katItem['id_kategori'], $filterKategori) === 0 ||
            strcasecmp($katItem['label_kategori'], $filterKategori) === 0
        ) {
            $matchedIds[] = $katItem['id_kategori'];
        }
    }
    if (!empty($matchedIds)) {
        $placeholders = implode(',', array_fill(0, count($matchedIds), '?'));
        $whereClauses[] = "id_kategori IN ($placeholders)";
        foreach ($matchedIds as $mId) {
            $params[] = $mId;
            $types .= 's';
        }
    } else {
        $whereClauses[] = "(id_kategori = ? OR wewenang LIKE ?)";
        $params[] = $filterKategori;
        $params[] = '%' . $filterKategori . '%';
        $types .= 'ss';
    }
}

if ($filterProdi !== '' && in_array($filterProdi, $daftarProdi, true)) {
    $whereClauses[] = "wewenang LIKE ?";
    $params[] = '%' . $filterProdi . '%';
    $types .= 's';
}

if ($filterSemester !== '' && in_array($filterSemester, $daftarSemester, true)) {
    $whereClauses[] = "wewenang LIKE ?";
    $params[] = '%' . $filterSemester . '%';
    $types .= 's';
}

if ($filterTahun !== '' && preg_match('/^\d{4}$/', $filterTahun)) {
    $whereClauses[] = "YEAR(tanggal) = ?";
    $params[] = (int) $filterTahun;
    $types .= 'i';
}

if ($filterStatus !== '' && in_array($filterStatus, $allowedStatusDokumen, true)) {
    $whereClauses[] = "status_dokumen = ?";
    $params[] = $filterStatus;
    $types .= 's';
}

$sqlList = "SELECT id_dokumen, nama_dokumen, hari, tanggal, waktu, id_kategori,
                   file_dokumen, penerima, wewenang, status_dokumen, created_at
            FROM dokumen_masuk";

if (!empty($whereClauses)) {
    $sqlList .= " WHERE " . implode(' AND ', $whereClauses);
}

$sqlList .= " ORDER BY id_dokumen DESC";

$daftarDokumenMasuk = [];
if (!empty($params)) {
    $stmtList = $conn->prepare($sqlList);
    if ($stmtList) {
        $stmtList->bind_param($types, ...$params);
        $stmtList->execute();
        $resList = $stmtList->get_result();
        while ($row = $resList->fetch_assoc()) {
            $daftarDokumenMasuk[] = $row;
        }
        $stmtList->close();
    }
} else {
    $resList = $conn->query($sqlList);
    if ($resList) {
        while ($row = $resList->fetch_assoc()) {
            $daftarDokumenMasuk[] = $row;
        }
    }
}

$exportBaseParams = array_filter([
    'q'        => $filterSearch,
    'kategori' => $filterKategori,
    'prodi'    => $filterProdi,
    'semester' => $filterSemester,
    'tahun'    => $filterTahun,
    'status'   => $filterStatus,
], static fn($v) => $v !== '');

$buildExportUrl = static function (string $fmt) use ($exportBaseParams): string {
    return 'export.php?' . http_build_query(array_merge(['format' => $fmt], $exportBaseParams));
};

$hasActiveFilter = !empty($exportBaseParams);
$canAddDokumen = hasPermission('dokumen_masuk', 'add');
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dokumen Masuk — Nexus Niaga</title>
    <link rel="stylesheet" href="../../assets/css/style.css?v=4">
    <style>
        .dok-toolbar-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 16px;
        }

        .dok-export-bar {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }

        .dok-export-btn {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 7px 12px;
            border-radius: 8px;
            border: 1px solid var(--border-soft, #e5d8ec);
            background: #ffffff;
            color: var(--primary-dark, #461257);
            font-size: 12.5px;
            font-weight: 600;
            text-decoration: none;
            white-space: nowrap;
            cursor: pointer;
            transition: background 0.15s ease, border-color 0.15s ease;
        }

        .dok-export-btn:hover {
            background: #f6eef9;
            border-color: var(--primary, #5b1b6d);
        }

        .dok-filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(165px, 1fr));
            gap: 10px;
            align-items: center;
            margin-bottom: 16px;
        }

        .dok-filter-search {
            grid-column: span 2;
        }

        .dok-filter-actions {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .dok-row-actions {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            flex-wrap: nowrap;
            white-space: nowrap;
        }

        .dok-row-actions .btn-action-edit,
        .dok-row-actions .btn-action-delete {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            white-space: nowrap;
            cursor: pointer;
            line-height: 1.25;
        }

        .dok-dropdown-menu {
            position: fixed;
            z-index: 9999;
            min-width: 132px;
            background: #ffffff;
            border: 1px solid #dcc5e6;
            border-radius: 10px;
            box-shadow: 0 10px 26px rgba(54, 13, 68, 0.16);
            padding: 6px;
            display: none;
            flex-direction: column;
            gap: 3px;
        }

        .dok-dropdown-menu.is-open {
            display: flex;
        }

        .dok-dropdown-item {
            display: block;
            padding: 7px 11px;
            border-radius: 7px;
            color: var(--text-main, #2c1634);
            text-decoration: none;
            white-space: nowrap;
        }

        .dok-dropdown-item:hover {
            background: #f5ebf8;
            color: var(--primary-dark, #461257);
        }

        @media (max-width: 768px) {
            .dok-filter-search {
                grid-column: span 1;
            }
        }
    </style>
</head>

<body>
    <div class="app-wrapper">
        <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>

        <div class="main-container">
            <?php require_once __DIR__ . '/../../includes/topbar.php'; ?>

            <main class="content-area">
                <?php if ($success_msg !== ''): ?>
                    <div class="alert-success" role="alert"><?= $success_msg ?></div>
                <?php endif; ?>

                <?php if ($error_msg !== ''): ?>
                    <div class="alert-error" role="alert"><?= e($error_msg) ?></div>
                <?php endif; ?>

                <div class="<?= $canAddDokumen ? 'grid-2-col' : '' ?>">
                    <!-- Form Tambah Dokumen Masuk -->
                    <?php if ($canAddDokumen): ?>
                        <section class="panel-card" aria-label="Form Tambah Dokumen Masuk">
                            <h2 class="panel-title">Tambah Dokumen Masuk</h2>

                            <form method="POST" action="index.php" enctype="multipart/form-data">
                                <input type="hidden" name="aksi" value="tambah">

                                <div class="form-group">
                                    <label for="id_dokumen_preview" class="form-label">ID Dokumen Masuk (Otomatis)</label>
                                    <input
                                        type="text"
                                        id="id_dokumen_preview"
                                        class="form-control"
                                        value="<?= e($nextKodePreview) ?>"
                                        readonly>
                                    <small class="form-help">Format otomatis DOK-3 digit.</small>
                                </div>

                                <div class="form-group">
                                    <label for="nama_dokumen" class="form-label">Nama Dokumen</label>
                                    <input
                                        type="text"
                                        id="nama_dokumen"
                                        name="nama_dokumen"
                                        class="form-control"
                                        placeholder="Contoh: Surat Undangan Rapat Kurikulum"
                                        required>
                                </div>

                                <div class="form-group">
                                    <label for="hari_display" class="form-label">Hari (Otomatis)</label>
                                    <input
                                        type="text"
                                        id="hari_display"
                                        class="form-control"
                                        value="<?= e($hariDefault) ?>"
                                        readonly>
                                </div>

                                <div class="form-group">
                                    <label for="tanggal" class="form-label">Tanggal (Otomatis)</label>
                                    <input
                                        type="date"
                                        id="tanggal"
                                        name="tanggal"
                                        class="form-control"
                                        value="<?= e($tanggalDefault) ?>"
                                        required>
                                </div>

                                <div class="form-group">
                                    <label for="waktu" class="form-label">Waktu (Otomatis)</label>
                                    <input
                                        type="time"
                                        id="waktu"
                                        name="waktu"
                                        step="1"
                                        class="form-control"
                                        value="<?= e(date('H:i:s')) ?>"
                                        required>
                                </div>

                                <div class="form-group">
                                    <label for="id_kategori" class="form-label">Kategori Dokumen</label>
                                    <select id="id_kategori" name="id_kategori" class="form-control" required>
                                        <option value="">-- Pilih Kategori Dokumen --</option>
                                        <?php foreach ($daftarKategori as $kat): ?>
                                            <?php $katIdVal = (string) $kat['id_kategori']; ?>
                                            <option value="<?= e($katIdVal) ?>">
                                                <?= e($katIdVal) ?> — <?= e((string) $kat['label_kategori']) ?>
                                                <?= $kat['deskripsi'] !== '' ? ' (' . e((string) $kat['deskripsi']) . ')' : '' ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php if (empty($daftarKategori)): ?>
                                        <small class="form-help">Belum ada data pada menu Kategori Dokumen.</small>
                                    <?php endif; ?>
                                </div>

                                <div class="form-group">
                                    <label for="prodi_terkait" class="form-label">Program Studi (6 Prodi)</label>
                                    <select id="prodi_terkait" name="prodi_terkait" class="form-control">
                                        <option value="">-- Pilih Program Studi Terkait --</option>
                                        <?php foreach ($daftarProdi as $prodi): ?>
                                            <option value="<?= e($prodi) ?>"><?= e($prodi) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <small class="form-help">Akan ditampilkan di kolom Prodi pada tabel.</small>
                                </div>

                                <div class="form-group">
                                    <label for="semester_terkait" class="form-label">Semester</label>
                                    <select id="semester_terkait" name="semester_terkait" class="form-control">
                                        <option value="">-- Pilih Semester --</option>
                                        <?php foreach ($daftarSemester as $smt): ?>
                                            <option value="<?= e($smt) ?>"><?= e($smt) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <small class="form-help">Akan ditampilkan di kolom Semester pada tabel.</small>
                                </div>

                                <div class="form-group">
                                    <label for="file_dokumen" class="form-label">File Dokumen</label>
                                    <input
                                        type="file"
                                        id="file_dokumen"
                                        name="file_dokumen"
                                        class="form-control">
                                </div>

                                <div class="form-group">
                                    <label for="penerima" class="form-label">Penerima</label>
                                    <input
                                        type="text"
                                        id="penerima"
                                        name="penerima"
                                        class="form-control"
                                        placeholder="Contoh: Kajur / Prodi / Pimpinan"
                                        required>
                                </div>

                                <div class="form-group">
                                    <label for="wewenang" class="form-label">Wewenang</label>
                                    <textarea
                                        id="wewenang"
                                        name="wewenang"
                                        rows="3"
                                        class="form-control"
                                        placeholder="Tuliskan wewenang atau catatan tindak lanjut dokumen..."
                                        required></textarea>
                                </div>

                                <div class="form-group">
                                    <label for="status_dokumen" class="form-label">Status Dokumen</label>
                                    <select id="status_dokumen" name="status_dokumen" class="form-control" required>
                                        <?php foreach ($allowedStatusDokumen as $opsiStatus): ?>
                                            <option value="<?= e($opsiStatus) ?>"><?= e($opsiStatus) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="action-group">
                                    <button type="submit" class="btn-primary-solid">Simpan Dokumen</button>
                                </div>
                            </form>
                        </section>
                    <?php endif; ?>

                    <!-- Tabel Daftar Dokumen Masuk -->
                    <section class="panel-card" aria-label="Daftar Dokumen Masuk" <?= !$canAddDokumen ? 'style="grid-column: 1 / -1; width: 100%;"' : '' ?>>
                        <div class="dok-toolbar-top">
                            <h2 class="panel-title" style="margin-bottom:0;">Daftar Dokumen Masuk (<?= count($daftarDokumenMasuk) ?>)</h2>

                            <div class="dok-export-bar" aria-label="Opsi Unduh dan Cetak">
                                <a href="<?= e($buildExportUrl('print')) ?>" target="_blank" rel="noopener noreferrer" class="dok-export-btn">
                                    &#128424; Print
                                </a>
                                <a href="<?= e($buildExportUrl('pdf')) ?>" target="_blank" rel="noopener noreferrer" class="dok-export-btn">
                                    PDF
                                </a>
                                <a href="<?= e($buildExportUrl('word')) ?>" class="dok-export-btn">
                                    Word
                                </a>
                                <a href="<?= e($buildExportUrl('excel')) ?>" class="dok-export-btn">
                                    Excel
                                </a>
                                <a href="<?= e($buildExportUrl('csv')) ?>" class="dok-export-btn">
                                    CSV
                                </a>
                            </div>
                        </div>

                        <form method="GET" action="index.php" class="dok-filter-grid">
                            <input
                                type="text"
                                name="q"
                                class="form-control dok-filter-search"
                                placeholder="Cari ID dokumen, nama dokumen, prodi, semester, penerima..."
                                value="<?= e($filterSearch) ?>">

                            <select name="kategori" class="form-control">
                                <option value="">Semua Kategori</option>
                                <?php foreach ($daftarKategori as $katFilter): ?>
                                    <option value="<?= e($katFilter['id_kategori']) ?>" <?= $filterKategori === $katFilter['id_kategori'] ? 'selected' : '' ?>>
                                        <?= e($katFilter['label_kategori']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <select name="prodi" class="form-control">
                                <option value="">Semua Prodi</option>
                                <?php foreach ($daftarProdi as $prodiFilter): ?>
                                    <option value="<?= e($prodiFilter) ?>" <?= $filterProdi === $prodiFilter ? 'selected' : '' ?>>
                                        <?= e($prodiFilter) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <select name="semester" class="form-control">
                                <option value="">Semua Semester</option>
                                <?php foreach ($daftarSemester as $smtFilter): ?>
                                    <option value="<?= e($smtFilter) ?>" <?= $filterSemester === $smtFilter ? 'selected' : '' ?>>
                                        <?= e($smtFilter) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <select name="tahun" class="form-control">
                                <option value="">Semua Tahun</option>
                                <?php foreach ($daftarTahun as $thnOpt): ?>
                                    <option value="<?= e($thnOpt) ?>" <?= $filterTahun === $thnOpt ? 'selected' : '' ?>>
                                        <?= e($thnOpt) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <select name="status" class="form-control">
                                <option value="">Semua Status</option>
                                <?php foreach ($allowedStatusDokumen as $opsiStatus): ?>
                                    <option value="<?= e($opsiStatus) ?>" <?= $filterStatus === $opsiStatus ? 'selected' : '' ?>>
                                        <?= e($opsiStatus) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <div class="dok-filter-actions">
                                <button type="submit" class="btn-primary-solid">Filter</button>
                                <?php if ($hasActiveFilter): ?>
                                    <a href="index.php" class="btn-secondary-soft">Reset</a>
                                <?php endif; ?>
                            </div>
                        </form>

                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>ID Dokumen</th>
                                        <th>Nama Dokumen</th>
                                        <th>Hari, Tanggal &amp; Waktu</th>
                                        <th>Kategori</th>
                                        <th>Prodi</th>
                                        <th>Semester</th>
                                        <th>File</th>
                                        <th>Penerima &amp; Wewenang</th>
                                        <th>Status</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($daftarDokumenMasuk)): ?>
                                        <tr>
                                            <td colspan="10" style="text-align:center;color:var(--text-muted);padding:20px;">
                                                Belum ada data dokumen masuk yang sesuai.
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($daftarDokumenMasuk as $dok): ?>
                                            <?php
                                            $idDokVal   = (string) $dok['id_dokumen'];
                                            $idDokEnc   = urlencode($idDokVal);
                                            $katIdRow   = (string) $dok['id_kategori'];
                                            $katNamaRow = $kategoriLabelMap[$katIdRow] ?? $katIdRow;
                                            $stDokVal   = (string) $dok['status_dokumen'];
                                            $fileRow    = (string) ($dok['file_dokumen'] ?? '-');
                                            $parsedMeta = parseWewenangProdiSemester((string) ($dok['wewenang'] ?? ''));
                                            ?>
                                            <tr>
                                                <td><span class="badge-kode"><?= e($idDokVal) ?></span></td>
                                                <td><strong><?= e((string) $dok['nama_dokumen']) ?></strong></td>
                                                <td style="white-space:nowrap;">
                                                    <?= e((string) $dok['hari']) ?>, <?= e((string) $dok['tanggal']) ?>
                                                    <br><span style="font-size:12px;color:var(--text-muted);"><?= e((string) $dok['waktu']) ?></span>
                                                </td>
                                                <td>
                                                    <strong><?= e($katNamaRow) ?></strong>
                                                    <br><span style="font-size:11px;color:var(--text-muted);"><?= e($katIdRow) ?></span>
                                                </td>
                                                <td style="min-width:170px;"><?= e($parsedMeta['prodi']) ?></td>
                                                <td style="white-space:nowrap;"><?= e($parsedMeta['semester']) ?></td>
                                                <td>
                                                    <?php if ($fileRow !== '' && $fileRow !== '-'): ?>
                                                        <a href="../../uploads/dokumen/<?= rawurlencode(basename($fileRow)) ?>" target="_blank" rel="noopener noreferrer" class="btn-action-edit">
                                                            Lihat File
                                                        </a>
                                                    <?php else: ?>
                                                        <span style="color:var(--text-muted);font-size:12px;">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td style="max-width:220px;">
                                                    <strong><?= e((string) $dok['penerima']) ?></strong>
                                                    <br><span style="font-size:12px;color:var(--text-muted);"><?= e($parsedMeta['wewenang']) ?></span>
                                                </td>
                                                <td>
                                                    <span class="<?= e(getStatusDokumenBadgeClass($stDokVal)) ?>">
                                                        <?= e($stDokVal) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="dok-row-actions">
                                                        <?php if (hasPermission('dokumen_masuk', 'edit')): ?>
                                                            <a href="edit.php?id=<?= $idDokEnc ?>" class="btn-action-edit">Edit</a>
                                                        <?php endif; ?>

                                                        <?php if (hasPermission('dokumen_masuk', 'delete')): ?>
                                                            <a href="delete.php?id=<?= $idDokEnc ?>" class="btn-action-delete">Hapus</a>
                                                        <?php endif; ?>

                                                        <button
                                                            type="button"
                                                            class="btn-action-edit js-export-trigger"
                                                            data-id="<?= e($idDokVal) ?>"
                                                            aria-expanded="false">
                                                            Export &#9662;
                                                        </button>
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

    <!-- Floating Dropdown Export per Row (anti terpotong tabel) -->
    <div id="rowExportMenu" class="dok-dropdown-menu" role="menu" aria-label="Export Baris Dokumen">
        <a id="expRowPrint" href="#" target="_blank" rel="noopener noreferrer" class="dok-dropdown-item">&#128424; Print</a>
        <a id="expRowPdf" href="#" target="_blank" rel="noopener noreferrer" class="dok-dropdown-item">PDF</a>
        <a id="expRowWord" href="#" class="dok-dropdown-item">Word</a>
        <a id="expRowExcel" href="#" class="dok-dropdown-item">Excel</a>
        <a id="expRowCsv" href="#" class="dok-dropdown-item">CSV</a>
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

            const menu = document.getElementById('rowExportMenu');
            const linkPrint = document.getElementById('expRowPrint');
            const linkPdf = document.getElementById('expRowPdf');
            const linkWord = document.getElementById('expRowWord');
            const linkExcel = document.getElementById('expRowExcel');
            const linkCsv = document.getElementById('expRowCsv');
            let activeTrigger = null;

            function closeExportMenu() {
                if (menu) {
                    menu.classList.remove('is-open');
                }
                if (activeTrigger) {
                    activeTrigger.setAttribute('aria-expanded', 'false');
                    activeTrigger = null;
                }
            }

            document.querySelectorAll('.js-export-trigger').forEach(function(btn) {
                btn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    if (activeTrigger === btn && menu.classList.contains('is-open')) {
                        closeExportMenu();
                        return;
                    }

                    const docId = encodeURIComponent(btn.getAttribute('data-id') || '');
                    linkPrint.href = 'export.php?format=print&id=' + docId;
                    linkPdf.href = 'export.php?format=pdf&id=' + docId;
                    linkWord.href = 'export.php?format=word&id=' + docId;
                    linkExcel.href = 'export.php?format=excel&id=' + docId;
                    linkCsv.href = 'export.php?format=csv&id=' + docId;

                    const rect = btn.getBoundingClientRect();
                    menu.classList.add('is-open');
                    const menuWidth = menu.offsetWidth || 136;
                    const menuHeight = menu.offsetHeight || 185;

                    let left = rect.right - menuWidth;
                    if (left < 10) left = 10;
                    if (left + menuWidth > window.innerWidth - 10) {
                        left = window.innerWidth - menuWidth - 10;
                    }

                    let top = rect.bottom + 6;
                    if (top + menuHeight > window.innerHeight - 10) {
                        top = rect.top - menuHeight - 6;
                    }

                    menu.style.left = left + 'px';
                    menu.style.top = Math.max(10, top) + 'px';
                    btn.setAttribute('aria-expanded', 'true');
                    activeTrigger = btn;
                });
            });

            document.addEventListener('click', function(e) {
                if (menu && !menu.contains(e.target)) {
                    closeExportMenu();
                }
            });

            window.addEventListener('scroll', closeExportMenu, true);
            window.addEventListener('resize', closeExportMenu);
        })();
    </script>
    <script src="../../assets/js/app.js"></script>
</body>

</html>