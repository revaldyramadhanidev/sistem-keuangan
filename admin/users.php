<?php

// ==========================================
// AUTHENTICATION
// ==========================================

require_once __DIR__ . '/auth_check.php';

// auth_check.php sudah mengelola session dan koneksi database.

// ==========================================
// HELPER OUTPUT
// ==========================================

if (!function_exists('e')) {
    function e($value)
    {
        return htmlspecialchars(
            (string) $value,
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

// ==========================================
// CSRF TOKEN
// ==========================================

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ==========================================
// DETEKSI KOLOM TANGGAL PEMBUATAN AKUN
// ==========================================
// Nama kolom diperiksa dari schema agar tidak mengasumsikan
// bahwa database pasti menggunakan created_at.
$availableUserColumns = [];
$columnsResult = mysqli_query($conn, "SHOW COLUMNS FROM users");

if ($columnsResult) {
    while ($column = mysqli_fetch_assoc($columnsResult)) {
        $availableUserColumns[] = $column['Field'];
    }
}

$dateColumnCandidates = [
    'created_at',
    'tanggal_dibuat',
    'created_on',
    'tanggal_buat',
    'tanggal_daftar',
    'registered_at'
];

$userCreatedColumn = null;
foreach ($dateColumnCandidates as $candidate) {
    if (in_array($candidate, $availableUserColumns, true)) {
        $userCreatedColumn = $candidate;
        break;
    }
}

$dateSelect = $userCreatedColumn
    ? "`{$userCreatedColumn}` AS created_at"
    : "NULL AS created_at";

// ==========================================
// AMBIL DATA ADMINISTRATOR
// ==========================================

$queryAdmin = "
    SELECT id, name, email, role, status, {$dateSelect}
    FROM users
    WHERE role = 'admin'
    ORDER BY name ASC, id DESC
";

$dataAdmin = mysqli_query($conn, $queryAdmin);

if (!$dataAdmin) {
    error_log('Query Admin Error: ' . mysqli_error($conn));
    http_response_code(500);
    exit('Terjadi kesalahan saat mengambil data administrator.');
}

// ==========================================
// AMBIL DATA USER
// ==========================================

$queryUser = "
    SELECT id, name, email, role, status, {$dateSelect}
    FROM users
    WHERE role = 'user'
    ORDER BY name ASC, id DESC
";

$dataUser = mysqli_query($conn, $queryUser);

if (!$dataUser) {
    error_log('Query User Error: ' . mysqli_error($conn));
    http_response_code(500);
    exit('Terjadi kesalahan saat mengambil data pengguna.');
}

// ==========================================
// STATISTIK
// ==========================================

$totalAdmin = mysqli_num_rows($dataAdmin);
$totalUser = mysqli_num_rows($dataUser);

$totalSemua = $totalAdmin + $totalUser;

$totalAktif = 0;
$totalNonaktif = 0;

// Hitung status administrator
while ($row = mysqli_fetch_assoc($dataAdmin)) {

    if ($row['status'] === 'aktif') {
        $totalAktif++;
    } else {
        $totalNonaktif++;
    }
}

mysqli_data_seek($dataAdmin, 0);

// Hitung status pengguna
while ($row = mysqli_fetch_assoc($dataUser)) {

    if ($row['status'] === 'aktif') {
        $totalAktif++;
    } else {
        $totalNonaktif++;
    }
}

mysqli_data_seek($dataUser, 0);

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manajemen User | Sistem Keuangan</title>

    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <!-- Admin CSS -->
    <link rel="stylesheet" href="../assets/css/admin.css">

    <style>
        /* ==========================================
   SECTION TABLE
========================================== */

        .user-section {
            margin-bottom: 28px;
        }

        .user-section .user-table-panel {
            margin-bottom: 0;
        }

        .user-section-heading {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            flex-wrap: nowrap;
        }

        .user-section-heading>div:first-child {
            flex: 1;
            min-width: 0;
        }

        .user-section-heading h3 {
            font-size: 17px;
            font-weight: 750;
            color: #222;
            margin-bottom: 5px;
        }

        .user-section-heading p {
            font-size: 12px;
            color: #999;
            margin: 0;
        }

        .section-icon {
            width: 38px;
            height: 38px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 9px;
            margin-right: 9px;
            font-size: 17px;
            flex-shrink: 0;
        }

        .section-icon-admin {
            background: #f5efdf;
            color: #a17b29;
        }

        .section-icon-user {
            background: #eaf2fc;
            color: #4779b5;
        }

        .section-title-wrap {
            display: flex;
            align-items: center;
        }

        .section-count {
            background: #f5f5f3;
            color: #777;
            border: 1px solid #eaeaea;
            border-radius: 20px;
            padding: 7px 12px;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
            flex-shrink: 0;
        }

        /* ==========================================
   TABLE LAYOUT
========================================== */

        .user-management-table {
            width: 100%;
            min-width: 1050px;
            margin-bottom: 0;
        }

        .user-management-table th {
            white-space: nowrap;
            font-size: 11px;
            letter-spacing: .4px;
        }

        .user-management-table td {
            vertical-align: middle;
        }

        .user-management-table th:last-child,
        .user-management-table td:last-child {
            min-width: 470px;
        }

        /* ==========================================
   STATUS SWITCH
========================================== */

        .status-switch-form {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            margin: 0;
            flex-shrink: 0;
            white-space: nowrap;
        }

        .status-switch {
            position: relative;
            display: inline-block;
            width: 39px;
            height: 21px;
            margin: 0;
            flex-shrink: 0;
        }

        .status-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .status-switch-slider {
            position: absolute;
            inset: 0;
            cursor: pointer;
            background: #dc6666;
            border-radius: 30px;
            transition: .25s;
        }

        .status-switch-slider::before {
            content: "";
            position: absolute;
            width: 15px;
            height: 15px;
            left: 3px;
            top: 3px;
            background: white;
            border-radius: 50%;
            transition: .25s;
        }

        .status-switch input:checked+.status-switch-slider {
            background: #38a169;
        }

        .status-switch input:checked+.status-switch-slider::before {
            transform: translateX(18px);
        }

        .status-switch input:focus-visible+.status-switch-slider {
            outline: 3px solid rgba(214, 173, 69, .35);
        }

        .switch-label {
            font-size: 10px;
            font-weight: 700;
        }

        .switch-active {
            color: #31945d;
        }

        .switch-inactive {
            color: #d05d5d;
        }

        /* ==========================================
   ACTION BUTTONS
========================================== */

        .user-action-group {
            display: flex;
            align-items: center;
            justify-content: flex-start;
            flex-wrap: nowrap;
            gap: 8px;
            white-space: nowrap;
            min-width: 450px;
        }

        .user-action-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 7px 11px;
            min-height: 36px;
            border-radius: 5px;
            font-size: 11px;
            font-weight: 700;
            text-decoration: none;
            transition: .2s;
            border: 1px solid transparent;
            flex-shrink: 0;
            white-space: nowrap;
        }

        .edit-btn {
            background: #fff5d9;
            color: #89651d;
            border-color: #ead9a7;
        }

        .edit-btn:hover {
            background: #f7e9bd;
            color: #765619;
        }

        .reset-btn {
            background: #eaf2fc;
            color: #4779b5;
            border-color: #d4e3f5;
        }

        .reset-btn:hover {
            background: #d9e8fa;
            color: #315f94;
        }

        .delete-btn {
            background: #fff0ef;
            color: #c04b43;
            border-color: #f0d0cd;
        }

        .delete-btn:hover {
            background: #f9ddda;
            color: #a3312b;
        }

        /* ==========================================
   EMPTY STATE
========================================== */

        .empty-user-data {
            padding: 40px 15px !important;
            text-align: center;
            color: #999;
            font-size: 12px;
        }

        .empty-user-data i {
            display: block;
            font-size: 30px;
            margin-bottom: 9px;
            color: #ccc;
        }

        /* ==========================================
   TABLE HEADER
========================================== */

        .user-table-heading>.user-section-heading {
            width: 100%;
        }

        .user-table-heading {
            display: flex;
            align-items: center;
            width: 100%;
        }


        /* ==========================================
           SEARCH & FILTER
        ========================================== */
        .user-filter-panel {
            display: grid;
            grid-template-columns: minmax(0, 2fr) minmax(150px, 1fr) minmax(170px, 1fr);
            gap: 14px 16px;
            padding: 18px 20px;
            background: #fcfcfb;
            border-top: 1px solid #eee;
            border-bottom: 1px solid #eee;
            align-items: end;
        }
        .user-filter-field { min-width: 0; width: 100%; }
        .user-filter-date-field { grid-column: 1 / -1; }
        .user-filter-date-range {
            display: grid !important;
            grid-template-columns: repeat(2, minmax(0, 220px));
            gap: 10px !important;
            width: 100%;
        }
        .user-filter-date-range .form-control {
            width: 100%;
            min-width: 0;
        }
        .user-filter-field label {
            display: block;
            margin-bottom: 6px;
            color: #777;
            font-size: 10px;
            font-weight: 750;
            letter-spacing: .35px;
            text-transform: uppercase;
        }
        .user-filter-field .form-control,
        .user-filter-field .form-select {
            min-height: 38px;
            border-color: #e5e5e2;
            border-radius: 7px;
            font-size: 12px;
            box-shadow: none;
        }
        .user-filter-field .form-control:focus,
        .user-filter-field .form-select:focus {
            border-color: #c6a34a;
            box-shadow: 0 0 0 3px rgba(198,163,74,.12);
        }
        .user-filter-bottom {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 10px 18px;
            background: #fff;
        }
        .user-filter-count { color: #888; font-size: 11px; }
        .user-filter-reset {
            padding: 5px 10px;
            border: 1px solid #e8dfc9;
            border-radius: 6px;
            background: #fffaf0;
            color: #8b6a24;
            font-size: 11px;
            font-weight: 700;
        }
        .user-filter-reset:hover { background: #f5edda; }
        .filter-no-results td {
            padding: 28px 12px !important;
            color: #999;
            text-align: center;
            font-size: 12px;
        }
        @media (max-width: 1100px) {
            .user-filter-panel { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .user-filter-date-field { grid-column: 1 / -1; }
        }
        @media (max-width: 576px) {
            .user-filter-panel { grid-template-columns: minmax(0, 1fr); padding: 14px; }
            .user-filter-date-field { grid-column: auto; }
            .user-filter-date-range { grid-template-columns: minmax(0, 1fr); }
        }

        /* ==========================================
   RESPONSIVE
========================================== */

        @media (max-width: 768px) {

            .user-section-heading {
                align-items: flex-start;
                flex-direction: column;
                gap: 12px;
            }

            .user-section-heading>div:first-child {
                width: 100%;
            }

            .user-management-table {
                min-width: 1050px;
            }

            .user-action-group {
                min-width: 370px;
            }

            .user-table-panel {
                overflow: hidden;
            }

        }
    </style>

</head>

<body class="admin-page">

    <?php require_once __DIR__ . '/../partials/header_admin.php'; ?>

    <main class="dashboard-content">

        <!-- ==================================
         PAGE HEADING
    ================================== -->

        <section class="dashboard-heading">

            <div>

                <span class="dashboard-subtitle">
                    ADMINISTRATOR PANEL
                </span>

                <h1>Manajemen User</h1>

                <p>
                    Kelola akun administrator dan pengguna sistem keuangan secara terpisah.
                </p>

            </div>

        </section>


        <!-- ==================================
         STATISTIK
    ================================== -->

        <section class="user-summary">

            <div class="user-summary-card">

                <div class="user-summary-icon">
                    <i class="bi bi-people"></i>
                </div>

                <div>
                    <span>Total Akun</span>
                    <h3><?= number_format($totalSemua, 0, ',', '.'); ?></h3>
                </div>

            </div>


            <div class="user-summary-card">

                <div class="user-summary-icon admin-summary-icon">
                    <i class="bi bi-shield-lock"></i>
                </div>

                <div>
                    <span>Administrator</span>
                    <h3><?= number_format($totalAdmin, 0, ',', '.'); ?></h3>
                </div>

            </div>


            <div class="user-summary-card">

                <div class="user-summary-icon regular-summary-icon">
                    <i class="bi bi-person"></i>
                </div>

                <div>
                    <span>Pengguna</span>
                    <h3><?= number_format($totalUser, 0, ',', '.'); ?></h3>
                </div>

            </div>


            <div class="user-summary-card">

                <div class="user-summary-icon active-summary-icon">
                    <i class="bi bi-person-check"></i>
                </div>

                <div>
                    <span>Akun Aktif</span>
                    <h3><?= number_format($totalAktif, 0, ',', '.'); ?></h3>
                </div>

            </div>

        </section>

        <?php
        $statusMessages = [
            'deleted' => ['success', 'Akun berhasil dihapus.'],
            'wrong_password' => ['danger', 'Password administrator salah. Penghapusan dibatalkan.'],
            'password_required' => ['warning', 'Password administrator wajib dimasukkan.'],
            'csrf_error' => ['danger', 'Token keamanan tidak valid. Silakan muat ulang halaman dan coba kembali.'],
            'invalid_session' => ['danger', 'Sesi administrator tidak valid. Silakan login kembali.'],
            'cannot_delete_self' => ['warning', 'Akun yang sedang digunakan tidak bisa dihapus.'],
            'cannot_reset_self' => ['warning', 'Gunakan pengaturan profil untuk mengganti password akun sendiri.'],
            'last_active_admin' => ['warning', 'Administrator aktif terakhir tidak boleh dihapus.'],
            'has_transactions' => ['warning', 'Akun masih memiliki riwayat transaksi. Akun tidak dihapus agar data keuangan tetap aman.'],
            'account_not_found' => ['warning', 'Akun tidak ditemukan.'],
            'invalid_id' => ['warning', 'ID akun tidak valid.'],
            'invalid_role' => ['warning', 'Role akun tidak dikenali.'],
            'delete_failed' => ['danger', 'Akun gagal dihapus. Periksa log server atau relasi database.'],
            'reset_failed' => ['danger', 'Password gagal direset. Silakan coba lagi.'],
        ];
        $pageStatus = $_GET['status'] ?? '';
        if (isset($statusMessages[$pageStatus])):
            [$alertType, $alertText] = $statusMessages[$pageStatus];
        ?>
            <div class="alert alert-<?= e($alertType); ?> alert-dismissible fade show mt-3" role="alert">
                <?= e($alertText); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        <?php endif; ?>

        <?php if (!empty($_SESSION['reset_password_flash'])): ?>
            <?php
            $resetFlash = $_SESSION['reset_password_flash'];
            unset($_SESSION['reset_password_flash']);
            ?>
            <div class="alert alert-success mt-3" role="alert">
                <strong><i class="bi bi-check-circle-fill me-1"></i> Password berhasil direset.</strong>
                <div class="mt-2">Akun: <strong><?= e($resetFlash['name'] ?? ''); ?></strong></div>
                <div class="mt-1">Password sementara:
                    <code id="temporaryPassword"><?= e($resetFlash['password'] ?? ''); ?></code>
                    <button type="button" class="btn btn-sm btn-outline-success ms-2" onclick="copyTemporaryPassword()">
                        <i class="bi bi-clipboard"></i> Salin
                    </button>
                </div>
                <small class="d-block mt-2">Salin dan berikan password ini kepada pemilik akun. Password hanya ditampilkan sekali.</small>
            </div>
        <?php endif; ?>



        <?php if (!$userCreatedColumn): ?>
            <div class="alert alert-info small mt-3">
                <i class="bi bi-info-circle me-1"></i>
                Kolom tanggal pembuatan akun belum ditemukan pada tabel users. Pencarian, filter status, dan pengurutan nama tetap aktif; filter tanggal dan pengurutan berdasarkan tanggal belum tersedia.
            </div>
        <?php endif; ?>

        <!-- ==================================
         MANAJEMEN ADMINISTRATOR
    ================================== -->

        <section class="user-section">

            <div class="user-table-panel">

                <div class="user-table-heading">

                    <div class="user-section-heading">

                        <div>

                            <div class="section-title-wrap">

                                <span class="section-icon section-icon-admin">
                                    <i class="bi bi-shield-lock-fill"></i>
                                </span>

                                <h3>Manajemen Administrator</h3>

                            </div>

                            <p>
                                Daftar akun yang memiliki hak akses administrator.
                            </p>

                        </div>

                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <span class="section-count">
                                <?= $totalAdmin; ?> Administrator
                            </span>

                            <a href="user_tambah.php?role=admin" class="btn-add-user">
                                <span>+</span>
                                Tambah Administrator
                            </a>
                        </div>

                    </div>

                </div>


                                <div class="user-filter-panel" data-user-filter="admin">
                    <div class="user-filter-field">
                        <label><i class="bi bi-search me-1"></i> Cari administrator</label>
                        <input type="search" class="form-control" data-filter-search placeholder="Cari nama atau email..." autocomplete="off">
                    </div>
                    <div class="user-filter-field">
                        <label>Status akun</label>
                        <select class="form-select" data-filter-status>
                            <option value="">Semua status</option>
                            <option value="aktif">Aktif</option>
                            <option value="nonaktif">Nonaktif</option>
                        </select>
                    </div>
                    <div class="user-filter-field">
                        <label>Urutkan</label>
                        <select class="form-select" data-filter-sort>
                            <option value="name_asc">Nama A–Z</option>
                            <option value="name_desc">Nama Z–A</option>
                            <option value="date_desc" <?= !$userCreatedColumn ? 'disabled' : ''; ?>>Terbaru dibuat</option>
                            <option value="date_asc" <?= !$userCreatedColumn ? 'disabled' : ''; ?>>Terlama dibuat</option>
                        </select>
                    </div>
                    <div class="user-filter-field user-filter-date-field">
                        <label>Rentang tanggal dibuat</label>
                        <div class="user-filter-date-range">
                            <input type="date" class="form-control" data-filter-date-from aria-label="Tanggal mulai" <?= !$userCreatedColumn ? 'disabled' : ''; ?>>
                            <input type="date" class="form-control" data-filter-date-to aria-label="Tanggal akhir" <?= !$userCreatedColumn ? 'disabled' : ''; ?>>
                        </div>
                    </div>
                </div>
                <div class="user-filter-bottom" data-filter-footer>
                    <span class="user-filter-count" data-filter-count>Menampilkan semua administrator</span>
                    <button type="button" class="user-filter-reset" data-filter-reset><i class="bi bi-arrow-counterclockwise me-1"></i>Reset Filter</button>
                </div>

<div class="table-responsive">

                    <table class="table user-management-table align-middle">

                        <thead>

                            <tr>
                                <th width="65">No.</th>
                                <th>Nama Administrator</th>
                                <th>Email</th>
                                <th width="125">Status</th>
                                <th width="300">Aksi</th>
                            </tr>

                        </thead>


                        <tbody>

                            <?php if ($totalAdmin > 0): ?>

                                <?php $no = 1; ?>

                                <?php while ($admin = mysqli_fetch_assoc($dataAdmin)): ?>

                                    <?php
                                        $adminCreatedRaw = $admin['created_at'] ?? '';
                                        $adminCreatedTimestamp = $adminCreatedRaw ? strtotime($adminCreatedRaw) : false;
                                        $adminCreatedIso = $adminCreatedTimestamp ? date('Y-m-d', $adminCreatedTimestamp) : '';
                                    ?>
                                    <tr data-user-row
                                        data-name="<?= e(strtolower($admin['name'])); ?>"
                                        data-email="<?= e(strtolower($admin['email'])); ?>"
                                        data-status="<?= e(strtolower($admin['status'])); ?>"
                                        data-created="<?= e($adminCreatedIso); ?>">

                                        <td class="user-number">
                                            <?= $no++; ?>
                                        </td>


                                        <td>

                                            <div class="user-name-cell">

                                                <div class="user-avatar">
                                                    <?= e(strtoupper(substr($admin['name'], 0, 1))); ?>
                                                </div>

                                                <strong>
                                                    <?= e($admin['name']); ?>
                                                </strong>

                                            </div>

                                        </td>


                                        <td class="user-email">
                                            <?= e($admin['email']); ?>
                                        </td>


                                        <td>

                                            <span
                                                class="user-status-badge <?= $admin['status'] === 'aktif' ? 'status-active' : 'status-inactive'; ?>">

                                                <span></span>

                                                <?= e(ucfirst($admin['status'])); ?>

                                            </span>

                                        </td>


                                        <td>

                                            <div class="user-action-group">

                                                <a href="user_edit.php?id=<?= (int) $admin['id']; ?>"
                                                    class="user-action-btn edit-btn">
                                                    <i class="bi bi-pencil-square me-1"></i>
                                                    Edit
                                                </a>


                                                <form action="reset_password.php" method="POST" class="d-inline"
                                                    onsubmit="return confirm('Reset password administrator ini?')">
                                                    <input type="hidden" name="id" value="<?= (int) $admin['id']; ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']); ?>">
                                                    <button type="submit" class="user-action-btn reset-btn">
                                                        <i class="bi bi-key me-1"></i> Reset
                                                    </button>
                                                </form>


                                                <form action="user_toggle.php" method="POST" class="status-switch-form"
                                                    onsubmit="return confirm('Yakin ingin mengubah status administrator ini?')">

                                                    <input type="hidden" name="id" value="<?= (int) $admin['id']; ?>">

                                                    <input type="hidden" name="csrf_token"
                                                        value="<?= e($_SESSION['csrf_token']); ?>">

                                                    <label class="status-switch">

                                                        <input type="checkbox" name="toggle" value="1"
                                                            <?= $admin['status'] === 'aktif' ? 'checked' : ''; ?>
                                                            onchange="this.form.requestSubmit()"
                                                            aria-label="Ubah status administrator">

                                                        <span class="status-switch-slider"></span>

                                                    </label>

                                                    <span
                                                        class="switch-label <?= $admin['status'] === 'aktif' ? 'switch-active' : 'switch-inactive'; ?>">

                                                        <?= $admin['status'] === 'aktif' ? 'Aktif' : 'Nonaktif'; ?>

                                                    </span>

                                                </form>

                                                <?php if ((int) $admin['id'] !== (int) ($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0)): ?>
                                                    <a href="user_delete.php?id=<?= (int) $admin['id']; ?>"
                                                       class="user-action-btn delete-btn"
                                                       onclick="return confirm('Lanjutkan ke verifikasi penghapusan administrator ini?');">
                                                        <i class="bi bi-trash me-1"></i> Hapus
                                                    </a>
                                                <?php endif; ?>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endwhile; ?>

                            <?php else: ?>

                                <tr>

                                    <td colspan="5" class="empty-user-data">

                                        <i class="bi bi-shield-lock"></i>

                                        Belum ada akun administrator.

                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>


                <div class="user-table-footer">

                    <span>
                        Menampilkan <?= $totalAdmin; ?> administrator
                    </span>

                    <span>
                        Sistem Keuangan
                    </span>

                </div>

            </div>

        </section>


        <!-- ==================================
         MANAJEMEN PENGGUNA
    ================================== -->

        <section class="user-section">

            <div class="user-table-panel">

                <div class="user-table-heading">

                    <div class="user-section-heading">

                        <div>

                            <div class="section-title-wrap">

                                <span class="section-icon section-icon-user">
                                    <i class="bi bi-people-fill"></i>
                                </span>

                                <h3>Manajemen Pengguna</h3>

                            </div>

                            <p>
                                Daftar akun pengguna yang terdaftar dalam sistem keuangan.
                            </p>

                        </div>


                        <div class="d-flex align-items-center gap-2 flex-wrap">

                            <span class="section-count">
                                <?= $totalUser; ?> User
                            </span>

                            <a href="user_tambah.php?role=user" class="btn-add-user">

                                <span>+</span>

                                Tambah User

                            </a>

                        </div>

                    </div>

                </div>


                                <div class="user-filter-panel" data-user-filter="user">
                    <div class="user-filter-field">
                        <label><i class="bi bi-search me-1"></i> Cari pengguna</label>
                        <input type="search" class="form-control" data-filter-search placeholder="Cari nama atau email..." autocomplete="off">
                    </div>
                    <div class="user-filter-field">
                        <label>Status akun</label>
                        <select class="form-select" data-filter-status>
                            <option value="">Semua status</option>
                            <option value="aktif">Aktif</option>
                            <option value="nonaktif">Nonaktif</option>
                        </select>
                    </div>
                    <div class="user-filter-field">
                        <label>Urutkan</label>
                        <select class="form-select" data-filter-sort>
                            <option value="name_asc">Nama A–Z</option>
                            <option value="name_desc">Nama Z–A</option>
                            <option value="date_desc" <?= !$userCreatedColumn ? 'disabled' : ''; ?>>Terbaru dibuat</option>
                            <option value="date_asc" <?= !$userCreatedColumn ? 'disabled' : ''; ?>>Terlama dibuat</option>
                        </select>
                    </div>
                    <div class="user-filter-field user-filter-date-field">
                        <label>Rentang tanggal dibuat</label>
                        <div class="user-filter-date-range">
                            <input type="date" class="form-control" data-filter-date-from aria-label="Tanggal mulai" <?= !$userCreatedColumn ? 'disabled' : ''; ?>>
                            <input type="date" class="form-control" data-filter-date-to aria-label="Tanggal akhir" <?= !$userCreatedColumn ? 'disabled' : ''; ?>>
                        </div>
                    </div>
                </div>
                <div class="user-filter-bottom" data-filter-footer>
                    <span class="user-filter-count" data-filter-count>Menampilkan semua pengguna</span>
                    <button type="button" class="user-filter-reset" data-filter-reset><i class="bi bi-arrow-counterclockwise me-1"></i>Reset Filter</button>
                </div>

<div class="table-responsive">

                    <table class="table user-management-table align-middle">

                        <thead>

                            <tr>
                                <th width="65">No.</th>
                                <th>Nama Pengguna</th>
                                <th>Email</th>
                                <th width="125">Status</th>
                                <th width="330">Aksi</th>
                            </tr>

                        </thead>


                        <tbody>

                            <?php if ($totalUser > 0): ?>

                                <?php $no = 1; ?>

                                <?php while ($user = mysqli_fetch_assoc($dataUser)): ?>

                                    <?php
                                        $userCreatedRaw = $user['created_at'] ?? '';
                                        $userCreatedTimestamp = $userCreatedRaw ? strtotime($userCreatedRaw) : false;
                                        $userCreatedIso = $userCreatedTimestamp ? date('Y-m-d', $userCreatedTimestamp) : '';
                                    ?>
                                    <tr data-user-row
                                        data-name="<?= e(strtolower($user['name'])); ?>"
                                        data-email="<?= e(strtolower($user['email'])); ?>"
                                        data-status="<?= e(strtolower($user['status'])); ?>"
                                        data-created="<?= e($userCreatedIso); ?>">

                                        <td class="user-number">
                                            <?= $no++; ?>
                                        </td>


                                        <td>

                                            <div class="user-name-cell">

                                                <div class="user-avatar">
                                                    <?= e(strtoupper(substr($user['name'], 0, 1))); ?>
                                                </div>

                                                <strong>
                                                    <?= e($user['name']); ?>
                                                </strong>

                                            </div>

                                        </td>


                                        <td class="user-email">
                                            <?= e($user['email']); ?>
                                        </td>


                                        <td>

                                            <span
                                                class="user-status-badge <?= $user['status'] === 'aktif' ? 'status-active' : 'status-inactive'; ?>">

                                                <span></span>

                                                <?= e(ucfirst($user['status'])); ?>

                                            </span>

                                        </td>


                                        <td>

                                            <div class="user-action-group">

                                                <a href="user_edit.php?id=<?= (int) $user['id']; ?>"
                                                    class="user-action-btn edit-btn">
                                                    <i class="bi bi-pencil-square me-1"></i>
                                                    Edit
                                                </a>


                                                <form action="reset_password.php" method="POST" class="d-inline"
                                                    onsubmit="return confirm('Reset password pengguna ini?')">
                                                    <input type="hidden" name="id" value="<?= (int) $user['id']; ?>">
                                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']); ?>">
                                                    <button type="submit" class="user-action-btn reset-btn">
                                                        <i class="bi bi-key me-1"></i> Reset
                                                    </button>
                                                </form>


                                                <form action="user_toggle.php" method="POST" class="status-switch-form"
                                                    onsubmit="return confirm('Yakin ingin mengubah status pengguna ini?')">

                                                    <input type="hidden" name="id" value="<?= (int) $user['id']; ?>">

                                                    <input type="hidden" name="csrf_token"
                                                        value="<?= e($_SESSION['csrf_token']); ?>">

                                                    <label class="status-switch">

                                                        <input type="checkbox" name="toggle" value="1"
                                                            <?= $user['status'] === 'aktif' ? 'checked' : ''; ?>
                                                            onchange="this.form.requestSubmit()"
                                                            aria-label="Ubah status pengguna">

                                                        <span class="status-switch-slider"></span>

                                                    </label>

                                                    <span
                                                        class="switch-label <?= $user['status'] === 'aktif' ? 'switch-active' : 'switch-inactive'; ?>">

                                                        <?= $user['status'] === 'aktif' ? 'Aktif' : 'Nonaktif'; ?>

                                                    </span>

                                                </form>


                                                <a href="user_delete.php?id=<?= (int) $user['id']; ?>"
                                                   class="user-action-btn delete-btn"
                                                   onclick="return confirm('Lanjutkan ke verifikasi penghapusan akun pengguna ini?');">
                                                    <i class="bi bi-trash me-1"></i> Hapus
                                                </a>

                                            </div>

                                        </td>

                                    </tr>

                                <?php endwhile; ?>

                            <?php else: ?>

                                <tr>

                                    <td colspan="5" class="empty-user-data">

                                        <i class="bi bi-people"></i>

                                        Belum ada pengguna yang terdaftar.

                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>


                <div class="user-table-footer">

                    <span>
                        Menampilkan <?= $totalUser; ?> pengguna
                    </span>

                    <span>
                        Sistem Keuangan
                    </span>

                </div>

            </div>

        </section>


        <?php include __DIR__ . '/../partials/footer.php'; ?>

    </main>



    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>

        // ==========================================
        // SEARCH, FILTER, SORT MANAJEMEN USER
        // ==========================================
        document.querySelectorAll('[data-user-filter]').forEach((panel) => {
            const tablePanel = panel.nextElementSibling.nextElementSibling;
            const tbody = tablePanel ? tablePanel.querySelector('tbody') : null;
            if (!tbody) return;

            const searchInput = panel.querySelector('[data-filter-search]');
            const statusSelect = panel.querySelector('[data-filter-status]');
            const sortSelect = panel.querySelector('[data-filter-sort]');
            const dateFrom = panel.querySelector('[data-filter-date-from]');
            const dateTo = panel.querySelector('[data-filter-date-to]');
            const footer = panel.nextElementSibling;
            const countLabel = footer ? footer.querySelector('[data-filter-count]') : null;
            const resetButton = footer ? footer.querySelector('[data-filter-reset]') : null;
            const originalRows = Array.from(tbody.querySelectorAll('tr[data-user-row]'));
            const emptyRow = document.createElement('tr');
            emptyRow.className = 'filter-no-results';
            emptyRow.innerHTML = `<td colspan="5"><i class="bi bi-search me-1"></i> Tidak ada akun yang sesuai dengan pencarian atau filter.</td>`;

            function applyUserFilters() {
                const keyword = (searchInput.value || '').trim().toLocaleLowerCase('id');
                const status = statusSelect.value;
                const from = dateFrom.value;
                const to = dateTo.value;
                const sort = sortSelect.value;

                let visibleRows = originalRows.filter((row) => {
                    const matchesText = !keyword ||
                        row.dataset.name.includes(keyword) ||
                        row.dataset.email.includes(keyword);
                    const matchesStatus = !status || row.dataset.status === status;
                    const created = row.dataset.created || '';
                    const matchesFrom = !from || (created && created >= from);
                    const matchesTo = !to || (created && created <= to);
                    return matchesText && matchesStatus && matchesFrom && matchesTo;
                });

                visibleRows.sort((a, b) => {
                    const nameA = a.dataset.name || '';
                    const nameB = b.dataset.name || '';
                    const dateA = a.dataset.created || '';
                    const dateB = b.dataset.created || '';
                    if (sort === 'name_desc') return nameB.localeCompare(nameA, 'id');
                    if (sort === 'date_desc') return dateB.localeCompare(dateA) || nameA.localeCompare(nameB, 'id');
                    if (sort === 'date_asc') return dateA.localeCompare(dateB) || nameA.localeCompare(nameB, 'id');
                    return nameA.localeCompare(nameB, 'id');
                });

                originalRows.forEach(row => row.hidden = true);
                visibleRows.forEach((row, index) => {
                    row.hidden = false;
                    const numberCell = row.querySelector('.user-number');
                    if (numberCell) numberCell.textContent = index + 1;
                    tbody.appendChild(row);
                });

                if (visibleRows.length === 0 && originalRows.length > 0) {
                    tbody.appendChild(emptyRow);
                } else if (emptyRow.parentNode) {
                    emptyRow.remove();
                }

                if (countLabel) {
                    countLabel.textContent = `Menampilkan ${visibleRows.length} dari ${originalRows.length} akun`;
                }
            }

            [searchInput, statusSelect, sortSelect, dateFrom, dateTo].forEach((control) => {
                control.addEventListener('input', applyUserFilters);
                control.addEventListener('change', applyUserFilters);
            });

            if (resetButton) {
                resetButton.addEventListener('click', () => {
                    searchInput.value = '';
                    statusSelect.value = '';
                    sortSelect.value = 'name_asc';
                    dateFrom.value = '';
                    dateTo.value = '';
                    applyUserFilters();
                });
            }

            applyUserFilters();
        });

        function copyTemporaryPassword() {
            const element = document.getElementById('temporaryPassword');
            if (!element) return;
            const password = element.textContent.trim();
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(password)
                    .then(() => alert('Password sementara berhasil disalin.'))
                    .catch(() => alert('Gagal menyalin. Silakan salin secara manual.'));
            } else {
                alert('Silakan salin password sementara secara manual.');
            }
        }
    </script>
</body>

</html>