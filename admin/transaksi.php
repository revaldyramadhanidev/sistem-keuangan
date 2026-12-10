
<?php
require_once __DIR__ . '/auth_check.php';

// ==========================================
// VALIDASI AKSES
// ==========================================
if (
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'admin'
) {
    header("Location: ../auth/login.php");
    exit;
}

// ==========================================
// FUNGSI HELPER
// ==========================================
function transaksi_e($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function transaksi_rupiah($amount)
{
    return 'Rp ' . number_format((float) $amount, 0, ',', '.');
}

function tanggalIndonesia($tanggal)
{
    if (empty($tanggal)) {
        return '-';
    }

    $timestamp = strtotime($tanggal);

    if ($timestamp === false) {
        return '-';
    }

    $bulan = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember'
    ];

    $hari = date('d', $timestamp);
    $namaBulan = $bulan[(int) date('n', $timestamp)];
    $tahun = date('Y', $timestamp);

    return $hari . ' ' . $namaBulan . ' ' . $tahun;
}

/**
 * Binding parameter dinamis untuk prepared statement.
 */
function transaksi_bind_params($stmt, $types, &$params)
{
    if ($types === '' || empty($params)) {
        return;
    }

    $bindParams = [$stmt, $types];

    foreach ($params as $key => &$value) {
        $bindParams[] = &$value;
    }

    call_user_func_array('mysqli_stmt_bind_param', $bindParams);
}

// ==========================================
// AMBIL INPUT FILTER
// ==========================================
$search = trim((string) ($_GET['search'] ?? ''));

$typeFilter = (string) ($_GET['type'] ?? '');

$userFilter = filter_var(
    $_GET['user_id'] ?? '',
    FILTER_VALIDATE_INT
);

$categoryFilter = filter_var(
    $_GET['category_id'] ?? '',
    FILTER_VALIDATE_INT
);

$dateFrom = trim((string) ($_GET['date_from'] ?? ''));
$dateTo = trim((string) ($_GET['date_to'] ?? ''));

$sort = (string) ($_GET['sort'] ?? 'newest');

// Validasi jenis transaksi
if (!in_array($typeFilter, ['', 'pemasukan', 'pengeluaran'], true)) {
    $typeFilter = '';
}

// Validasi ID pengguna
if ($userFilter === false || $userFilter < 1) {
    $userFilter = null;
}

// Validasi ID kategori
if ($categoryFilter === false || $categoryFilter < 1) {
    $categoryFilter = null;
}

// Validasi tanggal
$datePattern = '/^\d{4}-\d{2}-\d{2}$/';

if (
    $dateFrom !== '' &&
    (
        !preg_match($datePattern, $dateFrom) ||
        !checkdate(
            (int) substr($dateFrom, 5, 2),
            (int) substr($dateFrom, 8, 2),
            (int) substr($dateFrom, 0, 4)
        )
    )
) {
    $dateFrom = '';
}

if (
    $dateTo !== '' &&
    (
        !preg_match($datePattern, $dateTo) ||
        !checkdate(
            (int) substr($dateTo, 5, 2),
            (int) substr($dateTo, 8, 2),
            (int) substr($dateTo, 0, 4)
        )
    )
) {
    $dateTo = '';
}

// Jika tanggal terbalik, tukar otomatis
if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
}

// ==========================================
// PILIHAN PENGURUTAN
// ==========================================
$orderOptions = [
    'newest' => 't.transaction_date DESC, t.id DESC',
    'oldest' => 't.transaction_date ASC, t.id ASC',
    'amount_high' => 't.amount DESC, t.transaction_date DESC',
    'amount_low' => 't.amount ASC, t.transaction_date DESC',
    'user_az' => 'u.name ASC, t.transaction_date DESC',
    'user_za' => 'u.name DESC, t.transaction_date DESC',
    'category_az' => 'c.name ASC, t.transaction_date DESC',
    'category_za' => 'c.name DESC, t.transaction_date DESC'
];

if (!isset($orderOptions[$sort])) {
    $sort = 'newest';
}

$orderBy = $orderOptions[$sort];

