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

// Validasi ID kategori dari URL.
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id <= 0) {
    header('Location: categories.php?status=invalid');
    exit;
}

// CSRF token untuk proses perubahan data.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

$errors = [];
$name = '';
$type = '';
$originalType = '';

// Ambil kategori menggunakan prepared statement.
$select = mysqli_prepare(
    $conn,
    "SELECT id, name, type FROM categories WHERE id = ? LIMIT 1"
);

if (!$select) {
    error_log('Prepare ambil kategori gagal: ' . mysqli_error($conn));
    http_response_code(500);
    exit('Terjadi kesalahan saat mengambil data kategori.');
}

mysqli_stmt_bind_param($select, 'i', $id);
mysqli_stmt_execute($select);
$result = mysqli_stmt_get_result($select);
$category = $result ? mysqli_fetch_assoc($result) : null;
mysqli_stmt_close($select);

if (!$category) {
    header('Location: categories.php?status=invalid');
    exit;
}

$name = (string) $category['name'];
$type = (string) $category['type'];
$originalType = (string) $category['type'];

// Proses update hanya menerima POST.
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

        if ($name === '') {
            $errors[] = 'Nama kategori wajib diisi.';
        } elseif (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 100) {
            $errors[] = 'Nama kategori harus terdiri dari 2 sampai 100 karakter.';
        } elseif (preg_match('/[\x00-\x1F\x7F]/u', $name)) {
            $errors[] = 'Nama kategori mengandung karakter yang tidak diperbolehkan.';
        }

        if (!in_array($type, ['pemasukan', 'pengeluaran'], true)) {
            $errors[] = 'Pilih jenis kategori yang valid.';
        }

        // Cegah nama kategori duplikat pada jenis yang sama, selain baris ini.
        if (!$errors) {
            $duplicateCheck = mysqli_prepare(
                $conn,
                "SELECT id FROM categories
                 WHERE name = ? AND type = ? AND id <> ?
                 LIMIT 1"
            );

            if (!$duplicateCheck) {
                error_log('Prepare cek duplikat kategori gagal: ' . mysqli_error($conn));
                $errors[] = 'Terjadi kesalahan saat memeriksa nama kategori.';
            } else {
                mysqli_stmt_bind_param($duplicateCheck, 'ssi', $name, $type, $id);
                mysqli_stmt_execute($duplicateCheck);
                mysqli_stmt_store_result($duplicateCheck);
                $isDuplicate = mysqli_stmt_num_rows($duplicateCheck) > 0;
                mysqli_stmt_close($duplicateCheck);

                if ($isDuplicate) {
                    $errors[] = 'Kategori dengan nama dan jenis tersebut sudah tersedia.';
                }
            }
        }

        // Jika kategori sudah dipakai transaksi, jangan izinkan perubahan jenis.
        // Perubahan nama tetap diperbolehkan.
        if (!$errors && $type !== $originalType) {
            $usageCheck = mysqli_prepare(
                $conn,
                "SELECT COUNT(*) FROM transactions WHERE category_id = ?"
            );

            if (!$usageCheck) {
                error_log('Prepare cek penggunaan kategori gagal: ' . mysqli_error($conn));
                $errors[] = 'Tidak dapat memeriksa penggunaan kategori. Silakan coba kembali.';
            } else {
                mysqli_stmt_bind_param($usageCheck, 'i', $id);
                mysqli_stmt_execute($usageCheck);
                mysqli_stmt_bind_result($usageCheck, $usageCount);
                mysqli_stmt_fetch($usageCheck);
                mysqli_stmt_close($usageCheck);

                if ((int) $usageCount > 0) {
                    $errors[] = 'Jenis kategori tidak dapat diubah karena kategori ini sudah digunakan dalam transaksi. Nama kategori masih dapat diperbarui.';
                }
            }
        }

        if (!$errors) {
            $update = mysqli_prepare(
                $conn,
                "UPDATE categories SET name = ?, type = ? WHERE id = ?"
            );

            if (!$update) {
                error_log('Prepare update kategori gagal: ' . mysqli_error($conn));
                $errors[] = 'Kategori gagal diperbarui. Silakan coba kembali.';
            } else {
                mysqli_stmt_bind_param($update, 'ssi', $name, $type, $id);
                $updated = mysqli_stmt_execute($update);

                if (!$updated) {
                    error_log('Update kategori gagal: ' . mysqli_stmt_error($update));
                    $errors[] = 'Kategori gagal diperbarui. Silakan coba kembali.';
                }

                mysqli_stmt_close($update);

                if ($updated) {
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                    header('Location: categories.php?status=updated');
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
    <title>Edit Kategori | Sistem Keuangan</title>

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
        .category-form-heading { margin-bottom: 24px; }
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
            box-shadow: 0 4px 18px rgba(25,25,20,.035);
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
        .category-form-card-body { padding: 27px; }
        .category-form-field { margin-bottom: 21px; }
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
            box-shadow: 0 0 0 3px rgba(212,173,75,.13);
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
        .category-type-badge.income { background: #eaf5ed; color: #368653; }
        .category-type-badge.expense { background: #faeeee; color: #b94f48; }
        .category-form-info {
            padding: 15px 17px;
            border: 1px solid #eee3c5;
            border-radius: 8px;
            background: #faf7ef;
            color: #75612f;
            font-size: 11px;
            line-height: 1.7;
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
        .category-form-error ul { margin: 7px 0 0; padding-left: 19px; }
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
        .category-form-btn-back:hover { background: #f6f6f3; color: #333; }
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
        .category-form-footer {
            width: 100%;
            max-width: 1080px;
            margin: 24px auto 0;
        }
        @media (max-width: 768px) {
            .category-form-page { padding: 24px 17px 0; }
            .category-form-heading h1 { font-size: 23px; }
            .category-form-card-header { padding: 17px 18px; }
            .category-form-card-body { padding: 19px 17px; }
            .category-form-actions { flex-direction: column-reverse; }
            .category-form-btn { width: 100%; }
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
                    <h1>Edit Kategori</h1>
                    <p>Perbarui nama atau jenis kategori yang digunakan dalam transaksi keuangan.</p>
                </header>

                <section class="category-form-card">
                    <div class="category-form-card-header">
                        <div class="category-form-header-icon">
                            <i class="bi bi-pencil-square"></i>
                        </div>
                        <div>
                            <h2>Informasi Kategori</h2>
                            <p>Periksa kembali perubahan sebelum menyimpannya.</p>
                        </div>
                    </div>

                    <div class="category-form-card-body">
                        <?php if ($errors): ?>
                            <div class="category-form-error" role="alert">
                                <strong><i class="bi bi-exclamation-circle me-1"></i> Perubahan belum dapat disimpan</strong>
                                <ul>
                                    <?php foreach ($errors as $error): ?>
                                        <li><?= $escape($error); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="categories_edit.php?id=<?= (int) $id; ?>" autocomplete="off">
                            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken); ?>">

                            <div class="category-form-field">
                                <label class="category-form-label" for="name">Nama Kategori</label>
                                <input
                                    type="text"
                                    id="name"
                                    name="name"
                                    class="category-form-control"
                                    placeholder="Masukkan nama kategori"
                                    minlength="2"
                                    maxlength="100"
                                    value="<?= $escape($name); ?>"
                                    required
                                >
                                <div class="category-form-help">Nama kategori harus terdiri dari 2 sampai 100 karakter.</div>
                            </div>

                            <div class="category-form-field">
                                <label class="category-form-label" for="type">Jenis Kategori</label>
                                <select id="type" name="type" class="category-form-control" required>
                                    <option value="pemasukan" <?= $type === 'pemasukan' ? 'selected' : ''; ?>>Pemasukan</option>
                                    <option value="pengeluaran" <?= $type === 'pengeluaran' ? 'selected' : ''; ?>>Pengeluaran</option>
                                </select>
                                <div class="category-form-help">Jika kategori sudah dipakai transaksi, jenisnya tidak dapat diubah agar klasifikasi transaksi tetap konsisten.</div>
                            </div>

                            <div class="category-form-field">
                                <label class="category-form-label">Ringkasan Jenis Kategori</label>
                                <div class="category-type-preview">
                                    <div>
                                        <strong id="categoryTypeTitle"><?= $isIncome ? 'Pemasukan' : 'Pengeluaran'; ?></strong>
                                        <small id="categoryTypeDescription"><?= $isIncome ? 'Kategori untuk mencatat uang yang diterima.' : 'Kategori untuk mencatat uang yang dikeluarkan.'; ?></small>
                                    </div>
                                    <span id="categoryTypeBadge" class="category-type-badge <?= $isIncome ? 'income' : 'expense'; ?>">
                                        <?= strtoupper($escape($type)); ?>
                                    </span>
                                </div>
                            </div>

                            <div class="category-form-info">
                                <strong><i class="bi bi-info-circle me-1"></i> Informasi</strong>
                                <ul class="mb-0 mt-2 ps-3">
                                    <li>Nama kategori harus unik untuk jenis kategori yang sama.</li>
                                    <li>Perubahan nama tidak menghapus atau mengubah transaksi yang sudah tersimpan.</li>
                                    <li>Jenis kategori yang sudah digunakan transaksi tidak dapat diubah.</li>
                                </ul>
                            </div>

                            <div class="category-form-actions">
                                <a href="categories.php" class="category-form-btn category-form-btn-back">
                                    <i class="bi bi-arrow-left"></i> Kembali
                                </a>
                                <button type="submit" class="category-form-btn category-form-btn-submit">
                                    <i class="bi bi-check-circle"></i> Simpan Perubahan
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
            const isIncome = categoryType.value === 'pemasukan';

            typeTitle.textContent = isIncome ? 'Pemasukan' : 'Pengeluaran';
            typeDescription.textContent = isIncome
                ? 'Kategori untuk mencatat uang yang diterima.'
                : 'Kategori untuk mencatat uang yang dikeluarkan.';
            typeBadge.textContent = isIncome ? 'PEMASUKAN' : 'PENGELUARAN';
            typeBadge.className = 'category-type-badge ' + (isIncome ? 'income' : 'expense');
        }

        categoryType.addEventListener('change', updateCategoryTypePreview);
    </script>
</body>
</html>
