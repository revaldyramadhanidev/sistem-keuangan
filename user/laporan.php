<?php
/*
|--------------------------------------------------------------------------
| 1. AUTHENTICATION
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/helpers.php';

// Pastikan hanya User yang dapat mengakses halaman ini.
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

function laporan_e($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

/*
|--------------------------------------------------------------------------
| HELPER PERHITUNGAN DECIMAL PRESISI TINGGI
|--------------------------------------------------------------------------
| Kolom amount menggunakan DECIMAL(20,2). Nilai dijaga sebagai string
| agar nominal besar tidak kehilangan presisi akibat konversi float.
*/

function laporan_normalisasi_integer(string $angka): string
{
    $angka = ltrim($angka, '0');
    return $angka === '' ? '0' : $angka;
}

function laporan_banding_integer(string $a, string $b): int
{
    $a = laporan_normalisasi_integer($a);
    $b = laporan_normalisasi_integer($b);

    if (strlen($a) !== strlen($b)) {
        return strlen($a) <=> strlen($b);
    }

    return strcmp($a, $b) <=> 0;
}

function laporan_kurang_integer(string $a, string $b): string
{
    // Syarat: a >= b dan keduanya bilangan bulat nonnegatif.
    $a = str_split(laporan_normalisasi_integer($a));
    $b = str_split(laporan_normalisasi_integer($b));

    $i = count($a) - 1;
    $j = count($b) - 1;
    $pinjam = 0;
    $hasil = '';

    while ($i >= 0) {
        $digitA = (int) $a[$i] - $pinjam;
        $digitB = $j >= 0 ? (int) $b[$j] : 0;

        if ($digitA < $digitB) {
            $digitA += 10;
            $pinjam = 1;
        } else {
            $pinjam = 0;
        }

        $hasil = (string) ($digitA - $digitB) . $hasil;
        $i--;
        $j--;
    }

    return laporan_normalisasi_integer($hasil);
}

function laporan_decimal_ke_minor($nilai): string
{
    $nilai = trim((string) $nilai);

    if (!preg_match('/^\\d+(?:\\.\\d+)?$/', $nilai)) {
        return '0';
    }

    $bagian = explode('.', $nilai, 2);
    $integer = laporan_normalisasi_integer($bagian[0]);
    $decimal = str_pad(substr($bagian[1] ?? '', 0, 2), 2, '0');

    return laporan_normalisasi_integer($integer . $decimal);
}

function laporan_minor_ke_decimal(string $minor, bool $negatif = false): string
{
    $minor = laporan_normalisasi_integer($minor);
    $minor = str_pad($minor, 3, '0', STR_PAD_LEFT);

    $integer = substr($minor, 0, -2);
    $decimal = substr($minor, -2);

    return ($negatif && $minor !== '000' ? '-' : '')
        . laporan_normalisasi_integer($integer)
        . '.'
        . $decimal;
}

function laporan_kurang_decimal($nilaiA, $nilaiB): string
{
    $a = laporan_decimal_ke_minor($nilaiA);
    $b = laporan_decimal_ke_minor($nilaiB);

    $perbandingan = laporan_banding_integer($a, $b);

    if ($perbandingan >= 0) {
        $hasil = laporan_kurang_integer($a, $b);
        return laporan_minor_ke_decimal($hasil);
    }

    $hasil = laporan_kurang_integer($b, $a);
    return laporan_minor_ke_decimal($hasil, true);
}

/*
|--------------------------------------------------------------------------
| 3. VALIDASI FILTER
|--------------------------------------------------------------------------
*/

$periode = $_GET['periode'] ?? 'bulanan';

$periodeValid = [
    'harian',
    'mingguan',
    'bulanan',
    'tahunan'
];

if (!in_array($periode, $periodeValid, true)) {
    $periode = 'bulanan';
}

$bulan = filter_input(INPUT_GET, 'bulan', FILTER_VALIDATE_INT);
$tahun = filter_input(INPUT_GET, 'tahun', FILTER_VALIDATE_INT);

$currentYear = (int) date('Y');

if (!$bulan || $bulan < 1 || $bulan > 12) {
    $bulan = (int) date('m');
}

if (!$tahun || $tahun < 2020 || $tahun > $currentYear) {
    $tahun = $currentYear;
}

