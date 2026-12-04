<?php
// Lokasi file: modules/dokumen/export.php
// Ekspor data Dokumen Masuk (semua data terfilter atau 1 baris berdasarkan ?id=DOK-xxx)
// Format: CSV, Excel (.xls), Word (.doc), PDF, dan Print

require_once __DIR__ . '/../../includes/auth.php';
requireLogin();
requirePermission('dokumen_masuk', 'view');

$format = strtolower(trim((string) ($_GET['format'] ?? 'print')));
if (!in_array($format, ['csv', 'excel', 'word', 'pdf', 'print'], true)) {
    $format = 'print';
}

$singleId = trim((string) ($_GET['id'] ?? ''));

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

function parseWewenangProdiSemesterExport(string $wewenang): array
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

// Ambil peta kategori dokumen
$daftarKategori = [];
$kategoriLabelMap = [];
$resKat = $conn->query("SELECT * FROM kategori_dokumen ORDER BY id_kategori ASC");
if ($resKat) {
    while ($rowKat = $resKat->fetch_assoc()) {
        $idKatVal = (string) ($rowKat['id_kategori'] ?? '');
        $labelKat = (string) ($rowKat['nama_kategori'] ?? $rowKat['kategori_dokumen'] ?? $rowKat['nama'] ?? $idKatVal);
        if ($idKatVal !== '') {
            $daftarKategori[] = [
                'id_kategori'    => $idKatVal,
                'label_kategori' => $labelKat,
            ];
            $kategoriLabelMap[$idKatVal] = $labelKat;
        }
    }
}

$whereClauses = [];
$params = [];
$types = '';
$filterInfo = [];

if ($singleId !== '') {
    $whereClauses[] = "id_dokumen = ?";
    $params[] = $singleId;
    $types .= 's';
    $filterInfo[] = 'ID Dokumen: ' . $singleId;
} else {
    $filterSearch   = trim((string) ($_GET['q'] ?? ''));
    $filterKategori = trim((string) ($_GET['kategori'] ?? ''));
    $filterProdi    = trim((string) ($_GET['prodi'] ?? ''));
    $filterSemester = trim((string) ($_GET['semester'] ?? ''));
    $filterTahun    = trim((string) ($_GET['tahun'] ?? ''));
    $filterStatus   = trim((string) ($_GET['status'] ?? ''));

    if ($filterSearch !== '') {
        $whereClauses[] = "(id_dokumen LIKE ? OR nama_dokumen LIKE ? OR penerima LIKE ? OR wewenang LIKE ? OR id_kategori LIKE ?)";
        $likeQ = '%' . $filterSearch . '%';
        array_push($params, $likeQ, $likeQ, $likeQ, $likeQ, $likeQ);
        $types .= 'sssss';
        $filterInfo[] = 'Pencarian: "' . $filterSearch . '"';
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
            $filterInfo[] = 'Kategori: ' . ($kategoriLabelMap[$matchedIds[0]] ?? $filterKategori);
        } else {
            $whereClauses[] = "(id_kategori = ? OR wewenang LIKE ?)";
            $params[] = $filterKategori;
            $params[] = '%' . $filterKategori . '%';
            $types .= 'ss';
            $filterInfo[] = 'Kategori: ' . $filterKategori;
        }
    }

    if ($filterProdi !== '' && in_array($filterProdi, $daftarProdi, true)) {
        $whereClauses[] = "wewenang LIKE ?";
        $params[] = '%' . $filterProdi . '%';
        $types .= 's';
        $filterInfo[] = 'Prodi: ' . $filterProdi;
    }

    if ($filterSemester !== '' && in_array($filterSemester, $daftarSemester, true)) {
        $whereClauses[] = "wewenang LIKE ?";
        $params[] = '%' . $filterSemester . '%';
        $types .= 's';
        $filterInfo[] = 'Semester: ' . $filterSemester;
    }

    if ($filterTahun !== '' && preg_match('/^\d{4}$/', $filterTahun)) {
        $whereClauses[] = "YEAR(tanggal) = ?";
        $params[] = (int) $filterTahun;
        $types .= 'i';
        $filterInfo[] = 'Tahun: ' . $filterTahun;
    }

    if ($filterStatus !== '' && in_array($filterStatus, $allowedStatusDokumen, true)) {
        $whereClauses[] = "status_dokumen = ?";
        $params[] = $filterStatus;
        $types .= 's';
        $filterInfo[] = 'Status: ' . $filterStatus;
    }
}

