<?php
// Lokasi file: includes/auth.php
// Penjaga sesi login, sinkronisasi hak akses dari DB, dan helper path + otorisasi server

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/koneksi.php';

/**
 * Daftar seluruh menu_key yang didukung sistem
 */
function getSystemMenuKeys(): array
{
    return [
        'dashboard',
        'dokumen_masuk',
        'kategori_dokumen',
        'disposisi',
        'user',
        'hak_akses',
        'profil',
    ];
}

/**
 * Mengembalikan matriks hak akses default (view, add, edit, delete) per role
 * Role yang didukung: Admin, Prodi, Kajur, Pimpinan
 */
function getRoleDefaultPermissions(string $role): array
{
    $empty = ['view' => 0, 'add' => 0, 'edit' => 0, 'delete' => 0];
    $viewOnly = ['view' => 1, 'add' => 0, 'edit' => 0, 'delete' => 0];
    $full = ['view' => 1, 'add' => 1, 'edit' => 1, 'delete' => 1];

    switch ($role) {
        case 'Admin':
            return [
                'dashboard'        => $full,
                'dokumen_masuk'    => $full,
                'kategori_dokumen' => $full,
                'disposisi'        => $full,
                'user'             => $full,
                'hak_akses'        => $full,
                'profil'           => ['view' => 1, 'add' => 1, 'edit' => 1, 'delete' => 0],
            ];

        case 'Prodi':
            // Melihat dokumen & kategori, menambah/memperbarui dokumen prodi, memperbarui tindak lanjut disposisi
            return [
                'dashboard'        => $viewOnly,
                'dokumen_masuk'    => ['view' => 1, 'add' => 1, 'edit' => 1, 'delete' => 0],
                'kategori_dokumen' => $viewOnly,
                'disposisi'        => ['view' => 1, 'add' => 0, 'edit' => 1, 'delete' => 0],
                'user'             => $empty,
                'hak_akses'        => $empty,
                'profil'           => ['view' => 1, 'add' => 1, 'edit' => 1, 'delete' => 0],
            ];

        case 'Kajur':
            // Melihat dokumen & kategori, memeriksa dokumen masuk, membuat/mengelola disposisi & memantau tindak lanjut
            return [
                'dashboard'        => $viewOnly,
                'dokumen_masuk'    => ['view' => 1, 'add' => 0, 'edit' => 1, 'delete' => 0],
                'kategori_dokumen' => $viewOnly,
                'disposisi'        => ['view' => 1, 'add' => 1, 'edit' => 1, 'delete' => 1],
                'user'             => $empty,
                'hak_akses'        => $empty,
                'profil'           => ['view' => 1, 'add' => 1, 'edit' => 1, 'delete' => 0],
            ];

        case 'Pimpinan':
            // Melihat ringkasan dashboard, dokumen, kategori, dan memantau disposisi (tanpa mengubah data dokumen)
            return [
                'dashboard'        => $viewOnly,
                'dokumen_masuk'    => $viewOnly,
                'kategori_dokumen' => $viewOnly,
                'disposisi'        => $viewOnly,
                'user'             => $empty,
                'hak_akses'        => $empty,
                'profil'           => ['view' => 1, 'add' => 1, 'edit' => 1, 'delete' => 0],
            ];

        default:
            return [
                'dashboard'        => $viewOnly,
                'dokumen_masuk'    => $empty,
                'kategori_dokumen' => $empty,
                'disposisi'        => $empty,
                'user'             => $empty,
                'hak_akses'        => $empty,
                'profil'           => ['view' => 1, 'add' => 1, 'edit' => 1, 'delete' => 0],
            ];
    }
}

/**
 * Menentukan path relatif menuju root folder proyek (misal "" dari root atau "../../" dari modules/x/)
 */
function getBaseUrlPrefix(): string
{
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if (strpos($scriptName, '/modules/') !== false) {
        return '../../';
    }
    return '';
}

/**
 * Mencari path file logo di assets/img/ dengan prefix yang sesuai
 */
function getLogoUrl(): string
{
    $prefix = getBaseUrlPrefix();
    $imgDir = __DIR__ . '/../assets/img/';
    foreach (['logo.png', 'logo.jpg', 'logo.jpeg', 'logo.webp', 'logo.svg'] as $candidate) {
        if (file_exists($imgDir . $candidate)) {
            return $prefix . 'assets/img/' . $candidate;
        }
    }
    return '';
}

/**
 * Mencari path foto profil user atau mengembalikan string kosong jika belum ada
 */
function getUserPhotoUrl(?string $fotoFilename): string
{
    if (!$fotoFilename) {
        return '';
    }
    $cleanName = basename($fotoFilename);
    $fullPath = __DIR__ . '/../uploads/profil/' . $cleanName;
    if (file_exists($fullPath)) {
        return getBaseUrlPrefix() . 'uploads/profil/' . rawurlencode($cleanName);
    }
    return '';
}

/**
 * Wajib login untuk mengakses halaman terproteksi
 */
