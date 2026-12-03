<?php
// Lokasi file: modules/hak_akses/index.php
// Pengaturan hak akses per pengguna (RBAC) berbasis tabel hak_akses

require_once __DIR__ . '/../../includes/auth.php';
requireLogin();
requirePermission('hak_akses', 'view');

$active_menu = 'hak_akses';
$page_title = 'Hak Akses Pengguna';
$page_subtitle = 'Pengaturan Izin Menu & Aksi per Pengguna — Nexus Niaga';

$canEditAkses = hasPermission('hak_akses', 'edit') || hasPermission('hak_akses', 'add');

$menuLabels = [
    'dashboard'        => 'Dashboard',
    'dokumen_masuk'    => 'Dokumen Masuk',
    'kategori_dokumen' => 'Kategori Dokumen',
    'disposisi'        => 'Disposisi',
    'user'             => 'Manajemen User',
    'hak_akses'        => 'Hak Akses',
    'profil'           => 'Profil Saya',
];

$roleNotes = [
    'Admin'    => 'Mengelola seluruh data, dokumen, kategori/bidang, akun pengguna, dan hak akses.',
    'Prodi'    => 'Melihat & mengelola dokumen prodi, melihat kategori/bidang, dan memperbarui tindak lanjut disposisi.',
    'Kajur'    => 'Melihat seluruh dokumen jurusan, memeriksa dokumen masuk, membuat/mengelola disposisi, dan memantau tindak lanjut.',
    'Pimpinan' => 'Read-only: melihat dashboard, dokumen, kategori, dan memantau disposisi tanpa mengubah data dokumen.',
];

// Ambil daftar semua pengguna
$usersList = [];
$resUsers = $conn->query("SELECT id_user, username, nama_lengkap, email, role, status_aktif FROM users ORDER BY id_user ASC");
if ($resUsers) {
    while ($uRow = $resUsers->fetch_assoc()) {
        $usersList[(int) $uRow['id_user']] = $uRow;
    }
}

$selectedUserId = isset($_GET['id_user']) ? (int) $_GET['id_user'] : (int) ($_POST['id_user'] ?? 0);
if ($selectedUserId <= 0 && !empty($usersList)) {
    $firstKeys = array_keys($usersList);
    $selectedUserId = (int) $firstKeys[0];
}

$successMsg = '';
$errorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canEditAkses) {
        $errorMsg = 'Anda tidak memiliki izin untuk mengubah hak akses.';
    } else {
        $targetUserId = (int) ($_POST['id_user'] ?? 0);
        $actionType = (string) ($_POST['action_type'] ?? 'save');

        if ($targetUserId <= 0 || !isset($usersList[$targetUserId])) {
            $errorMsg = 'Pengguna yang dipilih tidak valid.';
        } else {
            $selectedUserId = $targetUserId;
            $targetRole = (string) $usersList[$targetUserId]['role'];

            if ($actionType === 'apply_default') {
                $requestedRole = (string) ($_POST['default_role'] ?? $targetRole);
                $permsToSave = getRoleDefaultPermissions($requestedRole);
            } else {
                $postedPerms = $_POST['perms'] ?? [];
                $permsToSave = [];
                foreach (getSystemMenuKeys() as $mKey) {
                    $rowIn = is_array($postedPerms[$mKey] ?? null) ? $postedPerms[$mKey] : [];
                    $permsToSave[$mKey] = [
                        'view'   => !empty($rowIn['view']) ? 1 : 0,
                        'add'    => !empty($rowIn['add']) ? 1 : 0,
                        'edit'   => !empty($rowIn['edit']) ? 1 : 0,
                        'delete' => !empty($rowIn['delete']) ? 1 : 0,
                    ];
                }
            }

            // Terapkan aturan keamanan: Pimpinan tidak boleh menambah/mengedit/menghapus dokumen_masuk & disposisi
            if ($targetRole === 'Pimpinan') {
                foreach (['dokumen_masuk', 'disposisi'] as $roMenu) {
                    if (isset($permsToSave[$roMenu])) {
                        $permsToSave[$roMenu]['add'] = 0;
                        $permsToSave[$roMenu]['edit'] = 0;
                        $permsToSave[$roMenu]['delete'] = 0;
                    }
                }
            }

            // Profil selalu dapat dilihat dan diperbarui pengguna aktif
            $permsToSave['profil'] = ['view' => 1, 'add' => 1, 'edit' => 1, 'delete' => 0];

            $conn->begin_transaction();
            try {
                $stmtUpsert = $conn->prepare(
                    "INSERT INTO hak_akses (id_user, menu_key, can_view, can_add, can_edit, can_delete)
                     VALUES (?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                       can_view = VALUES(can_view),
                       can_add = VALUES(can_add),
                       can_edit = VALUES(can_edit),
                       can_delete = VALUES(can_delete)"
                );
                if (!$stmtUpsert) {
                    throw new Exception('Gagal menyiapkan query penyimpanan hak akses.');
                }

                foreach ($permsToSave as $mKey => $vals) {
                    $v = (int) $vals['view'];
                    $a = (int) $vals['add'];
                    $ed = (int) $vals['edit'];
                    $d = (int) $vals['delete'];
                    $stmtUpsert->bind_param('isiiii', $targetUserId, $mKey, $v, $a, $ed, $d);
                    if (!$stmtUpsert->execute()) {
                        throw new Exception('Gagal menyimpan hak akses untuk menu ' . $mKey . '.');
                    }
                }
                $stmtUpsert->close();
                $conn->commit();

                // Jika mengubah hak akses user yang sedang login, muat ulang sesi
                if ($targetUserId === (int) ($_SESSION['user_id'] ?? 0)) {
                    requireLogin();
                }

                $successMsg = $actionType === 'apply_default'
                    ? 'Hak akses default role ' . e($_POST['default_role'] ?? $targetRole) . ' berhasil diterapkan.'
                    : 'Hak akses pengguna berhasil disimpan.';
            } catch (Throwable $e) {
                $conn->rollback();
                $errorMsg = $e->getMessage();
            }
        }
    }
}

