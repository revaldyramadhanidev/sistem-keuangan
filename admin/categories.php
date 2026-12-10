
<?php
require_once __DIR__ . '/auth_check.php';

// auth_check.php sudah mengelola session dan koneksi database.

if (($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Akses ditolak.');
}

// ==========================================
// HELPER
// ==========================================
if (!function_exists('kategori_e')) {
    function kategori_e($value): string
    {
        return htmlspecialchars(
            (string) ($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ==========================================
// INPUT SEARCH DAN SORTING
// ==========================================
$searchIncome = trim((string)($_GET['search_income'] ?? ''));
$searchExpense = trim((string)($_GET['search_expense'] ?? ''));

$sortIncome = (string)($_GET['sort_income'] ?? 'az');
$sortExpense = (string)($_GET['sort_expense'] ?? 'az');

$allowedSort = ['az', 'za'];

if (!in_array($sortIncome, $allowedSort, true)) {
    $sortIncome = 'az';
}

if (!in_array($sortExpense, $allowedSort, true)) {
    $sortExpense = 'az';
}

// ==========================================
// AMBIL DATA KATEGORI
// ==========================================
$sqlPemasukan = "
    SELECT id, name, type
    FROM categories
    WHERE type = 'pemasukan'
    ORDER BY name ASC
";

$sqlPengeluaran = "
    SELECT id, name, type
    FROM categories
    WHERE type = 'pengeluaran'
    ORDER BY name ASC
";

$pemasukan = mysqli_query($conn, $sqlPemasukan);
$pengeluaran = mysqli_query($conn, $sqlPengeluaran);

if (!$pemasukan || !$pengeluaran) {
    error_log('Query kategori gagal: ' . mysqli_error($conn));
    http_response_code(500);
    exit('Terjadi kesalahan saat mengambil data kategori.');
}

$dataPemasukan = mysqli_fetch_all($pemasukan, MYSQLI_ASSOC);
$dataPengeluaran = mysqli_fetch_all($pengeluaran, MYSQLI_ASSOC);

// ==========================================
// TOTAL KATEGORI SEBELUM FILTER
// ==========================================
$totalPemasukan = count($dataPemasukan);
$totalPengeluaran = count($dataPengeluaran);
$totalKategori = $totalPemasukan + $totalPengeluaran;

// ==========================================
// FILTER KATEGORI PEMASUKAN
// ==========================================
$filteredPemasukan = array_filter(
    $dataPemasukan,
    function ($category) use ($searchIncome) {
        return $searchIncome === '' ||
            stripos($category['name'], $searchIncome) !== false;
    }
);

$filteredPemasukan = array_values($filteredPemasukan);

// ==========================================
// FILTER KATEGORI PENGELUARAN
// ==========================================
$filteredPengeluaran = array_filter(
    $dataPengeluaran,
    function ($category) use ($searchExpense) {
        return $searchExpense === '' ||
            stripos($category['name'], $searchExpense) !== false;
    }
);

$filteredPengeluaran = array_values($filteredPengeluaran);

// ==========================================
// SORTING PEMASUKAN
// ==========================================
usort(
    $filteredPemasukan,
    function ($a, $b) use ($sortIncome) {
        $comparison = strcasecmp($a['name'], $b['name']);

        return $sortIncome === 'za'
            ? -$comparison
            : $comparison;
    }
);

// ==========================================
// SORTING PENGELUARAN
// ==========================================
usort(
    $filteredPengeluaran,
    function ($a, $b) use ($sortExpense) {
        $comparison = strcasecmp($a['name'], $b['name']);

        return $sortExpense === 'za'
            ? -$comparison
            : $comparison;
    }
);

// Jumlah hasil filter
$jumlahHasilPemasukan = count($filteredPemasukan);
$jumlahHasilPengeluaran = count($filteredPengeluaran);

// ==========================================
// ALERT STATUS
// ==========================================
$alerts = [
    'used' => [
        'type' => 'error',
        'title' => 'Kategori tidak dapat dihapus',
        'message' => 'Kategori ini masih digunakan oleh transaksi. Ubah atau pindahkan transaksi terkait terlebih dahulu.'
    ],
    'deleted' => [
        'type' => 'success',
        'title' => 'Kategori berhasil dihapus',
        'message' => 'Data kategori berhasil diperbarui.'
    ],
    'added' => [
        'type' => 'success',
        'title' => 'Kategori berhasil ditambahkan',
        'message' => 'Kategori baru sudah tersimpan.'
    ],
    'updated' => [
        'type' => 'success',
        'title' => 'Kategori berhasil diperbarui',
        'message' => 'Perubahan data kategori sudah disimpan.'
    ],
    'invalid' => [
        'type' => 'error',
        'title' => 'Permintaan tidak valid',
        'message' => 'Data kategori tidak valid atau token keamanan sudah kedaluwarsa.'
    ],
    'failed' => [
        'type' => 'error',
        'title' => 'Proses gagal',
        'message' => 'Kategori tidak dapat diproses. Silakan coba kembali.'
    ]
];

$alertKey = $_GET['status'] ?? '';
$alert = $alerts[$alertKey] ?? null;
?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manajemen Kategori | Sistem Keuangan</title>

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
           ALERT
        ===================================== */

        .category-alert {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 15px 18px;
            margin: 0 0 22px;
            border-radius: 10px;
            border: 1px solid transparent;
            font-size: 13px;
        }

        .category-alert strong {
            display: block;
            margin-bottom: 4px;
        }

        .category-alert p {
            margin: 0;
            line-height: 1.6;
        }

        .category-alert-icon {
            width: 25px;
            height: 25px;
            flex: 0 0 25px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            font-weight: 800;
        }

        .category-alert-success {
            background: #eaf6ef;
            border-color: #cce8d7;
            color: #286b45;
        }

        .category-alert-success .category-alert-icon {
            background: #d2ecdc;
            color: #286b45;
        }

        .category-alert-error {
            background: #fff0ef;
            border-color: #f1d1ce;
            color: #a63e37;
        }

        .category-alert-error .category-alert-icon {
            background: #f9ddda;
            color: #a63e37;
        }

        /* =====================================
           SUMMARY
        ===================================== */

        .category-summary {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 25px;
        }

        .category-summary-card {
            min-width: 0;
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 22px;
            background: #fff;
            border: 1px solid #e9e9e6;
            border-radius: 12px;
            box-shadow: 0 3px 14px rgba(0,0,0,.025);
        }

        .category-summary-icon,
        .category-panel-icon {
            width: 44px;
            height: 44px;
            flex: 0 0 44px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 11px;
            font-size: 20px;
        }

        .category-total-icon {
            background: #f5efdf;
            color: #a17b29;
        }

        .category-income-icon,
        .income-panel-icon {
            background: #eaf5ee;
            color: #39845a;
        }

        .category-expense-icon,
        .expense-panel-icon {
            background: #fceeed;
            color: #c05a52;
        }

        .category-summary-card span {
            display: block;
            color: #858585;
            font-size: 12px;
        }

        .category-summary-card h3 {
            margin: 3px 0;
            color: #222;
            font-size: 25px;
            font-weight: 750;
        }

        .category-summary-card small {
            color: #aaa;
            font-size: 11px;
        }

        /* =====================================
           CATEGORY GRID
        ===================================== */

        .category-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
        }

        .category-panel {
            min-width: 0;
            overflow: hidden;
            background: #fff;
            border: 1px solid #e9e9e6;
            border-radius: 12px;
            box-shadow: 0 3px 14px rgba(0,0,0,.025);
        }

        .category-panel-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 20px;
            border-bottom: 1px solid #eee;
        }

        .category-heading-left {
            display: flex;
            align-items: center;
            gap: 11px;
            min-width: 0;
        }

        .category-panel-heading h3 {
            margin: 0 0 4px;
            font-size: 16px;
            font-weight: 750;
            color: #242424;
        }

        .category-panel-heading p {
            margin: 0;
            color: #999;
            font-size: 11px;
        }

        .category-count {
            flex: 0 0 auto;
            padding: 7px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
            white-space: nowrap;
        }

        .income-count {
            background: #eaf5ee;
            color: #39845a;
        }

        .expense-count {
            background: #fceeed;
            color: #b94f48;
        }

        /* =====================================
           SEARCH DAN SORTING
        ===================================== */

        .category-filter {
            padding: 16px 20px;
            background: #fcfcfb;
            border-bottom: 1px solid #eee;
        }

        .category-filter-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 145px;
            gap: 10px;
        }

        .category-filter label {
            display: block;
            color: #888;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: .4px;
            margin-bottom: 6px;
        }

        .category-filter .form-control,
        .category-filter .form-select {
            min-height: 39px;
            border-radius: 7px;
            font-size: 11px;
            border-color: #dedede;
        }

        .category-filter .form-control:focus,
        .category-filter .form-select:focus {
            border-color: #d6ae49;
            box-shadow: 0 0 0 3px rgba(214,174,73,.12);
        }

        .category-filter-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-top: 12px;
        }

        .category-filter-info {
            color: #999;
            font-size: 10px;
        }

        .category-reset {
            color: #927126;
            background: #fffaf0;
            border: 1px solid #eee1bd;
            border-radius: 6px;
            padding: 6px 10px;
            font-size: 10px;
            font-weight: 700;
            text-decoration: none;
            white-space: nowrap;
        }

        .category-reset:hover {
            background: #f8efd9;
            color: #755819;
        }

        /* =====================================
           CATEGORY LIST
        ===================================== */

        .category-list {
            padding: 5px 20px;
        }

        .category-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 15px 0;
            border-bottom: 1px solid #f0f0ed;
        }

        .category-item:last-child {
            border-bottom: 0;
        }

        .category-item-info {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
        }

        .category-item-number {
            width: 34px;
            height: 34px;
            flex: 0 0 34px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 9px;
            font-size: 12px;
            font-weight: 750;
        }

        .income-number {
            background: #eaf5ee;
            color: #39845a;
        }

        .expense-number {
            background: #fceeed;
            color: #b94f48;
        }

        .category-item-info strong {
            display: block;
            color: #333;
            font-size: 13px;
            overflow-wrap: anywhere;
        }

        .category-item-info small {
            display: block;
            margin-top: 3px;
            color: #aaa;
            font-size: 10px;
        }

        /* =====================================
           ACTION BUTTONS
        ===================================== */

        .category-item-actions {
            display: flex;
            align-items: center;
            gap: 7px;
            flex: 0 0 auto;
        }

        .category-action-btn {
            min-width: 55px;
            min-height: 33px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 6px 10px;
            border: 1px solid transparent;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            transition: .2s;
        }

        .category-edit-btn {
            background: #fff5d9;
            border-color: #ead9a7;
            color: #89651d;
        }

        .category-edit-btn:hover {
            background: #f7e9bd;
            color: #765619;
        }

        .category-delete-btn {
            background: #fff0ef;
            border-color: #f0d0cd;
            color: #c04b43;
        }

        .category-delete-btn:hover {
            background: #f9ddda;
            color: #a3312b;
        }

        /* =====================================
           EMPTY STATE
        ===================================== */

        .category-empty {
            padding: 38px 15px;
            text-align: center;
            color: #999;
        }

        .category-empty > span {
            display: block;
            margin-bottom: 10px;
            color: #c5c5c5;
            font-size: 30px;
        }

        .category-empty strong {
            display: block;
            color: #777;
            font-size: 13px;
        }

        .category-empty p {
            margin: 5px 0 0;
            font-size: 11px;
        }

        /* =====================================
           RESPONSIVE
        ===================================== */

        @media (max-width: 1100px) {
            .category-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {

            .category-summary {
                grid-template-columns: 1fr;
                gap: 12px;
            }

            .category-panel-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .category-item {
                align-items: flex-start;
                flex-direction: column;
            }

            .category-item-actions {
                align-self: flex-end;
            }
        }

        @media (max-width: 480px) {

            .category-filter-grid {
                grid-template-columns: 1fr;
            }

            .category-filter-footer {
                align-items: flex-start;
            }

        }

    </style>

</head>

<body class="admin-page">

    <?php require_once __DIR__ . '/../partials/header_admin.php'; ?>

    <main class="dashboard-content">

        <!-- PAGE HEADING -->
        <section class="dashboard-heading">

            <div>

                <span class="dashboard-subtitle">
                    ADMINISTRATOR PANEL
                </span>

                <h1>Manajemen Kategori</h1>

                <p>
                    Kelola kategori pemasukan dan pengeluaran
                    yang digunakan dalam transaksi keuangan.
                </p>

            </div>

            <a href="categories_add.php" class="btn-add-category">
                <span>+</span> Tambah Kategori
            </a>

        </section>

        <!-- ALERT -->
        <?php if ($alert): ?>

            <div
                class="category-alert category-alert-<?= kategori_e($alert['type']); ?>"
                role="alert"
            >

                <span class="category-alert-icon">

                    <?= $alert['type'] === 'success' ? '✓' : '!'; ?>

                </span>

                <div>

                    <strong>
                        <?= kategori_e($alert['title']); ?>
                    </strong>

                    <p>
                        <?= kategori_e($alert['message']); ?>
                    </p>

                </div>

            </div>

        <?php endif; ?>

        <!-- SUMMARY -->
        <section class="category-summary">

            <div class="category-summary-card">

                <div class="category-summary-icon category-total-icon">
                    <i class="bi bi-tags"></i>
                </div>

                <div>

                    <span>Total Kategori</span>

                    <h3>
                        <?= number_format($totalKategori, 0, ',', '.'); ?>
                    </h3>

                    <small>Seluruh kategori terdaftar</small>

                </div>

            </div>

            <div class="category-summary-card">

                <div class="category-summary-icon category-income-icon">
                    <i class="bi bi-arrow-down-left"></i>
                </div>

                <div>

                    <span>Kategori Pemasukan</span>

                    <h3>
                        <?= number_format($totalPemasukan, 0, ',', '.'); ?>
                    </h3>

                    <small>Kategori untuk pemasukan</small>

                </div>

            </div>

            <div class="category-summary-card">

                <div class="category-summary-icon category-expense-icon">
                    <i class="bi bi-arrow-up-right"></i>
                </div>

                <div>

                    <span>Kategori Pengeluaran</span>

                    <h3>
                        <?= number_format($totalPengeluaran, 0, ',', '.'); ?>
                    </h3>

                    <small>Kategori untuk pengeluaran</small>

                </div>

            </div>

        </section>

        <!-- CATEGORY GRID -->
        <section class="category-grid">

            <!-- ==================================
                 KATEGORI PEMASUKAN
            =================================== -->

            <div class="category-panel">

                <div class="category-panel-heading">

                    <div class="category-heading-left">

                        <div class="category-panel-icon income-panel-icon">
                            <i class="bi bi-arrow-down-left"></i>
                        </div>

                        <div>

                            <h3>Kategori Pemasukan</h3>

                            <p>
                                Daftar kategori untuk transaksi pemasukan.
                            </p>

                        </div>

                    </div>

                    <span class="category-count income-count">
                        <?= $totalPemasukan; ?> Kategori
                    </span>

                </div>

                <!-- FILTER PEMASUKAN -->
                <form method="GET" action="categories.php" class="category-filter">

                    <div class="category-filter-grid">

                        <div>

                            <label for="search_income">
                                <i class="bi bi-search me-1"></i>
                                Cari Kategori Pemasukan
                            </label>

                            <input
                                type="search"
                                name="search_income"
                                id="search_income"
                                class="form-control"
                                placeholder="Masukkan nama kategori..."
                                value="<?= kategori_e($searchIncome); ?>"
                            >

                        </div>

                        <div>

                            <label for="sort_income">
                                Urutkan
                            </label>

                            <select
                                name="sort_income"
                                id="sort_income"
                                class="form-select"
                            >

                                <option value="az" <?= $sortIncome === 'az' ? 'selected' : ''; ?>>
                                    Nama A–Z
                                </option>

                                <option value="za" <?= $sortIncome === 'za' ? 'selected' : ''; ?>>
                                    Nama Z–A
                                </option>

                            </select>

                        </div>

                    </div>

                    <div class="category-filter-footer">

                        <span class="category-filter-info">

                            Menampilkan
                            <?= $jumlahHasilPemasukan; ?>
                            dari
                            <?= $totalPemasukan; ?>
                            kategori

                        </span>

                        <div class="d-flex gap-2">

                            <button type="submit" class="category-reset">
                                <i class="bi bi-funnel me-1"></i>
                                Terapkan
                            </button>

                            <a href="categories.php" class="category-reset">
                                <i class="bi bi-arrow-counterclockwise me-1"></i>
                                Reset
                            </a>

                        </div>

                    </div>

                </form>

                <!-- LIST PEMASUKAN -->
                <div class="category-list">

                    <?php if (!$filteredPemasukan): ?>

                        <div class="category-empty">

                            <span>
                                <i class="bi bi-search"></i>
                            </span>

                            <strong>
                                Kategori tidak ditemukan
                            </strong>

                            <p>
                                Tidak ada kategori pemasukan yang sesuai dengan pencarian.
                            </p>

                        </div>

                    <?php else: ?>

                        <?php foreach ($filteredPemasukan as $index => $category): ?>

                            <div class="category-item">

                                <div class="category-item-info">

                                    <div class="category-item-number income-number">
                                        <?= $index + 1; ?>
                                    </div>

                                    <div>

                                        <strong>
                                            <?= kategori_e($category['name']); ?>
                                        </strong>

                                        <small>
                                            Kategori pemasukan
                                        </small>

                                    </div>

                                </div>

                                <div class="category-item-actions">

                                    <a
                                        href="categories_edit.php?id=<?= (int) $category['id']; ?>"
                                        class="category-action-btn category-edit-btn"
                                    >

                                        <i class="bi bi-pencil-square me-1"></i>
                                        Edit

                                    </a>

                                    <form
                                        action="categories_delete.php"
                                        method="POST"
                                        class="d-inline"
                                        onsubmit="return confirm('Yakin ingin menghapus kategori pemasukan ini?')"
                                    >

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?= (int) $category['id']; ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= kategori_e($_SESSION['csrf_token']); ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="category-action-btn category-delete-btn"
                                        >

                                            <i class="bi bi-trash me-1"></i>
                                            Hapus

                                        </button>

                                    </form>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </div>

            </div>

            <!-- ==================================
                 KATEGORI PENGELUARAN
            =================================== -->

            <div class="category-panel">

                <div class="category-panel-heading">

                    <div class="category-heading-left">

                        <div class="category-panel-icon expense-panel-icon">
                            <i class="bi bi-arrow-up-right"></i>
                        </div>

                        <div>

                            <h3>Kategori Pengeluaran</h3>

                            <p>
                                Daftar kategori untuk transaksi pengeluaran.
                            </p>

                        </div>

                    </div>

                    <span class="category-count expense-count">
                        <?= $totalPengeluaran; ?> Kategori
                    </span>

                </div>

                <!-- FILTER PENGELUARAN -->
                <form method="GET" action="categories.php" class="category-filter">

                    <div class="category-filter-grid">

                        <div>

                            <label for="search_expense">
                                <i class="bi bi-search me-1"></i>
                                Cari Kategori Pengeluaran
                            </label>

                            <input
                                type="search"
                                name="search_expense"
                                id="search_expense"
                                class="form-control"
                                placeholder="Masukkan nama kategori..."
                                value="<?= kategori_e($searchExpense); ?>"
                            >

                        </div>

                        <div>

                            <label for="sort_expense">
                                Urutkan
                            </label>

                            <select
                                name="sort_expense"
                                id="sort_expense"
                                class="form-select"
                            >

                                <option value="az" <?= $sortExpense === 'az' ? 'selected' : ''; ?>>
                                    Nama A–Z
                                </option>

                                <option value="za" <?= $sortExpense === 'za' ? 'selected' : ''; ?>>
                                    Nama Z–A
                                </option>

                            </select>

                        </div>

                    </div>

                    <div class="category-filter-footer">

                        <span class="category-filter-info">

                            Menampilkan
                            <?= $jumlahHasilPengeluaran; ?>
                            dari
                            <?= $totalPengeluaran; ?>
                            kategori

                        </span>

                        <div class="d-flex gap-2">

                            <button type="submit" class="category-reset">
                                <i class="bi bi-funnel me-1"></i>
                                Terapkan
                            </button>

                            <a href="categories.php" class="category-reset">
                                <i class="bi bi-arrow-counterclockwise me-1"></i>
                                Reset
                            </a>

                        </div>

                    </div>

                </form>

                <!-- LIST PENGELUARAN -->
                <div class="category-list">

                    <?php if (!$filteredPengeluaran): ?>

                        <div class="category-empty">

                            <span>
                                <i class="bi bi-search"></i>
                            </span>

                            <strong>
                                Kategori tidak ditemukan
                            </strong>

                            <p>
                                Tidak ada kategori pengeluaran yang sesuai dengan pencarian.
                            </p>

                        </div>

                    <?php else: ?>

                        <?php foreach ($filteredPengeluaran as $index => $category): ?>

                            <div class="category-item">

                                <div class="category-item-info">

                                    <div class="category-item-number expense-number">
                                        <?= $index + 1; ?>
                                    </div>

                                    <div>

                                        <strong>
                                            <?= kategori_e($category['name']); ?>
                                        </strong>

                                        <small>
                                            Kategori pengeluaran
                                        </small>

                                    </div>

                                </div>

                                <div class="category-item-actions">

                                    <a
                                        href="categories_edit.php?id=<?= (int) $category['id']; ?>"
                                        class="category-action-btn category-edit-btn"
                                    >

                                        <i class="bi bi-pencil-square me-1"></i>
                                        Edit

                                    </a>

                                    <form
                                        action="categories_delete.php"
                                        method="POST"
                                        class="d-inline"
                                        onsubmit="return confirm('Yakin ingin menghapus kategori pengeluaran ini?')"
                                    >

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?= (int) $category['id']; ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= kategori_e($_SESSION['csrf_token']); ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="category-action-btn category-delete-btn"
                                        >

                                            <i class="bi bi-trash me-1"></i>
                                            Hapus

                                        </button>

                                    </form>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </div>

            </div>

        </section>

        <?php include __DIR__ . '/../partials/footer.php'; ?>

    </main>

</body>
</html>