function requireLogin(): void
{
    $prefix = getBaseUrlPrefix();
    if (empty($_SESSION['user_id'])) {
        header('Location: ' . $prefix . 'index.php');
        exit;
    }

    global $conn;
    $userId = (int) $_SESSION['user_id'];

    // Sinkronkan data user & status aktif terbaru dari database
    $stmt = $conn->prepare("SELECT username, nama_lengkap, email, role, foto, status_aktif FROM users WHERE id_user = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        $userRow = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        if (!$userRow || (int) $userRow['status_aktif'] !== 1) {
            $_SESSION = [];
            session_destroy();
            header('Location: ' . $prefix . 'index.php');
            exit;
        }

        $_SESSION['username']     = (string) $userRow['username'];
        $_SESSION['nama_lengkap'] = (string) $userRow['nama_lengkap'];
        $_SESSION['email']        = (string) $userRow['email'];
        $_SESSION['role']         = (string) $userRow['role'];
        $_SESSION['foto']         = $userRow['foto'] ? (string) $userRow['foto'] : '';
    }

    $currentRole = (string) ($_SESSION['role'] ?? 'Prodi');
    $aksesMap = getRoleDefaultPermissions($currentRole);

    // Timpa/sinkronkan dengan baris hak_akses khusus per user di database jika ada
    $stmtAkses = $conn->prepare("SELECT menu_key, can_view, can_add, can_edit, can_delete FROM hak_akses WHERE id_user = ?");
    if ($stmtAkses) {
        $stmtAkses->bind_param('i', $userId);
        $stmtAkses->execute();
        $resAkses = $stmtAkses->get_result();
        while ($row = $resAkses->fetch_assoc()) {
            $mKey = (string) $row['menu_key'];
            $aksesMap[$mKey] = [
                'view'   => (int) $row['can_view'],
                'add'    => (int) $row['can_add'],
                'edit'   => (int) $row['can_edit'],
                'delete' => (int) $row['can_delete'],
            ];
        }
        $stmtAkses->close();
    }

    // Pimpinan tidak boleh mengubah/menambah/menghapus dokumen masuk maupun disposisi
    if ($currentRole === 'Pimpinan') {
        foreach (['dokumen_masuk', 'disposisi'] as $readOnlyMenu) {
            if (isset($aksesMap[$readOnlyMenu])) {
                $aksesMap[$readOnlyMenu]['add'] = 0;
                $aksesMap[$readOnlyMenu]['edit'] = 0;
                $aksesMap[$readOnlyMenu]['delete'] = 0;
            }
        }
    }

    // Profil selalu dapat dilihat & diperbarui oleh pengguna yang sudah login
    $aksesMap['profil'] = ['view' => 1, 'add' => 1, 'edit' => 1, 'delete' => 0];

    $_SESSION['hak_akses'] = $aksesMap;
}

/**
 * Mengecek hak akses pengguna saat ini untuk menu & aksi tertentu (view, add, edit, delete)
 */
function hasPermission(string $menuKey, string $action = 'view'): bool
{
    $action = strtolower($action);
    if (!in_array($action, ['view', 'add', 'edit', 'delete'], true)) {
        return false;
    }

    $role = (string) ($_SESSION['role'] ?? '');
    if ($role === 'Pimpinan' && in_array($menuKey, ['dokumen_masuk', 'disposisi'], true) && $action !== 'view') {
        return false;
    }

    $map = $_SESSION['hak_akses'] ?? [];
    if (isset($map[$menuKey][$action])) {
        return (int) $map[$menuKey][$action] === 1;
    }

    return $menuKey === 'profil' && in_array($action, ['view', 'add', 'edit'], true);
}

/**
 * Memblokir akses di sisi server jika pengguna tidak memiliki izin pada menu & aksi tertentu
 */
function requirePermission(string $menuKey, string $action = 'view'): void
{
    if (!hasPermission($menuKey, $action)) {
        $prefix = getBaseUrlPrefix();
        http_response_code(403);
        echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>Akses Ditolak — Nexus Niaga</title>';
        echo '<style>body{font-family:Segoe UI,sans-serif;background:#fdf7f8;color:#2c0d15;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:20px;}';
        echo '.box{background:#fff;border:1px solid #ebd2d8;border-left:5px solid #6d1d32;border-radius:14px;padding:28px;max-width:440px;box-shadow:0 10px 30px rgba(75,15,30,.12);}';
        echo 'a{display:inline-block;margin-top:16px;padding:10px 18px;background:#6d1d32;color:#fff;text-decoration:none;border-radius:8px;font-weight:600;}</style></head>';
        echo '<body><div class="box"><h2>Akses Ditolak</h2><p>Anda tidak memiliki hak akses (' . e(strtoupper($action)) . ') untuk menu <strong>' . e($menuKey) . '</strong>.</p>';
        echo '<a href="' . e($prefix) . 'dashboard.php">Kembali ke Dashboard</a></div></body></html>';
        exit;
    }
}

/**
 * Mengambil inisial nama untuk avatar jika foto belum diunggah
 */
function getInitials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    if (!$parts || count($parts) === 0 || $parts[0] === '') {
        return 'NN';
    }
    if (count($parts) === 1) {
        return strtoupper(mb_substr($parts[0], 0, 2, 'UTF-8'));
    }
    return strtoupper(mb_substr($parts[0], 0, 1, 'UTF-8') . mb_substr($parts[count($parts) - 1], 0, 1, 'UTF-8'));
}