/*
|--------------------------------------------------------------------------
| 4. MENENTUKAN RENTANG TANGGAL
|--------------------------------------------------------------------------
*/

$startDate = '';
$endDate = '';

if ($periode === 'harian') {

    // Transaksi hari ini.
    $startDate = date('Y-m-d');
    $endDate = date('Y-m-d', strtotime('+1 day'));

} elseif ($periode === 'mingguan') {

    // Tujuh hari kalender termasuk hari ini.
    $startDate = date('Y-m-d', strtotime('-6 days'));
    $endDate = date('Y-m-d', strtotime('+1 day'));

} elseif ($periode === 'bulanan') {

    // Awal dan akhir bulan berdasarkan bulan dan tahun pilihan.
    $startDate = sprintf('%04d-%02d-01', $tahun, $bulan);

    $endDate = date(
        'Y-m-d',
        strtotime($startDate . ' +1 month')
    );

} elseif ($periode === 'tahunan') {

    // Awal dan akhir tahun.
    $startDate = sprintf('%04d-01-01', $tahun);

    $endDate = sprintf('%04d-01-01', $tahun + 1);

}

/*
|--------------------------------------------------------------------------
| 5. QUERY TOTAL PEMASUKAN DAN PENGELUARAN
|--------------------------------------------------------------------------
*/

$pemasukan = '0.00';
$pengeluaran = '0.00';
$saldo = '0.00';

$stmtTotal = mysqli_prepare(
    $conn,
    "SELECT
        COALESCE(
            SUM(CASE
                WHEN type = 'pemasukan' THEN amount
                ELSE 0
            END), 0
        ) AS total_pemasukan,

        COALESCE(
            SUM(CASE
                WHEN type = 'pengeluaran' THEN amount
                ELSE 0
            END), 0
        ) AS total_pengeluaran

     FROM transactions

     WHERE user_id = ?
       AND transaction_date >= ?
       AND transaction_date < ?"
);

if ($stmtTotal) {

    mysqli_stmt_bind_param(
        $stmtTotal,
        'iss',
        $user_id,
        $startDate,
        $endDate
    );

    if (mysqli_stmt_execute($stmtTotal)) {

        $resultTotal = mysqli_stmt_get_result($stmtTotal);

        $total = mysqli_fetch_assoc($resultTotal);

        if ($total) {
            // DECIMAL(20,2) dipertahankan sebagai string agar presisi aman.
            $pemasukan = (string) ($total['total_pemasukan'] ?? '0.00');
            $pengeluaran = (string) ($total['total_pengeluaran'] ?? '0.00');
        }

    } else {

        error_log(
            'Laporan User: ' . mysqli_stmt_error($stmtTotal)
        );

    }

    mysqli_stmt_close($stmtTotal);

} else {

    error_log('Laporan User: Gagal menyiapkan query total.');

}

$saldo = laporan_kurang_decimal($pemasukan, $pengeluaran);

/*
|--------------------------------------------------------------------------
| 6. DATA GRAFIK
|--------------------------------------------------------------------------
*/

$tanggal = [];
$dataPemasukan = [];
$dataPengeluaran = [];

$grafik = false;
$grafikError = false;

if ($periode === 'tahunan') {

    // Grafik berdasarkan bulan dalam tahun terpilih.

    $sqlGrafik = "
        SELECT
            MONTH(transaction_date) AS label,

            COALESCE(
                SUM(
                    CASE
                        WHEN type = 'pemasukan' THEN amount
                        ELSE 0
                    END
                ), 0
            ) AS pemasukan,

            COALESCE(
                SUM(
                    CASE
                        WHEN type = 'pengeluaran' THEN amount
                        ELSE 0
                    END
                ), 0
            ) AS pengeluaran

        FROM transactions

        WHERE user_id = ?
          AND transaction_date >= ?
          AND transaction_date < ?

        GROUP BY MONTH(transaction_date)

        ORDER BY label ASC
    ";

} else {

    // Grafik berdasarkan tanggal transaksi.

    $sqlGrafik = "
        SELECT
            DATE(transaction_date) AS label,

            COALESCE(
                SUM(
                    CASE
                        WHEN type = 'pemasukan' THEN amount
                        ELSE 0
                    END
                ), 0
            ) AS pemasukan,

            COALESCE(
                SUM(
                    CASE
                        WHEN type = 'pengeluaran' THEN amount
                        ELSE 0
                    END
                ), 0
            ) AS pengeluaran

        FROM transactions

        WHERE user_id = ?
          AND transaction_date >= ?
          AND transaction_date < ?

        GROUP BY DATE(transaction_date)

        ORDER BY label ASC
    ";

}

