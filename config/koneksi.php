<?php
// Lokasi file: config/koneksi.php
// Koneksi database MySQL untuk Nexus Niaga (menggunakan MySQLi + UTF-8 + WIB)

date_default_timezone_set('Asia/Jakarta');

$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'nexus_niaga';

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name);

if ($conn->connect_error) {
    die('Koneksi database gagal: ' . htmlspecialchars($conn->connect_error, ENT_QUOTES, 'UTF-8'));
}

if (!$conn->set_charset('utf8mb4')) {
    die('Gagal mengatur charset UTF-8: ' . htmlspecialchars($conn->error, ENT_QUOTES, 'UTF-8'));
}

// Menyamakan zona waktu sesi MySQL dengan WIB (+07:00)
$conn->query("SET time_zone = '+07:00'");

/**
 * Helper escape HTML aman untuk output teks
 */
function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

/**
 * Helper nama hari dalam Bahasa Indonesia berdasarkan tanggal (Y-m-d)
 */
function getHariIndonesia(?string $tanggal = null): string
{
    $timestamp = $tanggal ? strtotime($tanggal) : time();
    $hariMap = [
        'Sunday'    => 'Minggu',
        'Monday'    => 'Senin',
        'Tuesday'   => 'Selasa',
        'Wednesday' => 'Rabu',
        'Thursday'  => 'Kamis',
        'Friday'    => 'Jumat',
        'Saturday'  => 'Sabtu',
    ];
    $enDay = date('l', $timestamp);
    return $hariMap[$enDay] ?? $enDay;
}

/**
 * Generate ID otomatis dengan prefix + 3 digit angka (contoh: KTG-001, DOK-001, DIS-001)
 */
function generateKodeOtomatis(mysqli $conn, string $table, string $column, string $prefix): string
{
    $allowed = [
        'kategori_dokumen.id_kategori' => 'KTG-',
        'dokumen_masuk.id_dokumen'     => 'DOK-',
        'disposisi.id_disposisi'       => 'DIS-',
    ];

    $key = $table . '.' . $column;
    if (!isset($allowed[$key]) || $allowed[$key] !== $prefix) {
        throw new InvalidArgumentException('Parameter kode otomatis tidak valid.');
    }

    $likePattern = $prefix . '%';
    $sql = "SELECT MAX(CAST(SUBSTRING(`$column`, ?) AS UNSIGNED)) AS max_num
            FROM `$table`
            WHERE `$column` LIKE ?";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return $prefix . '001';
    }

    $startPos = strlen($prefix) + 1;
    $stmt->bind_param('is', $startPos, $likePattern);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    $nextNum = ((int) ($row['max_num'] ?? 0)) + 1;
    return $prefix . str_pad((string) $nextNum, 3, '0', STR_PAD_LEFT);
}