<?php
require_once __DIR__ . '/auth_check.php';

// auth_check.php sudah mengelola session dan koneksi database ($conn).
if (($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Akses ditolak.');
}

$escape = static function ($value): string {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
};

// Siapkan CSRF token.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

// Tentukan role awal dari URL.
$selectedRole = $_GET['role'] ?? 'user';
if (!in_array($selectedRole, ['admin', 'user'], true)) {
    $selectedRole = 'user';
}

$isAdmin = $selectedRole === 'admin';
$pageTitle = $isAdmin ? 'Tambah Administrator' : 'Tambah User';
$roleLabel = $isAdmin ? 'Administrator' : 'Pengguna';
$roleDescription = $isAdmin
    ? 'Akun dengan hak akses untuk mengelola sistem keuangan.'
    : 'Akun pengguna untuk mengelola data keuangan miliknya.';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $escape($pageTitle); ?> | Sistem Keuangan</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../assets/css/admin.css" rel="stylesheet">

    <style>
        /* Halaman tambah akun - seluruh aturan dibatasi pada halaman ini. */
        .user-create-page {
            min-height: calc(100vh - 95px);
            padding: 34px 36px 0;
            display: flex;
            flex-direction: column;
            background: #f5f5f2;
        }

        .user-create-container {
            width: 100%;
            max-width: 1120px;
            margin: 0 auto;
            flex: 1;
        }

        .user-create-heading {
            margin-bottom: 24px;
        }

        .user-create-eyebrow {
            display: inline-block;
            margin-bottom: 7px;
            color: #a4863c;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.25px;
        }

        .user-create-heading h1 {
            margin: 0 0 7px;
            color: #222;
            font-size: 27px;
            font-weight: 800;
            line-height: 1.25;
        }

        .user-create-heading p {
            margin: 0;
            color: #858585;
            font-size: 13px;
        }

        .user-create-card {
            width: 100%;
            overflow: hidden;
            background: #fff;
            border: 1px solid #e8e8e4;
            border-radius: 13px;
            box-shadow: 0 4px 18px rgba(25, 25, 20, .035);
        }

        .user-create-card-header {
            display: flex;
            align-items: center;
            gap: 13px;
            padding: 21px 27px;
            border-bottom: 1px solid #ededeb;
        }

        .user-create-header-icon {
            width: 43px;
            height: 43px;
            flex: 0 0 43px;
            display: grid;
            place-items: center;
            border-radius: 11px;
            background: #f5efdf;
            color: #a17d2e;
            font-size: 19px;
        }

        .user-create-card-header h2 {
            margin: 0 0 4px;
            color: #292929;
            font-size: 16px;
            font-weight: 800;
        }

        .user-create-card-header p {
            margin: 0;
            color: #929292;
            font-size: 11px;
        }

        .user-create-card-body {
            padding: 27px;
        }

        .user-create-section-title {
            margin: 0 0 19px;
            color: #353535;
            font-size: 13px;
            font-weight: 800;
        }

        .user-create-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            column-gap: 22px;
            row-gap: 0;
        }

        .user-create-field {
            min-width: 0;
            margin-bottom: 20px;
        }

        .user-create-field.full-width {
            grid-column: 1 / -1;
        }

        .user-create-label {
            display: block;
            margin-bottom: 8px;
            color: #454545;
            font-size: 12px;
            font-weight: 750;
        }

        .user-create-control {
            display: block;
            width: 100%;
            min-height: 45px;
            padding: 10px 13px;
            border: 1px solid #deded9;
            border-radius: 7px;
            outline: none;
            background: #fff;
            color: #333;
            font-size: 13px;
            transition: border-color .2s, box-shadow .2s;
        }

        .user-create-control:focus {
            border-color: #d4ad4b;
            box-shadow: 0 0 0 3px rgba(212, 173, 75, .13);
        }

        .user-create-control::placeholder {
            color: #aaa;
        }

        .user-create-help {
            margin-top: 6px;
            color: #999;
            font-size: 10px;
            line-height: 1.5;
        }

        .user-create-password {
            display: flex;
            width: 100%;
        }

        .user-create-password .user-create-control {
            min-width: 0;
            border-radius: 7px 0 0 7px;
        }

        .user-create-password-toggle {
            width: 47px;
            flex: 0 0 47px;
            display: grid;
            place-items: center;
            border: 1px solid #deded9;
            border-left: 0;
            border-radius: 0 7px 7px 0;
            background: #fafaf8;
            color: #777;
            cursor: pointer;
        }

        .user-create-password-toggle:hover {
            background: #f1f0ec;
            color: #333;
        }

        .user-create-role-preview {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            min-height: 76px;
            padding: 15px 17px;
            border: 1px solid #e9e9e4;
            border-radius: 8px;
            background: #fafaf8;
        }

        .user-create-role-preview strong {
            display: block;
            color: #333;
            font-size: 13px;
            font-weight: 800;
        }

        .user-create-role-preview small {
            display: block;
            margin-top: 5px;
            color: #929292;
            font-size: 11px;
        }

        .user-create-role-badge {
            flex: 0 0 auto;
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: .4px;
        }

        .user-create-role-badge.role-admin {
            background: #f4ecd7;
            color: #8a6a24;
        }

        .user-create-role-badge.role-user {
            background: #eaf2fc;
            color: #4779b5;
        }

        .user-create-info {
            margin-top: 2px;
            padding: 16px 18px;
            border: 1px solid #eee3c5;
            border-radius: 8px;
            background: #faf7ef;
            color: #75612f;
            font-size: 11px;
            line-height: 1.75;
        }

        .user-create-info-title {
            margin-bottom: 6px;
            font-size: 12px;
            font-weight: 800;
        }

        .user-create-info ul {
            margin: 0;
            padding-left: 19px;
        }

        .user-create-actions {
            display: flex;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid #eeeeea;
        }

        .user-create-btn {
            min-height: 43px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 10px 18px;
            border-radius: 7px;
            font-size: 12px;
            font-weight: 750;
            text-decoration: none;
            transition: .2s ease;
            cursor: pointer;
        }

        .user-create-btn-back {
            border: 1px solid #deded9;
            background: #fff;
            color: #555;
        }

        .user-create-btn-back:hover {
            background: #f6f6f3;
            color: #333;
        }

        .user-create-btn-submit {
            border: 1px solid #d6ad45;
            background: #d6ad45;
            color: #211b0d;
        }

        .user-create-btn-submit:hover {
            border-color: #e2bf61;
            background: #e2bf61;
            color: #211b0d;
            transform: translateY(-1px);
        }

        .user-create-footer {
            width: 100%;
            max-width: 1120px;
            margin: 24px auto 0;
        }

        @media (max-width: 900px) {
            .user-create-page {
                padding: 27px 22px 0;
            }
        }

        @media (max-width: 640px) {
            .user-create-page {
                padding: 22px 15px 0;
            }

            .user-create-heading h1 {
                font-size: 23px;
            }

            .user-create-card-header {
                padding: 17px 18px;
            }

            .user-create-card-body {
                padding: 19px 17px;
            }

            .user-create-grid {
                grid-template-columns: 1fr;
            }

            .user-create-field.full-width {
                grid-column: auto;
            }

            .user-create-role-preview {
                align-items: flex-start;
            }

            .user-create-actions {
                flex-direction: column-reverse;
            }

            .user-create-btn {
                width: 100%;
            }
        }
    </style>