$selectedUser = $usersList[$selectedUserId] ?? null;
$matrixPerms = [];

if ($selectedUser) {
    $matrixPerms = getRoleDefaultPermissions((string) $selectedUser['role']);
    $stmtGet = $conn->prepare("SELECT menu_key, can_view, can_add, can_edit, can_delete FROM hak_akses WHERE id_user = ?");
    if ($stmtGet) {
        $stmtGet->bind_param('i', $selectedUserId);
        $stmtGet->execute();
        $resGet = $stmtGet->get_result();
        while ($dbRow = $resGet->fetch_assoc()) {
            $mKey = (string) $dbRow['menu_key'];
            $matrixPerms[$mKey] = [
                'view'   => (int) $dbRow['can_view'],
                'add'    => (int) $dbRow['can_add'],
                'edit'   => (int) $dbRow['can_edit'],
                'delete' => (int) $dbRow['can_delete'],
            ];
        }
        $stmtGet->close();
    }

    if ((string) $selectedUser['role'] === 'Pimpinan') {
        foreach (['dokumen_masuk', 'disposisi'] as $roMenu) {
            if (isset($matrixPerms[$roMenu])) {
                $matrixPerms[$roMenu]['add'] = 0;
                $matrixPerms[$roMenu]['edit'] = 0;
                $matrixPerms[$roMenu]['delete'] = 0;
            }
        }
    }
    $matrixPerms['profil'] = ['view' => 1, 'add' => 1, 'edit' => 1, 'delete' => 0];
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hak Akses Pengguna — Nexus Niaga</title>
    <link rel="stylesheet" href="../../assets/css/style.css?v=3">
</head>

<body>
    <div class="app-wrapper">
        <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>

        <div class="main-container">
            <?php require_once __DIR__ . '/../../includes/topbar.php'; ?>

            <main class="content-area">
                <?php if ($successMsg !== ''): ?>
                    <div class="alert-success" role="status"><?= $successMsg ?></div>
                <?php endif; ?>

                <?php if ($errorMsg !== ''): ?>
                    <div class="alert-error" role="alert"><?= e($errorMsg) ?></div>
                <?php endif; ?>

                <div class="grid-2-col">
                    <!-- Daftar Pengguna -->
                    <section class="panel-card" aria-label="Daftar Pengguna">
                        <h2 class="panel-title">Pilih Pengguna</h2>
                        <?php if (empty($usersList)): ?>
                            <p class="form-help">Belum ada data pengguna di database.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>Pengguna</th>
                                            <th>Role</th>
                                            <th>Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($usersList as $uid => $u): ?>
                                            <?php $isSelected = ($uid === $selectedUserId); ?>
                                            <tr style="<?= $isSelected ? 'background:#f8e6f9;' : '' ?>">
                                                <td>
                                                    <strong><?= e((string) $u['nama_lengkap']) ?></strong><br>
                                                    <span class="form-help" style="margin-top:2px;">@<?= e((string) $u['username']) ?> &bull; <?= (int) $u['status_aktif'] === 1 ? 'Aktif' : 'Nonaktif' ?></span>
                                                </td>
                                                <td><span class="badge-role"><?= e((string) $u['role']) ?></span></td>
                                                <td>
                                                    <a href="index.php?id_user=<?= $uid ?>" class="btn-action-edit">Atur</a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </section>

                    <!-- Matriks Hak Akses Pengguna Terpilih -->
                    <section class="panel-card" aria-label="Matriks Hak Akses">
                        <?php if (!$selectedUser): ?>
                            <h2 class="panel-title">Matriks Hak Akses</h2>
                            <p class="form-help">Silakan pilih pengguna terlebih dahulu.</p>
                        <?php else: ?>
                            <?php $selRole = (string) $selectedUser['role']; ?>
                            <h2 class="panel-title">
                                Hak Akses: <?= e((string) $selectedUser['nama_lengkap']) ?>
                                <span class="badge-role"><?= e($selRole) ?></span>
                            </h2>

                            <p class="form-help" style="margin-bottom:14px;">
                                <strong>Ketentuan Role <?= e($selRole) ?>:</strong> <?= e($roleNotes[$selRole] ?? '') ?>
                            </p>

                            <?php if ($canEditAkses): ?>
                                <form method="POST" action="index.php?id_user=<?= $selectedUserId ?>" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:16px;">
                                    <input type="hidden" name="id_user" value="<?= $selectedUserId ?>">
                                    <input type="hidden" name="action_type" value="apply_default">
                                    <select name="default_role" class="form-control" style="max-width:210px;" aria-label="Template Default Role">
                                        <?php foreach (['Admin', 'Prodi', 'Kajur', 'Pimpinan'] as $rOpt): ?>
                                            <option value="<?= e($rOpt) ?>" <?= $selRole === $rOpt ? 'selected' : '' ?>>Default Role: <?= e($rOpt) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn-secondary-soft">Terapkan Default Role</button>
                                </form>
                            <?php endif; ?>

                            <form method="POST" action="index.php?id_user=<?= $selectedUserId ?>">
                                <input type="hidden" name="id_user" value="<?= $selectedUserId ?>">
                                <input type="hidden" name="action_type" value="save">

                                <div class="table-responsive">
                                    <table class="data-table">
                                        <thead>
                                            <tr>
                                                <th>Menu / Modul</th>
                                                <th>Lihat (View)</th>
                                                <th>Tambah (Add)</th>
                                                <th>Ubah (Edit)</th>
                                                <th>Hapus (Delete)</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($menuLabels as $mKey => $mLabel): ?>
                                                <?php
                                                $pRow = $matrixPerms[$mKey] ?? ['view' => 0, 'add' => 0, 'edit' => 0, 'delete' => 0];
                                                $lockMutate = ($mKey === 'profil' && true) || ($selRole === 'Pimpinan' && in_array($mKey, ['dokumen_masuk', 'disposisi'], true));
                                                ?>
                                                <tr>
                                                    <td>
                                                        <strong><?= e($mLabel) ?></strong><br>
                                                        <span class="form-help" style="margin-top:2px;"><code><?= e($mKey) ?></code></span>
                                                    </td>
                                                    <?php foreach (['view', 'add', 'edit', 'delete'] as $act): ?>
                                                        <?php
                                                        $checked = !empty($pRow[$act]);
                                                        $disabled = !$canEditAkses
                                                            || ($mKey === 'profil' && $act === 'delete')
                                                            || ($selRole === 'Pimpinan' && in_array($mKey, ['dokumen_masuk', 'disposisi'], true) && $act !== 'view');
                                                        ?>
                                                        <td>
                                                            <input
                                                                type="checkbox"
                                                                name="perms[<?= e($mKey) ?>][<?= e($act) ?>]"
                                                                value="1"
                                                                <?= $checked ? 'checked' : '' ?>
                                                                <?= $disabled ? 'disabled' : '' ?>>
                                                        </td>
                                                    <?php endforeach; ?>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <?php if ($canEditAkses): ?>
                                    <div style="margin-top:16px;">
                                        <button type="submit" class="btn-primary-solid">Simpan Hak Akses</button>
                                    </div>
                                <?php endif; ?>
                            </form>
                        <?php endif; ?>
                    </section>
                </div>
            </main>
        </div>
    </div>

    <script src="../../assets/js/app.js"></script>
</body>

</html>