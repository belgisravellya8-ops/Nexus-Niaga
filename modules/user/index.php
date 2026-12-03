<?php
// Lokasi file: modules/user/index.php
// Manajemen akun pengguna (Admin, Prodi, Kajur, Pimpinan) + sinkronisasi hak akses default

require_once __DIR__ . '/../../includes/auth.php';
requireLogin();
requirePermission('user', 'view');

$active_menu = 'user';
$page_title = 'Manajemen User';
$page_subtitle = 'Kelola Akun Pengguna & Peran Sistem — Nexus Niaga';

$canAddUser    = hasPermission('user', 'add');
$canEditUser   = hasPermission('user', 'edit');
$canDeleteUser = hasPermission('user', 'delete');

$allowedRoles = ['Admin', 'Prodi', 'Kajur', 'Pimpinan'];
$successMsg = '';
$errorMsg = '';

/**
 * Menyimpan / menyinkronkan hak akses default role ke tabel hak_akses untuk user tertentu
 */
function syncUserDefaultPermissions(mysqli $conn, int $targetUserId, string $role): void
{
    $perms = getRoleDefaultPermissions($role);
    if ($role === 'Pimpinan') {
        foreach (['dokumen_masuk', 'disposisi'] as $roMenu) {
            if (isset($perms[$roMenu])) {
                $perms[$roMenu]['add'] = 0;
                $perms[$roMenu]['edit'] = 0;
                $perms[$roMenu]['delete'] = 0;
            }
        }
    }
    $perms['profil'] = ['view' => 1, 'add' => 1, 'edit' => 1, 'delete' => 0];

    $stmt = $conn->prepare(
        "INSERT INTO hak_akses (id_user, menu_key, can_view, can_add, can_edit, can_delete)
         VALUES (?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
           can_view = VALUES(can_view),
           can_add = VALUES(can_add),
           can_edit = VALUES(can_edit),
           can_delete = VALUES(can_delete)"
    );
    if (!$stmt) {
        throw new Exception('Gagal menyiapkan query sinkronisasi hak akses.');
    }

    foreach ($perms as $mKey => $vals) {
        $v  = (int) $vals['view'];
        $a  = (int) $vals['add'];
        $ed = (int) $vals['edit'];
        $d  = (int) $vals['delete'];
        $stmt->bind_param('isiiii', $targetUserId, $mKey, $v, $a, $ed, $d);
        if (!$stmt->execute()) {
            $stmt->close();
            throw new Exception('Gagal menyimpan hak akses untuk menu ' . $mKey . '.');
        }
    }
    $stmt->close();
}

// Proses aksi POST (Tambah, Ubah, Hapus)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create') {
        if (!$canAddUser) {
            $errorMsg = 'Anda tidak memiliki izin untuk menambahkan pengguna baru.';
        } else {
            $namaLengkap = trim((string) ($_POST['nama_lengkap'] ?? ''));
            $username    = trim((string) ($_POST['username'] ?? ''));
            $email       = trim((string) ($_POST['email'] ?? ''));
            $password    = (string) ($_POST['password'] ?? '');
            $role        = (string) ($_POST['role'] ?? 'Prodi');
            $statusAktif = isset($_POST['status_aktif']) && (int) $_POST['status_aktif'] === 0 ? 0 : 1;

            if ($namaLengkap === '' || $username === '' || $email === '' || $password === '') {
                $errorMsg = 'Nama lengkap, username, email, dan password wajib diisi.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errorMsg = 'Format alamat email tidak valid.';
            } elseif (strlen($password) < 6) {
                $errorMsg = 'Password minimal terdiri dari 6 karakter.';
            } elseif (!in_array($role, $allowedRoles, true)) {
                $errorMsg = 'Role yang dipilih tidak valid.';
            } else {
                // Cek duplikasi username atau email
                $stmtCek = $conn->prepare("SELECT id_user FROM users WHERE username = ? OR email = ? LIMIT 1");
                $stmtCek->bind_param('ss', $username, $email);
                $stmtCek->execute();
                $exists = $stmtCek->get_result()->fetch_assoc();
                $stmtCek->close();

                if ($exists) {
                    $errorMsg = 'Username atau email sudah terdaftar pada akun lain.';
                } else {
                    $conn->begin_transaction();
                    try {
                        $hash = password_hash($password, PASSWORD_DEFAULT);
                        $stmtIns = $conn->prepare(
                            "INSERT INTO users (username, password, nama_lengkap, email, role, status_aktif)
                             VALUES (?, ?, ?, ?, ?, ?)"
                        );
                        if (!$stmtIns) {
                            throw new Exception('Gagal menyiapkan query penambahan pengguna.');
                        }
                        $stmtIns->bind_param('sssssi', $username, $hash, $namaLengkap, $email, $role, $statusAktif);
                        if (!$stmtIns->execute()) {
                            $stmtIns->close();
                            throw new Exception('Gagal menyimpan akun pengguna baru.');
                        }
                        $newUserId = (int) $conn->insert_id;
                        $stmtIns->close();

                        syncUserDefaultPermissions($conn, $newUserId, $role);
                        $conn->commit();

                        $successMsg = 'Akun pengguna <strong>' . e($namaLengkap) . '</strong> (' . e($role) . ') berhasil dibuat beserta hak akses default-nya.';
                    } catch (Throwable $e) {
                        $conn->rollback();
                        $errorMsg = $e->getMessage();
                    }
                }
            }
        }
    } elseif ($action === 'update') {
        if (!$canEditUser) {
            $errorMsg = 'Anda tidak memiliki izin untuk mengubah data pengguna.';
        } else {
            $editId      = (int) ($_POST['id_user'] ?? 0);
            $namaLengkap = trim((string) ($_POST['nama_lengkap'] ?? ''));
            $username    = trim((string) ($_POST['username'] ?? ''));
            $email       = trim((string) ($_POST['email'] ?? ''));
            $password    = (string) ($_POST['password'] ?? '');
            $role        = (string) ($_POST['role'] ?? 'Prodi');
            $statusAktif = isset($_POST['status_aktif']) && (int) $_POST['status_aktif'] === 0 ? 0 : 1;
            $resetPerms  = !empty($_POST['sync_role_perms']);

            if ($editId <= 0 || $namaLengkap === '' || $username === '' || $email === '') {
                $errorMsg = 'Data pengguna tidak lengkap.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errorMsg = 'Format alamat email tidak valid.';
            } elseif (!in_array($role, $allowedRoles, true)) {
                $errorMsg = 'Role yang dipilih tidak valid.';
            } elseif ($password !== '' && strlen($password) < 6) {
                $errorMsg = 'Password baru minimal terdiri dari 6 karakter.';
            } elseif ($editId === (int) ($_SESSION['user_id'] ?? 0) && $statusAktif === 0) {
                $errorMsg = 'Anda tidak dapat menonaktifkan akun yang sedang Anda gunakan.';
            } else {
                // Ambil data lama untuk cek apakah role berubah
                $stmtOld = $conn->prepare("SELECT role FROM users WHERE id_user = ? LIMIT 1");
                $stmtOld->bind_param('i', $editId);
                $stmtOld->execute();
                $oldUser = $stmtOld->get_result()->fetch_assoc();
                $stmtOld->close();

                if (!$oldUser) {
                    $errorMsg = 'Akun pengguna tidak ditemukan.';
                } else {
                    // Cek duplikasi username/email milik user lain
                    $stmtCek = $conn->prepare("SELECT id_user FROM users WHERE (username = ? OR email = ?) AND id_user <> ? LIMIT 1");
                    $stmtCek->bind_param('ssi', $username, $email, $editId);
                    $stmtCek->execute();
                    $dup = $stmtCek->get_result()->fetch_assoc();
                    $stmtCek->close();

                    if ($dup) {
                        $errorMsg = 'Username atau email sudah digunakan oleh pengguna lain.';
                    } else {
                        $conn->begin_transaction();
                        try {
                            if ($password !== '') {
                                $hash = password_hash($password, PASSWORD_DEFAULT);
                                $stmtUpd = $conn->prepare(
                                    "UPDATE users
                                     SET username = ?, password = ?, nama_lengkap = ?, email = ?, role = ?, status_aktif = ?
                                     WHERE id_user = ?"
                                );
                                $stmtUpd->bind_param('sssssii', $username, $hash, $namaLengkap, $email, $role, $statusAktif, $editId);
                            } else {
                                $stmtUpd = $conn->prepare(
                                    "UPDATE users
                                     SET username = ?, nama_lengkap = ?, email = ?, role = ?, status_aktif = ?
                                     WHERE id_user = ?"
                                );
                                $stmtUpd->bind_param('ssssii', $username, $namaLengkap, $email, $role, $statusAktif, $editId);
                            }

                            if (!$stmtUpd || !$stmtUpd->execute()) {
                                throw new Exception('Gagal memperbarui data pengguna.');
                            }
                            $stmtUpd->close();

                            if ($resetPerms || (string) $oldUser['role'] !== $role) {
                                syncUserDefaultPermissions($conn, $editId, $role);
                            }

                            $conn->commit();

                            if ($editId === (int) ($_SESSION['user_id'] ?? 0)) {
                                requireLogin();
                            }

                            $successMsg = 'Data pengguna <strong>' . e($namaLengkap) . '</strong> berhasil diperbarui.';
                        } catch (Throwable $e) {
                            $conn->rollback();
                            $errorMsg = $e->getMessage();
                        }
                    }
                }
            }
        }
    } elseif ($action === 'delete') {
        if (!$canDeleteUser) {
            $errorMsg = 'Anda tidak memiliki izin untuk menghapus pengguna.';
        } else {
            $delId = (int) ($_POST['id_user'] ?? 0);
            if ($delId <= 0) {
                $errorMsg = 'ID pengguna tidak valid.';
            } elseif ($delId === (int) ($_SESSION['user_id'] ?? 0)) {
                $errorMsg = 'Anda tidak dapat menghapus akun yang sedang aktif login.';
            } else {
                $stmtDel = $conn->prepare("DELETE FROM users WHERE id_user = ?");
                if ($stmtDel) {
                    $stmtDel->bind_param('i', $delId);
                    if ($stmtDel->execute()) {
                        $successMsg = 'Akun pengguna berhasil dihapus.';
                    } else {
                        $errorMsg = 'Gagal menghapus pengguna.';
                    }
                    $stmtDel->close();
                }
            }
        }
    }
}

