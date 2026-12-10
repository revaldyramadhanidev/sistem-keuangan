
<?php
/*
|--------------------------------------------------------------------------
| 1. AUTENTIKASI DAN DATABASE
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../vendor/autoload.php';

if (
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'admin'
) {
    header("Location: ../auth/login.php");
    exit;
}

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;

/*
|--------------------------------------------------------------------------
| 2. VALIDASI PERIODE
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

/*
|--------------------------------------------------------------------------
| 3. RENTANG TANGGAL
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
| 4. AMBIL DATA TRANSAKSI
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        t.id,
        t.transaction_date,
        t.type,
        t.amount,
        t.description,
        u.name AS user_name,
        u.email AS email,
        c.name AS category_name
    FROM transactions t
    LEFT JOIN users u ON t.user_id = u.id
    LEFT JOIN categories c ON t.category_id = c.id
    WHERE t.transaction_date >= ?
      AND t.transaction_date < ?
    ORDER BY t.transaction_date ASC, t.id ASC
";

$stmt = mysqli_prepare($conn, $sql);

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

$groupExpression = $periode === 'tahunan'
    ? 'MONTH(transaction_date)'
    : 'DATE(transaction_date)';

$chartSql = "
    SELECT
        $groupExpression AS label,
        SUM(
            CASE WHEN type = 'pemasukan'
            THEN amount ELSE 0 END
        ) AS pemasukan,
        SUM(
            CASE WHEN type = 'pengeluaran'
            THEN amount ELSE 0 END
        ) AS pengeluaran
    FROM transactions
    WHERE transaction_date >= ?
      AND transaction_date < ?
    GROUP BY $groupExpression
    ORDER BY label ASC
";

$chartStmt = mysqli_prepare($conn, $chartSql);

if (!$chartStmt) {
    die('Gagal menyiapkan data grafik.');
}

mysqli_stmt_bind_param(
    $chartStmt,
    'ss',
    $tanggalMulai,
    $tanggalAkhir
);

mysqli_stmt_execute($chartStmt);

$chartResult = mysqli_stmt_get_result($chartStmt);

$chartData = [];

while ($row = mysqli_fetch_assoc($chartResult)) {

    if ($periode === 'tahunan') {
        $label = $namaBulan[(int) $row['label']];
    } else {
        $label = date('d/m/Y', strtotime($row['label']));
    }

    $chartData[] = [
        'label' => $label,
        'pemasukan' => (float) $row['pemasukan'],
        'pengeluaran' => (float) $row['pengeluaran']
    ];
}

mysqli_stmt_close($chartStmt);

/*
|--------------------------------------------------------------------------
| 6. WORKBOOK DAN WARNA
|--------------------------------------------------------------------------
*/

$spreadsheet = new Spreadsheet();

$spreadsheet->getProperties()
    ->setCreator('Sistem Keuangan')
    ->setTitle('Laporan Keuangan')
    ->setSubject('Laporan Keuangan ' . $judulPeriode)
    ->setDescription('Laporan keuangan berdasarkan periode transaksi');

$dark = '171719';
$gold = 'D5AD45';
$lightGold = 'F5F0E3';
$green = '449D6F';
$lightGreen = 'EAF5ED';
$red = 'D36767';
$lightRed = 'FAEEEE';
$gray = 'F5F5F2';
$borderColor = 'E5E5E0';

/*
|--------------------------------------------------------------------------
| 7. SHEET RINGKASAN
|--------------------------------------------------------------------------
*/

$summary = $spreadsheet->getActiveSheet();
$summary->setTitle('Ringkasan');

foreach (['A', 'B', 'C', 'D'] as $column) {
    $summary->getColumnDimension($column)->setWidth(25);
}

$summary->mergeCells('A1:D1');
$summary->setCellValue('A1', 'LAPORAN KEUANGAN');

