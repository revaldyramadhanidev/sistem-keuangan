
<?php
/*
|--------------------------------------------------------------------------
| 1. AUTHENTICATION
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/auth_check.php';

// auth_check.php sudah mengelola session dan koneksi database ($conn).

if (
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'admin' ||
    empty($_SESSION['user_id'])
) {
    header("Location: ../auth/login.php");
    exit;
}

$admin_id = (int) $_SESSION['user_id'];

$success = '';
$error = '';

/*
|--------------------------------------------------------------------------
| 2. HELPER
|--------------------------------------------------------------------------
*/

if (!function_exists('settings_e')) {
    function settings_e($value): string
    {
        return htmlspecialchars(
            (string) ($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

/*
|--------------------------------------------------------------------------
| 3. CSRF TOKEN
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

/*
|--------------------------------------------------------------------------
| 4. AMBIL DATA ADMIN
|--------------------------------------------------------------------------
*/

function getAdminData($conn, int $adminId)
{
    $stmt = mysqli_prepare(
        $conn,
        "SELECT
            id,
            name,
            email,
            password,
            language,
            last_password_change
         FROM users
         WHERE id = ?
           AND role = 'admin'
           AND status = 'aktif'
         LIMIT 1"
    );

    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan data administrator.');
    }

    mysqli_stmt_bind_param($stmt, 'i', $adminId);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $admin = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);

    return $admin ?: null;
}

try {
    $admin = getAdminData($conn, $admin_id);
} catch (Throwable $e) {
    error_log('Admin Settings Error: ' . $e->getMessage());
    http_response_code(500);
    exit('Terjadi kesalahan saat mengambil data administrator.');
}

if (!$admin) {
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax'
            ]
        );
    }

    session_destroy();

    header("Location: ../auth/login.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| 5. PROSES EDIT PROFIL
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['update_profile'])
) {

    $token = $_POST['csrf_token'] ?? '';

    $nama = trim((string) ($_POST['nama'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));

    if (
        !is_string($token) ||
        !hash_equals($csrfToken, $token)
    ) {

        $error = 'Token keamanan tidak valid. Silakan muat ulang halaman.';

    } elseif ($nama === '' || $email === '') {

        $error = 'Nama dan email wajib diisi.';

    } elseif (strlen($nama) > 100) {

        $error = 'Nama maksimal 100 karakter.';

    } elseif (strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = 'Format email tidak valid.';

    } else {

        try {

            // Pastikan email belum digunakan akun lain.
            $check = mysqli_prepare(
                $conn,
                "SELECT id
                 FROM users
                 WHERE email = ?
                   AND id != ?
                 LIMIT 1"
            );

            if (!$check) {
                throw new RuntimeException('Gagal memeriksa email.');
            }

            mysqli_stmt_bind_param(
                $check,
                'si',
                $email,
                $admin_id
            );

            mysqli_stmt_execute($check);

            $checkResult = mysqli_stmt_get_result($check);
            $emailExists = mysqli_fetch_assoc($checkResult);

            mysqli_stmt_close($check);

            if ($emailExists) {

                $error = 'Email tersebut sudah digunakan oleh akun lain.';

            } else {

                $update = mysqli_prepare(
                    $conn,
                    "UPDATE users
                     SET name = ?, email = ?
                     WHERE id = ?
                       AND role = 'admin'
                       AND status = 'aktif'"
                );

                if (!$update) {
                    throw new RuntimeException('Gagal menyiapkan perubahan profil.');
                }

                mysqli_stmt_bind_param(
                    $update,
                    'ssi',
                    $nama,
                    $email,
                    $admin_id
                );

                if (!mysqli_stmt_execute($update)) {
                    throw new RuntimeException('Gagal memperbarui profil.');
                }

                mysqli_stmt_close($update);

                // Perbarui nama pada session bila key tersebut digunakan.
                $_SESSION['name'] = $nama;
                $_SESSION['nama'] = $nama;

                header('Location: pengaturan_admin.php?status=profile_updated');
                exit;
            }

        } catch (Throwable $e) {

            error_log('Update Profile Error: ' . $e->getMessage());
            $error = 'Profil gagal diperbarui. Silakan coba kembali.';

        }
    }
}

/*
|--------------------------------------------------------------------------
| 6. PROSES UBAH PASSWORD
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['ubah_password'])
) {

    $token = $_POST['csrf_token'] ?? '';

    $lama = $_POST['password_lama'] ?? '';
    $baru = $_POST['password_baru'] ?? '';
    $konfirmasi = $_POST['konfirmasi_password'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($csrfToken, $token)
    ) {

        $error = 'Permintaan tidak valid. Silakan muat ulang halaman.';

    } elseif (
        !is_string($lama) ||
        !is_string($baru) ||
        !is_string($konfirmasi) ||
        $lama === '' ||
        $baru === '' ||
        $konfirmasi === ''
    ) {

        $error = 'Semua kolom password wajib diisi.';

    } elseif (!password_verify($lama, $admin['password'])) {

        $error = 'Password lama yang kamu masukkan salah.';

    } elseif (password_verify($baru, $admin['password'])) {

        $error = 'Password baru tidak boleh sama dengan password lama.';

    } elseif (strlen($baru) < 12) {

        $error = 'Password minimal 12 karakter.';

    } elseif (strlen($baru) > 72) {

        $error = 'Password terlalu panjang. Maksimal 72 byte.';

    } elseif (!preg_match('/[A-Z]/', $baru)) {

        $error = 'Password harus mengandung huruf besar.';

    } elseif (!preg_match('/[a-z]/', $baru)) {

        $error = 'Password harus mengandung huruf kecil.';

    } elseif (!preg_match('/[0-9]/', $baru)) {

        $error = 'Password harus mengandung angka.';

    } elseif (!preg_match('/[^a-zA-Z0-9]/', $baru)) {

        $error = 'Password harus mengandung karakter simbol.';

    } elseif ($baru !== $konfirmasi) {

        $error = 'Konfirmasi password tidak cocok.';

    } else {

        try {

            $hash = password_hash($baru, PASSWORD_DEFAULT);

            if ($hash === false) {
                throw new RuntimeException('Gagal mengenkripsi password.');
            }

            $update = mysqli_prepare(
                $conn,
                "UPDATE users
                 SET password = ?,
                     last_password_change = NOW()
                 WHERE id = ?
                   AND role = 'admin'
                   AND status = 'aktif'"
            );

            if (!$update) {
                throw new RuntimeException('Gagal menyiapkan perubahan password.');
            }

            mysqli_stmt_bind_param(
                $update,
                'si',
                $hash,
                $admin_id
            );

            if (!mysqli_stmt_execute($update)) {
                throw new RuntimeException('Gagal memperbarui password.');
            }

            $affected = mysqli_stmt_affected_rows($update);

            mysqli_stmt_close($update);

            if ($affected !== 1) {
                throw new RuntimeException('Akun tidak berhasil diperbarui.');
            }

            /*
             * Logout setelah password berhasil diubah.
             * Administrator harus login kembali.
             */

            $_SESSION = [];

            if (ini_get('session.use_cookies')) {

                $params = session_get_cookie_params();

                setcookie(
                    session_name(),
                    '',
                    [
                        'expires' => time() - 42000,
                        'path' => $params['path'],
                        'domain' => $params['domain'],
                        'secure' => $params['secure'],
                        'httponly' => $params['httponly'],
                        'samesite' => $params['samesite'] ?? 'Lax'
                    ]
                );
            }

            session_destroy();

            header(
                "Location: ../auth/login.php?msg=password_changed"
            );

            exit;

        } catch (Throwable $e) {

            error_log('Change Password Error: ' . $e->getMessage());
            $error = 'Password gagal diperbarui. Silakan coba kembali.';

        }
    }
}

