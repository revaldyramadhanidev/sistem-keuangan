
<?php

// ==========================================
// AUTHENTICATION
// ==========================================

require_once __DIR__ . '/auth_check.php';

// Session dan koneksi database sudah dikelola auth_check.php.

// ==========================================
// HELPER
// ==========================================

if (!function_exists('e')) {
    function e($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

// ==========================================
// CSRF TOKEN
// ==========================================

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ==========================================
// VALIDASI ID
// ==========================================

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    header("Location: users.php");
    exit;
}

// ==========================================
// AMBIL DATA USER
// ==========================================

$stmt = mysqli_prepare(
    $conn,
    "SELECT id, name, email, role, status
     FROM users
     WHERE id = ?
     LIMIT 1"
);

if (!$stmt) {
    error_log('Edit User Prepare Error: ' . mysqli_error($conn));
    exit('Terjadi kesalahan saat mengambil data akun.');
}

mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$user = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);

// ==========================================
// VALIDASI AKUN
// ==========================================

if (!$user) {
    header("Location: users.php?error=not_found");
    exit;
}

// Hanya akun dengan role yang didukung
if (!in_array($user['role'], ['admin', 'user'], true)) {
    header("Location: users.php?error=invalid_role");
    exit;
}

// ==========================================
// INFORMASI ROLE
// ==========================================

$isAdmin = ($user['role'] === 'admin');

$roleLabel = $isAdmin ? 'Administrator' : 'Pengguna';

$roleDescription = $isAdmin
    ? 'Akun dengan hak akses administrator sistem.'
    : 'Akun pengguna yang mengelola data keuangan miliknya.';

$roleClass = $isAdmin ? 'edit-role-admin' : 'edit-role-user';

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit <?= e($roleLabel); ?> | Sistem Keuangan</title>

    <!-- Bootstrap -->
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <!-- Bootstrap Icons -->
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
        rel="stylesheet"
    >

    <!-- Admin CSS -->
    <link rel="stylesheet" href="../assets/css/admin.css">

    <style>

        /* ==================================
           PAGE CONTENT
        ================================== */

        .edit-user-content {
            padding: 28px 32px;
            background: #f5f5f3;
            min-height: calc(100vh - 100px);
        }

        .edit-page-heading {
            margin-bottom: 25px;
        }

        .edit-page-heading .eyebrow {
            color: #999;
            font-size: 11px;
            letter-spacing: 1px;
            font-weight: 700;
        }

        .edit-page-heading h2 {
            font-size: 23px;
            font-weight: 750;
            color: #222;
            margin: 5px 0;
        }

        .edit-page-heading p {
            font-size: 13px;
            color: #888;
            margin: 0;
        }

        /* ==================================
           FORM CARD
        ================================== */

        .edit-user-card {
            background: #fff;
            border: 1px solid #e9e9e9;
            border-radius: 11px;
            max-width: 850px;
            overflow: hidden;
        }

        .edit-user-card-header {
            padding: 20px 24px;
            border-bottom: 1px solid #eee;
            font-size: 15px;
            font-weight: 700;
            color: #252525;
        }

        .edit-user-card-body {
            padding: 25px;
        }

        /* ==================================
           FORM INPUT
        ================================== */

        .edit-form-group {
            margin-bottom: 21px;
        }

        .edit-form-label {
            display: block;
            font-size: 12px;
            font-weight: 700;
            color: #444;
            margin-bottom: 8px;
        }

        .edit-form-control {
            width: 100%;
            min-height: 44px;
            padding: 10px 13px;
            border: 1px solid #dedede;
            border-radius: 6px;
            background: #fff;
            color: #333;
            font-size: 13px;
            outline: none;
        }

        .edit-form-control:focus {
            border-color: #d6ad45;
            box-shadow: 0 0 0 3px rgba(214, 173, 69, .12);
        }

        .edit-form-help {
            color: #999;
            font-size: 10px;
            margin-top: 6px;
        }

        /* ==================================
           ROLE INFORMATION
        ================================== */

        .edit-role-preview {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            padding: 15px;
            background: #f8f8f6;
            border: 1px solid #eaeaea;
            border-radius: 7px;
        }

        .edit-role-preview strong {
            display: block;
            font-size: 13px;
            color: #333;
        }

        .edit-role-preview small {
            display: block;
            margin-top: 4px;
            font-size: 11px;
            color: #999;
        }

        .edit-role-badge {
            padding: 7px 12px;
            border-radius: 5px;
            font-size: 10px;
            font-weight: 750;
            white-space: nowrap;
        }

        .edit-role-admin {
            background: #f4ecd7;
            color: #8a6a24;
        }

        .edit-role-user {
            background: #eaf2fc;
            color: #4779b5;
        }

        /* ==================================
           ACCOUNT INFORMATION
        ================================== */

        .edit-info-box {
            padding: 15px;
            background: #faf7ef;
            border: 1px solid #eee3c5;
            border-radius: 7px;
            color: #75612f;
            font-size: 11px;
            line-height: 1.7;
        }

        /* ==================================
           BUTTONS
        ================================== */

        .edit-btn-gold {
            background: #d6ad45;
            border: 1px solid #d6ad45;
            color: #211b0d;
            padding: 11px 18px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: .2s;
        }

        .edit-btn-gold:hover {
            background: #e5c46e;
            border-color: #e5c46e;
        }

        .edit-btn-back {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 11px 18px;
            border: 1px solid #ddd;
            background: #fff;
            color: #555;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
        }

        .edit-btn-back:hover {
            background: #f5f5f5;
            color: #333;
        }

        /* ==================================
           RESPONSIVE
        ================================== */

        @media(max-width: 767px) {

            .edit-user-content {
                padding: 22px 16px;
            }

            .edit-user-card-body {
                padding: 18px;
            }

        }

    </style>

