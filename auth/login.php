
<?php
session_start();
require_once __DIR__ . '/../config/database.php';

$error = '';
$email = '';

function login_e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* CSRF TOKEN */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* CEK SESSION */
if (isset($_SESSION['user_id'], $_SESSION['role'])) {
    if ($_SESSION['role'] === 'admin') {
        header('Location: ../admin/dashboard.php');
        exit;
    }

    if ($_SESSION['role'] === 'user') {
        header('Location: ../user/dashboard.php');
        exit;
    }

    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* PROSES LOGIN */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfToken) ||
        !hash_equals($_SESSION['csrf_token'], $csrfToken)
    ) {
        $error = 'Permintaan tidak valid. Silakan muat ulang halaman.';

    } elseif ($email === '' || $password === '') {
        $error = 'Email dan password wajib diisi!';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format email tidak valid!';

    } else {

        $stmt = mysqli_prepare(
            $conn,
            "SELECT id, name, email, password, role, status
             FROM users
             WHERE email = ?
             LIMIT 1"
        );

        if (!$stmt) {
            error_log('Login prepare: ' . mysqli_error($conn));
            $error = 'Terjadi kesalahan sistem. Silakan coba lagi.';

        } else {

            mysqli_stmt_bind_param($stmt, 's', $email);

            if (!mysqli_stmt_execute($stmt)) {
                error_log('Login execute: ' . mysqli_stmt_error($stmt));
                $error = 'Terjadi kesalahan sistem. Silakan coba lagi.';

            } else {

                $result = mysqli_stmt_get_result($stmt);
                $user = mysqli_fetch_assoc($result);

                if (!$user || !password_verify($password, $user['password'])) {
                    $error = 'Email atau password salah!';

                } elseif (!in_array($user['role'], ['admin', 'user'], true)) {
                    $error = 'Role akun tidak diizinkan untuk mengakses sistem.';

                } elseif ($user['status'] !== 'aktif') {
                    $error = 'Akun Anda telah dinonaktifkan oleh admin!';

                } else {

                    session_regenerate_id(true);

                    $_SESSION['user_id'] = (int)$user['id'];
                    $_SESSION['name'] = $user['name'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    if ($user['role'] === 'admin') {
                        header('Location: ../admin/dashboard.php');
                    } else {
                        header('Location: ../user/dashboard.php');
                    }
                    exit;
                }
            }

            mysqli_stmt_close($stmt);
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#101010">

    <title>Login | Sistem Keuangan</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        :root {
            --gold: #d4af37;
            --gold-light: #f4dc85;
            --dark: #0d0d0d;
            --panel: #191919;
            --muted: #999;
        }

        * {
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            margin: 0;
            padding: 30px;

            display: flex;
            align-items: center;
            justify-content: center;

            color: #fff;
            background:
                radial-gradient(circle at 10% 15%, rgba(212,175,55,.09), transparent 30%),
                radial-gradient(circle at 90% 85%, rgba(212,175,55,.06), transparent 30%),
                var(--dark);

            font-family: 'DM Sans', sans-serif;
        }

        .login-container {
            width: 100%;
            max-width: 1080px;
            min-height: 620px;

            display: grid;
            grid-template-columns: 1.05fr .95fr;

            background: var(--panel);
            border: 1px solid rgba(212,175,55,.20);
            border-radius: 24px;
            overflow: hidden;

            box-shadow: 0 25px 80px rgba(0,0,0,.5);

            animation: fadeUp .6s ease both;
        }

        /* PANEL KIRI */

        .brand-panel {
            position: relative;
            padding: 48px 55px;

            display: flex;
            flex-direction: column;
            justify-content: space-between;

            overflow: hidden;

            background:
                linear-gradient(145deg, rgba(212,175,55,.09), transparent 65%),
                #151515;
        }

        .brand-panel::before {
            content: "";
            position: absolute;
            width: 380px;
            height: 380px;
            right: -190px;
            bottom: -190px;

            border: 1px solid rgba(212,175,55,.14);
            border-radius: 50%;

            box-shadow:
                0 0 0 45px rgba(212,175,55,.025),
                0 0 0 90px rgba(212,175,55,.015);

            pointer-events: none;
        }

        .brand-content,
        .brand-bottom {
            position: relative;
            z-index: 1;
        }

        .brand-logo {
            width: 54px;
            height: 54px;
            margin-bottom: 17px;

            display: flex;
            align-items: center;
            justify-content: center;

            color: var(--gold-light);
            background: rgba(212,175,55,.10);
            border: 1px solid rgba(212,175,55,.30);
            border-radius: 15px;

            font-size: 25px;
        }

        .brand-name {
            font-family: 'Outfit', sans-serif;
            font-size: 14px;
            font-weight: 800;
            letter-spacing: 1.7px;
        }

        .brand-name span {
            color: var(--gold);
        }

        .brand-heading {
            max-width: 440px;
            margin: 65px 0 17px;

            font-family: 'Outfit', sans-serif;
            font-size: clamp(34px, 3.5vw, 44px);
            line-height: 1.16;
            font-weight: 700;
            letter-spacing: -.8px;
        }

        .brand-heading span {
            display: block;
            color: var(--gold);
        }

        .brand-description {
            max-width: 420px;
            color: #aaa;
            font-size: 13px;
            line-height: 1.85;
            margin-bottom: 30px;
        }

        .feature-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .feature-item {
            display: flex;
            align-items: center;
            gap: 13px;

            color: #ddd;
            font-size: 12px;
        }

        .feature-icon {
            width: 36px;
            height: 36px;
            flex-shrink: 0;

            display: flex;
            align-items: center;
            justify-content: center;

            color: var(--gold);
            background: rgba(212,175,55,.09);
            border: 1px solid rgba(212,175,55,.17);
            border-radius: 10px;
        }

        .brand-bottom {
            margin-top: 30px;
            color: #777;
            font-size: 11px;
        }

        .brand-bottom i {
            color: var(--gold);
            margin-right: 7px;
        }

        /* PANEL KANAN */

        .login-panel {
            padding: 55px 52px;

            display: flex;
            align-items: center;
            justify-content: center;

            background: #191919;
            border-left: 1px solid rgba(255,255,255,.055);
        }

        .login-content {
            width: 100%;
            max-width: 350px;
        }

        .login-heading {
            margin-bottom: 8px;

            font-family: 'Outfit', sans-serif;
            font-size: 29px;
            font-weight: 700;
        }

        .login-subtitle {
            color: var(--muted);
            font-size: 12px;
            line-height: 1.8;
            margin-bottom: 35px;
        }

        .login-subtitle span {
            color: var(--gold);
        }

        .form-label {
            color: #e5e5e5;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 9px;
        }

        .input-group {
            min-height: 51px;
            background: #222;
            border: 1px solid #393939;
            border-radius: 10px;
            overflow: hidden;
            transition: .25s;
        }

        .input-group:focus-within {
            border-color: var(--gold);
            box-shadow: 0 0 0 4px rgba(212,175,55,.08);
        }

        .input-group-text {
            padding-left: 15px;
            color: var(--gold);
            background: transparent;
            border: none;
        }

        .form-control {
            padding: 12px;
            color: #fff;
            background: transparent;
            border: none;
            font-size: 12px;
            box-shadow: none !important;
        }

        .form-control:focus {
            color: #fff;
            background: transparent;
        }

        .form-control::placeholder {
            color: #777;
        }

        .password-toggle {
            padding: 0 15px;
            color: #999;
            background: transparent;
            border: none;
            cursor: pointer;
        }

        .password-toggle:hover {
            color: var(--gold);
        }

        .login-button {
            width: 100%;
            min-height: 52px;
            margin-top: 8px;

            color: #171717;
            background: linear-gradient(115deg, var(--gold-light), var(--gold));
            border: none;
            border-radius: 10px;

            font-size: 12px;
            font-weight: 800;
            letter-spacing: .8px;

            transition: .25s;
        }

        .login-button:hover {
            color: #111;
            background: linear-gradient(115deg, #ffe99c, #dfb936);
            transform: translateY(-2px);
            box-shadow: 0 9px 22px rgba(212,175,55,.18);
        }

        .login-button:disabled {
            opacity: .75;
            cursor: wait;
            transform: none;
        }

        .login-alert {
            display: flex;
            gap: 10px;
            padding: 12px 14px;
            margin-bottom: 22px;

            color: #ffb6b6;
            background: rgba(220,53,69,.10);
            border: 1px solid rgba(220,53,69,.24);
            border-radius: 9px;

            font-size: 12px;
            line-height: 1.6;
        }

        .security-note {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;

            margin-top: 24px;
            color: #777;
            font-size: 11px;
        }

        .security-note i {
            color: var(--gold);
        }

        .login-footer {
            margin-top: 35px;
            color: #777;
            text-align: center;
            font-size: 11px;
            line-height: 1.9;
        }

        .login-footer strong {
            color: var(--gold);
            font-weight: 600;
        }

        @keyframes fadeUp {
            from {
                opacity: 0;
                transform: translateY(15px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* RESPONSIVE */

        @media (max-width: 850px) {
            body {
                padding: 20px;
            }

            .login-container {
                max-width: 520px;
                grid-template-columns: 1fr;
            }

            .brand-panel {
                padding: 35px;
            }

            .brand-heading {
                margin-top: 35px;
                font-size: 36px;
            }

            .brand-description {
                margin-bottom: 22px;
            }

            .brand-bottom {
                margin-top: 25px;
            }

            .login-panel {
                padding: 40px 35px;
                border-left: none;
                border-top: 1px solid rgba(255,255,255,.06);
            }

            .login-content {
                max-width: 100%;
            }
        }

        @media (max-width: 480px) {
            body {
                padding: 12px;
            }

            .login-container {
                border-radius: 18px;
            }

            .brand-panel {
                padding: 28px 23px;
            }

            .brand-heading {
                margin-top: 30px;
                font-size: 31px;
            }

            .brand-description {
                font-size: 12px;
            }

            .login-panel {
                padding: 34px 23px;
            }

            .login-heading {
                font-size: 26px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation: none !important;
                transition: none !important;
            }
        }
    </style>
</head>

<body>

<main class="login-container">

    <!-- PANEL BRAND -->
    <section class="brand-panel">

        <div class="brand-content">

            <div class="brand-logo">
                <i class="bi bi-wallet2"></i>
            </div>

            <div class="brand-name">
                SISTEM <span>KEUANGAN</span>
            </div>

            <h1 class="brand-heading">
                Kelola Keuangan,
                <span>Lebih Terarah.</span>
            </h1>

            <p class="brand-description">
                Platform pengelolaan dan pelaporan keuangan
                yang membantu pencatatan transaksi menjadi
                lebih terstruktur, mudah dipantau, dan efisien.
            </p>

            <div class="feature-list">

                <div class="feature-item">
                    <div class="feature-icon">
                        <i class="bi bi-graph-up-arrow"></i>
                    </div>
                    <span>Pemantauan transaksi dan laporan keuangan</span>
                </div>

                <div class="feature-item">
                    <div class="feature-icon">
                        <i class="bi bi-shield-check"></i>
                    </div>
                    <span>Akses akun berdasarkan hak pengguna</span>
                </div>

                <div class="feature-item">
                    <div class="feature-icon">
                        <i class="bi bi-file-earmark-bar-graph"></i>
                    </div>
                    <span>Rekapitulasi dan ekspor laporan keuangan</span>
                </div>

            </div>

        </div>

        <div class="brand-bottom">
            <i class="bi bi-circle-fill"></i>
            Sistem pengelolaan keuangan
        </div>

    </section>

    <!-- PANEL LOGIN -->
    <section class="login-panel">

        <div class="login-content">

            <h2 class="login-heading">Selamat Datang</h2>

            <p class="login-subtitle">
                Masuk ke akun Anda untuk melanjutkan ke
                <span>Sistem Keuangan.</span>
            </p>

            <?php if ($error !== ''): ?>
                <div class="login-alert" role="alert">
                    <i class="bi bi-exclamation-circle-fill"></i>
                    <span><?= login_e($error); ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="" id="loginForm" autocomplete="on">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= login_e($_SESSION['csrf_token']); ?>"
                >

                <div class="mb-4">

                    <label for="email" class="form-label">Email</label>

                    <div class="input-group">
                        <span class="input-group-text">
                            <i class="bi bi-envelope"></i>
                        </span>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="form-control"
                            placeholder="nama@email.com"
                            value="<?= login_e($email); ?>"
                            maxlength="254"
                            autocomplete="username"
                            required
                        >
                    </div>

                </div>

                <div class="mb-4">

                    <label for="password" class="form-label">Password</label>

                    <div class="input-group">
                        <span class="input-group-text">
                            <i class="bi bi-lock"></i>
                        </span>

                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="form-control"
                            placeholder="Masukkan password"
                            autocomplete="current-password"
                            required
                        >

                        <button
                            type="button"
                            class="password-toggle"
                            id="togglePassword"
                            aria-label="Tampilkan password"
                            aria-pressed="false"
                        >
                            <i class="bi bi-eye" id="passwordIcon"></i>
                        </button>
                    </div>

                </div>

                <button
                    type="submit"
                    class="login-button"
                    id="loginButton"
                >
                    <i class="bi bi-box-arrow-in-right me-2"></i>
                    MASUK KE SISTEM
                </button>

            </form>

            <div class="security-note">
                <i class="bi bi-shield-lock-fill"></i>
                Akses sistem terlindungi
            </div>

            <div class="login-footer">
                © <?= date('Y'); ?> Sistem Pelaporan Keuangan
                <br>
                Dibuat oleh <strong>Revaldy Ramadhani</strong>
            </div>

        </div>

    </section>

</main>

<script>
    const togglePassword = document.getElementById('togglePassword');
    const passwordInput = document.getElementById('password');
    const passwordIcon = document.getElementById('passwordIcon');

    togglePassword.addEventListener('click', function () {

        const showPassword = passwordInput.type === 'password';

        passwordInput.type = showPassword ? 'text' : 'password';

        passwordIcon.classList.toggle('bi-eye', !showPassword);
        passwordIcon.classList.toggle('bi-eye-slash', showPassword);

        togglePassword.setAttribute(
            'aria-pressed',
            showPassword ? 'true' : 'false'
        );

        togglePassword.setAttribute(
            'aria-label',
            showPassword ? 'Sembunyikan password' : 'Tampilkan password'
        );
    });

    /*
     * Tombol boleh dinonaktifkan setelah form dikirim.
     * PHP sekarang memproses seluruh request POST,
     * tidak lagi memerlukan $_POST['login'].
     */
    const loginForm = document.getElementById('loginForm');
    const loginButton = document.getElementById('loginButton');

    loginForm.addEventListener('submit', function () {

        if (!loginForm.checkValidity()) {
            return;
        }

        loginButton.disabled = true;

        loginButton.innerHTML =
            '<span class="spinner-border spinner-border-sm me-2"></span> MEMPROSES...';
    });
</script>

</body>
</html>