$stmtGrafik = mysqli_prepare($conn, $sqlGrafik);

if ($stmtGrafik) {

    mysqli_stmt_bind_param(
        $stmtGrafik,
        'iss',
        $user_id,
        $startDate,
        $endDate
    );

    if (mysqli_stmt_execute($stmtGrafik)) {

        $grafik = mysqli_stmt_get_result($stmtGrafik);

        // Nama bulan dalam Bahasa Indonesia.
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

        while ($g = mysqli_fetch_assoc($grafik)) {

            if ($periode === 'tahunan') {

                $nomorBulan = (int) $g['label'];

                $tanggal[] = $namaBulan[$nomorBulan] ?? '';

            } else {

                $tanggal[] = $g['label'];

            }

            // Simpan nilai asli sebagai string. Konversi angka hanya dilakukan
            // di sisi Chart.js untuk kebutuhan visualisasi grafik.
            $dataPemasukan[] = (string) ($g['pemasukan'] ?? '0.00');

            $dataPengeluaran[] = (string) ($g['pengeluaran'] ?? '0.00');

        }

    } else {

        $grafikError = true;

        error_log(
            'Laporan User Grafik: ' . mysqli_stmt_error($stmtGrafik)
        );

    }

    mysqli_stmt_close($stmtGrafik);

} else {

    $grafikError = true;

    error_log('Laporan User: Gagal menyiapkan query grafik.');

}

/*
|--------------------------------------------------------------------------
| 7. DETAIL TRANSAKSI
|--------------------------------------------------------------------------
*/

$dataTransaksi = false;
$totalTransaksi = 0;
$detailError = false;

$stmtDetail = mysqli_prepare(
    $conn,
    "SELECT
        t.id,
        t.transaction_date,
        t.type,
        t.amount,
        t.description,
        c.name AS kategori

     FROM transactions t

     LEFT JOIN categories c
        ON t.category_id = c.id

     WHERE t.user_id = ?
       AND t.transaction_date >= ?
       AND t.transaction_date < ?

     ORDER BY t.transaction_date DESC, t.id DESC"
);

if ($stmtDetail) {

    mysqli_stmt_bind_param(
        $stmtDetail,
        'iss',
        $user_id,
        $startDate,
        $endDate
    );

    if (mysqli_stmt_execute($stmtDetail)) {

        $dataTransaksi = mysqli_stmt_get_result($stmtDetail);

        if ($dataTransaksi !== false) {
            $totalTransaksi = mysqli_num_rows($dataTransaksi);
        } else {
            $detailError = true;
        }

    } else {

        $detailError = true;

        error_log(
            'Laporan User Detail: ' . mysqli_stmt_error($stmtDetail)
        );

    }

    mysqli_stmt_close($stmtDetail);

} else {

    $detailError = true;

    error_log('Laporan User: Gagal menyiapkan query detail.');

}

/*
|--------------------------------------------------------------------------
| 8. LABEL PERIODE
|--------------------------------------------------------------------------
*/

$labelPeriode = '';