// ==========================================
// SUSUN KONDISI FILTER
// ==========================================
$where = [];
$params = [];
$paramTypes = '';

if ($search !== '') {
    $where[] = "(
        u.name LIKE ?
        OR u.email LIKE ?
        OR c.name LIKE ?
        OR t.description LIKE ?
    )";

    $keyword = '%' . $search . '%';

    for ($i = 0; $i < 4; $i++) {
        $params[] = $keyword;
        $paramTypes .= 's';
    }
}

if ($typeFilter !== '') {
    $where[] = 't.type = ?';
    $params[] = $typeFilter;
    $paramTypes .= 's';
}

if ($userFilter !== null) {
    $where[] = 't.user_id = ?';
    $params[] = $userFilter;
    $paramTypes .= 'i';
}

if ($categoryFilter !== null) {
    $where[] = 't.category_id = ?';
    $params[] = $categoryFilter;
    $paramTypes .= 'i';
}

if ($dateFrom !== '') {
    $where[] = 'DATE(t.transaction_date) >= ?';
    $params[] = $dateFrom;
    $paramTypes .= 's';
}

if ($dateTo !== '') {
    $where[] = 'DATE(t.transaction_date) <= ?';
    $params[] = $dateTo;
    $paramTypes .= 's';
}

$whereSql = '';

if (!empty($where)) {
    $whereSql = ' WHERE ' . implode(' AND ', $where);
}

// ==========================================
// AMBIL DATA PENGGUNA UNTUK FILTER
// ==========================================
$users = [];

$userResult = mysqli_query(
    $conn,
    "SELECT DISTINCT u.id, u.name
     FROM users u
     INNER JOIN transactions t ON t.user_id = u.id
     ORDER BY u.name ASC"
);

if (!$userResult) {
    error_log('Query daftar pengguna gagal: ' . mysqli_error($conn));
    die('Terjadi kesalahan saat mengambil daftar pengguna.');
}

while ($row = mysqli_fetch_assoc($userResult)) {
    $users[] = $row;
}

// ==========================================
// AMBIL DATA KATEGORI UNTUK FILTER
// ==========================================
$categories = [];

$categoryResult = mysqli_query(
    $conn,
    "SELECT DISTINCT c.id, c.name
     FROM categories c
     INNER JOIN transactions t ON t.category_id = c.id
     ORDER BY c.name ASC"
);

if (!$categoryResult) {
    error_log('Query daftar kategori gagal: ' . mysqli_error($conn));
    die('Terjadi kesalahan saat mengambil daftar kategori.');
}

while ($row = mysqli_fetch_assoc($categoryResult)) {
    $categories[] = $row;
}

// ==========================================
// RINGKASAN TRANSAKSI SESUAI FILTER
// ==========================================
$summarySql = "
    SELECT
        COUNT(*) AS total_transaksi,

        COALESCE(
            SUM(
                CASE
                    WHEN t.type = 'pemasukan'
                    THEN t.amount
                    ELSE 0
                END
            ), 0
        ) AS total_pemasukan,

        COALESCE(
            SUM(
                CASE
                    WHEN t.type = 'pengeluaran'
                    THEN t.amount
                    ELSE 0
                END
            ), 0
        ) AS total_pengeluaran

    FROM transactions t

    LEFT JOIN users u ON t.user_id = u.id
    LEFT JOIN categories c ON t.category_id = c.id

    $whereSql
";

$summaryStmt = mysqli_prepare($conn, $summarySql);

if (!$summaryStmt) {
    error_log('Prepare ringkasan gagal: ' . mysqli_error($conn));
    die('Terjadi kesalahan saat menyiapkan ringkasan transaksi.');
}

transaksi_bind_params($summaryStmt, $paramTypes, $params);

mysqli_stmt_execute($summaryStmt);

$summaryResult = mysqli_stmt_get_result($summaryStmt);

$summary = mysqli_fetch_assoc($summaryResult);

mysqli_stmt_close($summaryStmt);

// Data ringkasan
$totalTransaksi = (int) ($summary['total_transaksi'] ?? 0);

$totalPemasukan = (float) ($summary['total_pemasukan'] ?? 0);

