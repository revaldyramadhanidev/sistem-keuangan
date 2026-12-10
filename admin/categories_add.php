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

// CSRF token.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

$errors = [];
$name = '';
$type = '';

// Proses penyimpanan kategori.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        empty($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $submittedToken)
    ) {
        $errors[] = 'Permintaan tidak valid atau sesi formulir sudah kedaluwarsa. Muat ulang halaman lalu coba kembali.';
    } else {
        $name = trim((string) ($_POST['name'] ?? ''));
        $type = (string) ($_POST['type'] ?? '');

        // Validasi nama kategori.
        if ($name === '') {
            $errors[] = 'Nama kategori wajib diisi.';
        } elseif (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 100) {
            $errors[] = 'Nama kategori harus terdiri dari 2 sampai 100 karakter.';
        } elseif (preg_match('/[\x00-\x1F\x7F]/u', $name)) {
            $errors[] = 'Nama kategori mengandung karakter yang tidak diperbolehkan.';
        }

        // Validasi jenis kategori.
        if (!in_array($type, ['pemasukan', 'pengeluaran'], true)) {
            $errors[] = 'Pilih jenis kategori yang valid.';
        }

        if (!$errors) {
            // Cegah kategori dengan nama dan jenis yang sama.
            $check = mysqli_prepare(
                $conn,
                "SELECT id FROM categories WHERE name = ? AND type = ? LIMIT 1"
            );

            if (!$check) {
                error_log('Prepare pemeriksaan kategori gagal: ' . mysqli_error($conn));
                $errors[] = 'Terjadi kesalahan saat memeriksa kategori. Silakan coba kembali.';
            } else {
                mysqli_stmt_bind_param($check, 'ss', $name, $type);
                mysqli_stmt_execute($check);
                mysqli_stmt_store_result($check);
                $duplicate = mysqli_stmt_num_rows($check) > 0;
                mysqli_stmt_close($check);

                if ($duplicate) {
                    $errors[] = 'Kategori dengan nama dan jenis tersebut sudah tersedia.';
                }
            }
        }

        if (!$errors) {
            $insert = mysqli_prepare(
                $conn,
                "INSERT INTO categories (name, type) VALUES (?, ?)"
            );

            if (!$insert) {
                error_log('Prepare tambah kategori gagal: ' . mysqli_error($conn));
                $errors[] = 'Kategori gagal disimpan. Silakan coba kembali.';
            } else {
                mysqli_stmt_bind_param($insert, 'ss', $name, $type);
                $saved = mysqli_stmt_execute($insert);

                if (!$saved) {
                    error_log('Insert kategori gagal: ' . mysqli_stmt_error($insert));
                    $errors[] = 'Kategori gagal disimpan. Silakan coba kembali.';
                }

                mysqli_stmt_close($insert);

                if ($saved) {
                    // Ganti token setelah operasi berhasil.
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                    header('Location: categories.php?status=added');
                    exit;
                }
            }
        }
    }
}

