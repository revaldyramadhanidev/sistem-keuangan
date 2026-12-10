
<?php
/*
|--------------------------------------------------------------------------
| 1. AUTHENTICATION
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/auth_check.php';

if (
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'user' ||
    empty($_SESSION['user_id'])
) {
    header("Location: ../auth/login.php");
    exit;
}

$user_id = (int) $_SESSION['user_id'];

/*
|--------------------------------------------------------------------------
| 2. HELPER OUTPUT
|--------------------------------------------------------------------------
*/

function pengaturan_user_e($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

/*
|--------------------------------------------------------------------------
| 3. CSRF TOKEN
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/*
|--------------------------------------------------------------------------
| 4. AMBIL DATA USER
|--------------------------------------------------------------------------
*/

$stmtUser = mysqli_prepare(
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
     LIMIT 1"
);

if (!$stmtUser) {
    error_log('Pengaturan User: Gagal menyiapkan query user.');

    http_response_code(500);
    exit('Terjadi kesalahan pada sistem. Silakan coba kembali.');
}

mysqli_stmt_bind_param($stmtUser, 'i', $user_id);

if (!mysqli_stmt_execute($stmtUser)) {
    error_log('Pengaturan User: ' . mysqli_stmt_error($stmtUser));

    mysqli_stmt_close($stmtUser);

    http_response_code(500);
    exit('Gagal mengambil data akun.');
}

$resultUser = mysqli_stmt_get_result($stmtUser);

if (!$resultUser) {
    mysqli_stmt_close($stmtUser);

    http_response_code(500);
    exit('Gagal membaca data akun.');
}

$user = mysqli_fetch_assoc($resultUser);

mysqli_stmt_close($stmtUser);

if (!$user) {
    session_unset();
    session_destroy();

    header("Location: ../auth/login.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| 5. INISIALISASI NOTIFIKASI
|--------------------------------------------------------------------------
*/

$success = '';
$error = '';

/*
|--------------------------------------------------------------------------
| 6. PROSES UBAH PASSWORD
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ubah_password'])) {

    /*
    |--------------------------------------------------------------------------
    | VALIDASI CSRF
    |--------------------------------------------------------------------------
    */

    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfToken) ||
        empty($_SESSION['csrf_token']) ||
        !is_string($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $csrfToken)
    ) {
        $error = 'Permintaan tidak valid. Silakan muat ulang halaman.';
    } else {

        /*
        |--------------------------------------------------------------------------
        | AMBIL INPUT PASSWORD
        |--------------------------------------------------------------------------
        */

        $lama = $_POST['password_lama'] ?? '';
        $baru = $_POST['password_baru'] ?? '';
        $konfirmasi = $_POST['konfirmasi_password'] ?? '';

        if (
            !is_string($lama) ||
            !is_string($baru) ||
            !is_string($konfirmasi)
        ) {
            $error = 'Format password tidak valid.';

        } elseif (
            $lama === '' ||
            $baru === '' ||
            $konfirmasi === ''
        ) {
            $error = 'Semua kolom password wajib diisi.';

        /*
        |--------------------------------------------------------------------------
        | VERIFIKASI PASSWORD LAMA
        |--------------------------------------------------------------------------
        */

        } elseif (!password_verify($lama, $user['password'])) {

            $error = 'Password lama salah.';

        /*
        |--------------------------------------------------------------------------
        | CEK PASSWORD BARU TIDAK SAMA
        |--------------------------------------------------------------------------
        */

        } elseif (password_verify($baru, $user['password'])) {

            $error = 'Password baru tidak boleh sama dengan password lama.';

        /*
        |--------------------------------------------------------------------------
        | VALIDASI PANJANG PASSWORD
        |--------------------------------------------------------------------------
        */

        } elseif (strlen($baru) < 8) {

            $error = 'Password minimal 8 karakter.';

        /*
        |--------------------------------------------------------------------------
        | VALIDASI HURUF BESAR
        |--------------------------------------------------------------------------
        */

        } elseif (!preg_match('/[A-Z]/', $baru)) {

            $error = 'Password harus mengandung huruf besar.';

        /*
        |--------------------------------------------------------------------------
        | VALIDASI HURUF KECIL
        |--------------------------------------------------------------------------
        */

        } elseif (!preg_match('/[a-z]/', $baru)) {

            $error = 'Password harus mengandung huruf kecil.';

        /*
        |--------------------------------------------------------------------------
        | VALIDASI ANGKA
        |--------------------------------------------------------------------------
        */

        } elseif (!preg_match('/[0-9]/', $baru)) {

            $error = 'Password harus mengandung angka.';

        /*
        |--------------------------------------------------------------------------
        | VALIDASI KONFIRMASI PASSWORD
        |--------------------------------------------------------------------------
        */

        } elseif ($baru !== $konfirmasi) {

            $error = 'Konfirmasi password tidak cocok.';

        } else {

            /*
            |--------------------------------------------------------------------------
            | GENERATE PASSWORD HASH
            |--------------------------------------------------------------------------
            */

            $hash = password_hash($baru, PASSWORD_DEFAULT);

            if ($hash === false) {

                error_log('Pengaturan User: Gagal membuat password hash.');

                $error = 'Terjadi kesalahan saat memproses password.';

            } else {

                /*
                |--------------------------------------------------------------------------
                | UPDATE PASSWORD
                |--------------------------------------------------------------------------
                */

                $stmtUpdate = mysqli_prepare(
                    $conn,
                    "UPDATE users
                     SET
                        password = ?,
                        last_password_change = NOW()
                     WHERE id = ?"
                );

                if (!$stmtUpdate) {

                    error_log('Pengaturan User: Gagal menyiapkan query update password.');

                    $error = 'Password gagal diperbarui. Silakan coba kembali.';

                } else {

                    mysqli_stmt_bind_param(
                        $stmtUpdate,
                        'si',
                        $hash,
                        $user_id
                    );

                    if (mysqli_stmt_execute($stmtUpdate)) {

                        /*
                        |--------------------------------------------------------------------------
                        | PASSWORD BERHASIL DIUBAH
                        |--------------------------------------------------------------------------
                        | Logout otomatis agar user login kembali
                        | menggunakan password yang baru.
                        */

                        mysqli_stmt_close($stmtUpdate);

                        session_unset();

                        if (ini_get('session.use_cookies')) {

                            $cookieParams = session_get_cookie_params();

                            setcookie(
                                session_name(),
                                '',
                                [
                                    'expires' => time() - 42000,
                                    'path' => $cookieParams['path'],
                                    'domain' => $cookieParams['domain'],
                                    'secure' => $cookieParams['secure'],
                                    'httponly' => $cookieParams['httponly'],
                                    'samesite' => $cookieParams['samesite'] ?? 'Lax'
                                ]
                            );
                        }

                        session_destroy();

                        header("Location: ../auth/login.php?msg=password_changed");
                        exit;

                    } else {

                        error_log(
                            'Pengaturan User Update Password: ' .
                            mysqli_stmt_error($stmtUpdate)
                        );

                        $error = 'Gagal memperbarui password. Silakan coba kembali.';

                        mysqli_stmt_close($stmtUpdate);
                    }
                }
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| 7. BAHASA HALAMAN
|--------------------------------------------------------------------------
*/

$language = $user['language'] ?? 'id';

if (!in_array($language, ['id', 'en'], true)) {
    $language = 'id';
}

?>

<!DOCTYPE html>
<html lang="<?= pengaturan_user_e($language); ?>">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Pengaturan Akun | Sistem Keuangan</title>

    <!-- BOOTSTRAP CSS -->

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <!-- BOOTSTRAP ICONS -->

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
        rel="stylesheet"
    >

    <!-- USER CUSTOM CSS -->

    <link
        rel="stylesheet"
        href="../assets/css/user.css"
    >

    <style>
        .settings-page {
            padding-bottom: 30px;
        }

        .settings-section-card {
            background: #fff;
            border: 1px solid #e9e9e9;
            border-radius: 14px;
            margin-bottom: 24px;
            overflow: hidden;
        }

        .settings-card-header {
            padding: 20px 24px;
            border-bottom: 1px solid #eee;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .settings-card-header .settings-icon {
            width: 42px;
            height: 42px;
            border-radius: 10px;
            background: #fff7e5;
            color: #b8860b;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 19px;
        }

        .settings-card-header h5 {
            margin: 0;
            font-size: 16px;
            font-weight: 700;
            color: #222;
        }

        .settings-card-header p {
            margin: 4px 0 0;
            font-size: 12px;
            color: #888;
        }

        .settings-card-body {
            padding: 24px;
        }

        .account-info-row {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 15px;
            padding: 15px 0;
            border-bottom: 1px solid #f0f0f0;
        }

        .account-info-row:last-child {
            border-bottom: none;
            padding-bottom: 0;
        }

        .account-info-label {
            color: #888;
            font-size: 13px;
        }

        .account-info-value {
            color: #222;
            font-size: 14px;
            font-weight: 600;
            text-align: right;
            overflow-wrap: anywhere;
        }

        .account-role-badge {
            display: inline-block;
            background: #fff5dc;
            color: #9a7000;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .5px;
        }

        .settings-form-label {
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 8px;
            color: #333;
        }

        .settings-password-input {
            position: relative;
        }

        .settings-password-input .form-control {
            min-height: 46px;
            padding-right: 45px;
        }

        .settings-password-toggle {
            position: absolute;
            top: 50%;
            right: 13px;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            color: #888;
            cursor: pointer;
            z-index: 3;
        }

        .settings-password-toggle:hover {
            color: #b8860b;
        }

        .settings-strength {
            height: 7px;
            border-radius: 20px;
            overflow: hidden;
            background: #eee;
        }

        .settings-strength .progress-bar {
            transition: width .25s ease;
        }

        .settings-strength-text {
            display: block;
            margin-top: 7px;
            font-size: 12px;
            color: #888;
        }

        .settings-password-rules {
            background: #fafafa;
            border: 1px solid #eee;
            border-radius: 10px;
            padding: 14px 16px;
            margin-top: 16px;
        }

        .settings-password-rules p {
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 8px;
            color: #555;
        }

        .settings-password-rules ul {
            padding-left: 18px;
            margin: 0;
        }

        .settings-password-rules li {
            color: #888;
            font-size: 12px;
            margin-bottom: 5px;
        }

        .settings-password-rules li:last-child {
            margin-bottom: 0;
        }

        .btn-settings-save {
            background: #b8860b;
            border: 1px solid #b8860b;
            color: #fff;
            padding: 11px 20px;
            border-radius: 8px;
            font-weight: 600;
            transition: .2s;
        }

        .btn-settings-save:hover {
            background: #967000;
            border-color: #967000;
            color: #fff;
        }

        @media (max-width: 576px) {
            .settings-card-body {
                padding: 18px;
            }

            .settings-card-header {
                padding: 16px 18px;
            }

            .account-info-row {
                flex-direction: column;
                gap: 5px;
            }

            .account-info-value {
                text-align: left;
            }
        }
    </style>

</head>

<body class="user-page">

<!-- =====================================
     USER SIDEBAR DAN TOPBAR
====================================== -->

<?php include __DIR__ . '/../partials/header_user.php'; ?>


<!-- =====================================
     MAIN CONTENT
====================================== -->

<main class="user-dashboard settings-page">

    <!-- PAGE HEADING -->

    <div class="transaction-page-heading">

        <div>

            <span class="dashboard-eyebrow">
                ACCOUNT MANAGEMENT
            </span>

            <h4 class="dashboard-title">
                Pengaturan Akun
            </h4>

            <p class="dashboard-description">
                Kelola informasi akun dan keamanan password kamu.
            </p>

        </div>

        <div class="transaction-heading-icon">
            <i class="bi bi-gear"></i>
        </div>

    </div>


    <!-- ALERT ERROR -->

    <?php if ($error !== ''): ?>

        <div class="alert alert-danger alert-dismissible fade show" role="alert">

            <i class="bi bi-exclamation-circle-fill me-2"></i>

            <?= pengaturan_user_e($error); ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
                aria-label="Close"
            ></button>

        </div>

    <?php endif; ?>


    <!-- =====================================
         INFORMASI AKUN
    ====================================== -->

    <div class="settings-section-card">

        <div class="settings-card-header">

            <div class="settings-icon">
                <i class="bi bi-person-circle"></i>
            </div>

            <div>

                <h5>Informasi Akun</h5>

                <p>Informasi identitas akun yang sedang digunakan.</p>

            </div>

        </div>

        <div class="settings-card-body">

            <div class="account-info-row">

                <div class="account-info-label">
                    Nama Pengguna
                </div>

                <div class="account-info-value">
                    <?= pengaturan_user_e($user['name']); ?>
                </div>

            </div>


            <div class="account-info-row">

                <div class="account-info-label">
                    Email
                </div>

                <div class="account-info-value">
                    <?= pengaturan_user_e($user['email']); ?>
                </div>

            </div>


            <div class="account-info-row">

                <div class="account-info-label">
                    Role Akun
                </div>

                <div class="account-info-value">

                    <span class="account-role-badge">
                        USER
                    </span>

                </div>

            </div>


            <div class="account-info-row">

                <div class="account-info-label">
                    Password Terakhir Diubah
                </div>

                <div class="account-info-value">

                    <?php if (!empty($user['last_password_change'])): ?>

                        <?= pengaturan_user_e(
                            date(
                                'd M Y H:i',
                                strtotime($user['last_password_change'])
                            )
                        ); ?>

                    <?php else: ?>

                        Belum pernah diubah

                    <?php endif; ?>

                </div>

            </div>

        </div>

    </div>


    <!-- =====================================
         UBAH PASSWORD
    ====================================== -->

    <div class="settings-section-card">

        <div class="settings-card-header">

            <div class="settings-icon">
                <i class="bi bi-shield-lock"></i>
            </div>

            <div>

                <h5>Keamanan Password</h5>

                <p>Perbarui password untuk menjaga keamanan akun.</p>

            </div>

        </div>


        <div class="settings-card-body">

            <form method="POST" action="" id="formUbahPassword">

                <!-- CSRF TOKEN -->

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= pengaturan_user_e($_SESSION['csrf_token']); ?>"
                >


                <!-- PASSWORD LAMA -->

                <div class="mb-3">

                    <label for="oldPass" class="settings-form-label">
                        Password Lama
                    </label>

                    <div class="settings-password-input">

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
                            class="settings-password-toggle"
                            onclick="toggleSinglePassword('oldPass', this)"
                            aria-label="Tampilkan password lama"
                        >
                            <i class="bi bi-eye"></i>
                        </button>

                    </div>

                </div>


                <!-- PASSWORD BARU -->

                <div class="mb-3">

                    <label for="newPass" class="settings-form-label">
                        Password Baru
                    </label>

                    <div class="settings-password-input">

                        <input
                            type="password"
                            id="newPass"
                            name="password_baru"
                            class="form-control"
                            placeholder="Masukkan password baru"
                            autocomplete="new-password"
                            required
                        >

                        <button
                            type="button"
                            class="settings-password-toggle"
                            onclick="toggleSinglePassword('newPass', this)"
                            aria-label="Tampilkan password baru"
                        >
                            <i class="bi bi-eye"></i>
                        </button>

                    </div>

                </div>


                <!-- PASSWORD STRENGTH -->

                <div class="settings-strength progress mb-2">

                    <div
                        id="strengthBar"
                        class="progress-bar"
                        role="progressbar"
                        style="width: 0%"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        aria-valuenow="0"
                    ></div>

                </div>

                <small
                    id="strengthText"
                    class="settings-strength-text"
                ></small>


                <!-- KONFIRMASI PASSWORD -->

                <div class="mt-4 mb-3">

                    <label for="confirmPass" class="settings-form-label">
                        Konfirmasi Password Baru
                    </label>

                    <div class="settings-password-input">

                        <input
                            type="password"
                            id="confirmPass"
                            name="konfirmasi_password"
                            class="form-control"
                            placeholder="Ulangi password baru"
                            autocomplete="new-password"
                            required
                        >

                        <button
                            type="button"
                            class="settings-password-toggle"
                            onclick="toggleSinglePassword('confirmPass', this)"
                            aria-label="Tampilkan konfirmasi password"
                        >
                            <i class="bi bi-eye"></i>
                        </button>

                    </div>

                </div>


                <!-- ATURAN PASSWORD -->

                <div class="settings-password-rules">

                    <p>
                        <i class="bi bi-info-circle me-1"></i>
                        Ketentuan Password Baru
                    </p>

                    <ul>

                        <li>Minimal 8 karakter.</li>

                        <li>Memiliki minimal satu huruf besar.</li>

                        <li>Memiliki minimal satu huruf kecil.</li>

                        <li>Memiliki minimal satu angka.</li>

                        <li>Tidak boleh sama dengan password lama.</li>

                    </ul>

                </div>


                <!-- TOMBOL SIMPAN -->

                <div class="mt-4">

                    <button
                        type="submit"
                        name="ubah_password"
                        value="1"
                        class="btn btn-settings-save"
                        id="btnSimpanPassword"
                    >

                        <i class="bi bi-shield-check me-2"></i>

                        Simpan Password

                    </button>

                </div>

            </form>

        </div>

    </div>

</main>


<!-- =====================================
     FOOTER
====================================== -->

<?php include __DIR__ . '/../partials/footer.php'; ?>


<!-- BOOTSTRAP JAVASCRIPT -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>


<!-- =====================================
     JAVASCRIPT PENGATURAN PASSWORD
====================================== -->

<script>

/*
|--------------------------------------------------------------------------
| 1. TOGGLE PASSWORD
|--------------------------------------------------------------------------
*/

function toggleSinglePassword(id, button) {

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
| 2. PASSWORD STRENGTH
|--------------------------------------------------------------------------
*/

const newPass = document.getElementById('newPass');
const strengthBar = document.getElementById('strengthBar');
const strengthText = document.getElementById('strengthText');

newPass.addEventListener('input', function () {

    const value = this.value;

    let score = 0;

    if (value.length >= 8) {
        score++;
    }

    if (/[A-Z]/.test(value)) {
        score++;
    }

    if (/[a-z]/.test(value)) {
        score++;
    }

    if (/[0-9]/.test(value)) {
        score++;
    }

    const levels = [
        {
            color: 'bg-danger',
            text: 'Lemah'
        },
        {
            color: 'bg-warning',
            text: 'Cukup'
        },
        {
            color: 'bg-info',
            text: 'Kuat'
        },
        {
            color: 'bg-success',
            text: 'Sangat Kuat'
        }
    ];

    if (score === 0) {

        strengthBar.style.width = '0%';
        strengthBar.className = 'progress-bar';

        strengthBar.setAttribute('aria-valuenow', '0');

        strengthText.textContent = '';

        return;
    }

    const level = levels[score - 1];

    strengthBar.style.width = (score * 25) + '%';

    strengthBar.className =
        'progress-bar ' + level.color;

    strengthBar.setAttribute(
        'aria-valuenow',
        String(score * 25)
    );

    strengthText.textContent = level.text;

});


/*
|--------------------------------------------------------------------------
| 3. VALIDASI FORM SEBELUM SUBMIT
|--------------------------------------------------------------------------
*/

document.getElementById('formUbahPassword').addEventListener(
    'submit',
    function (event) {

        const oldPassword =
            document.getElementById('oldPass').value;

        const newPassword =
            document.getElementById('newPass').value;

        const confirmPassword =
            document.getElementById('confirmPass').value;

        if (oldPassword === '') {

            event.preventDefault();

            alert('Password lama wajib diisi.');

            document.getElementById('oldPass').focus();

            return;
        }

        if (newPassword.length < 8) {

            event.preventDefault();

            alert('Password baru minimal 8 karakter.');

            document.getElementById('newPass').focus();

            return;
        }

        if (!/[A-Z]/.test(newPassword)) {

            event.preventDefault();

            alert('Password harus mengandung huruf besar.');

            document.getElementById('newPass').focus();

            return;
        }

        if (!/[a-z]/.test(newPassword)) {

            event.preventDefault();

            alert('Password harus mengandung huruf kecil.');

            document.getElementById('newPass').focus();

            return;
        }

        if (!/[0-9]/.test(newPassword)) {

            event.preventDefault();

            alert('Password harus mengandung angka.');

            document.getElementById('newPass').focus();

            return;
        }

        if (newPassword !== confirmPassword) {

            event.preventDefault();

            alert('Konfirmasi password tidak cocok.');

            document.getElementById('confirmPass').focus();

            return;
        }

    }
);

</script>

</body>
</html>