$totalPengeluaran = (float) ($summary['total_pengeluaran'] ?? 0);

// ==========================================
// PAGINATION
// ==========================================
$perPage = 25;

$totalPages = max(
    1,
    (int) ceil($totalTransaksi / $perPage)
);

$page = filter_var(
    $_GET['page'] ?? 1,
    FILTER_VALIDATE_INT
);

if (!$page || $page < 1) {
    $page = 1;
}

if ($page > $totalPages) {
    $page = $totalPages;
}

$offset = ($page - 1) * $perPage;

// ==========================================
// AMBIL DATA TRANSAKSI
// ==========================================
$sql = "
    SELECT
        t.id,
        t.user_id,
        u.name AS user_name,
        t.category_id,
        c.name AS category_name,
        t.type,
        t.amount,
        t.description,
        t.transaction_date

    FROM transactions t

    LEFT JOIN users u ON t.user_id = u.id
    LEFT JOIN categories c ON t.category_id = c.id

    $whereSql

    ORDER BY $orderBy

    LIMIT ? OFFSET ?
";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    error_log('Query transaksi gagal: ' . mysqli_error($conn));
    die('Terjadi kesalahan saat mengambil data transaksi.');
}

$listParams = $params;
$listTypes = $paramTypes . 'ii';

$listParams[] = $perPage;
$listParams[] = $offset;

transaksi_bind_params($stmt, $listTypes, $listParams);

mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

if (!$result) {
    error_log('Eksekusi transaksi gagal: ' . mysqli_stmt_error($stmt));
    die('Terjadi kesalahan saat mengambil data transaksi.');
}

// Simpan transaksi untuk tabel
$transactions = [];

while ($row = mysqli_fetch_assoc($result)) {
    $transactions[] = $row;
}

mysqli_stmt_close($stmt);

// ==========================================
// PAGINATION URL
// ==========================================
$queryParams = $_GET;

unset($queryParams['page']);

$baseQuery = http_build_query($queryParams);

