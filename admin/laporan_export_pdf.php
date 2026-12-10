
<?php
require_once __DIR__ . '/auth_check.php';

if (
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'admin'
) {
    header("Location: ../auth/login.php");
    exit;
}

require_once __DIR__ . '/../assets/fpdf/fpdf.php';

/*
|--------------------------------------------------------------------------
| 1. VALIDASI FILTER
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
| 2. RENTANG TANGGAL
|--------------------------------------------------------------------------
*/

$today = new DateTimeImmutable('today');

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
| 3. FUNGSI FORMAT
|--------------------------------------------------------------------------
*/

function pdfText($text)
{
    $text = (string) ($text ?? '');

    if (function_exists('iconv')) {
        $converted = iconv(
            'UTF-8',
            'Windows-1252//TRANSLIT',
            $text
        );

        if ($converted !== false) {
            return $converted;
        }
    }

    return utf8_decode($text);
}

function pdfRupiah($amount)
{
    return 'Rp ' . number_format(
        (float) $amount,
        0,
        ',',
        '.'
    );
}

function pdfTanggal($tanggal)
{
    if (empty($tanggal)) {
        return '-';
    }

    $timestamp = strtotime($tanggal);

    return $timestamp !== false
        ? date('d-m-Y', $timestamp)
        : '-';
}

/*
|--------------------------------------------------------------------------
| 4. AMBIL DATA TRANSAKSI
|--------------------------------------------------------------------------
*/

$stmt = mysqli_prepare(
    $conn,
    "SELECT
        t.id,
        t.transaction_date,
        t.type,
        t.amount,
        t.description,
        u.name AS user_name,
        c.name AS category_name
     FROM transactions t
     LEFT JOIN users u ON t.user_id = u.id
     LEFT JOIN categories c ON t.category_id = c.id
     WHERE t.transaction_date >= ?
       AND t.transaction_date < ?
     ORDER BY t.transaction_date ASC, t.id ASC"
);

if (!$stmt) {
    die('Gagal menyiapkan query transaksi.');
}

mysqli_stmt_bind_param(
    $stmt,
    'ss',
    $tanggalMulai,
    $tanggalAkhir
);

mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

$transactions = [];

$totalMasuk = 0;
$totalKeluar = 0;

while ($row = mysqli_fetch_assoc($result)) {

    $transactions[] = $row;

    if ($row['type'] === 'pemasukan') {
        $totalMasuk += (float) $row['amount'];
    } elseif ($row['type'] === 'pengeluaran') {
        $totalKeluar += (float) $row['amount'];
    }
}

mysqli_stmt_close($stmt);

$totalTransaksi = count($transactions);
$saldo = $totalMasuk - $totalKeluar;

/*
|--------------------------------------------------------------------------
| 5. DATA GRAFIK
|--------------------------------------------------------------------------
*/

$chartData = [];

if ($periode === 'tahunan') {

    $chartQuery = mysqli_prepare(
        $conn,
        "SELECT
            MONTH(transaction_date) AS label,
            SUM(CASE WHEN type = 'pemasukan'
                THEN amount ELSE 0 END) AS pemasukan,
            SUM(CASE WHEN type = 'pengeluaran'
                THEN amount ELSE 0 END) AS pengeluaran
         FROM transactions
         WHERE transaction_date >= ?
           AND transaction_date < ?
         GROUP BY MONTH(transaction_date)
         ORDER BY MONTH(transaction_date)"
    );

} else {

    $chartQuery = mysqli_prepare(
        $conn,
        "SELECT
            DATE(transaction_date) AS label,
            SUM(CASE WHEN type = 'pemasukan'
                THEN amount ELSE 0 END) AS pemasukan,
            SUM(CASE WHEN type = 'pengeluaran'
                THEN amount ELSE 0 END) AS pengeluaran
         FROM transactions
         WHERE transaction_date >= ?
           AND transaction_date < ?
         GROUP BY DATE(transaction_date)
         ORDER BY DATE(transaction_date)"
    );
}

if (!$chartQuery) {
    die('Gagal menyiapkan query grafik.');
}

mysqli_stmt_bind_param(
    $chartQuery,
    'ss',
    $tanggalMulai,
    $tanggalAkhir
);

mysqli_stmt_execute($chartQuery);

$chartResult = mysqli_stmt_get_result($chartQuery);

while ($row = mysqli_fetch_assoc($chartResult)) {

    if ($periode === 'tahunan') {
        $row['label'] = $namaBulan[(int) $row['label']];
    } else {
        $row['label'] = date(
            'd/m',
            strtotime($row['label'])
        );
    }

    $row['pemasukan'] = (float) $row['pemasukan'];
    $row['pengeluaran'] = (float) $row['pengeluaran'];

    $chartData[] = $row;
}