$summary->getStyle('A1:D1')->applyFromArray([
    'font' => [
        'bold' => true,
        'size' => 20,
        'color' => ['rgb' => 'FFFFFF']
    ],
    'fill' => [
        'fillType' => Fill::FILL_SOLID,
        'startColor' => ['rgb' => $dark]
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER,
        'vertical' => Alignment::VERTICAL_CENTER
    ]
]);

$summary->getRowDimension(1)->setRowHeight(40);

$summary->mergeCells('A2:D2');
$summary->setCellValue('A2', 'Periode: ' . $judulPeriode);

$summary->getStyle('A2:D2')->applyFromArray([
    'font' => [
        'bold' => true,
        'size' => 12,
        'color' => ['rgb' => $gold]
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER
    ]
]);

$summary->mergeCells('A3:D3');
$summary->setCellValue(
    'A3',
    'Dicetak pada: ' . date('d-m-Y H:i:s')
);

$summary->getStyle('A3:D3')->applyFromArray([
    'font' => [
        'italic' => true,
        'color' => ['rgb' => '888888']
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER
    ]
]);

/* KARTU RINGKASAN */

$summary->fromArray(
    [
        [
            'TOTAL PEMASUKAN',
            'TOTAL PENGELUARAN',
            'SALDO PERIODE',
            'JUMLAH TRANSAKSI'
        ],
        [
            $totalMasuk,
            $totalKeluar,
            $saldo,
            $totalTransaksi
        ]
    ],
    null,
    'A5'
);

$summary->getStyle('A5:D5')->applyFromArray([
    'font' => [
        'bold' => true,
        'size' => 10,
        'color' => ['rgb' => 'FFFFFF']
    ],
    'fill' => [
        'fillType' => Fill::FILL_SOLID,
        'startColor' => ['rgb' => $dark]
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER,
        'vertical' => Alignment::VERTICAL_CENTER,
        'wrapText' => true
    ]
]);

$summary->getStyle('A6:D6')->applyFromArray([
    'font' => [
        'bold' => true,
        'size' => 14
    ],
    'fill' => [
        'fillType' => Fill::FILL_SOLID,
        'startColor' => ['rgb' => $lightGold]
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER,
        'vertical' => Alignment::VERTICAL_CENTER
    ],
    'borders' => [
        'allBorders' => [
            'borderStyle' => Border::BORDER_THIN,
            'color' => ['rgb' => $borderColor]
        ]
    ]
]);

$summary->getStyle('A6')->getFont()->getColor()->setRGB($green);
$summary->getStyle('B6')->getFont()->getColor()->setRGB($red);
$summary->getStyle('C6')->getFont()->getColor()->setRGB($gold);

$summary->getStyle('A6:C6')
    ->getNumberFormat()
    ->setFormatCode('"Rp" #,##0');

$summary->getRowDimension(5)->setRowHeight(30);
$summary->getRowDimension(6)->setRowHeight(40);

/* INFORMASI LAPORAN */

$summary->mergeCells('A9:D9');
$summary->setCellValue('A9', 'INFORMASI LAPORAN');

$summary->getStyle('A9:D9')->applyFromArray([
    'font' => [
        'bold' => true,
        'color' => ['rgb' => 'FFFFFF']
    ],
    'fill' => [
        'fillType' => Fill::FILL_SOLID,
        'startColor' => ['rgb' => $dark]
    ]
]);

$informasi = [
    ['Periode', $judulPeriode],
    ['Tanggal Mulai', $tanggalMulai],
    ['Tanggal Akhir', date('Y-m-d', strtotime($tanggalAkhir . ' -1 day'))],
    ['Total Transaksi', $totalTransaksi . ' transaksi'],
    ['Total Pemasukan', $totalMasuk],
    ['Total Pengeluaran', $totalKeluar],
    ['Saldo Periode', $saldo]
];

$rowNumber = 10;

foreach ($informasi as $item) {

    $summary->setCellValue('A' . $rowNumber, $item[0]);
    $summary->setCellValue('B' . $rowNumber, $item[1]);

    if (in_array($rowNumber, [14, 15, 16], true)) {
        $summary->getStyle('B' . $rowNumber)
            ->getNumberFormat()
            ->setFormatCode('"Rp" #,##0');
    }

    $rowNumber++;
}