/*
|--------------------------------------------------------------------------
| 7. AMBIL ULANG DATA ADMIN SETELAH PROSES
|--------------------------------------------------------------------------
*/

try {
    $admin = getAdminData($conn, $admin_id);
} catch (Throwable $e) {
    error_log('Refresh Admin Error: ' . $e->getMessage());
    $error = 'Gagal memuat ulang informasi administrator.';
}

if (!$admin) {
    session_destroy();
    header("Location: ../auth/login.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| 8. STATUS NOTIFIKASI
|--------------------------------------------------------------------------
*/

$status = $_GET['status'] ?? '';

if ($status === 'profile_updated') {
    $success = 'Profil administrator berhasil diperbarui.';
}

/*
|--------------------------------------------------------------------------
| 9. FORMAT DATA
|--------------------------------------------------------------------------
*/

$namaAdmin = settings_e($admin['name']);
$emailAdmin = settings_e($admin['email']);

$initialAdmin = strtoupper(
    substr((string) $admin['name'], 0, 1)
);

$language = in_array($admin['language'], ['id', 'en'], true)
    ? $admin['language']
    : 'id';

$tanggalPassword = !empty($admin['last_password_change'])
    ? date(
        'd M Y, H:i',
        strtotime($admin['last_password_change'])
    )
    : 'Belum pernah diubah';

?>

<!DOCTYPE html>
<html lang="<?= settings_e($language); ?>">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Pengaturan Admin | Sistem Keuangan</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
        rel="stylesheet"
    >

    <link rel="stylesheet" href="../assets/css/admin.css">

    <style>

        /* =====================================
           LAYOUT
        ===================================== */

        .settings-content {
            padding-top: 25px;
            padding-bottom: 45px;
        }

        .settings-heading {
            margin-bottom: 28px;
        }

        .settings-heading h1 {
            font-size: 25px;
            margin: 0;
            color: #222;
            font-weight: 750;
        }

        .settings-heading p {
            margin-top: 7px;
            font-size: 13px;
            color: #999;
        }

        .settings-grid {
            display: grid;
            grid-template-columns:
                minmax(260px, .8fr)
                minmax(350px, 1.2fr);
            gap: 22px;
            align-items: start;
        }

        .settings-card {
            background: #fff;
            border: 1px solid #e8e8e3;
            border-radius: 13px;
            overflow: hidden;
            box-shadow: 0 3px 12px rgba(0,0,0,.025);
        }

        .settings-card-header {
            padding: 19px 22px;
            border-bottom: 1px solid #eeeeea;
        }

        .settings-card-header h3 {
            margin: 0;
            font-size: 16px;
            font-weight: 750;
            color: #252525;
        }

        .settings-card-header p {
            margin: 5px 0 0;
            color: #999;
            font-size: 11px;
        }

        .settings-card-body {
            padding: 23px;
        }

        /* =====================================
           PROFILE
        ===================================== */

        .settings-avatar {
            width: 68px;
            height: 68px;
            display: grid;
            place-items: center;
            border-radius: 18px;
            background: #f5f0e3;
            color: #a17d29;
            font-size: 27px;
            font-weight: 800;
            margin-bottom: 18px;
        }

        .settings-profile-name {
            color: #282828;
            font-size: 17px;
            font-weight: 750;
            margin-bottom: 5px;
        }

        .settings-profile-email {
            color: #999;
            font-size: 12px;
            overflow-wrap: anywhere;
        }

        .settings-info {
            padding: 15px 0;
            border-bottom: 1px solid #eeeeea;
        }

        .settings-info:last-child {
            border-bottom: none;
        }

        .settings-info small {
            display: block;
            margin-bottom: 5px;
            color: #999;
            font-size: 11px;
        }

        .settings-info strong {
            color: #333;
            font-size: 13px;
            overflow-wrap: anywhere;
        }

        /* =====================================
           FORM
        ===================================== */

        .settings-form-label {
            display: block;
            margin-bottom: 7px;
            color: #444;
            font-size: 12px;
            font-weight: 700;
        }

        .settings-form-group {
            margin-bottom: 18px;
        }

        .settings-form-group .form-control {
            min-height: 44px;
            border-radius: 8px;
            font-size: 12px;
        }

        .settings-form-group .form-control:focus {
            border-color: #d6ae49;
            box-shadow: 0 0 0 3px rgba(214,174,73,.12);
        }

        .password-input {
            position: relative;
        }

        .password-input .form-control {
            padding-right: 45px;
        }

        .password-toggle {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            color: #999;
            cursor: pointer;
        }

        .password-toggle:hover {
            color: #a17b29;
        }

        /* =====================================
           PASSWORD STRENGTH
        ===================================== */

        .password-strength {
            height: 7px;
            margin-top: 9px;
            border-radius: 10px;
            overflow: hidden;
            background: #eeeeea;
        }

        .password-strength-bar {
            width: 0;
            height: 100%;
            transition: .25s;
            border-radius: 10px;
        }

        .strength-text {
            display: block;
            margin-top: 6px;
            font-size: 11px;
        }

        .password-rules {
            margin-top: 15px;
            padding: 13px 15px;
            background: #fafaf8;
            border-radius: 9px;
        }

        .password-rules p {
            margin: 0 0 8px;
            font-size: 11px;
            font-weight: 700;
            color: #555;
        }

        .password-rules ul {
            margin: 0;
            padding-left: 18px;
            color: #888;
            font-size: 11px;
            line-height: 1.9;
        }

        /* =====================================
           BUTTON
        ===================================== */

        .settings-submit {
            width: 100%;
            margin-top: 10px;
            padding: 12px;
            background: #d6ae49;
            border: 1px solid #d6ae49;
            border-radius: 8px;
            color: #222;
            font-size: 12px;
            font-weight: 750;
        }

        .settings-submit:hover {
            background: #c49c37;
            border-color: #c49c37;
            color: #222;
        }

        .settings-secondary-btn {
            width: 100%;
            margin-top: 8px;
            padding: 11px;
            background: #fff;
            border: 1px solid #dedede;
            border-radius: 8px;
            color: #555;
            font-size: 12px;
            font-weight: 700;
        }

        .settings-secondary-btn:hover {
            background: #f8f8f6;
        }

        .settings-divider {
            margin: 24px 0;
            border: 0;
            border-top: 1px solid #eee;
        }

        /* =====================================
           RESPONSIVE
        ===================================== */

        @media(max-width: 850px) {

            .settings-grid {
                grid-template-columns: 1fr;
            }

        }

        @media(max-width: 560px) {

            .settings-content {
                padding: 15px 16px 90px;
            }

            .settings-card-body {
                padding: 18px;
            }

        }

    </style>

</head>

<body class="admin-page">

<?php require_once __DIR__ . '/../partials/header_admin.php'; ?>

<main class="container-xl settings-content">

    <!-- PAGE HEADING -->

    <div class="settings-heading">

        <span class="dashboard-subtitle">
            ADMINISTRATION
        </span>

        <h1>Pengaturan Admin</h1>

        <p>
            Kelola informasi profil dan keamanan akun administrator.
        </p>

    </div>

    <!-- NOTIFICATION -->

    <?php if ($success !== ''): ?>

        <div class="alert alert-success">
            <i class="bi bi-check-circle me-2"></i>
            <?= settings_e($success); ?>
        </div>

    <?php endif; ?>

    <?php if ($error !== ''): ?>

        <div class="alert alert-danger">
            <i class="bi bi-exclamation-circle me-2"></i>
            <?= settings_e($error); ?>
        </div>

    <?php endif; ?>

    <div class="settings-grid">

        <!-- =================================
             INFORMASI PROFIL
        ================================== -->

        <section class="settings-card">

            <div class="settings-card-header">

                <h3>
                    <i class="bi bi-person-circle me-2"></i>
                    Informasi Administrator
                </h3>

                <p>
                    Informasi identitas akun administrator.
                </p>

            </div>

            <div class="settings-card-body">

                <div class="settings-avatar">
                    <?= settings_e($initialAdmin); ?>
                </div>

                <div class="settings-profile-name">
                    <?= $namaAdmin; ?>
                </div>

                <div class="settings-profile-email">
                    <?= $emailAdmin; ?>
                </div>

                <div class="mt-3">

                    <span class="badge bg-primary">
                        <i class="bi bi-shield-lock me-1"></i>
                        Administrator
                    </span>

                    <span class="badge bg-success">
                        <i class="bi bi-check-circle me-1"></i>
                        Aktif
                    </span>

                </div>

                <hr class="settings-divider">

                <!-- EDIT PROFIL -->

                <h6 class="fw-bold mb-3">
                    Edit Profil
                </h6>

                <form method="POST" autocomplete="off">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= settings_e($csrfToken); ?>"
                    >

                    <div class="settings-form-group">

                        <label class="settings-form-label" for="nama">
                            Nama Lengkap
                        </label>

                        <input
                            type="text"
                            id="nama"
                            name="nama"
                            class="form-control"
                            maxlength="100"
                            value="<?= settings_e($admin['name']); ?>"
                            placeholder="Masukkan nama lengkap"
                            required
                        >

                    </div>

                    <div class="settings-form-group">

                        <label class="settings-form-label" for="email">
                            Email Administrator
                        </label>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="form-control"
                            maxlength="150"
                            value="<?= settings_e($admin['email']); ?>"
                            placeholder="Masukkan email"
                            required
                        >

                    </div>

                    <button
                        type="submit"
                        name="update_profile"
                        value="1"
                        class="settings-submit"
                    >

                        <i class="bi bi-save me-2"></i>
                        Simpan Perubahan Profil

                    </button>

                </form>

                <hr class="settings-divider">

                <!-- INFORMASI AKUN -->

                <div class="settings-info">

                    <small>Hak Akses</small>

                    <strong>Administrator</strong>

                </div>

                <div class="settings-info">

                    <small>Status Akun</small>

                    <strong class="text-success">
                        Aktif
                    </strong>

                </div>

                <div class="settings-info">

                    <small>Password Terakhir Diubah</small>

                    <strong>
                        <?= settings_e($tanggalPassword); ?>
                    </strong>

                </div>

            </div>

        </section>

        <!-- =================================
             KEAMANAN AKUN
        ================================== -->

        <section class="settings-card">

            <div class="settings-card-header">

                <h3>
                    <i class="bi bi-shield-lock me-2"></i>
                    Keamanan Akun
                </h3>

                <p>
                    Perbarui password untuk menjaga keamanan administrator.
                </p>

            </div>

            <div class="settings-card-body">

                <p class="text-muted small mb-4">

                    Gunakan password yang kuat dan tidak mudah ditebak
                    untuk melindungi akun administrator.

                </p>

                <form method="POST" autocomplete="off">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= settings_e($csrfToken); ?>"
                    >

                    <!-- PASSWORD LAMA -->

                    <div class="settings-form-group">

                        <label
                            class="settings-form-label"
                            for="oldPass"
                        >
                            Password Lama
                        </label>

                        <div class="password-input">

                            <input
                                type="password"
                                id="oldPass"
                                name="password_lama"
                                class="form-control"
                                placeholder="Masukkan password lama"
                                autocomplete="current-password"
                                required
                            >

                            <button
                                type="button"
                                class="password-toggle"
                                onclick="togglePassword('oldPass', this)"
                                aria-label="Tampilkan password lama"
                            >
                                <i class="bi bi-eye"></i>
                            </button>

                        </div>

                    </div>

                    <!-- PASSWORD BARU -->

                    <div class="settings-form-group">

                        <label
                            class="settings-form-label"
                            for="newPass"
                        >
                            Password Baru
                        </label>

                        <div class="password-input">

                            <input
                                type="password"
                                id="newPass"
                                name="password_baru"
                                class="form-control"
                                maxlength="72"
                                placeholder="Masukkan password baru"
                                autocomplete="new-password"
                                minlength="12"
                                required
                            >

                            <button
                                type="button"
                                class="password-toggle"
                                onclick="togglePassword('newPass', this)"
                                aria-label="Tampilkan password baru"
                            >
                                <i class="bi bi-eye"></i>
                            </button>

                        </div>

                        <div class="password-strength">

                            <div
                                id="strengthBar"
                                class="password-strength-bar"
                            ></div>

                        </div>

                        <small
                            id="strengthText"
                            class="strength-text text-muted"
                        >
                            Kekuatan password akan ditampilkan di sini.
                        </small>

                    </div>

                    <!-- KONFIRMASI PASSWORD -->

                    <div class="settings-form-group">

                        <label
                            class="settings-form-label"
                            for="confirmPass"
                        >
                            Konfirmasi Password Baru
                        </label>

                        <div class="password-input">

                            <input
                                type="password"
                                id="confirmPass"
                                name="konfirmasi_password"
                                class="form-control"
                                maxlength="72"
                                placeholder="Ulangi password baru"
                                autocomplete="new-password"
                                minlength="12"
                                required
                            >

                            <button
                                type="button"
                                class="password-toggle"
                                onclick="togglePassword('confirmPass', this)"
                                aria-label="Tampilkan konfirmasi password"
                            >
                                <i class="bi bi-eye"></i>
                            </button>

                        </div>

                        <small
                            id="matchText"
                            class="strength-text"
                        ></small>

                    </div>

                    <!-- ATURAN PASSWORD -->

                    <div class="password-rules">

                        <p>
                            <i class="bi bi-shield-check me-1"></i>
                            Ketentuan Password
                        </p>

                        <ul>

                            <li>Minimal 12 karakter.</li>

                            <li>Mengandung huruf besar.</li>

                            <li>Mengandung huruf kecil.</li>

                            <li>Mengandung angka.</li>

                            <li>Mengandung karakter simbol.</li>

                            <li>Tidak boleh sama dengan password lama.</li>

                        </ul>

                    </div>

                    <button
                        type="submit"
                        name="ubah_password"
                        value="1"
                        class="settings-submit"
                    >

                        <i class="bi bi-key me-2"></i>
                        Simpan Password

                    </button>

                </form>

            </div>

        </section>

    </div>

</main>

<?php include __DIR__ . '/../partials/footer.php'; ?>

<script>

/*
|--------------------------------------------------------------------------
| TAMPILKAN / SEMBUNYIKAN PASSWORD
|--------------------------------------------------------------------------
*/

function togglePassword(id, button) {

    const input = document.getElementById(id);
    const icon = button.querySelector('i');

    if (input.type === 'password') {

        input.type = 'text';

        icon.classList.remove('bi-eye');
        icon.classList.add('bi-eye-slash');

    } else {

        input.type = 'password';

        icon.classList.remove('bi-eye-slash');
        icon.classList.add('bi-eye');

    }

}

/*
|--------------------------------------------------------------------------
| PASSWORD STRENGTH
|--------------------------------------------------------------------------
*/

const newPass = document.getElementById('newPass');

const strengthBar = document.getElementById('strengthBar');

const strengthText = document.getElementById('strengthText');

newPass.addEventListener('input', function () {

    const value = this.value;

    let score = 0;

    if (value.length >= 12) score++;
    if (/[A-Z]/.test(value)) score++;
    if (/[a-z]/.test(value)) score++;
    if (/[0-9]/.test(value)) score++;
    if (/[^a-zA-Z0-9]/.test(value)) score++;

    const levels = [
        { color: '#d36767', label: 'Sangat Lemah' },
        { color: '#d58c45', label: 'Lemah' },
        { color: '#d5ad45', label: 'Cukup' },
        { color: '#4b9bd2', label: 'Baik' },
        { color: '#449d6f', label: 'Sangat Kuat' }
    ];

    if (value.length === 0) {

        strengthBar.style.width = '0%';

        strengthText.textContent =
            'Kekuatan password akan ditampilkan di sini.';

        strengthText.style.color = '#999';

        return;
    }

    strengthBar.style.width = (score * 20) + '%';

    // Jika belum ada kriteria yang terpenuhi, gunakan level paling rendah.
    const currentLevel = score > 0
        ? levels[score - 1]
        : { color: '#d36767', label: 'Sangat Lemah' };

    strengthBar.style.background = currentLevel.color;

    strengthText.textContent =
        'Kekuatan password: ' + currentLevel.label;

    strengthText.style.color = currentLevel.color;

});

/*
|--------------------------------------------------------------------------
| CEK KONFIRMASI PASSWORD
|--------------------------------------------------------------------------
*/

const confirmPass = document.getElementById('confirmPass');

const matchText = document.getElementById('matchText');

function checkPasswordMatch() {

    const newValue = newPass.value;

    const confirmValue = confirmPass.value;

    if (confirmValue.length === 0) {

        matchText.textContent = '';

        return;
    }

    if (newValue === confirmValue) {

        matchText.textContent = 'Password cocok.';

        matchText.style.color = '#449d6f';

    } else {

        matchText.textContent = 'Password belum cocok.';

        matchText.style.color = '#d36767';

    }

}

newPass.addEventListener('input', checkPasswordMatch);

confirmPass.addEventListener('input', checkPasswordMatch);

</script>

</body>
</html>