mysqli_stmt_close($chartQuery);

/*
|--------------------------------------------------------------------------
| 6. KELAS PDF
|--------------------------------------------------------------------------
*/

class LaporanPDF extends FPDF
{
    function Footer()
    {
        $this->SetY(-9);

        $this->SetFont('Arial', 'I', 7);
        $this->SetTextColor(130, 130, 130);

        $this->Cell(
            0,
            5,
            pdfText(
                'Sistem Keuangan | Halaman ' . $this->PageNo()
            ),
            0,
            0,
            'C'
        );
    }
}

/*
|--------------------------------------------------------------------------
| 7. FUNGSI HEADER TABEL
|--------------------------------------------------------------------------
*/

$headers = [
    'No.',
    'Pengguna',
    'Jenis',
    'Kategori',
    'Keterangan',
    'Jumlah',
    'Tanggal'
];

$widths = [9, 39, 27, 34, 76, 45, 36];

function tabelHeader($pdf, $headers, $widths)
{
    $pdf->SetFillColor(245, 240, 227);
    $pdf->SetDrawColor(225, 220, 205);
    $pdf->SetTextColor(75, 60, 35);
    $pdf->SetFont('Arial', 'B', 7.5);

    foreach ($headers as $index => $header) {
        $pdf->Cell(
            $widths[$index],
            7,
            pdfText($header),
            1,
            0,
            'C',
            true
        );
    }

    $pdf->Ln();
}

/*
|--------------------------------------------------------------------------
| 8. FUNGSI DIAGRAM
|--------------------------------------------------------------------------
*/

function buatDiagram($pdf, $data)
{
    $x = 18;
    $y = $pdf->GetY();

    $chartWidth = 261;
    $chartHeight = 52;

    $pdf->SetDrawColor(230, 230, 225);
    $pdf->SetFillColor(255, 255, 255);

    $pdf->Rect(
        $x,
        $y,
        $chartWidth,
        $chartHeight
    );

    // Judul diagram
    $pdf->SetXY($x + 6, $y + 3);

    $pdf->SetFont('Arial', 'B', 9);
    $pdf->SetTextColor(37, 37, 37);

    $pdf->Cell(
        120,
        5,
        pdfText('Grafik Pemasukan dan Pengeluaran')
    );

    // Legenda pemasukan
    $pdf->SetFillColor(68, 157, 111);
    $pdf->Rect($x + 188, $y + 4, 3.5, 3.5, 'F');

    $pdf->SetXY($x + 194, $y + 3);
    $pdf->SetFont('Arial', '', 6.5);
    $pdf->Cell(23, 5, 'Pemasukan');

    // Legenda pengeluaran
    $pdf->SetFillColor(211, 103, 103);
    $pdf->Rect($x + 220, $y + 4, 3.5, 3.5, 'F');

    $pdf->SetXY($x + 226, $y + 3);
    $pdf->Cell(30, 5, 'Pengeluaran');

    // Area grafik
    $plotX = $x + 17;
    $plotY = $y + 13;
    $plotW = 236;
    $plotH = 28;

    $maxValue = 0;

    foreach ($data as $item) {
        $maxValue = max(
            $maxValue,
            $item['pemasukan'],
            $item['pengeluaran']
        );
    }

    if ($maxValue <= 0) {
        $maxValue = 1;
    }

    $scaleMax = ceil($maxValue / 1000000) * 1000000;

    if ($scaleMax <= 0) {
        $scaleMax = 1000000;
    }

    // Grid grafik
    $pdf->SetFont('Arial', '', 5.5);

    for ($i = 0; $i <= 4; $i++) {

        $lineY = $plotY + $plotH - ($plotH * $i / 4);
        $value = $scaleMax * $i / 4;

        $pdf->SetDrawColor(235, 235, 235);

        $pdf->Line(
            $plotX,
            $lineY,
            $plotX + $plotW,
            $lineY
        );

        $pdf->SetXY($x + 1, $lineY - 2);

        $label = $value >= 1000000
            ? 'Rp ' . number_format($value / 1000000, 1) . ' jt'
            : 'Rp ' . number_format($value / 1000, 0) . ' rb';

        $pdf->SetTextColor(125, 125, 125);

        $pdf->Cell(
            15,
            4,
            pdfText($label),
            0,
            0,
            'R'
        );
    }

    $count = count($data);

    if ($count > 0) {

        $groupWidth = $plotW / $count;
        $barWidth = min(3.5, $groupWidth * 0.25);

        foreach ($data as $index => $item) {

            $centerX = $plotX +
                ($groupWidth * $index) +
                ($groupWidth / 2);

            $incomeHeight = (
                $item['pemasukan'] / $scaleMax
            ) * $plotH;

            $expenseHeight = (
                $item['pengeluaran'] / $scaleMax
            ) * $plotH;

            // Pemasukan
            if ($incomeHeight > 0) {

                $pdf->SetFillColor(68, 157, 111);

                $pdf->Rect(
                    $centerX - $barWidth - 0.3,
                    $plotY + $plotH - $incomeHeight,
                    $barWidth,
                    $incomeHeight,
                    'F'
                );
            }

            // Pengeluaran
            if ($expenseHeight > 0) {

                $pdf->SetFillColor(211, 103, 103);

                $pdf->Rect(
                    $centerX + 0.3,
                    $plotY + $plotH - $expenseHeight,
                    $barWidth,
                    $expenseHeight,
                    'F'
                );
            }

            // Label tanggal / bulan
            $showLabel = (
                $count <= 15 ||
                $index % 2 === 0 ||
                $index === $count - 1
            );

            if ($showLabel) {

                $pdf->SetXY(
                    $centerX - $groupWidth / 2,
                    $plotY + $plotH + 1
                );

                $pdf->SetFont('Arial', '', 5);

                $pdf->SetTextColor(100, 100, 100);

                $pdf->Cell(
                    $groupWidth,
                    4,
                    pdfText($item['label']),
                    0,
                    0,
                    'C'
                );
            }
        }
    }

    $pdf->SetY($y + $chartHeight + 3);
}

