<?php
require_once __DIR__ . '/auth_check.php';

if (
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'admin'
) {
    header("Location: ../auth/login.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| VALIDASI FILTER
|--------------------------------------------------------------------------
*/

$periodeValid = ['harian', 'mingguan', 'bulanan', 'tahunan'];

$periode = $_GET['periode'] ?? 'bulanan';

if (!in_array($periode, $periodeValid, true)) {
    $periode = 'bulanan';
}

$currentYear = (int) date('Y');

$bulan = filter_input(INPUT_GET, 'bulan', FILTER_VALIDATE_INT);
$tahun = filter_input(INPUT_GET, 'tahun', FILTER_VALIDATE_INT);

if (!$bulan || $bulan < 1 || $bulan > 12) {
    $bulan = (int) date('m');
}

if (!$tahun || $tahun < 2000 || $tahun > $currentYear) {
    $tahun = $currentYear;
}

/*
|--------------------------------------------------------------------------
| TENTUKAN RENTANG TANGGAL
|--------------------------------------------------------------------------
*/

$today = new DateTimeImmutable('today');

switch ($periode) {
    case 'harian':
        $tanggalMulai = $today->format('Y-m-d');
        $tanggalAkhir = $today->modify('+1 day')->format('Y-m-d');
        $judulPeriode = 'Hari Ini';
        break;

    case 'mingguan':
        $tanggalMulai = $today->modify('-6 days')->format('Y-m-d');
        $tanggalAkhir = $today->modify('+1 day')->format('Y-m-d');
        $judulPeriode = '7 Hari Terakhir';
        break;

    case 'bulanan':
        $tanggalMulai = sprintf('%04d-%02d-01', $tahun, $bulan);

        $tanggalAkhir = (new DateTimeImmutable($tanggalMulai))
            ->modify('+1 month')
            ->format('Y-m-d');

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

        $judulPeriode = $namaBulan[$bulan] . ' ' . $tahun;
        break;

    case 'tahunan':
        $tanggalMulai = sprintf('%04d-01-01', $tahun);
        $tanggalAkhir = sprintf('%04d-01-01', $tahun + 1);
        $judulPeriode = 'Tahun ' . $tahun;
        break;
}

/*
|--------------------------------------------------------------------------
| HELPER OUTPUT, DECIMAL, DAN FORMAT RUPIAH PRESISI TINGGI
|--------------------------------------------------------------------------
| amount bertipe DECIMAL(20,2). Jangan mengubah hasil SUM atau amount
| menjadi float PHP karena dapat mengubah digit pada nominal besar.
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

/**
 * Penjumlahan bilangan bulat nonnegatif dengan string.
 */
function laporan_tambah_integer(string $a, string $b): string
{
    $a = strrev(laporan_normalisasi_integer($a));
    $b = strrev(laporan_normalisasi_integer($b));

    $panjang = max(strlen($a), strlen($b));
    $carry = 0;
    $hasil = '';

    for ($i = 0; $i < $panjang; $i++) {
        $digitA = $i < strlen($a) ? (int) $a[$i] : 0;
        $digitB = $i < strlen($b) ? (int) $b[$i] : 0;

        $jumlah = $digitA + $digitB + $carry;
        $hasil .= (string) ($jumlah % 10);
        $carry = intdiv($jumlah, 10);
    }

    if ($carry > 0) {
        $hasil .= (string) $carry;
    }

    return laporan_normalisasi_integer(strrev($hasil));
}

/**
 * Pengurangan bilangan bulat nonnegatif. Syarat: a >= b.
 */
function laporan_kurang_integer(string $a, string $b): string
{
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

/**
 * Ubah DECIMAL SQL menjadi satuan sen (integer string).
 * Contoh 123.45 menjadi "12345".
 */
function laporan_decimal_ke_minor($nilai): string
{
    $nilai = trim((string) $nilai);

    if (!preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', $nilai, $match)) {
        return '0';
    }

    $integer = laporan_normalisasi_integer($match[2]);
    $decimal = str_pad(substr($match[3] ?? '', 0, 2), 2, '0');

    return laporan_normalisasi_integer($integer . $decimal);
}

/**
 * Mengubah satuan sen menjadi string DECIMAL dengan dua angka desimal.
 */
function laporan_minor_ke_decimal(string $minor): string
{
    $minor = laporan_normalisasi_integer($minor);
    $minor = str_pad($minor, 3, '0', STR_PAD_LEFT);

    $integer = substr($minor, 0, -2);
    $decimal = substr($minor, -2);

    return laporan_normalisasi_integer($integer) . '.' . $decimal;
}

/**
 * Mengurangi dua nilai DECIMAL dan mempertahankan tanda negatif.
 */
function laporan_kurang_decimal($nilaiA, $nilaiB): string
{
    $a = laporan_decimal_ke_minor($nilaiA);
    $b = laporan_decimal_ke_minor($nilaiB);

    $perbandingan = laporan_banding_integer($a, $b);

    if ($perbandingan >= 0) {
        return laporan_minor_ke_decimal(
            laporan_kurang_integer($a, $b)
        );
    }

    $hasil = laporan_minor_ke_decimal(
        laporan_kurang_integer($b, $a)
    );

    return $hasil === '0.00' ? '0.00' : '-' . $hasil;
}

/**
 * Format Rupiah tanpa float. Pecahan sen dibulatkan ke Rupiah terdekat.
 */
function laporan_rupiah($value): string
{
    $value = trim((string) ($value ?? '0'));

    if (!preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', $value, $match)) {
        return 'Rp 0';
    }

    $negatif = ($match[1] ?? '') === '-';
    $integer = laporan_normalisasi_integer($match[2]);
    $decimal = str_pad(substr($match[3] ?? '', 0, 2), 2, '0');

    // Pembulatan setengah ke atas berdasarkan digit sen pertama.
    if ((int) $decimal[0] >= 5) {
        $integer = laporan_tambah_integer($integer, '1');
    }

    $formatted = preg_replace(
        '/\B(?=(\d{3})+(?!\d))/',
        '.',
        $integer
    );

    return 'Rp ' . ($negatif && $integer !== '0' ? '-' : '') . $formatted;
}

function laporan_tanggal($tanggal): string
{
    if (empty($tanggal)) {
        return '-';
    }

    $timestamp = strtotime($tanggal);

    if ($timestamp === false) {
        return '-';
    }

    $bulanIndonesia = [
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

    return date('d', $timestamp) . ' ' .
        $bulanIndonesia[(int) date('n', $timestamp)] . ' ' .
        date('Y', $timestamp);
}

/*
|--------------------------------------------------------------------------
| RINGKASAN KEUANGAN
|--------------------------------------------------------------------------
*/

$stmtSummary = mysqli_prepare(
    $conn,
    "SELECT
        COUNT(*) AS total_transaksi,
        COALESCE(SUM(
            CASE WHEN type = 'pemasukan'
            THEN amount ELSE 0 END
        ), 0) AS total_pemasukan,
        COALESCE(SUM(
            CASE WHEN type = 'pengeluaran'
            THEN amount ELSE 0 END
        ), 0) AS total_pengeluaran
     FROM transactions
     WHERE transaction_date >= ?
       AND transaction_date < ?"
);

if (!$stmtSummary) {
    error_log('Laporan Admin: Gagal menyiapkan query ringkasan: ' . mysqli_error($conn));
    http_response_code(500);
    exit('Gagal menyiapkan data laporan.');
}

mysqli_stmt_bind_param(
    $stmtSummary,
    "ss",
    $tanggalMulai,
    $tanggalAkhir
);

if (!mysqli_stmt_execute($stmtSummary)) {
    error_log('Laporan Admin: Gagal menjalankan query ringkasan: ' . mysqli_stmt_error($stmtSummary));
    mysqli_stmt_close($stmtSummary);
    http_response_code(500);
    exit('Gagal mengambil ringkasan laporan.');
}

$summaryResult = mysqli_stmt_get_result($stmtSummary);
$summary = $summaryResult ? mysqli_fetch_assoc($summaryResult) : null;
mysqli_stmt_close($stmtSummary);

if (!$summary) {
    $summary = [
        'total_transaksi' => 0,
        'total_pemasukan' => '0.00',
        'total_pengeluaran' => '0.00'
    ];
}

$totalTransaksi = (int) ($summary['total_transaksi'] ?? 0);

// PENTING: hasil DECIMAL dipertahankan sebagai string, bukan float.
$pemasukan = (string) ($summary['total_pemasukan'] ?? '0.00');
$pengeluaran = (string) ($summary['total_pengeluaran'] ?? '0.00');
$saldo = laporan_kurang_decimal($pemasukan, $pengeluaran);

/*
|--------------------------------------------------------------------------
| DATA RINCIAN TRANSAKSI
|--------------------------------------------------------------------------
*/

$stmtTransactions = mysqli_prepare(
    $conn,
    "SELECT
        t.id,
        t.type,
        t.amount,
        t.description,
        t.transaction_date,
        u.name AS user_name,
        c.name AS category_name
     FROM transactions t
     LEFT JOIN users u ON t.user_id = u.id
     LEFT JOIN categories c ON t.category_id = c.id
     WHERE t.transaction_date >= ?
       AND t.transaction_date < ?
     ORDER BY t.transaction_date DESC, t.id DESC"
);

if (!$stmtTransactions) {
    error_log('Laporan Admin: Gagal menyiapkan query transaksi: ' . mysqli_error($conn));
    http_response_code(500);
    exit('Gagal menyiapkan rincian transaksi.');
}

mysqli_stmt_bind_param(
    $stmtTransactions,
    "ss",
    $tanggalMulai,
    $tanggalAkhir
);

if (!mysqli_stmt_execute($stmtTransactions)) {
    error_log('Laporan Admin: Gagal menjalankan query transaksi: ' . mysqli_stmt_error($stmtTransactions));
    mysqli_stmt_close($stmtTransactions);
    http_response_code(500);
    exit('Gagal mengambil rincian transaksi.');
}

$transactionResult = mysqli_stmt_get_result($stmtTransactions);
$transactions = [];

if ($transactionResult) {
    while ($row = mysqli_fetch_assoc($transactionResult)) {
        $transactions[] = $row;
    }
}

mysqli_stmt_close($stmtTransactions);

/*
|--------------------------------------------------------------------------
| DATA GRAFIK
|--------------------------------------------------------------------------
| Data asli disimpan sebagai string. Chart.js menerima Number hanya untuk
| menggambar batang; tooltip tetap memakai string asli agar digit nominal
| tidak berubah saat ditampilkan.
|--------------------------------------------------------------------------
*/

$chartLabels = [];
$chartPemasukanExact = [];
$chartPengeluaranExact = [];

if ($periode === 'bulanan' || $periode === 'tahunan') {

    if ($periode === 'bulanan') {
        $groupFormat = '%d';
        $jumlahPeriode = (int) date(
            't',
            strtotime($tanggalMulai)
        );
    } else {
        $groupFormat = '%m';
        $jumlahPeriode = 12;
    }

    $stmtChart = mysqli_prepare(
        $conn,
        "SELECT
            DATE_FORMAT(transaction_date, ?) AS label_periode,
            COALESCE(SUM(
                CASE WHEN type = 'pemasukan'
                THEN amount ELSE 0 END
            ), 0) AS pemasukan,
            COALESCE(SUM(
                CASE WHEN type = 'pengeluaran'
                THEN amount ELSE 0 END
            ), 0) AS pengeluaran
         FROM transactions
         WHERE transaction_date >= ?
           AND transaction_date < ?
         GROUP BY label_periode
         ORDER BY label_periode ASC"
    );

    if (!$stmtChart) {
        error_log('Laporan Admin: Gagal menyiapkan query grafik: ' . mysqli_error($conn));
        http_response_code(500);
        exit('Gagal menyiapkan grafik laporan.');
    }

    mysqli_stmt_bind_param(
        $stmtChart,
        "sss",
        $groupFormat,
        $tanggalMulai,
        $tanggalAkhir
    );

    if (!mysqli_stmt_execute($stmtChart)) {
        error_log('Laporan Admin: Gagal menjalankan query grafik: ' . mysqli_stmt_error($stmtChart));
        mysqli_stmt_close($stmtChart);
        http_response_code(500);
        exit('Gagal mengambil data grafik.');
    }

    $chartResult = mysqli_stmt_get_result($stmtChart);
    $chartData = [];

    if ($chartResult) {
        while ($row = mysqli_fetch_assoc($chartResult)) {
            $chartData[(int) $row['label_periode']] = $row;
        }
    }

    mysqli_stmt_close($stmtChart);

    $namaBulanGrafik = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des'
    ];

    for ($i = 1; $i <= $jumlahPeriode; $i++) {

        if ($periode === 'bulanan') {
            $chartLabels[] = (string) $i;
        } else {
            $chartLabels[] = $namaBulanGrafik[$i];
        }

        $chartPemasukanExact[] = (string) (
            $chartData[$i]['pemasukan'] ?? '0.00'
        );

        $chartPengeluaranExact[] = (string) (
            $chartData[$i]['pengeluaran'] ?? '0.00'
        );
    }
}

/*
|--------------------------------------------------------------------------
| LINK EXPORT
|--------------------------------------------------------------------------
*/

$exportParams = http_build_query([
    'periode' => $periode,
    'bulan' => $bulan,
    'tahun' => $tahun
]);

// JSON aman untuk disisipkan ke JavaScript.
$chartLabelsJson = json_encode(
    $chartLabels,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE
);

$chartPemasukanJson = json_encode(
    $chartPemasukanExact,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE
);

$chartPengeluaranJson = json_encode(
    $chartPengeluaranExact,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE
);
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Laporan Keuangan | Sistem Keuangan</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link rel="stylesheet" href="../assets/css/admin.css">

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>

<body class="admin-page">

    <?php require_once __DIR__ . '/../partials/header_admin.php'; ?>

    <main class="dashboard-content">

        <!-- HEADER -->
        <section class="dashboard-heading">
            <div>
                <span class="dashboard-subtitle">
                    ADMINISTRATOR PANEL
                </span>

                <h1>Laporan Keuangan</h1>

                <p>
                    Pantau dan analisis seluruh pemasukan serta
                    pengeluaran sistem berdasarkan periode.
                </p>
            </div>

            <div class="report-period-label">
                <span>PERIODE LAPORAN</span>
                <strong><?= laporan_e($judulPeriode); ?></strong>
            </div>
        </section>

        <!-- FILTER -->
        <section class="report-filter-panel">

            <div class="report-filter-heading">
                <div>
                    <h3>Filter Laporan</h3>
                    <p>Pilih periode untuk melihat ringkasan keuangan.</p>
                </div>

                <span class="report-filter-icon">⌕</span>
            </div>

            <form method="GET" class="report-filter-form">

                <div class="report-filter-field">
                    <label for="periode">Periode</label>

                    <select name="periode" id="periode" class="form-select" onchange="this.form.submit()">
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

                <?php if ($periode === 'bulanan'): ?>

                    <div class="report-filter-field">
                        <label for="bulan">Bulan</label>

                        <select name="bulan" id="bulan" class="form-select" onchange="this.form.submit()">
                            <?php foreach ($namaBulan as $nomor => $nama): ?>
                                <option value="<?= $nomor; ?>" <?= $bulan === $nomor ? 'selected' : ''; ?>>
                                    <?= laporan_e($nama); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                <?php endif; ?>

                <?php if ($periode === 'bulanan' || $periode === 'tahunan'): ?>

                    <div class="report-filter-field">
                        <label for="tahun">Tahun</label>

                        <select name="tahun" id="tahun" class="form-select" onchange="this.form.submit()">
                            <?php for ($y = $currentYear; $y >= 2000; $y--): ?>
                                <option value="<?= $y; ?>" <?= $tahun === $y ? 'selected' : ''; ?>>
                                    <?= $y; ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>

                <?php endif; ?>

                <noscript>
                    <button type="submit" class="btn btn-primary">
                        Terapkan Filter
                    </button>
                </noscript>

            </form>

        </section>

        <!-- SUMMARY -->
        <section class="report-summary">

            <div class="report-summary-card">
                <div class="report-summary-icon income-report-icon">
                    ↗
                </div>

                <div>
                    <span>Total Pemasukan</span>
                    <h3><?= laporan_rupiah($pemasukan); ?></h3>
                    <small>Akumulasi pemasukan periode ini</small>
                </div>
            </div>

            <div class="report-summary-card">
                <div class="report-summary-icon expense-report-icon">
                    ↘
                </div>

                <div>
                    <span>Total Pengeluaran</span>
                    <h3><?= laporan_rupiah($pengeluaran); ?></h3>
                    <small>Akumulasi pengeluaran periode ini</small>
                </div>
            </div>

            <div class="report-summary-card">
                <div class="report-summary-icon balance-report-icon">
                    ◈
                </div>

                <div>
                    <span>Saldo Periode</span>
                    <h3><?= laporan_rupiah($saldo); ?></h3>
                    <small>Selisih pemasukan dan pengeluaran</small>
                </div>
            </div>

        </section>

        <!-- TRANSACTION COUNT -->
        <div class="report-info-strip">
            <div>
                <span class="report-info-dot"></span>
                Total transaksi pada periode ini
            </div>

            <strong>
                <?= number_format($totalTransaksi, 0, ',', '.'); ?> Transaksi
            </strong>
        </div>

        <!-- CHART -->
        <?php if ($periode === 'bulanan' || $periode === 'tahunan'): ?>

            <section class="report-chart-panel">

                <div class="report-section-heading">
                    <div>
                        <h3>Grafik Keuangan</h3>
                        <p>
                            Perbandingan pemasukan dan pengeluaran
                            selama <?= laporan_e($judulPeriode); ?>.
                        </p>
                    </div>

                    <span class="report-chart-badge">
                        <?= $periode === 'bulanan' ? 'Harian' : 'Bulanan'; ?>
                    </span>
                </div>

                <div class="report-chart-container">
                    <canvas id="financeChart"></canvas>
                </div>

            </section>

        <?php endif; ?>

        <!-- DETAIL TABLE -->
        <section class="report-table-panel">

            <div class="report-section-heading report-table-heading">
                <div>
                    <h3>Rincian Transaksi</h3>
                    <p>
                        Daftar transaksi pada periode
                        <?= laporan_e($judulPeriode); ?>.
                    </p>
                </div>

                <div class="report-export-actions">

                    <a href="laporan_export_excel.php?periode=<?= urlencode($periode) ?>&bulan=<?= (int) $bulan ?>&tahun=<?= (int) $tahun ?>"
                        class="btn btn-success btn-sm">
                        Export Excel
                    </a>

                    <a href="laporan_export_pdf.php?<?= laporan_e($exportParams); ?>"
                        class="report-export-btn pdf-export-btn">
                        <span>↓</span> Export PDF
                    </a>

                </div>
            </div>

            <div class="table-responsive">

                <table class="table report-table align-middle">

                    <thead>
                        <tr>
                            <th width="60">No.</th>
                            <th>Pengguna</th>
                            <th>Jenis</th>
                            <th>Jumlah</th>
                            <th>Kategori</th>
                            <th>Keterangan</th>
                            <th>Tanggal</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (!empty($transactions)): ?>

                            <?php foreach ($transactions as $index => $t): ?>

                                <?php
                                $isIncome = $t['type'] === 'pemasukan';
                                $isExpense = $t['type'] === 'pengeluaran';

                                $typeClass = $isIncome
                                    ? 'report-income'
                                    : ($isExpense ? 'report-expense' : 'report-other');

                                $typeLabel = $isIncome
                                    ? 'Pemasukan'
                                    : ($isExpense ? 'Pengeluaran' : ucfirst($t['type']));
                                ?>

                                <tr>
                                    <td class="report-row-number">
                                        <?= $index + 1; ?>
                                    </td>

                                    <td>
                                        <strong class="report-user-name">
                                            <?= laporan_e(
                                                $t['user_name'] ?: 'Pengguna tidak ditemukan'
                                            ); ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <span class="report-type-badge <?= $typeClass; ?>">
                                            <?= laporan_e($typeLabel); ?>
                                        </span>
                                    </td>

                                    <td>
                                        <strong class="<?= $typeClass; ?> report-amount">
                                            <?= laporan_rupiah($t['amount']); ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <?= laporan_e(
                                            $t['category_name'] ?: 'Kategori tidak ditemukan'
                                        ); ?>
                                    </td>

                                    <td>
                                        <?= !empty($t['description'])
                                            ? laporan_e($t['description'])
                                            : '-'; ?>
                                    </td>

                                    <td class="report-date">
                                        <?= laporan_tanggal($t['transaction_date']); ?>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="7" class="report-empty">
                                    <div>⇄</div>
                                    <strong>Belum Ada Transaksi</strong>
                                    <p>
                                        Tidak ada transaksi pada periode
                                        <?= laporan_e($judulPeriode); ?>.
                                    </p>
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <div class="report-table-footer">
                Menampilkan <?= number_format($totalTransaksi, 0, ',', '.'); ?>
                transaksi
            </div>

        </section>

    </main>

    <?php include __DIR__ . '/../partials/footer.php'; ?>

    <?php if ($periode === 'bulanan' || $periode === 'tahunan'): ?>

        <script>
            const chartLabels = <?= $chartLabelsJson ?: '[]'; ?>;

            // Nilai asli tetap string agar tooltip tidak kehilangan digit.
            const incomeExact = <?= $chartPemasukanJson ?: '[]'; ?>;
            const expenseExact = <?= $chartPengeluaranJson ?: '[]'; ?>;

            // Number hanya dipakai Chart.js untuk menggambar skala/batang.
            const incomeData = incomeExact.map(value => Number(value));
            const expenseData = expenseExact.map(value => Number(value));

            function formatExactRupiah(value) {
                const text = String(value ?? '0');
                const parts = text.split('.');
                let integer = parts[0].replace(/^0+(?=\d)/, '');
                integer = integer.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
                return 'Rp ' + integer;
            }

            const chartCanvas = document.getElementById('financeChart');

            new Chart(chartCanvas, {
                type: 'bar',

                data: {
                    labels: chartLabels,

                    datasets: [
                        {
                            label: 'Pemasukan',
                            data: incomeData,
                            backgroundColor: '#54a675',
                            borderRadius: 5,
                            maxBarThickness: 25
                        },
                        {
                            label: 'Pengeluaran',
                            data: expenseData,
                            backgroundColor: '#d66c6c',
                            borderRadius: 5,
                            maxBarThickness: 25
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
                            align: 'end',

                            labels: {
                                usePointStyle: true,
                                boxWidth: 8,
                                padding: 20,
                                font: {
                                    family: 'DM Sans',
                                    size: 11
                                }
                            }
                        },

                        tooltip: {
                            callbacks: {
                                label: function (context) {
                                    const index = context.dataIndex;
                                    const exactValue = context.datasetIndex === 0
                                        ? incomeExact[index]
                                        : expenseExact[index];

                                    return context.dataset.label + ': ' +
                                        formatExactRupiah(exactValue);
                                }
                            }
                        }
                    },

                    scales: {
                        x: {
                            grid: {
                                display: false
                            },

                            ticks: {
                                font: {
                                    family: 'DM Sans',
                                    size: 10
                                }
                            }
                        },

                        y: {
                            beginAtZero: true,

                            ticks: {
                                callback: function (value) {
                                    return 'Rp ' +
                                        new Intl.NumberFormat('id-ID', {
                                            notation: 'compact',
                                            maximumFractionDigits: 1
                                        }).format(value);
                                },

                                font: {
                                    family: 'DM Sans',
                                    size: 10
                                }
                            },

                            grid: {
                                color: '#eeeeea'
                            }
                        }
                    }
                }
            });
        </script>

    <?php endif; ?>

</body>

</html>