$summary->getStyle('A10:B16')->applyFromArray([
    'borders' => [
        'allBorders' => [
            'borderStyle' => Border::BORDER_THIN,
            'color' => ['rgb' => $borderColor]
        ]
    ],
    'alignment' => [
        'vertical' => Alignment::VERTICAL_CENTER
    ]
]);

$summary->getStyle('A10:A16')->getFont()->setBold(true);

$summary->getStyle('A10:A16')->getFill()
    ->setFillType(Fill::FILL_SOLID);

$summary->getStyle('A10:A16')->getFill()
    ->getStartColor()->setRGB($gray);

$summary->freezePane('A5');

/*
|--------------------------------------------------------------------------
| 8. SHEET DATA TRANSAKSI
|--------------------------------------------------------------------------
*/

$transactionsSheet = $spreadsheet->createSheet();
$transactionsSheet->setTitle('Data Transaksi');

$transactionsSheet->mergeCells('A1:H1');
$transactionsSheet->setCellValue('A1', 'DATA TRANSAKSI KEUANGAN');

$transactionsSheet->getStyle('A1:H1')->applyFromArray([
    'font' => [
        'bold' => true,
        'size' => 16,
        'color' => ['rgb' => 'FFFFFF']
    ],
    'fill' => [
        'fillType' => Fill::FILL_SOLID,
        'startColor' => ['rgb' => $dark]
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER,
        'vertical' => Alignment::VERTICAL_CENTER
    ]
]);

$transactionsSheet->getRowDimension(1)->setRowHeight(35);

$transactionsSheet->mergeCells('A2:H2');
$transactionsSheet->setCellValue('A2', 'Periode: ' . $judulPeriode);

$headers = [
    'No.',
    'Pengguna',
    'Email',
    'Jenis',
    'Kategori',
    'Keterangan',
    'Jumlah',
    'Tanggal'
];


foreach ($headers as $index => $header) {
    $column = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index + 1);

    $transactionsSheet->setCellValue(
        $column . '4',
        $header
    );
}


$transactionsSheet->getStyle('A4:H4')->applyFromArray([
    'font' => [
        'bold' => true,
        'color' => ['rgb' => 'FFFFFF']
    ],
    'fill' => [
        'fillType' => Fill::FILL_SOLID,
        'startColor' => ['rgb' => $dark]
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER,
        'vertical' => Alignment::VERTICAL_CENTER
    ]
]);

$rowNumber = 5;

foreach ($transactions as $index => $transaction) {

    $transactionsSheet->setCellValue('A' . $rowNumber, $index + 1);
    $transactionsSheet->setCellValue('B' . $rowNumber, $transaction['user_name'] ?? '-');
    $transactionsSheet->setCellValue('C' . $rowNumber, $transaction['email'] ?? '-');
    $transactionsSheet->setCellValue('D' . $rowNumber, ucfirst($transaction['type']));
    $transactionsSheet->setCellValue('E' . $rowNumber, $transaction['category_name'] ?? '-');
    $transactionsSheet->setCellValue('F' . $rowNumber, $transaction['description'] ?? '-');
    $transactionsSheet->setCellValue('G' . $rowNumber, (float) $transaction['amount']);
    $transactionsSheet->setCellValue('H' . $rowNumber, $transaction['transaction_date']);

    if ($transaction['type'] === 'pemasukan') {
        $transactionsSheet->getStyle('D' . $rowNumber)
            ->getFont()->getColor()->setRGB($green);
    } else {
        $transactionsSheet->getStyle('D' . $rowNumber)
            ->getFont()->getColor()->setRGB($red);
    }

    if ($index % 2 === 1) {
        $transactionsSheet->getStyle('A' . $rowNumber . ':H' . $rowNumber)
            ->getFill()
            ->setFillType(Fill::FILL_SOLID);

        $transactionsSheet->getStyle('A' . $rowNumber . ':H' . $rowNumber)
            ->getFill()
            ->getStartColor()
            ->setRGB('FAFAF7');
    }

    $rowNumber++;
}