$sqlList = "SELECT id_dokumen, nama_dokumen, hari, tanggal, waktu, id_kategori,
                   file_dokumen, penerima, wewenang, status_dokumen
            FROM dokumen_masuk";

if (!empty($whereClauses)) {
    $sqlList .= " WHERE " . implode(' AND ', $whereClauses);
}
$sqlList .= " ORDER BY id_dokumen DESC";

$rowsExport = [];
if (!empty($params)) {
    $stmt = $conn->prepare($sqlList);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $rowsExport[] = $r;
        }
        $stmt->close();
    }
} else {
    $res = $conn->query($sqlList);
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $rowsExport[] = $r;
        }
    }
}

$safeSingleSlug = preg_replace('/[^A-Za-z0-9_-]/', '_', $singleId);
$prefixFile = $singleId !== '' && $safeSingleSlug !== '' ? 'Dokumen_' . $safeSingleSlug : 'Dokumen_Masuk';
$timestampFile = date('Ymd_His');

// 1. EKSPOR CSV
if ($format === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $prefixFile . '_' . $timestampFile . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");

    fputcsv($out, [
        'No',
        'ID Dokumen',
        'Nama Dokumen',
        'Hari',
        'Tanggal',
        'Waktu',
        'Kategori',
        'Prodi',
        'Semester',
        'Penerima',
        'Wewenang',
        'Status',
        'Nama File',
    ]);

    foreach ($rowsExport as $idx => $dok) {
        $katId = (string) $dok['id_kategori'];
        $katNama = $kategoriLabelMap[$katId] ?? $katId;
        $meta = parseWewenangProdiSemesterExport((string) ($dok['wewenang'] ?? ''));

        fputcsv($out, [
            $idx + 1,
            (string) $dok['id_dokumen'],
            (string) $dok['nama_dokumen'],
            (string) $dok['hari'],
            (string) $dok['tanggal'],
            (string) $dok['waktu'],
            $katNama . ' (' . $katId . ')',
            $meta['prodi'],
            $meta['semester'],
            (string) $dok['penerima'],
            $meta['wewenang'],
            (string) $dok['status_dokumen'],
            (string) ($dok['file_dokumen'] ?? '-'),
        ]);
    }

    fclose($out);
    exit;
}

// 2. EKSPOR EXCEL (.xls) & WORD (.doc)
if ($format === 'excel' || $format === 'word') {
    if ($format === 'excel') {
        header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $prefixFile . '_' . $timestampFile . '.xls"');
    } else {
        header('Content-Type: application/msword; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $prefixFile . '_' . $timestampFile . '.doc"');
    }
    header('Pragma: no-cache');
    header('Expires: 0');
}