$paginationBase = 'transaksi.php' .
    ($baseQuery !== '' ? '?' . $baseQuery . '&' : '?') .
    'page=';

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Data Transaksi | Sistem Keuangan</title>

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
           FILTER TRANSAKSI
        ===================================== */

        .transaction-filter-panel {
            background: #fff;
            border: 1px solid #ececec;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 22px;
        }

        .transaction-filter-grid {
            display: grid;
            grid-template-columns:
                minmax(240px, 2fr)
                repeat(3, minmax(150px, 1fr));

            gap: 15px;
            align-items: end;
        }

        .transaction-filter-grid-secondary {
            display: grid;

            grid-template-columns:
                repeat(3, minmax(150px, 1fr))
                minmax(200px, 1.3fr);

            gap: 15px;
            margin-top: 16px;
            align-items: end;
        }

        .transaction-filter-panel label {
            display: block;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: .45px;
            color: #858585;
            margin-bottom: 7px;
            text-transform: uppercase;
        }

        .transaction-filter-panel .form-control,
        .transaction-filter-panel .form-select {
            min-height: 43px;
            border-radius: 8px;
            font-size: 12px;
            border-color: #dedede;
        }

        .transaction-filter-panel .form-control:focus,
        .transaction-filter-panel .form-select:focus {
            border-color: #d5ae48;
            box-shadow: 0 0 0 3px rgba(213, 174, 72, .12);
        }

        .transaction-filter-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-top: 17px;
            padding-top: 15px;
            border-top: 1px solid #eee;
        }

        .transaction-filter-count {
            font-size: 11px;
            color: #929292;
        }

        .transaction-filter-buttons {
            display: flex;
            gap: 8px;
        }

        .transaction-apply-btn {
            min-height: 39px;
            padding: 8px 17px;
            background: #d6ae49;
            color: #171717;
            border: none;
            border-radius: 7px;
            font-size: 11px;
            font-weight: 750;
        }

        .transaction-apply-btn:hover {
            background: #c49b34;
            color: #111;
        }

        .transaction-reset-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 39px;
            padding: 8px 13px;
            color: #927126;
            background: #fffaf0;
            border: 1px solid #eee1bd;
            border-radius: 7px;
            font-size: 11px;
            font-weight: 700;
            text-decoration: none;
        }

        .transaction-reset-btn:hover {
            background: #f8efd9;
            color: #755819;
        }

        /* =====================================
           TABLE TRANSAKSI
        ===================================== */

        .transaction-table-panel {
            background: #fff;
            border: 1px solid #ececec;
            border-radius: 12px;
            padding: 20px;
        }

        .transaction-table-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 18px;
        }

        .transaction-table-heading h3 {
            font-size: 17px;
            font-weight: 750;
            margin: 0 0 5px;
            color: #222;
        }

        .transaction-table-heading p {
            color: #999;
            font-size: 12px;
            margin: 0;
        }

        .transaction-total-label {
            white-space: nowrap;
            background: #f7f5ef;
            border: 1px solid #eee7d6;
            color: #8c6c25;
            border-radius: 20px;
            padding: 7px 12px;
            font-size: 11px;
            font-weight: 700;
        }

        .transaction-management-table {
            min-width: 1120px;
            margin: 0;
        }

        .transaction-management-table th {
            background: #fafaf8;
            color: #888;
            font-size: 10px;
            letter-spacing: .4px;
            text-transform: uppercase;
            white-space: nowrap;
            padding: 14px 12px;
        }

        .transaction-management-table td {
            padding: 13px 12px;
            vertical-align: middle;
            font-size: 12px;
        }

        .transaction-user {
            display: flex;
            align-items: center;
            gap: 9px;
            min-width: 150px;
        }

        .transaction-user-avatar {
            width: 32px;
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            border-radius: 50%;
            background: #f5efdf;
            color: #a17b29;
            font-weight: 800;
        }

        .transaction-user strong {
            color: #333;
            font-size: 12px;
        }

        .transaction-type-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            border-radius: 20px;
            padding: 6px 9px;
            font-size: 10px;
            font-weight: 700;
            white-space: nowrap;
        }

        .transaction-income {
            color: #238653;
        }

        .transaction-expense {
            color: #c14d45;
        }

        .transaction-other {
            color: #777;
        }

        .transaction-type-badge.transaction-income {
            background: #eaf7ef;
        }

        .transaction-type-badge.transaction-expense {
            background: #fff0ef;
        }

        .transaction-type-badge.transaction-other {
            background: #f1f1f1;
        }

        .transaction-amount {
            white-space: nowrap;
            font-size: 12px;
        }

        .transaction-category {
            display: inline-block;
            background: #f5f5f3;
            color: #666;
            border-radius: 5px;
            padding: 5px 8px;
            font-size: 10px;
        }

        .transaction-description {
            display: inline-block;
            max-width: 230px;
            color: #777;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            vertical-align: middle;
        }

        .transaction-date {
            white-space: nowrap;
            color: #777;
            font-size: 11px;
        }

        .transaction-number {
            color: #999;
            font-weight: 700;
        }

        .empty-transaction-data {
            text-align: center;
            padding: 45px 15px !important;
            color: #999;
        }

        .empty-transaction-icon {
            font-size: 30px;
            color: #ccc;
            margin-bottom: 8px;
        }

        .empty-transaction-data strong {
            display: block;
            color: #555;
        }

        .empty-transaction-data p {
            margin-top: 5px;
            font-size: 12px;
        }

        .transaction-table-footer {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            border-top: 1px solid #eee;
            margin-top: 15px;
            padding-top: 14px;
            color: #999;
            font-size: 11px;
        }

        /* =====================================
           PAGINATION
        ===================================== */

        .transaction-pagination .page-link {
            color: #8b6b25;
            font-size: 12px;
        }

        .transaction-pagination .active .page-link {
            background: #d6ad45;
            border-color: #d6ad45;
            color: #171717;
        }

        /* =====================================
           RESPONSIVE
        ===================================== */

        @media (max-width: 1150px) {

            .transaction-filter-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .transaction-filter-grid-secondary {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

        }

        @media (max-width: 650px) {

            .transaction-filter-grid,
            .transaction-filter-grid-secondary {
                grid-template-columns: 1fr;
            }

            .transaction-filter-actions {
                align-items: flex-start;
                flex-direction: column;
            }

            .transaction-filter-buttons {
                width: 100%;
            }

            .transaction-filter-buttons button,
            .transaction-filter-buttons a {
                flex: 1;
            }

            .transaction-table-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .transaction-table-panel {
                padding: 14px;
            }

            .transaction-table-footer {
                flex-direction: column;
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

                <h1>Data Transaksi</h1>

                <p>
                    Pantau seluruh aktivitas pemasukan dan pengeluaran
                    pengguna sistem keuangan.
                </p>

            </div>

        </section>

        <!-- SUMMARY -->
        <section class="transaction-summary">

            <div class="transaction-summary-card">

                <div class="transaction-summary-icon total-transaction-icon">
                    ⇄
                </div>

                <div>

                    <span>Total Transaksi</span>

                    <h3>
                        <?= number_format($totalTransaksi, 0, ',', '.'); ?>
                    </h3>

                    <small>Sesuai hasil pencarian dan filter</small>

                </div>

            </div>

            <div class="transaction-summary-card">

                <div class="transaction-summary-icon income-transaction-icon">
                    ↗
                </div>

                <div>

                    <span>Total Pemasukan</span>

                    <h3>
                        <?= transaksi_rupiah($totalPemasukan); ?>
                    </h3>

                    <small>Akumulasi pemasukan</small>

                </div>

            </div>

            <div class="transaction-summary-card">

                <div class="transaction-summary-icon expense-transaction-icon">
                    ↘
                </div>

                <div>

                    <span>Total Pengeluaran</span>

                    <h3>
                        <?= transaksi_rupiah($totalPengeluaran); ?>
                    </h3>

                    <small>Akumulasi pengeluaran</small>

                </div>

            </div>

        </section>

        <!-- ==================================
             SEARCH DAN FILTER
        =================================== -->

        <form
            method="GET"
            action="transaksi.php"
            class="transaction-filter-panel"
        >

            <!-- BARIS PERTAMA -->
            <div class="transaction-filter-grid">

                <div>

                    <label for="search">
                        <i class="bi bi-search me-1"></i>
                        Cari Transaksi
                    </label>

                    <input
                        type="search"
                        name="search"
                        id="search"
                        class="form-control"
                        placeholder="Nama pengguna, email, kategori, keterangan..."
                        value="<?= transaksi_e($search); ?>"
                    >

                </div>

                <div>

                    <label for="type">
                        Jenis Transaksi
                    </label>

                    <select
                        name="type"
                        id="type"
                        class="form-select"
                    >

                        <option value="">
                            Semua Jenis
                        </option>

                        <option
                            value="pemasukan"
                            <?= $typeFilter === 'pemasukan' ? 'selected' : ''; ?>
                        >
                            Pemasukan
                        </option>

                        <option
                            value="pengeluaran"
                            <?= $typeFilter === 'pengeluaran' ? 'selected' : ''; ?>
                        >
                            Pengeluaran
                        </option>

                    </select>

                </div>

                <div>

                    <label for="user_id">
                        Pengguna
                    </label>

                    <select
                        name="user_id"
                        id="user_id"
                        class="form-select"
                    >

                        <option value="">
                            Semua Pengguna
                        </option>

                        <?php foreach ($users as $user): ?>

                            <option
                                value="<?= (int) $user['id']; ?>"
                                <?= $userFilter === (int) $user['id'] ? 'selected' : ''; ?>
                            >
                                <?= transaksi_e($user['name']); ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div>

                    <label for="category_id">
                        Kategori
                    </label>

                    <select
                        name="category_id"
                        id="category_id"
                        class="form-select"
                    >

                        <option value="">
                            Semua Kategori
                        </option>

                        <?php foreach ($categories as $category): ?>

                            <option
                                value="<?= (int) $category['id']; ?>"
                                <?= $categoryFilter === (int) $category['id'] ? 'selected' : ''; ?>
                            >
                                <?= transaksi_e($category['name']); ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

            </div>

            <!-- BARIS KEDUA -->
            <div class="transaction-filter-grid-secondary">

                <div>

                    <label for="sort">
                        Urutkan Berdasarkan
                    </label>

                    <select
                        name="sort"
                        id="sort"
                        class="form-select"
                    >

                        <option value="newest" <?= $sort === 'newest' ? 'selected' : ''; ?>>
                            Tanggal Terbaru
                        </option>

                        <option value="oldest" <?= $sort === 'oldest' ? 'selected' : ''; ?>>
                            Tanggal Terlama
                        </option>

                        <option value="amount_high" <?= $sort === 'amount_high' ? 'selected' : ''; ?>>
                            Nominal Terbesar
                        </option>

                        <option value="amount_low" <?= $sort === 'amount_low' ? 'selected' : ''; ?>>
                            Nominal Terkecil
                        </option>

                        <option value="user_az" <?= $sort === 'user_az' ? 'selected' : ''; ?>>
                            Pengguna A–Z
                        </option>

                        <option value="user_za" <?= $sort === 'user_za' ? 'selected' : ''; ?>>
                            Pengguna Z–A
                        </option>

                        <option value="category_az" <?= $sort === 'category_az' ? 'selected' : ''; ?>>
                            Kategori A–Z
                        </option>

                        <option value="category_za" <?= $sort === 'category_za' ? 'selected' : ''; ?>>
                            Kategori Z–A
                        </option>

                    </select>

                </div>

                <div>

                    <label for="date_from">
                        Tanggal Mulai
                    </label>

                    <input
                        type="date"
                        name="date_from"
                        id="date_from"
                        class="form-control"
                        value="<?= transaksi_e($dateFrom); ?>"
                    >

                </div>

                <div>

                    <label for="date_to">
                        Tanggal Akhir
                    </label>

                    <input
                        type="date"
                        name="date_to"
                        id="date_to"
                        class="form-control"
                        value="<?= transaksi_e($dateTo); ?>"
                    >

                </div>

                <div class="transaction-filter-buttons">

                    <button
                        type="submit"
                        class="transaction-apply-btn"
                    >
                        <i class="bi bi-funnel me-1"></i>
                        Terapkan Filter
                    </button>

                    <a
                        href="transaksi.php"
                        class="transaction-reset-btn"
                    >
                        <i class="bi bi-arrow-counterclockwise me-1"></i>
                        Reset
                    </a>

                </div>

            </div>

            <!-- FILTER INFO -->
            <div class="transaction-filter-actions">

                <span class="transaction-filter-count">

                    Menampilkan
                    <?= number_format(count($transactions), 0, ',', '.'); ?>

                    dari

                    <?= number_format($totalTransaksi, 0, ',', '.'); ?>

                    transaksi yang sesuai.

                </span>

                <span class="transaction-filter-count">
                    Maksimal 25 transaksi per halaman.
                </span>

            </div>

        </form>

        <!-- TRANSACTION TABLE -->
        <section class="transaction-table-panel">

            <div class="transaction-table-heading">

                <div>

                    <h3>Riwayat Transaksi</h3>

                    <p>
                        Daftar seluruh transaksi yang tercatat di dalam sistem.
                    </p>

                </div>

                <span class="transaction-total-label">

                    <?= number_format($totalTransaksi, 0, ',', '.'); ?>
                    Transaksi

                </span>

            </div>

            <div class="table-responsive">

                <table class="table transaction-management-table align-middle">

                    <thead>

                        <tr>

                            <th width="65">No.</th>

                            <th>Pengguna</th>

                            <th width="145">Jenis</th>

                            <th>Jumlah</th>

                            <th>Kategori</th>

                            <th>Keterangan</th>

                            <th width="170">Tanggal</th>

                        </tr>

                    </thead>

                    <tbody>

                    <?php if (!empty($transactions)): ?>

                        <?php foreach ($transactions as $index => $t): ?>

                            <?php

                            $type = $t['type'];

                            if ($type === 'pemasukan') {

                                $typeClass = 'transaction-income';
                                $typeIcon = '↗';
                                $typeLabel = 'Pemasukan';

                            } elseif ($type === 'pengeluaran') {

                                $typeClass = 'transaction-expense';
                                $typeIcon = '↘';
                                $typeLabel = 'Pengeluaran';

                            } else {

                                $typeClass = 'transaction-other';
                                $typeIcon = '•';
                                $typeLabel = ucfirst($type);

                            }

                            ?>

                            <tr>

                                <td class="transaction-number">

                                    <?= $offset + $index + 1; ?>

                                </td>

                                <td>

                                    <div class="transaction-user">

                                        <div class="transaction-user-avatar">

                                            <?= transaksi_e(
                                                strtoupper(
                                                    substr(
                                                        $t['user_name'] ?: 'U',
                                                        0,
                                                        1
                                                    )
                                                )
                                            ); ?>

                                        </div>

                                        <strong>

                                            <?= transaksi_e(
                                                $t['user_name'] ?: 'Pengguna tidak ditemukan'
                                            ); ?>

                                        </strong>

                                    </div>

                                </td>

                                <td>

                                    <span class="transaction-type-badge <?= $typeClass; ?>">

                                        <span><?= $typeIcon; ?></span>

                                        <?= transaksi_e($typeLabel); ?>

                                    </span>

                                </td>

                                <td>

                                    <strong class="transaction-amount <?= $typeClass; ?>">

                                        <?= transaksi_rupiah($t['amount']); ?>

                                    </strong>

                                </td>

                                <td>

                                    <span class="transaction-category">

                                        <?= transaksi_e(
                                            $t['category_name'] ?: 'Kategori tidak ditemukan'
                                        ); ?>

                                    </span>

                                </td>

                                <td>

                                    <span
                                        class="transaction-description"
                                        title="<?= transaksi_e($t['description']); ?>"
                                    >

                                        <?= !empty($t['description'])
                                            ? transaksi_e($t['description'])
                                            : '-'; ?>

                                    </span>

                                </td>

                                <td>

                                    <span class="transaction-date">

                                        <?= tanggalIndonesia($t['transaction_date']); ?>

                                    </span>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="7" class="empty-transaction-data">

                                <div class="empty-transaction-icon">
                                    ⇄
                                </div>

                                <strong>
                                    Tidak Ada Transaksi
                                </strong>

                                <p>
                                    Tidak ditemukan transaksi yang sesuai
                                    dengan pencarian atau filter.
                                </p>

                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <!-- PAGINATION -->
            <?php if ($totalPages > 1): ?>

                <nav class="mt-4" aria-label="Pagination transaksi">

                    <ul class="pagination pagination-sm justify-content-end transaction-pagination mb-0">

                        <li class="page-item <?= $page <= 1 ? 'disabled' : ''; ?>">

                            <a
                                class="page-link"
                                href="<?= transaksi_e($paginationBase . max(1, $page - 1)); ?>"
                            >
                                Sebelumnya
                            </a>

                        </li>

                        <?php

                        $startPage = max(1, $page - 2);
                        $endPage = min($totalPages, $page + 2);

                        for ($p = $startPage; $p <= $endPage; $p++):

                        ?>

                            <li class="page-item <?= $p === $page ? 'active' : ''; ?>">

                                <a
                                    class="page-link"
                                    href="<?= transaksi_e($paginationBase . $p); ?>"
                                >
                                    <?= $p; ?>
                                </a>

                            </li>

                        <?php endfor; ?>

                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : ''; ?>">

                            <a
                                class="page-link"
                                href="<?= transaksi_e($paginationBase . min($totalPages, $page + 1)); ?>"
                            >
                                Berikutnya
                            </a>

                        </li>

                    </ul>

                </nav>

            <?php endif; ?>

            <div class="transaction-table-footer">

                <span>

                    Menampilkan

                    <?= $totalTransaksi > 0 ? $offset + 1 : 0; ?>

                    –

                    <?= $offset + count($transactions); ?>

                    dari

                    <?= number_format($totalTransaksi, 0, ',', '.'); ?>

                    transaksi

                </span>

                <span>
                    Sistem Keuangan
                </span>

            </div>

        </section>

    </main>

    <?php include __DIR__ . '/../partials/footer.php'; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