if ($totalTransaksi === 0) {
    $transactionsSheet->mergeCells('A5:H5');
    $transactionsSheet->setCellValue(
        'A5',
        'Tidak ada transaksi pada periode ini.'
    );
}

$lastRow = max(4, $rowNumber - 1);

$transactionsSheet->getStyle('A4:H' . $lastRow)->applyFromArray([
    'borders' => [
        'allBorders' => [
            'borderStyle' => Border::BORDER_THIN,
            'color' => ['rgb' => $borderColor]
        ]
    ],
    'alignment' => [
        'vertical' => Alignment::VERTICAL_CENTER
    ]
]);

if ($totalTransaksi > 0) {
    $transactionsSheet->getStyle('G5:G' . $lastRow)
        ->getNumberFormat()
        ->setFormatCode('"Rp" #,##0');
}

$transactionsSheet->getStyle('A4:H' . $lastRow)
    ->getAlignment()
    ->setWrapText(true);

$columnWidths = [
    'A' => 8,
    'B' => 25,
    'C' => 30,
    'D' => 17,
    'E' => 22,
    'F' => 35,
    'G' => 20,
    'H' => 18
];

foreach ($columnWidths as $column => $width) {
    $transactionsSheet->getColumnDimension($column)->setWidth($width);
}

$transactionsSheet->getRowDimension(4)->setRowHeight(25);
$transactionsSheet->freezePane('A5');
$transactionsSheet->setAutoFilter('A4:H' . $lastRow);

/*
|--------------------------------------------------------------------------
| 9. SHEET GRAFIK
|--------------------------------------------------------------------------
*/

$chartSheet = $spreadsheet->createSheet();
$chartSheet->setTitle('Grafik');

$chartSheet->mergeCells('A1:C1');
$chartSheet->setCellValue('A1', 'GRAFIK KEUANGAN');

$chartSheet->getStyle('A1:C1')->applyFromArray([
    'font' => [
        'bold' => true,
        'size' => 18,
        'color' => ['rgb' => 'FFFFFF']
    ],
    'fill' => [
        'fillType' => Fill::FILL_SOLID,
        'startColor' => ['rgb' => $dark]
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER,
        'vertical' => Alignment::VERTICAL_CENTER
    ]
]);

$chartSheet->getRowDimension(1)->setRowHeight(35);

$chartSheet->mergeCells('A2:C2');
$chartSheet->setCellValue('A2', 'Periode: ' . $judulPeriode);

$chartSheet->getStyle('A2:C2')->applyFromArray([
    'font' => [
        'bold' => true,
        'color' => ['rgb' => $gold]
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER
    ]
]);

$chartSheet->fromArray(
    [['Periode', 'Pemasukan', 'Pengeluaran']],
    null,
    'A4'
);

$chartSheet->getStyle('A4:C4')->applyFromArray([
    'font' => [
        'bold' => true,
        'color' => ['rgb' => 'FFFFFF']
    ],
    'fill' => [
        'fillType' => Fill::FILL_SOLID,
        'startColor' => ['rgb' => $dark]
    ],
    'alignment' => [
        'horizontal' => Alignment::HORIZONTAL_CENTER
    ]
]);

$chartRow = 5;

foreach ($chartData as $item) {

    $chartSheet->setCellValue('A' . $chartRow, $item['label']);
    $chartSheet->setCellValue('B' . $chartRow, $item['pemasukan']);
    $chartSheet->setCellValue('C' . $chartRow, $item['pengeluaran']);

    $chartRow++;
}

if (count($chartData) === 0) {
    $chartSheet->setCellValue('A5', 'Tidak ada data grafik');
    $chartSheet->setCellValue('B5', 0);
    $chartSheet->setCellValue('C5', 0);
}