/*
|--------------------------------------------------------------------------
| 9. SETUP PDF
|--------------------------------------------------------------------------
*/

$pdf = new LaporanPDF('L', 'mm', 'A4');

$pdf->SetMargins(10, 9, 10);
$pdf->SetAutoPageBreak(true, 13);

$pdf->AddPage();

/*
|--------------------------------------------------------------------------
| 10. JUDUL LAPORAN
|--------------------------------------------------------------------------
*/

$pdf->SetFont('Arial', 'B', 16);
$pdf->SetTextColor(35, 35, 35);

$pdf->Cell(
    0,
    8,
    pdfText('LAPORAN KEUANGAN'),
    0,
    1,
    'C'
);

$pdf->SetFont('Arial', '', 8.5);
$pdf->SetTextColor(120, 120, 120);

$pdf->Cell(
    0,
    5,
    pdfText('Periode: ' . $judulPeriode),
    0,
    1,
    'C'
);

$pdf->Cell(
    0,
    5,
    pdfText('Dicetak pada: ' . date('d-m-Y H:i:s')),
    0,
    1,
    'C'
);

$pdf->Ln(3);

/*
|--------------------------------------------------------------------------
| 11. KARTU RINGKASAN
|--------------------------------------------------------------------------
*/

$cardY = $pdf->GetY();

$cardWidth = 86;
$cardHeight = 19;
$cardGap = 7;

$cards = [
    [
        'label' => 'TOTAL PEMASUKAN',
        'value' => pdfRupiah($totalMasuk),
        'color' => [68, 157, 111]
    ],
    [
        'label' => 'TOTAL PENGELUARAN',
        'value' => pdfRupiah($totalKeluar),
        'color' => [211, 103, 103]
    ],
    [
        'label' => 'SALDO PERIODE',
        'value' => pdfRupiah($saldo),
        'color' => [177, 139, 53]
    ]
];

foreach ($cards as $index => $card) {

    $cardX = 18 + ($index * ($cardWidth + $cardGap));

    $pdf->SetDrawColor(230, 230, 225);
    $pdf->SetFillColor(255, 255, 255);

    $pdf->Rect(
        $cardX,
        $cardY,
        $cardWidth,
        $cardHeight,
        'DF'
    );

    $pdf->SetXY($cardX + 5, $cardY + 3);

    $pdf->SetFont('Arial', 'B', 6.5);
    $pdf->SetTextColor(120, 120, 120);

    $pdf->Cell(
        $cardWidth - 10,
        4,
        pdfText($card['label']),
        0,
        1
    );

    $pdf->SetX($cardX + 5);

    $pdf->SetFont('Arial', 'B', 11);

    $pdf->SetTextColor(
        $card['color'][0],
        $card['color'][1],
        $card['color'][2]
    );

    $pdf->Cell(
        $cardWidth - 10,
        7,
        pdfText($card['value']),
        0,
        0
    );
}