if ($periode === 'harian') {

    $labelPeriode = 'Hari ini';

} elseif ($periode === 'mingguan') {

    $labelPeriode = 'Tujuh hari terakhir';

} elseif ($periode === 'bulanan') {

    $labelPeriode = date(
        'F',
        mktime(0, 0, 0, $bulan, 1)
    ) . ' ' . $tahun;

    $namaBulanIndonesia = [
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

    $labelPeriode = $namaBulanIndonesia[$bulan] . ' ' . $tahun;

} elseif ($periode === 'tahunan') {

    $labelPeriode = 'Tahun ' . $tahun;

}

/*
|--------------------------------------------------------------------------
| 9. PARAMETER EXPORT
|--------------------------------------------------------------------------
*/

$exportParams = http_build_query([
    'periode' => $periode,
    'bulan' => $bulan,
    'tahun' => $tahun
]);

/*
|--------------------------------------------------------------------------
| 10. DATA GRAFIK UNTUK JAVASCRIPT
|--------------------------------------------------------------------------
*/

$chartLabels = json_encode(
    $tanggal,
    JSON_HEX_TAG |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_HEX_AMP |
    JSON_INVALID_UTF8_SUBSTITUTE
);

$chartIncome = json_encode(
    $dataPemasukan,
    JSON_HEX_TAG |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_HEX_AMP |
    JSON_INVALID_UTF8_SUBSTITUTE
);

$chartExpense = json_encode(
    $dataPengeluaran,
    JSON_HEX_TAG |
    JSON_HEX_APOS |
    JSON_HEX_QUOT |
    JSON_HEX_AMP |
    JSON_INVALID_UTF8_SUBSTITUTE
);

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Laporan Keuangan | Sistem Keuangan</title>

    <!-- BOOTSTRAP CSS -->

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- BOOTSTRAP ICONS -->

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <!-- USER CUSTOM CSS -->

    <link rel="stylesheet" href="../assets/css/user.css">

</head>

<body class="user-page">

    <!-- =====================================
     USER SIDEBAR DAN TOPBAR
====================================== -->

    <?php include __DIR__ . '/../partials/header_user.php'; ?>


    <!-- =====================================
     MAIN CONTENT
====================================== -->

    <main class="user-dashboard report-page">

        <!-- =====================================
         PAGE HEADING
    ====================================== -->

        <div class="transaction-page-heading">

            <div>

                <span class="dashboard-eyebrow">
                    FINANCIAL ANALYTICS
                </span>

                <h4 class="dashboard-title">
                    Laporan Keuangan
                </h4>

                <p class="dashboard-description">
                    Pantau perkembangan pemasukan dan pengeluaran keuangan kamu.
                </p>

            </div>

            <div class="transaction-heading-icon">
                <i class="bi bi-bar-chart-line"></i>
            </div>

        </div>


        <!-- =====================================
         FILTER LAPORAN
    ====================================== -->

        <div class="card report-filter-card">

            <div class="card-body">

                <div class="report-section-heading">

                    <div>

                        <span class="section-eyebrow">
                            FILTER LAPORAN
                        </span>

                        <h5>
                            Pilih Periode
                        </h5>

                        <p>
                            Tentukan rentang waktu laporan yang ingin ditampilkan.
                        </p>

                    </div>

                    <div class="report-filter-icon">
                        <i class="bi bi-calendar-range"></i>
                    </div>

                </div>


                <form method="GET" class="report-filter-form">

                    <div class="row g-3 align-items-end">

                        <!-- PERIODE -->

                        <div class="col-md-4">

                            <label for="periode" class="form-label">
                                Periode Laporan
                            </label>

                            <select name="periode" id="periode" class="form-select">

                                <option value="harian" <?= $periode === 'harian' ? 'selected' : ''; ?>>
                                    Harian
                                </option>

                                <option value="mingguan" <?= $periode === 'mingguan' ? 'selected' : ''; ?>>
                                    Mingguan
                                </option>

                                <option value="bulanan" <?= $periode === 'bulanan' ? 'selected' : ''; ?>>
                                    Bulanan
                                </option>

                                <option value="tahunan" <?= $periode === 'tahunan' ? 'selected' : ''; ?>>
                                    Tahunan
                                </option>

                            </select>

                        </div>


                        <!-- BULAN -->

                        <div class="col-md-3" id="filterBulan"
                            style="<?= $periode === 'bulanan' ? '' : 'display:none;'; ?>">

                            <label for="bulan" class="form-label">
                                Bulan
                            </label>

                            <select name="bulan" id="bulan" class="form-select">

                                <?php
                                $namaBulanFilter = [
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
                                ?>

                                <?php foreach ($namaBulanFilter as $nomor => $nama): ?>

                                    <option value="<?= $nomor; ?>" <?= (int) $bulan === $nomor ? 'selected' : ''; ?>>
                                        <?= laporan_e($nama); ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <!-- TAHUN -->

                        <div class="col-md-3" id="filterTahun"
                            style="<?= in_array($periode, ['bulanan', 'tahunan'], true) ? '' : 'display:none;'; ?>">

                            <label for="tahun" class="form-label">
                                Tahun
                            </label>

                            <select name="tahun" id="tahun" class="form-select">

                                <?php for ($y = 2020; $y <= $currentYear; $y++): ?>

                                    <option value="<?= $y; ?>" <?= (int) $tahun === $y ? 'selected' : ''; ?>>
                                        <?= $y; ?>
                                    </option>

                                <?php endfor; ?>

                            </select>

                        </div>


                        <!-- BUTTON FILTER -->

                        <div class="col-md-2">

                            <button type="submit" class="btn btn-report-filter w-100">

                                <i class="bi bi-funnel me-2"></i>

                                Terapkan

                            </button>

                        </div>

                    </div>

                </form>

            </div>

        </div>


        <!-- =====================================
         PERIODE AKTIF
    ====================================== -->

        <div class="report-period-info">

            <i class="bi bi-calendar-check me-2"></i>

            Menampilkan laporan:
            <strong><?= laporan_e($labelPeriode); ?></strong>

        </div>


        <!-- =====================================
         SUMMARY CARDS
    ====================================== -->

        <div class="row g-3 report-summary-row">

            <!-- PEMASUKAN -->

            <div class="col-md-4">

                <div class="card report-summary-card income-summary">

                    <div class="card-body">

                        <div class="report-summary-content">

                            <div>

                                <span>
                                    TOTAL PEMASUKAN
                                </span>

                                <h4>
                                    <?= rupiah($pemasukan); ?>
                                </h4>

                                <small>
                                    Pemasukan pada periode ini
                                </small>

                            </div>

                            <div class="report-summary-icon">
                                <i class="bi bi-wallet2"></i>
                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <!-- PENGELUARAN -->

            <div class="col-md-4">

                <div class="card report-summary-card expense-summary">

                    <div class="card-body">

                        <div class="report-summary-content">

                            <div>

                                <span>
                                    TOTAL PENGELUARAN
                                </span>

                                <h4>
                                    <?= rupiah($pengeluaran); ?>
                                </h4>

                                <small>
                                    Pengeluaran pada periode ini
                                </small>

                            </div>

                            <div class="report-summary-icon">
                                <i class="bi bi-cash-stack"></i>
                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <!-- SALDO -->

            <div class="col-md-4">

                <div class="card report-summary-card balance-summary">

                    <div class="card-body">

                        <div class="report-summary-content">

                            <div>

                                <span>
                                    SALDO BERSIH
                                </span>

                                <h4>
                                    <?= rupiah($saldo); ?>
                                </h4>

                                <small>
                                    Selisih pemasukan dan pengeluaran
                                </small>

                            </div>

                            <div class="report-summary-icon">
                                <i class="bi bi-graph-up-arrow"></i>
                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>


        <!-- =====================================
         GRAFIK KEUANGAN
    ====================================== -->

        <div class="card report-chart-card">

            <div class="card-body">

                <div class="report-section-heading">

                    <div>

                        <span class="section-eyebrow">
                            FINANCIAL OVERVIEW
                        </span>

                        <h5>
                            Grafik Keuangan
                        </h5>

                        <p>
                            Perbandingan pemasukan dan pengeluaran berdasarkan periode.
                        </p>

                    </div>

                    <div class="report-chart-icon">
                        <i class="bi bi-bar-chart"></i>
                    </div>

                </div>


                <?php if ($grafikError): ?>

                    <div class="report-empty-state">

                        <i class="bi bi-exclamation-circle text-danger"></i>

                        <p class="text-danger mb-0">
                            Gagal memuat grafik keuangan.
                        </p>

                    </div>

                <?php elseif (empty($tanggal)): ?>

                    <div class="report-empty-state">

                        <i class="bi bi-bar-chart-line"></i>

                        <p>
                            Belum ada data untuk ditampilkan pada periode ini.
                        </p>

                    </div>

                <?php else: ?>

                    <div class="report-chart-wrapper">

                        <canvas id="chartKeuangan"></canvas>

                    </div>

                <?php endif; ?>

            </div>

        </div>


        <!-- =====================================
         DETAIL TRANSAKSI
    ====================================== -->

        <div class="card report-detail-card">

            <div class="card-body">

                <div class="report-section-heading">

                    <div>

                        <span class="section-eyebrow">
                            TRANSACTION HISTORY
                        </span>

                        <h5>
                            Detail Transaksi
                        </h5>

                        <p>
                            Rincian transaksi pada periode <?= laporan_e($labelPeriode); ?>.
                        </p>

                    </div>

                    <div class="report-detail-count">

                        <strong>
                            <?= number_format($totalTransaksi, 0, ',', '.'); ?>
                        </strong>

                        <small>
                            Transaksi
                        </small>

                    </div>

                </div>


                <div class="table-responsive">

                    <table class="table report-table align-middle">

                        <thead>

                            <tr>

                                <th>No.</th>

                                <th>Tanggal</th>

                                <th>Jenis</th>

                                <th>Kategori</th>

                                <th>Nominal</th>

                                <th>Keterangan</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php if ($detailError): ?>

                                <tr>

                                    <td colspan="6" class="text-center py-5">

                                        <i class="bi bi-exclamation-circle text-danger fs-4"></i>

                                        <p class="text-danger mb-0">
                                            Gagal memuat detail transaksi.
                                        </p>

                                    </td>

                                </tr>

                            <?php elseif ($totalTransaksi === 0): ?>

                                <tr>

                                    <td colspan="6" class="text-center py-5">

                                        <i class="bi bi-inbox report-empty-icon"></i>

                                        <p class="mb-0">
                                            Tidak ada transaksi pada periode ini.
                                        </p>

                                    </td>

                                </tr>

                            <?php else: ?>

                                <?php $no = 1; ?>

                                <?php while ($t = mysqli_fetch_assoc($dataTransaksi)): ?>

                                    <?php

                                    $isIncome = $t['type'] === 'pemasukan';

                                    $badgeClass = $isIncome
                                        ? 'badge-income'
                                        : 'badge-expense';

                                    $amountClass = $isIncome
                                        ? 'amount-income'
                                        : 'amount-expense';

                                    $labelJenis = $isIncome
                                        ? 'Pemasukan'
                                        : 'Pengeluaran';

                                    ?>

                                    <tr>

                                        <td>
                                            <?= $no++; ?>
                                        </td>

                                        <td class="report-date">
                                            <?= laporan_e($t['transaction_date']); ?>
                                        </td>

                                        <td>

                                            <span class="transaction-badge <?= $badgeClass; ?>">

                                                <i class="bi <?= $isIncome
                                                    ? 'bi-arrow-down-left'
                                                    : 'bi-arrow-up-right'; ?> me-1"></i>

                                                <?= laporan_e($labelJenis); ?>

                                            </span>

                                        </td>

                                        <td>

                                            <span class="category-badge">
                                                <?= laporan_e($t['kategori'] ?? '-'); ?>
                                            </span>

                                        </td>

                                        <td class="transaction-amount <?= $amountClass; ?>">
                                            <?= rupiah($t['amount']); ?>
                                        </td>

                                        <td class="report-description">
                                            <?= laporan_e($t['description'] ?: '-'); ?>
                                        </td>

                                    </tr>

                                <?php endwhile; ?>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </div>


        <!-- =====================================
         EXPORT LAPORAN
    ====================================== -->

        <div class="report-export-section">

            <div class="report-export-description">

                <span class="section-eyebrow">
                    DOWNLOAD REPORT
                </span>

                <h5>
                    Export Laporan
                </h5>

                <p>
                    Unduh laporan keuangan berdasarkan periode yang sedang dipilih.
                </p>

            </div>


            <div class="report-export-buttons">

                <a href="export_pdf.php?periode=<?= urlencode($periode) ?>&bulan=<?= (int) $bulan ?>&tahun=<?= (int) $tahun ?>"
                    class="btn btn-export-pdf">
                    <i class="bi bi-file-earmark-pdf me-2"></i>
                    Export PDF
                </a>

                <a href="export_excel.php?periode=<?= urlencode($periode); ?>&bulan=<?= (int) $bulan; ?>&tahun=<?= (int) $tahun; ?>"
                    class="btn btn-export-excel">
                    <i class="bi bi-file-earmark-excel me-2"></i>
                    Export Excel
                </a>

            </div>

        </div>

    </main>


    <!-- =====================================
     FOOTER
====================================== -->

    <?php include __DIR__ . '/../partials/footer.php'; ?>


    <!-- =====================================
     JAVASCRIPT
====================================== -->

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <!-- CHART.JS -->

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>


    <script>

        /*
        |--------------------------------------------------------------------------
        | 1. FILTER PERIODE DINAMIS
        |--------------------------------------------------------------------------
        */

        const periodeSelect = document.getElementById('periode');

        const filterBulan = document.getElementById('filterBulan');

        const filterTahun = document.getElementById('filterTahun');

        const bulanSelect = document.getElementById('bulan');

        const tahunSelect = document.getElementById('tahun');


        function updateFilterLaporan() {

            const periode = periodeSelect.value;

            filterBulan.style.display =
                periode === 'bulanan' ? '' : 'none';

            filterTahun.style.display =
                ['bulanan', 'tahunan'].includes(periode) ? '' : 'none';

            bulanSelect.disabled = periode !== 'bulanan';

            tahunSelect.disabled =
                !['bulanan', 'tahunan'].includes(periode);

        }

        periodeSelect.addEventListener('change', updateFilterLaporan);


        /*
        |--------------------------------------------------------------------------
        | 2. GRAFIK KEUANGAN
        |--------------------------------------------------------------------------
        */

        const chartCanvas = document.getElementById('chartKeuangan');

        if (chartCanvas) {

            const labels = <?= $chartLabels ?: '[]'; ?>;

            // Nilai string asli dipakai untuk tooltip agar nominal besar
            // tidak berubah saat ditampilkan kepada pengguna.
            const pemasukanExact = <?= $chartIncome ?: '[]'; ?>;
            const pengeluaranExact = <?= $chartExpense ?: '[]'; ?>;

            // Chart.js membutuhkan angka untuk menggambar batang.
            // Konversi ini hanya untuk visualisasi, bukan perhitungan saldo.
            const pemasukan = pemasukanExact.map(value => Number(value));
            const pengeluaran = pengeluaranExact.map(value => Number(value));

            function formatRupiahChart(value) {
                const text = String(value ?? '0');
                const parts = text.split('.');
                let integer = parts[0].replace(/^0+(?=\\d)/, '');
                integer = integer.replace(/\\B(?=(\\d{3})+(?!\\d))/g, '.');
                return 'Rp ' + integer;
            }

            new Chart(chartCanvas, {

                type: 'bar',

                data: {

                    labels: labels,

                    datasets: [

                        {

                            label: 'Pemasukan',

                            data: pemasukan,

                            backgroundColor: 'rgba(25, 135, 84, 0.78)',

                            borderColor: '#198754',

                            borderWidth: 1,

                            borderRadius: 5,

                            maxBarThickness: 42

                        },

                        {

                            label: 'Pengeluaran',

                            data: pengeluaran,

                            backgroundColor: 'rgba(220, 53, 69, 0.78)',

                            borderColor: '#dc3545',

                            borderWidth: 1,

                            borderRadius: 5,

                            maxBarThickness: 42

                        }

                    ]

                },

                options: {

                    responsive: true,

                    maintainAspectRatio: false,

                    interaction: {

                        intersect: false,

                        mode: 'index'

                    },

                    plugins: {

                        legend: {

                            position: 'top',

                            labels: {

                                usePointStyle: true,

                                padding: 20,

                                font: {

                                    family: 'Arial',

                                    size: 12

                                }

                            }

                        },

                        tooltip: {

                            callbacks: {

                                label: function (context) {

                                    const index = context.dataIndex;
                                    const exactValue = context.datasetIndex === 0
                                        ? pemasukanExact[index]
                                        : pengeluaranExact[index];

                                    return context.dataset.label + ': ' +
                                        formatRupiahChart(exactValue);

                                }

                            }

                        }

                    },

                    scales: {

                        y: {

                            beginAtZero: true,

                            ticks: {

                                callback: function (value) {

                                    return 'Rp ' +

                                        new Intl.NumberFormat('id-ID', {

                                            notation: 'compact',

                                            maximumFractionDigits: 1

                                        }).format(value);

                                }

                            },

                            grid: {

                                color: 'rgba(0, 0, 0, 0.05)'

                            }

                        },

                        x: {

                            grid: {

                                display: false

                            }

                        }

                    }

                }

            });

        }

    </script>

</body>

</html>