</head>

<body class="admin-page">

<?php require_once __DIR__ . '/../partials/header_admin.php'; ?>

<main class="dashboard-content">

    <div class="edit-user-content">

        <!-- PAGE HEADING -->

        <div class="edit-page-heading">

            <div class="eyebrow">
                USER MANAGEMENT
            </div>

            <h2>Edit <?= e($roleLabel); ?></h2>

            <p>
                Perbarui informasi akun yang terdaftar dalam sistem keuangan.
            </p>

        </div>


        <!-- FORM CARD -->

        <section class="edit-user-card">

            <div class="edit-user-card-header">

                <i class="bi bi-person-gear me-2"></i>

                Informasi Akun <?= e($roleLabel); ?>

            </div>


            <div class="edit-user-card-body">

                <form action="user_proses.php" method="POST">

                    <!-- CSRF -->
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_token']); ?>"
                    >

                    <!-- ACTION -->
                    <input
                        type="hidden"
                        name="aksi"
                        value="edit"
                    >

                    <!-- USER ID -->
                    <input
                        type="hidden"
                        name="id"
                        value="<?= (int) $user['id']; ?>"
                    >


                    <!-- NAMA -->

                    <div class="edit-form-group">

                        <label class="edit-form-label" for="name">
                            Nama Lengkap
                        </label>

                        <input
                            type="text"
                            class="edit-form-control"
                            id="name"
                            name="name"
                            value="<?= e($user['name']); ?>"
                            placeholder="Masukkan nama lengkap"
                            minlength="3"
                            maxlength="100"
                            autocomplete="name"
                            required
                        >

                        <div class="edit-form-help">
                            Nama minimal 3 karakter dan maksimal 100 karakter.
                        </div>

                    </div>


                    <!-- EMAIL -->

                    <div class="edit-form-group">

                        <label class="edit-form-label" for="email">
                            Alamat Email
                        </label>

                        <input
                            type="email"
                            class="edit-form-control"
                            id="email"
                            name="email"
                            value="<?= e($user['email']); ?>"
                            placeholder="contoh@email.com"
                            maxlength="100"
                            autocomplete="email"
                            required
                        >

                        <div class="edit-form-help">
                            Email digunakan sebagai username untuk login.
                        </div>

                    </div>


                    <!-- ROLE -->

                    <div class="edit-form-group">

                        <label class="edit-form-label">
                            Hak Akses
                        </label>

                        <div class="edit-role-preview">

                            <div>

                                <strong>
                                    <?= e($roleLabel); ?>
                                </strong>

                                <small>
                                    <?= e($roleDescription); ?>
                                </small>

                            </div>

                            <span class="edit-role-badge <?= $roleClass; ?>">

                                <?= e(strtoupper($user['role'])); ?>

                            </span>

                        </div>

                        <div class="edit-form-help">
                            Hak akses tidak dapat diubah melalui formulir ini.
                        </div>

                    </div>


                    <!-- STATUS -->

                    <div class="edit-form-group">

                        <label class="edit-form-label">
                            Status Akun
                        </label>

                        <div class="edit-role-preview">

                            <div>

                                <strong>
                                    <?= $user['status'] === 'aktif' ? 'Akun Aktif' : 'Akun Nonaktif'; ?>
                                </strong>

                                <small>
                                    Status akun saat ini.
                                </small>

                            </div>

                            <span class="badge <?= $user['status'] === 'aktif' ? 'text-bg-success' : 'text-bg-danger'; ?>">
                                <?= e(ucfirst($user['status'])); ?>
                            </span>

                        </div>

                    </div>


                    <!-- INFORMATION -->

                    <div class="edit-info-box">

                        <strong>
                            <i class="bi bi-info-circle me-1"></i>
                            Informasi Pengeditan
                        </strong>

                        <ul class="mb-0 mt-2 ps-3">

                            <li>Pastikan nama akun sudah benar.</li>

                            <li>Email tidak boleh sama dengan akun lain.</li>

                            <li>Hak akses akun dipertahankan sesuai role saat ini.</li>

                            <li>Password tidak diubah melalui halaman ini.</li>

                        </ul>

                    </div>


                    <!-- BUTTONS -->

                    <div class="d-flex justify-content-end flex-wrap gap-2 mt-4">

                        <a href="users.php" class="edit-btn-back">

                            <i class="bi bi-arrow-left me-1"></i>

                            Kembali

                        </a>


                        <button type="submit" class="edit-btn-gold">

                            <i class="bi bi-check-circle me-1"></i>

                            Simpan Perubahan

                        </button>

                    </div>

                </form>

            </div>

        </section>

        <?php include __DIR__ . '/../partials/footer.php'; ?>

    </div>

</main>

</body>
</html>