$pdf->SetY($cardY + $cardHeight + 4);

/*
|--------------------------------------------------------------------------
| 12. JUMLAH TRANSAKSI
|--------------------------------------------------------------------------
*/

$pdf->SetFont('Arial', 'B', 8);
$pdf->SetTextColor(60, 60, 60);

$pdf->Cell(
    0,
    5,
    pdfText('Jumlah transaksi: ' . $totalTransaksi . ' transaksi'),
    0,
    1
);

$pdf->Ln(1);

/*
|--------------------------------------------------------------------------
| 13. DIAGRAM
|--------------------------------------------------------------------------
*/

buatDiagram($pdf, $chartData);

/*
|--------------------------------------------------------------------------
| 14. TABEL TRANSAKSI
|--------------------------------------------------------------------------
*/

$pdf->SetFont('Arial', 'B', 10);
$pdf->SetTextColor(35, 35, 35);

$pdf->Cell(
    0,
    6,
    pdfText('RINCIAN TRANSAKSI'),
    0,
    1
);

tabelHeader($pdf, $headers, $widths);

$pdf->SetFont('Arial', '', 7);

if ($totalTransaksi > 0) {

    foreach ($transactions as $index => $row) {

        // Halaman baru hanya jika ruang tidak mencukupi.
        if ($pdf->GetY() > 190) {

            $pdf->AddPage();

            tabelHeader($pdf, $headers, $widths);

            $pdf->SetFont('Arial', '', 7);
        }

        $pdf->SetDrawColor(230, 230, 230);
        $pdf->SetTextColor(55, 55, 55);

        $data = [
            (string) ($index + 1),
            $row['user_name'] ?: 'Tidak ditemukan',
            ucfirst($row['type']),
            $row['category_name'] ?: 'Tidak ditemukan',
            $row['description'] ?: '-',
            pdfRupiah($row['amount']),
            pdfTanggal($row['transaction_date'])
        ];

        foreach ($data as $column => $value) {

            $width = $widths[$column];
            $value = (string) $value;

            // Potong teks jika melebihi lebar kolom.
            while (
                $pdf->GetStringWidth(pdfText($value)) > ($width - 3)
                && strlen($value) > 4
            ) {
                $value = substr($value, 0, -4) . '...';
            }

            $align = 'L';

            if ($column === 0 || $column === 6) {
                $align = 'C';
            } elseif ($column === 5) {
                $align = 'R';
            }

            if (
                $column === 2 &&
                $row['type'] === 'pemasukan'
            ) {
                $pdf->SetTextColor(45, 135, 85);

            } elseif (
                $column === 2 &&
                $row['type'] === 'pengeluaran'
            ) {
                $pdf->SetTextColor(190, 85, 85);

            } else {
                $pdf->SetTextColor(55, 55, 55);
            }

            $pdf->Cell(
                $width,
                6,
                pdfText($value),
                1,
                0,
                $align
            );
        }

        $pdf->Ln();
    }

} else {

    $pdf->SetFont('Arial', 'I', 8);

    $pdf->Cell(
        array_sum($widths),
        10,
        pdfText('Tidak ada transaksi pada periode ini.'),
        1,
        1,
        'C'
    );
}

/*
|--------------------------------------------------------------------------
| 15. RINGKASAN AKHIR
|--------------------------------------------------------------------------
*/

$pdf->Ln(4);

if ($pdf->GetY() > 183) {
    $pdf->AddPage();
}

$pdf->SetFont('Arial', 'B', 9);
$pdf->SetTextColor(35, 35, 35);

$pdf->Cell(
    0,
    6,
    pdfText('RINGKASAN AKHIR'),
    0,
    1
);

$pdf->SetFont('Arial', '', 8);

$summary = [
    ['Total Transaksi', $totalTransaksi . ' transaksi'],
    ['Total Pemasukan', pdfRupiah($totalMasuk)],
    ['Total Pengeluaran', pdfRupiah($totalKeluar)],
    ['Saldo Periode', pdfRupiah($saldo)]
];

foreach ($summary as $item) {

    $pdf->SetDrawColor(225, 225, 220);

    $pdf->Cell(
        55,
        6,
        pdfText($item[0]),
        1
    );

    $pdf->Cell(
        55,
        6,
        pdfText($item[1]),
        1,
        1
    );
}

/*
|--------------------------------------------------------------------------
| 16. DOWNLOAD PDF
|--------------------------------------------------------------------------
*/

$filename = 'laporan_keuangan_' .
    $periode . '_' .
    date('Ymd_His') . '.pdf';

$pdf->Output('D', $filename);

exit;