$isIncome = $type === 'pemasukan';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Kategori | Sistem Keuangan</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="../assets/css/admin.css" rel="stylesheet">

    <style>
        .category-form-page {
            min-height: calc(100vh - 95px);
            padding: 32px 36px 0;
            display: flex;
            flex-direction: column;
            background: #f5f5f2;
        }

        .category-form-container {
            width: 100%;
            max-width: 1080px;
            margin: 0 auto;
            flex: 1;
        }

        .category-form-heading {
            margin-bottom: 24px;
        }

        .category-form-eyebrow {
            display: inline-block;
            margin-bottom: 7px;
            color: #a4863c;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.2px;
        }

        .category-form-heading h1 {
            margin: 0 0 7px;
            color: #222;
            font-size: 27px;
            font-weight: 800;
        }

        .category-form-heading p {
            margin: 0;
            color: #858585;
            font-size: 13px;
        }

        .category-form-card {
            overflow: hidden;
            background: #fff;
            border: 1px solid #e8e8e4;
            border-radius: 13px;
            box-shadow: 0 4px 18px rgba(25, 25, 20, .035);
        }

        .category-form-card-header {
            display: flex;
            align-items: center;
            gap: 13px;
            padding: 21px 27px;
            border-bottom: 1px solid #ededeb;
        }

        .category-form-header-icon {
            width: 44px;
            height: 44px;
            flex: 0 0 44px;
            display: grid;
            place-items: center;
            border-radius: 11px;
            background: #f5efdf;
            color: #a17d2e;
            font-size: 19px;
        }

        .category-form-card-header h2 {
            margin: 0 0 4px;
            color: #292929;
            font-size: 16px;
            font-weight: 800;
        }

        .category-form-card-header p {
            margin: 0;
            color: #929292;
            font-size: 11px;
        }

        .category-form-card-body {
            padding: 27px;
        }

        .category-form-field {
            margin-bottom: 21px;
        }

        .category-form-label {
            display: block;
            margin-bottom: 8px;
            color: #454545;
            font-size: 12px;
            font-weight: 750;
        }

        .category-form-control {
            display: block;
            width: 100%;
            min-height: 46px;
            padding: 10px 13px;
            border: 1px solid #deded9;
            border-radius: 7px;
            outline: none;
            background: #fff;
            color: #333;
            font-size: 13px;
            transition: border-color .2s, box-shadow .2s;
        }

        .category-form-control:focus {
            border-color: #d4ad4b;
            box-shadow: 0 0 0 3px rgba(212, 173, 75, .13);
        }

        .category-form-help {
            margin-top: 6px;
            color: #999;
            font-size: 10px;
            line-height: 1.5;
        }

        .category-type-preview {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            min-height: 76px;
            padding: 15px 17px;
            border: 1px solid #e9e9e4;
            border-radius: 8px;
            background: #fafaf8;
        }

        .category-type-preview strong {
            display: block;
            color: #333;
            font-size: 13px;
            font-weight: 800;
        }

        .category-type-preview small {
            display: block;
            margin-top: 5px;
            color: #929292;
            font-size: 11px;
        }

        .category-type-badge {
            flex: 0 0 auto;
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 10px;
            font-weight: 800;
        }

        .category-type-badge.income {
            background: #eaf5ed;
            color: #368653;
        }

        .category-type-badge.expense {
            background: #faeeee;
            color: #b94f48;
        }

        .category-form-info {
            padding: 15px 17px;
            border: 1px solid #eee3c5;
            border-radius: 8px;
            background: #faf7ef;
            color: #75612f;
            font-size: 11px;
            line-height: 1.7;
        }

        .category-form-actions {
            display: flex;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid #eeeeea;
        }

        .category-form-btn {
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
            cursor: pointer;
            transition: .2s ease;
        }

        .category-form-btn-back {
            border: 1px solid #deded9;
            background: #fff;
            color: #555;
        }

        .category-form-btn-back:hover {
            background: #f6f6f3;
            color: #333;
        }

        .category-form-btn-submit {
            border: 1px solid #d6ad45;
            background: #d6ad45;
            color: #211b0d;
        }

        .category-form-btn-submit:hover {
            border-color: #e2bf61;
            background: #e2bf61;
            color: #211b0d;
            transform: translateY(-1px);
        }

        .category-form-error {
            margin-bottom: 20px;
            padding: 14px 17px;
            border: 1px solid #f0d0cd;
            border-radius: 8px;
            background: #fff0ef;
            color: #a63e37;
            font-size: 12px;
        }

        .category-form-error ul {
            margin: 7px 0 0;
            padding-left: 19px;
        }

        .category-form-footer {
            width: 100%;
            max-width: 1080px;
            margin: 24px auto 0;
        }

        @media (max-width: 768px) {
            .category-form-page {
                padding: 24px 17px 0;
            }

            .category-form-heading h1 {
                font-size: 23px;
            }

            .category-form-card-header {
                padding: 17px 18px;
            }

            .category-form-card-body {
                padding: 19px 17px;
            }

            .category-form-actions {
                flex-direction: column-reverse;
            }

            .category-form-btn {
                width: 100%;
            }
        }
    </style>
</head>