$isPrintOrPdf = ($format === 'print' || $format === 'pdf');
$isSingleRow = ($singleId !== '' && count($rowsExport) === 1);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title><?= $isSingleRow ? 'Detail Dokumen ' . e((string) $rowsExport[0]['id_dokumen']) : 'Laporan Dokumen Masuk' ?> — Nexus Niaga</title>
    <style>
        body {
            font-family: "Segoe UI", Arial, sans-serif;
            font-size: 11pt;
            color: #1f1726;
            margin: 20px;
        }

        .doc-header {
            border-bottom: 2px solid #5b1b6d;
            padding-bottom: 10px;
            margin-bottom: 14px;
        }

        .doc-header h1 {
            margin: 0 0 4px 0;
            font-size: 16pt;
            color: #461257;
        }

        .doc-header p {
            margin: 0;
            font-size: 9.5pt;
            color: #555;
        }

        .filter-summary {
            margin-bottom: 12px;
            font-size: 9pt;
            color: #444;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9.5pt;
        }

        th,
        td {
            border: 1px solid #888;
            padding: 7px 9px;
            vertical-align: top;
            text-align: left;
        }

        th {
            background-color: #461257;
            color: #ffffff;
            font-weight: bold;
        }

        tr:nth-child(even) td {
            background-color: #faf6fc;
        }

        .detail-card th {
            width: 210px;
            background-color: #f5ebf8;
            color: #360d44;
        }

        .detail-card td {
            background-color: #ffffff !important;
        }

        .print-toolbar {
            margin-bottom: 16px;
            padding: 10px 14px;
            background: #f5ebf8;
            border: 1px solid #d8bde2;
            border-radius: 8px;
            display: flex;
            gap: 10px;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
        }

        .btn-toolbar {
            padding: 7px 14px;
            border-radius: 6px;
            border: 1px solid #5b1b6d;
            background: #5b1b6d;
            color: #fff;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            font-size: 12px;
        }

        .btn-toolbar-outline {
            background: #fff;
            color: #5b1b6d;
        }

        @media print {
            .print-toolbar {
                display: none !important;
            }

            body {
                margin: 0;
            }

            @page {
                size: <?= $isSingleRow ? 'A4 portrait' : 'A4 landscape' ?>;
                margin: 12mm;
            }
        }
    </style>
</head>