</head>

<body class="admin-page">
    <?php require_once __DIR__ . '/../partials/header_admin.php'; ?>

    <main class="dashboard-content">
        <div class="user-create-page">
            <div class="user-create-container">
                <header class="user-create-heading">
                    <span class="user-create-eyebrow">ADMINISTRATOR PANEL</span>
                    <h1><?= $escape($pageTitle); ?></h1>
                    <p>Buat akun baru dan tentukan hak akses untuk menggunakan sistem keuangan.</p>
                </header>

                <section class="user-create-card">
                    <div class="user-create-card-header">
                        <div class="user-create-header-icon">
                            <i class="bi <?= $isAdmin ? 'bi-shield-lock' : 'bi-person-plus'; ?>"></i>
                        </div>
                        <div>
                            <h2>Informasi Akun</h2>
                            <p>Lengkapi informasi akun yang akan didaftarkan.</p>
                        </div>
                    </div>

                    <div class="user-create-card-body">
                        <form method="POST" action="user_proses.php" autocomplete="off" id="userAddForm">
                            <input type="hidden" name="aksi" value="tambah">
                            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken); ?>">

                            <h3 class="user-create-section-title">Data Pengguna</h3>

                            <div class="user-create-grid">
                                <div class="user-create-field">
                                    <label class="user-create-label" for="name">Nama Lengkap</label>
                                    <input
                                        type="text"
                                        class="user-create-control"
                                        id="name"
                                        name="name"
                                        placeholder="Masukkan nama lengkap"
                                        minlength="3"
                                        maxlength="100"
                                        autocomplete="off"
                                        required
                                    >
                                    <div class="user-create-help">Nama minimal 3 karakter dan maksimal 100 karakter.</div>
                                </div>

                                <div class="user-create-field">
                                    <label class="user-create-label" for="email">Alamat Email</label>
                                    <input
                                        type="email"
                                        class="user-create-control"
                                        id="email"
                                        name="email"
                                        placeholder="contoh@email.com"
                                        maxlength="100"
                                        autocomplete="off"
                                        required
                                    >
                                    <div class="user-create-help">Email digunakan sebagai username untuk login.</div>
                                </div>

                                <div class="user-create-field">
                                    <label class="user-create-label" for="password">Password</label>
                                    <div class="user-create-password">
                                        <input
                                            type="password"
                                            class="user-create-control"
                                            id="password"
                                            name="password"
                                            placeholder="Buat password akun"
                                            minlength="12"
                                            autocomplete="new-password"
                                            required
                                        >
                                        <button
                                            type="button"
                                            class="user-create-password-toggle"
                                            data-target="password"
                                            aria-label="Tampilkan password"
                                        >
                                            <i class="bi bi-eye"></i>
                                        </button>
                                    </div>
                                    <div class="user-create-help">Minimal 12 karakter, mengandung huruf besar, huruf kecil, angka, dan simbol.</div>
                                </div>

                                <div class="user-create-field">
                                    <label class="user-create-label" for="password_confirmation">Konfirmasi Password</label>
                                    <div class="user-create-password">
                                        <input
                                            type="password"
                                            class="user-create-control"
                                            id="password_confirmation"
                                            name="password_confirmation"
                                            placeholder="Masukkan ulang password"
                                            minlength="12"
                                            autocomplete="new-password"
                                            required
                                        >
                                        <button
                                            type="button"
                                            class="user-create-password-toggle"
                                            data-target="password_confirmation"
                                            aria-label="Tampilkan konfirmasi password"
                                        >
                                            <i class="bi bi-eye"></i>
                                        </button>
                                    </div>
                                    <div class="user-create-help">Masukkan password yang sama seperti kolom sebelumnya.</div>
                                </div>

                                <div class="user-create-field full-width">
                                    <label class="user-create-label" for="role">Hak Akses</label>
                                    <select class="user-create-control" id="role" name="role" required>
                                        <option value="admin" <?= $selectedRole === 'admin' ? 'selected' : ''; ?>>Administrator</option>
                                        <option value="user" <?= $selectedRole === 'user' ? 'selected' : ''; ?>>User</option>
                                    </select>
                                    <div class="user-create-help">Pilih hak akses sesuai jenis akun yang akan dibuat.</div>
                                </div>

                                <div class="user-create-field full-width">
                                    <label class="user-create-label">Ringkasan Hak Akses</label>
                                    <div class="user-create-role-preview">
                                        <div>
                                            <strong id="roleTitle"><?= $escape($roleLabel); ?></strong>
                                            <small id="roleDescription"><?= $escape($roleDescription); ?></small>
                                        </div>
                                        <span
                                            class="user-create-role-badge <?= $isAdmin ? 'role-admin' : 'role-user'; ?>"
                                            id="roleBadge"
                                        ><?= strtoupper($escape($selectedRole)); ?></span>
                                    </div>
                                </div>
                            </div>

                            <div class="user-create-info">
                                <div class="user-create-info-title">
                                    <i class="bi bi-info-circle me-1"></i> Informasi Akun
                                </div>
                                <ul>
                                    <li>Akun baru akan memiliki status aktif.</li>
                                    <li>Email tidak boleh sama dengan akun lain.</li>
                                    <li>Password disimpan menggunakan password hashing.</li>
                                    <li>Hak akses ditentukan berdasarkan role yang dipilih.</li>
                                </ul>
                            </div>

                            <div class="user-create-actions">
                                <a href="users.php" class="user-create-btn user-create-btn-back">
                                    <i class="bi bi-arrow-left"></i> Kembali
                                </a>
                                <button type="submit" class="user-create-btn user-create-btn-submit" id="submitUserButton">
                                    <i class="bi bi-person-plus"></i> Simpan Akun
                                </button>
                            </div>
                        </form>
                    </div>
                </section>
            </div>

            <div class="user-create-footer">
                <?php include __DIR__ . '/../partials/footer.php'; ?>
            </div>
        </div>
    </main>

    <script>
        // Tampilkan/sembunyikan password.
        document.querySelectorAll('.user-create-password-toggle').forEach(function (button) {
            button.addEventListener('click', function () {
                const input = document.getElementById(this.dataset.target);
                const icon = this.querySelector('i');
                const showPassword = input.type === 'password';

                input.type = showPassword ? 'text' : 'password';
                icon.classList.toggle('bi-eye', !showPassword);
                icon.classList.toggle('bi-eye-slash', showPassword);
                this.setAttribute('aria-label', showPassword ? 'Sembunyikan password' : 'Tampilkan password');
            });
        });

        // Perbarui ringkasan sesuai role yang dipilih.
        const roleSelect = document.getElementById('role');
        const roleTitle = document.getElementById('roleTitle');
        const roleDescription = document.getElementById('roleDescription');
        const roleBadge = document.getElementById('roleBadge');

        function updateRolePreview() {
            const isAdmin = roleSelect.value === 'admin';

            roleTitle.textContent = isAdmin ? 'Administrator' : 'Pengguna';
            roleDescription.textContent = isAdmin
                ? 'Akun dengan hak akses untuk mengelola sistem keuangan.'
                : 'Akun pengguna untuk mengelola data keuangan miliknya.';
            roleBadge.textContent = isAdmin ? 'ADMIN' : 'USER';
            roleBadge.className = 'user-create-role-badge ' + (isAdmin ? 'role-admin' : 'role-user');
        }

        roleSelect.addEventListener('change', updateRolePreview);

        // Validasi konfirmasi password sebelum form dikirim.
        document.getElementById('userAddForm').addEventListener('submit', function (event) {
            const password = document.getElementById('password').value;
            const confirmation = document.getElementById('password_confirmation').value;

            if (password !== confirmation) {
                event.preventDefault();
                alert('Konfirmasi password tidak sesuai.');
                document.getElementById('password_confirmation').focus();
            }
        });
    </script>
</body>
</html>