$chartLastRow = max(5, $chartRow - 1);

$chartSheet->getStyle('A4:C' . $chartLastRow)->applyFromArray([
    'borders' => [
        'allBorders' => [
            'borderStyle' => Border::BORDER_THIN,
            'color' => ['rgb' => $borderColor]
        ]
    ]
]);

if (count($chartData) > 0) {
    $chartSheet->getStyle('B5:C' . $chartLastRow)
        ->getNumberFormat()
        ->setFormatCode('"Rp" #,##0');
}

$chartSheet->getColumnDimension('A')->setWidth(22);
$chartSheet->getColumnDimension('B')->setWidth(22);
$chartSheet->getColumnDimension('C')->setWidth(22);

/*
|--------------------------------------------------------------------------
| 10. DIAGRAM BATANG
|--------------------------------------------------------------------------
*/

if (count($chartData) > 0) {

    $labels = [
        new DataSeriesValues(
            DataSeriesValues::DATASERIES_TYPE_STRING,
            "'Grafik'!\$B\$4:\$C\$4",
            null,
            2
        )
    ];

    $categories = [
        new DataSeriesValues(
            DataSeriesValues::DATASERIES_TYPE_STRING,
            "'Grafik'!\$A\$5:\$A\$" . $chartLastRow,
            null,
            count($chartData)
        )
    ];

    $values = [
        new DataSeriesValues(
            DataSeriesValues::DATASERIES_TYPE_NUMBER,
            "'Grafik'!\$B\$5:\$B\$" . $chartLastRow,
            null,
            count($chartData)
        ),
        new DataSeriesValues(
            DataSeriesValues::DATASERIES_TYPE_NUMBER,
            "'Grafik'!\$C\$5:\$C\$" . $chartLastRow,
            null,
            count($chartData)
        )
    ];

    $series = new DataSeries(
        DataSeries::TYPE_BARCHART,
        DataSeries::GROUPING_CLUSTERED,
        [0, 1],
        $labels,
        $categories,
        $values
    );

    $series->setPlotDirection(DataSeries::DIRECTION_COL);

    $plotArea = new PlotArea(null, [$series]);

    $legend = new Legend(
        Legend::POSITION_BOTTOM,
        null,
        false
    );

    $title = new Title(
        'Perbandingan Pemasukan dan Pengeluaran'
    );

    $chart = new Chart(
        'grafikKeuangan',
        $title,
        $legend,
        $plotArea
    );

    $chart->setTopLeftPosition('E3');
    $chart->setBottomRightPosition('P22');

    $chartSheet->addChart($chart);
}

/*
|--------------------------------------------------------------------------
| 11. PENGATURAN HALAMAN
|--------------------------------------------------------------------------
*/

foreach ($spreadsheet->getWorksheetIterator() as $sheet) {

    $sheet->getPageSetup()
        ->setOrientation(
            \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE
        );

    $sheet->getPageSetup()->setFitToWidth(1);
    $sheet->getPageSetup()->setFitToHeight(0);

    $sheet->getPageMargins()->setTop(0.5);
    $sheet->getPageMargins()->setBottom(0.5);
    $sheet->getPageMargins()->setLeft(0.4);
    $sheet->getPageMargins()->setRight(0.4);
}

$spreadsheet->setActiveSheetIndex(0);

/*
|--------------------------------------------------------------------------
| 12. DOWNLOAD EXCEL
|--------------------------------------------------------------------------
*/

$filename = 'laporan_keuangan_' .
    $periode . '_' .
    date('Ymd_His') . '.xlsx';

$writer = new Xlsx($spreadsheet);
$writer->setIncludeCharts(true);

if (ob_get_length()) {
    ob_end_clean();
}

header(
    'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
);

header(
    'Content-Disposition: attachment; filename="' . $filename . '"'
);

header('Cache-Control: max-age=0');

$writer->save('php://output');

$spreadsheet->disconnectWorksheets();

exit;