<body>
    <?php if ($isPrintOrPdf): ?>
        <div class="print-toolbar">
            <div>
                <strong><?= $format === 'pdf' ? 'Simpan sebagai PDF:' : 'Pratinjau Cetak:' ?></strong>
                Pilih tujuan printer atau <em>Save as PDF</em> pada dialog cetak browser.
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <?php if ($isSingleRow): ?>
                    <?php $curIdEnc = urlencode((string) $rowsExport[0]['id_dokumen']); ?>
                    <a href="export.php?format=pdf&amp;id=<?= $curIdEnc ?>" class="btn-toolbar btn-toolbar-outline">PDF</a>
                    <a href="export.php?format=word&amp;id=<?= $curIdEnc ?>" class="btn-toolbar btn-toolbar-outline">Word</a>
                    <a href="export.php?format=excel&amp;id=<?= $curIdEnc ?>" class="btn-toolbar btn-toolbar-outline">Excel</a>
                    <a href="export.php?format=csv&amp;id=<?= $curIdEnc ?>" class="btn-toolbar btn-toolbar-outline">CSV</a>
                <?php endif; ?>
                <button type="button" class="btn-toolbar" onclick="window.print()">Cetak / Simpan PDF</button>
                <a href="index.php" class="btn-toolbar btn-toolbar-outline">Kembali</a>
            </div>
        </div>
    <?php endif; ?>

    <div class="doc-header">
        <h1><?= $isSingleRow ? 'DETAIL DOKUMEN MASUK (' . e((string) $rowsExport[0]['id_dokumen']) . ')' : 'LAPORAN DATA DOKUMEN MASUK' ?></h1>
        <p>Sistem Informasi Nexus Niaga — Jurusan Administrasi Niaga &bull; Dicetak pada: <?= e(date('d-m-Y H:i:s')) ?></p>
    </div>

    <?php if ($isSingleRow): ?>
        <?php
        $dok = $rowsExport[0];
        $katId = (string) $dok['id_kategori'];
        $katNama = $kategoriLabelMap[$katId] ?? $katId;
        $meta = parseWewenangProdiSemesterExport((string) ($dok['wewenang'] ?? ''));
        $fileVal = (string) ($dok['file_dokumen'] ?? '-');
        ?>
        <table class="detail-card">
            <tbody>
                <tr>
                    <th>ID Dokumen</th>
                    <td><strong><?= e((string) $dok['id_dokumen']) ?></strong></td>
                </tr>
                <tr>
                    <th>Nama Dokumen</th>
                    <td><?= e((string) $dok['nama_dokumen']) ?></td>
                </tr>
                <tr>
                    <th>Hari, Tanggal &amp; Waktu</th>
                    <td><?= e((string) $dok['hari']) ?>, <?= e((string) $dok['tanggal']) ?> <?= e((string) $dok['waktu']) ?></td>
                </tr>
                <tr>
                    <th>Kategori Dokumen</th>
                    <td><?= e($katNama) ?> (<?= e($katId) ?>)</td>
                </tr>
                <tr>
                    <th>Program Studi</th>
                    <td><?= e($meta['prodi']) ?></td>
                </tr>
                <tr>
                    <th>Semester</th>
                    <td><?= e($meta['semester']) ?></td>
                </tr>
                <tr>
                    <th>Penerima</th>
                    <td><?= e((string) $dok['penerima']) ?></td>
                </tr>
                <tr>
                    <th>Wewenang / Catatan</th>
                    <td><?= e($meta['wewenang']) ?></td>
                </tr>
                <tr>
                    <th>Status Dokumen</th>
                    <td><?= e((string) $dok['status_dokumen']) ?></td>
                </tr>
                <tr>
                    <th>File Dokumen</th>
                    <td><?= e($fileVal !== '' ? $fileVal : '-') ?></td>
                </tr>
            </tbody>
        </table>
    <?php else: ?>
        <div class="filter-summary">
            <strong>Total Data:</strong> <?= count($rowsExport) ?> dokumen
            <?php if (!empty($filterInfo)): ?>
                &nbsp;|&nbsp; <strong>Filter Aktif:</strong> <?= e(implode('; ', $filterInfo)) ?>
            <?php endif; ?>
        </div>

        <table>
            <thead>
                <tr>
                    <th style="width:32px;">No</th>
                    <th>ID Dokumen</th>
                    <th>Nama Dokumen</th>
                    <th>Hari, Tanggal &amp; Waktu</th>
                    <th>Kategori</th>
                    <th>Prodi</th>
                    <th>Semester</th>
                    <th>Penerima</th>
                    <th>Wewenang</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rowsExport)): ?>
                    <tr>
                        <td colspan="10" style="text-align:center;padding:16px;">Tidak ada data dokumen masuk yang sesuai.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rowsExport as $idx => $dok): ?>
                        <?php
                        $katId = (string) $dok['id_kategori'];
                        $katNama = $kategoriLabelMap[$katId] ?? $katId;
                        $meta = parseWewenangProdiSemesterExport((string) ($dok['wewenang'] ?? ''));
                        ?>
                        <tr>
                            <td><?= $idx + 1 ?></td>
                            <td><?= e((string) $dok['id_dokumen']) ?></td>
                            <td><?= e((string) $dok['nama_dokumen']) ?></td>
                            <td><?= e((string) $dok['hari']) ?>, <?= e((string) $dok['tanggal']) ?> <?= e((string) $dok['waktu']) ?></td>
                            <td><?= e($katNama) ?> (<?= e($katId) ?>)</td>
                            <td><?= e($meta['prodi']) ?></td>
                            <td><?= e($meta['semester']) ?></td>
                            <td><?= e((string) $dok['penerima']) ?></td>
                            <td><?= e($meta['wewenang']) ?></td>
                            <td><?= e((string) $dok['status_dokumen']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if ($isPrintOrPdf): ?>
        <script>
            window.addEventListener('load', function() {
                setTimeout(function() {
                    window.print();
                }, 250);
            });
        </script>
    <?php endif; ?>
</body>

</html>