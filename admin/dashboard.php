<?php
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/helpers.php';

// auth_check.php sudah mengelola session dan koneksi database ($conn).
$namaAdmin = (string) ($_SESSION['name'] ?? 'Administrator');

function dashboardEscape($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function dashboardRupiah($angka): string
{
    return rupiah($angka);
}

function dashboardNumber($angka): string
{
    return number_format((int) $angka, 0, ',', '.');
}

function dashboardLogError(string $context, mysqli $conn): void
{
    error_log($context . ': ' . mysqli_error($conn));
}

// Statistik utama dalam satu query.
$stats = [
    'total_user' => 0,
    'user_aktif' => 0,
    'total_transaksi' => 0,
    'total_pemasukan' => 0,
    'total_pengeluaran' => 0,
];

$statsQuery = "
    SELECT
        (SELECT COUNT(*) FROM users WHERE role = 'user') AS total_user,
        (SELECT COUNT(*) FROM users WHERE role = 'user' AND status = 'aktif') AS user_aktif,
        (SELECT COUNT(*) FROM transactions) AS total_transaksi,
        (SELECT COALESCE(SUM(amount), 0) FROM transactions WHERE type = 'pemasukan') AS total_pemasukan,
        (SELECT COALESCE(SUM(amount), 0) FROM transactions WHERE type = 'pengeluaran') AS total_pengeluaran,
        (
            (SELECT COALESCE(SUM(amount), 0) FROM transactions WHERE type = 'pemasukan')
            -
            (SELECT COALESCE(SUM(amount), 0) FROM transactions WHERE type = 'pengeluaran')
        ) AS saldo_sistem
";

$statsResult = mysqli_query($conn, $statsQuery);

if ($statsResult) {
    $statsRow = mysqli_fetch_assoc($statsResult);
    if ($statsRow) {
        $stats = array_merge($stats, $statsRow);
    }
    mysqli_free_result($statsResult);
} else {
    dashboardLogError('Query statistik dashboard gagal', $conn);
}

$totalUser = (int) $stats['total_user'];
$userAktif = (int) $stats['user_aktif'];
$totalTransaksi = (int) $stats['total_transaksi'];
// Nilai DECIMAL MySQL dipertahankan sebagai string agar tidak kehilangan presisi.
$totalPemasukan = (string) $stats['total_pemasukan'];
$totalPengeluaran = (string) $stats['total_pengeluaran'];
$saldoSistem = (string) $stats['saldo_sistem'];

// Siapkan rentang enam bulan terakhir, termasuk bulan berjalan.
$namaBulan = [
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

$bulanMulai = new DateTime('first day of this month');
$bulanMulai->modify('-5 months');
$tanggalMulai = $bulanMulai->format('Y-m-01');
$tanggalAkhir = date('Y-m-d');

$chartMap = [];
$chartLabels = [];
$chartIncome = [];
$chartExpense = [];

for ($i = 0; $i < 6; $i++) {
    $bulan = clone $bulanMulai;
    $bulan->modify("+{$i} months");
    $key = $bulan->format('Y-m');
    $chartMap[$key] = ['pemasukan' => 0, 'pengeluaran' => 0];
    $chartLabels[] = $namaBulan[(int) $bulan->format('n')] . ' ' . $bulan->format('Y');
}

$chartStmt = mysqli_prepare(
    $conn,
    "SELECT
        DATE_FORMAT(transaction_date, '%Y-%m') AS bulan,
        COALESCE(SUM(CASE WHEN type = 'pemasukan' THEN amount ELSE 0 END), 0) AS pemasukan,
        COALESCE(SUM(CASE WHEN type = 'pengeluaran' THEN amount ELSE 0 END), 0) AS pengeluaran
     FROM transactions
     WHERE transaction_date >= ? AND transaction_date <= ?
     GROUP BY DATE_FORMAT(transaction_date, '%Y-%m')
     ORDER BY bulan ASC"
);

if ($chartStmt) {
    mysqli_stmt_bind_param($chartStmt, 'ss', $tanggalMulai, $tanggalAkhir);
    mysqli_stmt_execute($chartStmt);
    mysqli_stmt_bind_result($chartStmt, $bulanKey, $bulanPemasukan, $bulanPengeluaran);

    while (mysqli_stmt_fetch($chartStmt)) {
        if (isset($chartMap[$bulanKey])) {
            $chartMap[$bulanKey]['pemasukan'] = (float) $bulanPemasukan;
            $chartMap[$bulanKey]['pengeluaran'] = (float) $bulanPengeluaran;
        }
    }
    mysqli_stmt_close($chartStmt);
} else {
    error_log('Prepare grafik dashboard gagal: ' . mysqli_error($conn));
}

foreach ($chartMap as $dataBulan) {
    $chartIncome[] = $dataBulan['pemasukan'];
    $chartExpense[] = $dataBulan['pengeluaran'];
}

// Ambil delapan transaksi terbaru.
$recentTransactions = [];
$recentQuery = "
    SELECT
        t.id,
        t.type,
        t.amount,
        t.transaction_date,
        t.description,
        u.name AS user_name,
        c.name AS category_name
    FROM transactions t
    LEFT JOIN users u ON u.id = t.user_id
    LEFT JOIN categories c ON c.id = t.category_id
    ORDER BY t.transaction_date DESC, t.id DESC
    LIMIT 8
";

$recentResult = mysqli_query($conn, $recentQuery);

if ($recentResult) {
    while ($row = mysqli_fetch_assoc($recentResult)) {
        $recentTransactions[] = $row;
    }
    mysqli_free_result($recentResult);
} else {
    dashboardLogError('Query transaksi terbaru gagal', $conn);
}

// Tanggal Indonesia.
$namaHari = [
    'Sunday' => 'Minggu',
    'Monday' => 'Senin',
    'Tuesday' => 'Selasa',
    'Wednesday' => 'Rabu',
    'Thursday' => 'Kamis',
    'Friday' => 'Jumat',
    'Saturday' => 'Sabtu'
];
$hariIni = $namaHari[date('l')] . ', ' . date('d') . ' ' .
    $namaBulan[(int) date('n')] . ' ' . date('Y');
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin | Sistem Keuangan</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/admin.css">

    <style>
        .admin-dashboard {
            min-height: calc(100vh - 95px);
            padding: 30px 34px 0;
            background: #f5f5f2;
        }

        .admin-dashboard-inner {
            width: 100%;
            max-width: 1500px;
            margin: 0 auto;
        }

        .dashboard-top {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 20px;
            margin-bottom: 25px;
        }

        .dashboard-eyebrow {
            color: #a4863c;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 1.3px;
        }

        .dashboard-title {
            margin: 5px 0 7px;
            color: #242424;
            font-size: 27px;
            font-weight: 800;
        }

        .dashboard-description {
            margin: 0;
            color: #858585;
            font-size: 13px;
        }

        .dashboard-date-pill {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            padding: 11px 15px;
            border: 1px solid #e8e8e3;
            border-radius: 8px;
            background: #fff;
            color: #666;
            font-size: 12px;
            white-space: nowrap;
        }

        .dashboard-date-pill i {
            color: #aa8735;
        }

        .dashboard-stat-grid {
            display: grid;
            /* Dua kolom: pengguna + transaksi di baris pertama,
               pemasukan + pengeluaran di baris kedua. */
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 17px;
            margin-bottom: 20px;
        }

        .dashboard-stat-card {
            display: flex;
            align-items: center;
            gap: 14px;
            min-width: 0;
            padding: 21px 20px;
            border: 1px solid #e9e9e5;
            border-radius: 12px;
            background: #fff;
            box-shadow: 0 3px 13px rgba(25, 25, 20, .025);
        }

        .dashboard-stat-icon {
            width: 48px;
            height: 48px;
            flex: 0 0 48px;
            display: grid;
            place-items: center;
            border-radius: 12px;
            font-size: 20px;
        }

        .stat-users {
            background: #f5f0e2;
            color: #a48436;
        }

        .stat-transactions {
            background: #edf2f8;
            color: #58799d;
        }

        .stat-income {
            background: #eaf5ed;
            color: #398657;
        }

        .stat-expense {
            background: #faeeee;
            color: #bd625b;
        }

        .dashboard-stat-copy {
            min-width: 0;
            flex: 1 1 auto;
        }

        .dashboard-stat-copy span {
            display: block;
            margin-bottom: 5px;
            color: #858585;
            font-size: 11px;
        }

        .dashboard-stat-copy strong {
            display: block;
            white-space: nowrap;
            overflow-wrap: normal;
            word-break: normal;
            color: #252525;
            font-size: clamp(13px, 1.25vw, 19px);
            font-weight: 800;
            letter-spacing: -0.45px;
            line-height: 1.2;
        }

        .dashboard-stat-copy small {
            display: block;
            margin-top: 5px;
            color: #a0a0a0;
            font-size: 10px;
        }

        .dashboard-balance {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            margin-bottom: 20px;
            padding: 21px 24px;
            border: 1px solid #e7dfc8;
            border-radius: 12px;
            background: linear-gradient(110deg, #fffdf7, #fff);
        }

        .dashboard-balance-label {
            display: flex;
            align-items: center;
            gap: 9px;
            margin-bottom: 7px;
            color: #806b37;
            font-size: 12px;
            font-weight: 700;
        }

        .dashboard-balance-value {
            color: #28251d;
            font-size: clamp(20px, 2vw, 26px);
            font-weight: 850;
            line-height: 1.3;
            white-space: normal;
            overflow-wrap: anywhere;
            word-break: normal;
            max-width: 100%;
            letter-spacing: -0.35px;
        }

        .dashboard-balance-note {
            margin-top: 5px;
            color: #999;
            font-size: 10px;
        }

        .dashboard-balance-meta {
            text-align: right;
            color: #777;
            font-size: 11px;
            line-height: 1.8;
        }

        .dashboard-balance-meta strong {
            color: #333;
        }

        .dashboard-main-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.55fr) minmax(300px, 1fr);
            gap: 18px;
            margin-bottom: 20px;
        }

        .dashboard-panel {
            min-width: 0;
            overflow: hidden;
            border: 1px solid #e8e8e4;
            border-radius: 12px;
            background: #fff;
            box-shadow: 0 3px 13px rgba(25, 25, 20, .025);
        }

        .dashboard-panel-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 15px;
            padding: 20px 22px;
            border-bottom: 1px solid #eeeeea;
        }

        .dashboard-panel-header h2 {
            margin: 0 0 5px;
            color: #292929;
            font-size: 15px;
            font-weight: 800;
        }

        .dashboard-panel-header p {
            margin: 0;
            color: #999;
            font-size: 11px;
        }

        .dashboard-panel-header a {
            color: #9b792d;
            font-size: 11px;
            font-weight: 700;
            text-decoration: none;
            white-space: nowrap;
        }

        .dashboard-panel-header a:hover {
            color: #6f541d;
        }

        .dashboard-chart-wrap {
            position: relative;
            height: 300px;
            padding: 20px 22px 17px;
        }

        .dashboard-quick-list {
            padding: 8px 20px 15px;
        }

        .dashboard-quick-link {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 13px 2px;
            border-bottom: 1px solid #f0f0ed;
            color: inherit;
            text-decoration: none;
        }

        .dashboard-quick-link:last-child {
            border-bottom: 0;
        }

        .dashboard-quick-icon {
            width: 39px;
            height: 39px;
            flex: 0 0 39px;
            display: grid;
            place-items: center;
            border-radius: 10px;
            background: #f6f1e4;
            color: #a48436;
            font-size: 16px;
        }

        .dashboard-quick-copy {
            min-width: 0;
            flex: 1;
        }

        .dashboard-quick-copy strong {
            display: block;
            color: #333;
            font-size: 12px;
            font-weight: 750;
        }

        .dashboard-quick-copy small {
            display: block;
            margin-top: 4px;
            color: #999;
            font-size: 10px;
        }

        .dashboard-quick-arrow {
            color: #b49a5b;
            font-size: 16px;
        }

        .dashboard-quick-link:hover .dashboard-quick-copy strong {
            color: #9b792d;
        }

        .dashboard-recent {
            margin-bottom: 25px;
        }

        .dashboard-table-wrap {
            overflow-x: auto;
        }

        .dashboard-recent-table {
            width: 100%;
            min-width: 760px;
            margin: 0;
            border-collapse: collapse;
        }

        .dashboard-recent-table thead th {
            padding: 13px 17px;
            background: #fafaf8;
            color: #929292;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: .45px;
            white-space: nowrap;
        }

        .dashboard-recent-table tbody td {
            padding: 14px 17px;
            border-top: 1px solid #f0f0ed;
            color: #555;
            font-size: 11px;
            vertical-align: middle;
        }

        .dashboard-recent-table tbody tr:hover {
            background: #fdfcf9;
        }

        .dashboard-transaction-name {
            color: #333;
            font-size: 11px;
            font-weight: 750;
        }

        .dashboard-transaction-sub {
            display: block;
            margin-top: 4px;
            color: #a0a0a0;
            font-size: 10px;
        }

        .dashboard-type-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 6px 9px;
            border-radius: 5px;
            font-size: 10px;
            font-weight: 750;
            white-space: nowrap;
        }

        .dashboard-type-income {
            background: #eaf5ed;
            color: #398657;
        }

        .dashboard-type-expense {
            background: #faeeee;
            color: #b6534d;
        }

        .dashboard-empty {
            padding: 35px 18px !important;
            color: #999 !important;
            text-align: center;
        }

        .dashboard-footer {
            width: 100%;
            max-width: 1500px;
            margin: 0 auto;
        }

        @media (max-width: 1200px) {
            .dashboard-stat-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .dashboard-main-grid {
                grid-template-columns: minmax(0, 1.3fr) minmax(270px, 1fr);
            }
        }

        @media (max-width: 900px) {
            .dashboard-main-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 767px) {
            .admin-dashboard {
                padding: 23px 16px 0;
            }

            .dashboard-top {
                align-items: flex-start;
                flex-direction: column;
            }

            .dashboard-title {
                font-size: 23px;
            }

            .dashboard-date-pill {
                white-space: normal;
            }

            .dashboard-stat-grid {
                grid-template-columns: 1fr 1fr;
                gap: 10px;
            }

            .dashboard-stat-card {
                gap: 10px;
                padding: 14px 12px;
            }

            .dashboard-stat-icon {
                width: 39px;
                height: 39px;
                flex-basis: 39px;
                font-size: 17px;
            }

            .dashboard-stat-copy strong {
                display: block;
                white-space: normal;
                overflow-wrap: anywhere;
                word-break: normal;
                color: #252525;
                font-size: clamp(13px, 1.25vw, 19px);
                font-weight: 800;
                letter-spacing: -0.45px;
                line-height: 1.3;
            }

            .dashboard-stat-copy span {
                font-size: 10px;
            }

            .dashboard-stat-copy small {
                font-size: 9px;
            }

            .dashboard-balance {
                align-items: flex-start;
                flex-direction: column;
                padding: 18px;
            }

            .dashboard-balance-value {
                font-size: clamp(18px, 4vw, 22px);
            }

            .dashboard-balance-meta {
                text-align: left;
            }

            .dashboard-panel-header {
                padding: 17px;
            }

            .dashboard-chart-wrap {
                height: 260px;
                padding: 15px;
            }
        }

        @media (max-width: 390px) {
            .dashboard-stat-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body class="admin-page">
    <?php require_once __DIR__ . '/../partials/header_admin.php'; ?>

    <main class="dashboard-content">
        <div class="admin-dashboard">
            <div class="admin-dashboard-inner">

                <section class="dashboard-top">
                    <div>
                        <span class="dashboard-eyebrow">ADMINISTRATOR PANEL</span>
                        <h1 class="dashboard-title">Dashboard Overview</h1>
                        <p class="dashboard-description">
                            Selamat datang kembali,
                            <strong><?= dashboardEscape($namaAdmin); ?></strong>.
                            Berikut ringkasan aktivitas sistem keuangan.
                        </p>
                    </div>

                    <div class="dashboard-date-pill">
                        <i class="bi bi-calendar3"></i>
                        <?= dashboardEscape($hariIni); ?>
                    </div>
                </section>

                <section class="dashboard-stat-grid">
                    <article class="dashboard-stat-card">
                        <div class="dashboard-stat-icon stat-users"><i class="bi bi-people"></i></div>
                        <div class="dashboard-stat-copy">
                            <span>Total Pengguna</span>
                            <strong><?= dashboardNumber($totalUser); ?></strong>
                            <small><?= dashboardNumber($userAktif); ?> akun aktif</small>
                        </div>
                    </article>

                    <article class="dashboard-stat-card">
                        <div class="dashboard-stat-icon stat-transactions"><i class="bi bi-arrow-left-right"></i></div>
                        <div class="dashboard-stat-copy">
                            <span>Total Transaksi</span>
                            <strong><?= dashboardNumber($totalTransaksi); ?></strong>
                            <small>Seluruh transaksi tercatat</small>
                        </div>
                    </article>

                    <article class="dashboard-stat-card">
                        <div class="dashboard-stat-icon stat-income"><i class="bi bi-graph-up-arrow"></i></div>
                        <div class="dashboard-stat-copy">
                            <span>Total Pemasukan</span>
                            <strong><?= dashboardEscape(dashboardRupiah($totalPemasukan)); ?></strong>
                            <small>Akumulasi pemasukan</small>
                        </div>
                    </article>

                    <article class="dashboard-stat-card">
                        <div class="dashboard-stat-icon stat-expense"><i class="bi bi-graph-down-arrow"></i></div>
                        <div class="dashboard-stat-copy">
                            <span>Total Pengeluaran</span>
                            <strong><?= dashboardEscape(dashboardRupiah($totalPengeluaran)); ?></strong>
                            <small>Akumulasi pengeluaran</small>
                        </div>
                    </article>
                </section>

                <section class="dashboard-balance">
                    <div>
                        <div class="dashboard-balance-label">
                            <i class="bi bi-wallet2"></i>
                            Saldo Bersih Sistem
                        </div>
                        <div class="dashboard-balance-value">
                            <?= dashboardEscape(dashboardRupiah($saldoSistem)); ?>
                        </div>
                        <div class="dashboard-balance-note">
                            Perhitungan total pemasukan dikurangi total pengeluaran seluruh pengguna.
                        </div>
                    </div>

                    <div class="dashboard-balance-meta">
                        <div>Pemasukan: <strong><?= dashboardEscape(dashboardRupiah($totalPemasukan)); ?></strong></div>
                        <div>Pengeluaran: <strong><?= dashboardEscape(dashboardRupiah($totalPengeluaran)); ?></strong>
                        </div>
                    </div>
                </section>

                <section class="dashboard-main-grid">
                    <div class="dashboard-panel">
                        <div class="dashboard-panel-header">
                            <div>
                                <h2>Grafik Pemasukan & Pengeluaran</h2>
                                <p>Perbandingan transaksi selama enam bulan terakhir.</p>
                            </div>
                            <span class="dashboard-quick-icon"><i class="bi bi-bar-chart-line"></i></span>
                        </div>
                        <div class="dashboard-chart-wrap">
                            <canvas id="financeChart"
                                aria-label="Grafik pemasukan dan pengeluaran enam bulan terakhir"></canvas>
                        </div>
                    </div>

                    <div class="dashboard-panel">
                        <div class="dashboard-panel-header">
                            <div>
                                <h2>Akses Cepat</h2>
                                <p>Pintasan pengelolaan sistem.</p>
                            </div>
                            <span class="dashboard-quick-icon"><i class="bi bi-lightning-charge"></i></span>
                        </div>

                        <div class="dashboard-quick-list">
                            <a href="users.php" class="dashboard-quick-link">
                                <span class="dashboard-quick-icon"><i class="bi bi-people"></i></span>
                                <span class="dashboard-quick-copy">
                                    <strong>Manajemen User</strong>
                                    <small>Kelola akun administrator dan pengguna</small>
                                </span>
                                <i class="bi bi-chevron-right dashboard-quick-arrow"></i>
                            </a>

                            <a href="transaksi.php" class="dashboard-quick-link">
                                <span class="dashboard-quick-icon"><i class="bi bi-arrow-left-right"></i></span>
                                <span class="dashboard-quick-copy">
                                    <strong>Data Transaksi</strong>
                                    <small>Lihat seluruh transaksi sistem</small>
                                </span>
                                <i class="bi bi-chevron-right dashboard-quick-arrow"></i>
                            </a>

                            <a href="categories.php" class="dashboard-quick-link">
                                <span class="dashboard-quick-icon"><i class="bi bi-tags"></i></span>
                                <span class="dashboard-quick-copy">
                                    <strong>Manajemen Kategori</strong>
                                    <small>Kelola kategori pemasukan dan pengeluaran</small>
                                </span>
                                <i class="bi bi-chevron-right dashboard-quick-arrow"></i>
                            </a>

                            <a href="laporan.php" class="dashboard-quick-link">
                                <span class="dashboard-quick-icon"><i class="bi bi-file-earmark-bar-graph"></i></span>
                                <span class="dashboard-quick-copy">
                                    <strong>Laporan Keuangan</strong>
                                    <small>Lihat dan ekspor laporan sistem</small>
                                </span>
                                <i class="bi bi-chevron-right dashboard-quick-arrow"></i>
                            </a>
                        </div>
                    </div>
                </section>

                <section class="dashboard-panel dashboard-recent">
                    <div class="dashboard-panel-header">
                        <div>
                            <h2>Transaksi Terbaru</h2>
                            <p>Delapan transaksi terakhir dari seluruh pengguna.</p>
                        </div>
                        <a href="transaksi.php">Lihat semua <i class="bi bi-arrow-right"></i></a>
                    </div>

                    <div class="dashboard-table-wrap">
                        <table class="dashboard-recent-table">
                            <thead>
                                <tr>
                                    <th>NO.</th>
                                    <th>PENGGUNA</th>
                                    <th>KATEGORI</th>
                                    <th>JENIS</th>
                                    <th>TANGGAL</th>
                                    <th class="text-end">NOMINAL</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($recentTransactions)): ?>
                                    <tr>
                                        <td colspan="6" class="dashboard-empty">
                                            <i class="bi bi-inbox fs-4 d-block mb-2"></i>
                                            Belum ada transaksi yang tercatat.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($recentTransactions as $index => $transaction): ?>
                                        <?php $isIncome = $transaction['type'] === 'pemasukan'; ?>
                                        <tr>
                                            <td><?= $index + 1; ?></td>
                                            <td>
                                                <span class="dashboard-transaction-name">
                                                    <?= dashboardEscape($transaction['user_name'] ?: 'Akun tidak tersedia'); ?>
                                                </span>
                                            </td>
                                            <td><?= dashboardEscape($transaction['category_name'] ?: 'Kategori tidak tersedia'); ?>
                                            </td>
                                            <td>
                                                <span
                                                    class="dashboard-type-badge <?= $isIncome ? 'dashboard-type-income' : 'dashboard-type-expense'; ?>">
                                                    <i
                                                        class="bi <?= $isIncome ? 'bi-arrow-up-right' : 'bi-arrow-down-right'; ?>"></i>
                                                    <?= $isIncome ? 'Pemasukan' : 'Pengeluaran'; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?= dashboardEscape(date('d-m-Y', strtotime($transaction['transaction_date']))); ?>
                                            </td>
                                            <td class="text-end">
                                                <strong class="<?= $isIncome ? 'text-success' : 'text-danger'; ?>">
                                                    <?= dashboardEscape(dashboardRupiah($transaction['amount'])); ?>
                                                </strong>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

            </div>

            <div class="dashboard-footer">
                <?php include __DIR__ . '/../partials/footer.php'; ?>
            </div>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        const chartLabels = <?= json_encode($chartLabels, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;
        const chartIncome = <?= json_encode($chartIncome, JSON_NUMERIC_CHECK); ?>;
        const chartExpense = <?= json_encode($chartExpense, JSON_NUMERIC_CHECK); ?>;

        const chartCanvas = document.getElementById('financeChart');

        if (chartCanvas && typeof Chart !== 'undefined') {
            new Chart(chartCanvas, {
                type: 'bar',
                data: {
                    labels: chartLabels,
                    datasets: [
                        {
                            label: 'Pemasukan',
                            data: chartIncome,
                            backgroundColor: 'rgba(63, 145, 94, 0.78)',
                            borderColor: '#3f915e',
                            borderWidth: 1,
                            borderRadius: 5,
                            maxBarThickness: 34
                        },
                        {
                            label: 'Pengeluaran',
                            data: chartExpense,
                            backgroundColor: 'rgba(190, 91, 83, 0.75)',
                            borderColor: '#be5b53',
                            borderWidth: 1,
                            borderRadius: 5,
                            maxBarThickness: 34
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: {
                        mode: 'index',
                        intersect: false
                    },
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                usePointStyle: true,
                                pointStyle: 'circle',
                                boxWidth: 8,
                                padding: 18,
                                font: { size: 11 }
                            }
                        },
                        tooltip: {
                            callbacks: {
                                label: function (context) {
                                    return context.dataset.label + ': Rp ' +
                                        new Intl.NumberFormat('id-ID').format(context.parsed.y || 0);
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            grid: { display: false },
                            ticks: { color: '#888', font: { size: 10 } }
                        },
                        y: {
                            beginAtZero: true,
                            grid: { color: '#f0f0ed' },
                            ticks: {
                                color: '#888',
                                font: { size: 10 },
                                callback: function (value) {
                                    return 'Rp ' + new Intl.NumberFormat('id-ID', {
                                        notation: 'compact',
                                        maximumFractionDigits: 1
                                    }).format(value);
                                }
                            }
                        }
                    }
                }
            });
        }
    </script>
</body>

</html>