<body class="admin-page">
    <?php require_once __DIR__ . '/../partials/header_admin.php'; ?>

    <main class="dashboard-content">
        <div class="category-form-page">
            <div class="category-form-container">
                <header class="category-form-heading">
                    <span class="category-form-eyebrow">ADMINISTRATOR PANEL</span>
                    <h1>Tambah Kategori</h1>
                    <p>Tambahkan kategori pemasukan atau pengeluaran untuk pencatatan keuangan.</p>
                </header>

                <section class="category-form-card">
                    <div class="category-form-card-header">
                        <div class="category-form-header-icon">
                            <i class="bi bi-tags"></i>
                        </div>
                        <div>
                            <h2>Informasi Kategori</h2>
                            <p>Lengkapi nama dan jenis kategori yang ingin ditambahkan.</p>
                        </div>
                    </div>

                    <div class="category-form-card-body">
                        <?php if ($errors): ?>
                            <div class="category-form-error" role="alert">
                                <strong><i class="bi bi-exclamation-circle me-1"></i> Kategori belum dapat disimpan</strong>
                                <ul>
                                    <?php foreach ($errors as $error): ?>
                                        <li><?= $escape($error); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="categories_add.php" autocomplete="off">
                            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken); ?>">

                            <div class="category-form-field">
                                <label class="category-form-label" for="name">Nama Kategori</label>
                                <input
                                    type="text"
                                    id="name"
                                    name="name"
                                    class="category-form-control"
                                    placeholder="Contoh: Gaji, Bonus, Makan, Transportasi"
                                    minlength="2"
                                    maxlength="100"
                                    value="<?= $escape($name); ?>"
                                    required
                                >
                                <div class="category-form-help">Masukkan nama kategori dengan panjang 2 sampai 100 karakter.</div>
                            </div>

                            <div class="category-form-field">
                                <label class="category-form-label" for="type">Jenis Kategori</label>
                                <select id="type" name="type" class="category-form-control" required>
                                    <option value="">-- Pilih jenis kategori --</option>
                                    <option value="pemasukan" <?= $type === 'pemasukan' ? 'selected' : ''; ?>>Pemasukan</option>
                                    <option value="pengeluaran" <?= $type === 'pengeluaran' ? 'selected' : ''; ?>>Pengeluaran</option>
                                </select>
                                <div class="category-form-help">Jenis kategori menentukan apakah kategori digunakan untuk pemasukan atau pengeluaran.</div>
                            </div>

                            <div class="category-form-field">
                                <label class="category-form-label">Ringkasan Jenis Kategori</label>
                                <div class="category-type-preview">
                                    <div>
                                        <strong id="categoryTypeTitle">
                                            <?= $type === '' ? 'Belum dipilih' : ($isIncome ? 'Pemasukan' : 'Pengeluaran'); ?>
                                        </strong>
                                        <small id="categoryTypeDescription">
                                            <?= $type === '' ? 'Pilih jenis kategori untuk melihat ringkasannya.' : ($isIncome ? 'Kategori untuk mencatat uang yang diterima.' : 'Kategori untuk mencatat uang yang dikeluarkan.'); ?>
                                        </small>
                                    </div>
                                    <span
                                        id="categoryTypeBadge"
                                        class="category-type-badge <?= $type === '' ? '' : ($isIncome ? 'income' : 'expense'); ?>"
                                    ><?= $type === '' ? 'PILIH' : strtoupper($type); ?></span>
                                </div>
                            </div>

                            <div class="category-form-info">
                                <strong><i class="bi bi-info-circle me-1"></i> Informasi</strong>
                                <ul class="mb-0 mt-2 ps-3">
                                    <li>Nama kategori tidak boleh kosong.</li>
                                    <li>Kategori dengan nama dan jenis yang sama tidak dapat didaftarkan dua kali.</li>
                                    <li>Kategori yang sudah digunakan transaksi tidak dapat dihapus sebelum relasi transaksinya ditangani.</li>
                                </ul>
                            </div>

                            <div class="category-form-actions">
                                <a href="categories.php" class="category-form-btn category-form-btn-back">
                                    <i class="bi bi-arrow-left"></i> Kembali
                                </a>
                                <button type="submit" class="category-form-btn category-form-btn-submit">
                                    <i class="bi bi-plus-circle"></i> Simpan Kategori
                                </button>
                            </div>
                        </form>
                    </div>
                </section>
            </div>

            <div class="category-form-footer">
                <?php include __DIR__ . '/../partials/footer.php'; ?>
            </div>
        </div>
    </main>

    <script>
        const categoryType = document.getElementById('type');
        const typeTitle = document.getElementById('categoryTypeTitle');
        const typeDescription = document.getElementById('categoryTypeDescription');
        const typeBadge = document.getElementById('categoryTypeBadge');

        function updateCategoryTypePreview() {
            const value = categoryType.value;

            if (value === 'pemasukan') {
                typeTitle.textContent = 'Pemasukan';
                typeDescription.textContent = 'Kategori untuk mencatat uang yang diterima.';
                typeBadge.textContent = 'PEMASUKAN';
                typeBadge.className = 'category-type-badge income';
            } else if (value === 'pengeluaran') {
                typeTitle.textContent = 'Pengeluaran';
                typeDescription.textContent = 'Kategori untuk mencatat uang yang dikeluarkan.';
                typeBadge.textContent = 'PENGELUARAN';
                typeBadge.className = 'category-type-badge expense';
            } else {
                typeTitle.textContent = 'Belum dipilih';
                typeDescription.textContent = 'Pilih jenis kategori untuk melihat ringkasannya.';
                typeBadge.textContent = 'PILIH';
                typeBadge.className = 'category-type-badge';
            }
        }

        categoryType.addEventListener('change', updateCategoryTypePreview);
    </script>
</body>
</html>