// Cek apakah sedang dalam mode edit (?edit=ID)
$editUser = null;
if ($canEditUser && isset($_GET['edit'])) {
    $reqEditId = (int) $_GET['edit'];
    if ($reqEditId > 0) {
        $stmtGetEdit = $conn->prepare("SELECT id_user, username, nama_lengkap, email, role, status_aktif FROM users WHERE id_user = ? LIMIT 1");
        if ($stmtGetEdit) {
            $stmtGetEdit->bind_param('i', $reqEditId);
            $stmtGetEdit->execute();
            $editUser = $stmtGetEdit->get_result()->fetch_assoc();
            $stmtGetEdit->close();
        }
    }
}

// Ambil seluruh daftar pengguna
$users = [];
$resAll = $conn->query("SELECT id_user, username, nama_lengkap, email, role, foto, status_aktif, created_at FROM users ORDER BY id_user ASC");
if ($resAll) {
    while ($row = $resAll->fetch_assoc()) {
        $users[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen User — Nexus Niaga</title>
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
                    <!-- Form Tambah / Edit Pengguna -->
                    <?php if ($editUser || $canAddUser): ?>
                        <section class="panel-card" aria-label="<?= $editUser ? 'Edit Pengguna' : 'Tambah Pengguna Baru' ?>">
                            <h2 class="panel-title"><?= $editUser ? 'Edit Akun Pengguna' : 'Tambah Akun Pengguna' ?></h2>

                            <form method="POST" action="index.php" autocomplete="off">
                                <input type="hidden" name="action" value="<?= $editUser ? 'update' : 'create' ?>">
                                <?php if ($editUser): ?>
                                    <input type="hidden" name="id_user" value="<?= (int) $editUser['id_user'] ?>">
                                <?php endif; ?>

                                <div class="form-group">
                                    <label class="form-label" for="nama_lengkap">Nama Lengkap</label>
                                    <input
                                        type="text"
                                        id="nama_lengkap"
                                        name="nama_lengkap"
                                        class="form-control"
                                        placeholder="Contoh: Ketua Jurusan AN"
                                        value="<?= e((string) ($editUser['nama_lengkap'] ?? '')) ?>"
                                        required>
                                </div>

                                <div class="form-group">
                                    <label class="form-label" for="username">Username</label>
                                    <input
                                        type="text"
                                        id="username"
                                        name="username"
                                        class="form-control"
                                        placeholder="Contoh: kajur_an"
                                        value="<?= e((string) ($editUser['username'] ?? '')) ?>"
                                        required>
                                </div>

                                <div class="form-group">
                                    <label class="form-label" for="email">Email</label>
                                    <input
                                        type="email"
                                        id="email"
                                        name="email"
                                        class="form-control"
                                        placeholder="Contoh: kajur@nexusniaga.local"
                                        value="<?= e((string) ($editUser['email'] ?? '')) ?>"
                                        required>
                                </div>

                                <div class="form-group">
                                    <label class="form-label" for="password">
                                        <?= $editUser ? 'Password Baru (Kosongkan jika tidak diubah)' : 'Password' ?>
                                    </label>
                                    <input
                                        type="password"
                                        id="password"
                                        name="password"
                                        class="form-control"
                                        placeholder="<?= $editUser ? 'Minimal 6 karakter jika diisi' : 'Minimal 6 karakter' ?>"
                                        <?= $editUser ? '' : 'required' ?>>
                                </div>

                                <div class="form-group">
                                    <label class="form-label" for="role">Role / Peran</label>
                                    <select id="role" name="role" class="form-control" required>
                                        <?php $curRole = (string) ($editUser['role'] ?? 'Prodi'); ?>
                                        <?php foreach ($allowedRoles as $rOpt): ?>
                                            <option value="<?= e($rOpt) ?>" <?= $curRole === $rOpt ? 'selected' : '' ?>>
                                                <?= e($rOpt) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <span class="form-help">Hak akses menu otomatis menyesuaikan ketentuan role yang dipilih.</span>
                                </div>

                                <div class="form-group">
                                    <label class="form-label" for="status_aktif">Status Akun</label>
                                    <?php $curStatus = isset($editUser['status_aktif']) ? (int) $editUser['status_aktif'] : 1; ?>
                                    <select id="status_aktif" name="status_aktif" class="form-control">
                                        <option value="1" <?= $curStatus === 1 ? 'selected' : '' ?>>Aktif (Dapat Login)</option>
                                        <option value="0" <?= $curStatus === 0 ? 'selected' : '' ?>>Nonaktif</option>
                                    </select>
                                </div>

                                <?php if ($editUser): ?>
                                    <div class="form-group">
                                        <label class="login-remember-label" for="sync_role_perms">
                                            <input type="checkbox" id="sync_role_perms" name="sync_role_perms" value="1">
                                            <span>Reset hak akses ke default role</span>
                                        </label>
                                    </div>
                                <?php endif; ?>

                                <div class="action-group">
                                    <button type="submit" class="btn-primary-solid">
                                        <?= $editUser ? 'Simpan Perubahan' : 'Buat Akun User' ?>
                                    </button>
                                    <?php if ($editUser): ?>
                                        <a href="index.php" class="btn-secondary-soft">Batal</a>
                                    <?php endif; ?>
                                </div>
                            </form>
                        </section>
                    <?php endif; ?>

                    <!-- Tabel Daftar Pengguna -->
                    <section class="panel-card" aria-label="Daftar Pengguna Terdaftar">
                        <h2 class="panel-title">Daftar Akun Pengguna (<?= count($users) ?>)</h2>

                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>No</th>
                                        <th>Nama &amp; Email</th>
                                        <th>Username</th>
                                        <th>Role</th>
                                        <th>Status</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($users)): ?>
                                        <tr>
                                            <td colspan="6" style="text-align:center;">Belum ada data pengguna.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($users as $idx => $u): ?>
                                            <?php $uid = (int) $u['id_user']; ?>
                                            <tr>
                                                <td><?= $idx + 1 ?></td>
                                                <td>
                                                    <strong><?= e((string) $u['nama_lengkap']) ?></strong><br>
                                                    <span class="form-help" style="margin-top:2px;"><?= e((string) $u['email']) ?></span>
                                                </td>
                                                <td><code><?= e((string) $u['username']) ?></code></td>
                                                <td><span class="badge-role"><?= e((string) $u['role']) ?></span></td>
                                                <td>
                                                    <?php if ((int) $u['status_aktif'] === 1): ?>
                                                        <span class="badge-status status-selesai">Aktif</span>
                                                    <?php else: ?>
                                                        <span class="badge-status status-ditolak">Nonaktif</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="action-group">
                                                        <?php if (hasPermission('hak_akses', 'view')): ?>
                                                            <a href="../hak_akses/index.php?id_user=<?= $uid ?>" class="btn-action-edit">Hak Akses</a>
                                                        <?php endif; ?>

                                                        <?php if ($canEditUser): ?>
                                                            <a href="index.php?edit=<?= $uid ?>" class="btn-action-edit">Edit</a>
                                                        <?php endif; ?>

                                                        <?php if ($canDeleteUser && $uid !== (int) ($_SESSION['user_id'] ?? 0)): ?>
                                                            <form method="POST" action="index.php" style="display:inline;" onsubmit="return confirm('Hapus akun pengguna <?= e((string) $u['nama_lengkap']) ?>?');">
                                                                <input type="hidden" name="action" value="delete">
                                                                <input type="hidden" name="id_user" value="<?= $uid ?>">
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