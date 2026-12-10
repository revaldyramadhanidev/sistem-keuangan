
<?php
/*
|--------------------------------------------------------------------------
| 1. AUTHENTICATION
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../assets/fpdf/fpdf.php';

// Pastikan hanya User yang dapat mengakses file ini.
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
| 2. AMBIL FILTER LAPORAN
|--------------------------------------------------------------------------
*/

// Samakan parameter dengan laporan.php.
$periode = $_GET['periode'] ?? 'bulanan';
$bulan   = isset($_GET['bulan']) ? (int) $_GET['bulan'] : (int) date('m');
$tahun   = isset($_GET['tahun']) ? (int) $_GET['tahun'] : (int) date('Y');

$periodeValid = ['harian', 'mingguan', 'bulanan', 'tahunan'];

if (!in_array($periode, $periodeValid, true)) {
    $periode = 'bulanan';
}

if ($bulan < 1 || $bulan > 12) {
    $bulan = (int) date('m');
}

if ($tahun < 2020 || $tahun > (int) date('Y')) {
    $tahun = (int) date('Y');
}

/*
|--------------------------------------------------------------------------
| 3. TENTUKAN KONDISI PERIODE
|--------------------------------------------------------------------------
*/

$wherePeriode = '';
$periodeLabel = '';

switch ($periode) {

    case 'harian':
        $wherePeriode = " AND DATE(transaction_date) = CURDATE()";
        $periodeLabel = 'Harian - ' . date('d-m-Y');
        break;

    case 'mingguan':
        $wherePeriode = " AND transaction_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
                          AND transaction_date <= NOW()";
        $periodeLabel = 'Mingguan';
        break;

    case 'bulanan':
        $wherePeriode = " AND MONTH(transaction_date) = {$bulan}
                          AND YEAR(transaction_date) = {$tahun}";
        $periodeLabel = 'Bulanan - ' . date('F', mktime(0, 0, 0, $bulan, 1)) . ' ' . $tahun;
        break;

    case 'tahunan':
        $wherePeriode = " AND YEAR(transaction_date) = {$tahun}";
        $periodeLabel = 'Tahunan - ' . $tahun;
        break;
}

/*
|--------------------------------------------------------------------------
| 4. AMBIL RINGKASAN KEUANGAN
|--------------------------------------------------------------------------
*/

$pemasukan = 0;
$pengeluaran = 0;

$sqlPemasukan = "
    SELECT COALESCE(SUM(amount), 0) AS total
    FROM transactions
    WHERE user_id = ?
    AND type = 'pemasukan'
    {$wherePeriode}
";

$stmt = mysqli_prepare($conn, $sqlPemasukan);

if (!$stmt) {
    error_log('Export PDF: Gagal menyiapkan query pemasukan.');
    exit('Gagal membuat laporan PDF.');
}

mysqli_stmt_bind_param($stmt, 'i', $user_id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$row = mysqli_fetch_assoc($result);

$pemasukan = (float) ($row['total'] ?? 0);

mysqli_stmt_close($stmt);


$sqlPengeluaran = "
    SELECT COALESCE(SUM(amount), 0) AS total
    FROM transactions
    WHERE user_id = ?
    AND type = 'pengeluaran'
    {$wherePeriode}
";

$stmt = mysqli_prepare($conn, $sqlPengeluaran);

if (!$stmt) {
    error_log('Export PDF: Gagal menyiapkan query pengeluaran.');
    exit('Gagal membuat laporan PDF.');
}

mysqli_stmt_bind_param($stmt, 'i', $user_id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$row = mysqli_fetch_assoc($result);

$pengeluaran = (float) ($row['total'] ?? 0);

mysqli_stmt_close($stmt);

$saldo = $pemasukan - $pengeluaran;

/*
|--------------------------------------------------------------------------
| 5. AMBIL DETAIL TRANSAKSI
|--------------------------------------------------------------------------
*/

$sqlTransaksi = "
    SELECT
        t.transaction_date,
        t.type,
        t.amount,
        t.description,
        c.name AS kategori
    FROM transactions t
    LEFT JOIN categories c ON t.category_id = c.id
    WHERE t.user_id = ?
    {$wherePeriode}
    ORDER BY t.transaction_date DESC, t.id DESC
";

$stmt = mysqli_prepare($conn, $sqlTransaksi);

if (!$stmt) {
    error_log('Export PDF: Gagal menyiapkan query transaksi.');
    exit('Gagal membuat laporan PDF.');
}

mysqli_stmt_bind_param($stmt, 'i', $user_id);
mysqli_stmt_execute($stmt);

$resultTransaksi = mysqli_stmt_get_result($stmt);

$transaksi = [];

while ($row = mysqli_fetch_assoc($resultTransaksi)) {
    $transaksi[] = $row;
}

mysqli_stmt_close($stmt);

/*
|--------------------------------------------------------------------------
| 6. HELPER PDF
|--------------------------------------------------------------------------
*/

// Konversi UTF-8 agar karakter Indonesia terbaca oleh FPDF.
function pdfText($text): string
{
    $text = (string) ($text ?? '');

    if (function_exists('iconv')) {
        $converted = iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $text);

        if ($converted !== false) {
            return $converted;
        }
    }

    return utf8_decode($text);
}

// Format rupiah.
function pdfRupiah($amount): string
{
    return 'Rp ' . number_format((float) $amount, 0, ',', '.');
}

/*
|--------------------------------------------------------------------------
| 7. CLASS PDF
|--------------------------------------------------------------------------
*/

class LaporanPDF extends FPDF
{
    public function Header()
    {
        // Garis aksen atas.
        $this->SetFillColor(20, 20, 20);
        $this->Rect(0, 0, 210, 4, 'F');

        $this->SetY(12);

        $this->SetFont('Arial', 'B', 16);
        $this->SetTextColor(25, 25, 25);

        $this->Cell(
            0,
            9,
            pdfText('SISTEM KEUANGAN'),
            0,
            1,
            'C'
        );

        $this->SetFont('Arial', '', 9);
        $this->SetTextColor(130, 130, 130);

        $this->Cell(
            0,
            5,
            pdfText('Laporan Keuangan Pengguna'),
            0,
            1,
            'C'
        );

        $this->Ln(5);

        $this->SetDrawColor(218, 190, 105);
        $this->SetLineWidth(0.8);
        $this->Line(10, $this->GetY(), 200, $this->GetY());

        $this->Ln(7);
    }

    public function Footer()
    {
        $this->SetY(-17);

        $this->SetDrawColor(225, 225, 225);
        $this->Line(10, $this->GetY(), 200, $this->GetY());

        $this->Ln(3);

        $this->SetFont('Arial', '', 8);
        $this->SetTextColor(130, 130, 130);

        $this->Cell(
            95,
            7,
            pdfText('Sistem Pelaporan Keuangan'),
            0,
            0,
            'L'
        );

        $this->Cell(
            95,
            7,
            pdfText('Halaman ' . $this->PageNo() . ' / {nb}'),
            0,
            0,
            'R'
        );
    }

    // Membuat baris tabel dengan tinggi otomatis.
    public function Row($data, $widths, $alignments = [])
    {
        $nb = 0;

        for ($i = 0; $i < count($data); $i++) {
            $nb = max(
                $nb,
                $this->NbLines($widths[$i], $data[$i])
            );
        }

        $height = 6 * $nb;

        // Pindah halaman jika ruang tidak mencukupi.
        if ($this->GetY() + $height > $this->PageBreakTrigger) {
            $this->AddPage();
            $this->TableHeader();
        }

        for ($i = 0; $i < count($data); $i++) {
            $width = $widths[$i];
            $alignment = $alignments[$i] ?? 'L';

            $x = $this->GetX();
            $y = $this->GetY();

            $this->Rect($x, $y, $width, $height);

            $this->MultiCell(
                $width,
                6,
                $data[$i],
                0,
                $alignment
            );

            $this->SetXY($x + $width, $y);
        }

        $this->Ln($height);
    }

    // Menghitung jumlah baris yang diperlukan MultiCell.
    public function NbLines($width, $text)
    {
        $cw = &$this->CurrentFont['cw'];

        if ($width == 0) {
            $width = $this->w - $this->rMargin - $this->x;
        }

        $wmax = ($width - 2 * $this->cMargin)
            * 1000 / $this->FontSize;

        $text = str_replace("\r", '', $text);

        $nb = strlen($text);

        if ($nb > 0 && $text[$nb - 1] == "\n") {
            $nb--;
        }

        $sep = -1;
        $i = 0;
        $j = 0;
        $length = 0;
        $lines = 1;

        while ($i < $nb) {
            $character = $text[$i];

            if ($character == "\n") {
                $i++;
                $sep = -1;
                $j = $i;
                $length = 0;
                $lines++;
                continue;
            }

            if ($character == ' ') {
                $sep = $i;
            }

            $length += $cw[$character] ?? 0;

            if ($length > $wmax) {
                if ($sep == -1) {
                    if ($i == $j) {
                        $i++;
                    }
                } else {
                    $i = $sep + 1;
                }

                $sep = -1;
                $j = $i;
                $length = 0;
                $lines++;
            } else {
                $i++;
            }
        }

        return $lines;
    }

    public function TableHeader()
    {
        $this->SetFont('Arial', 'B', 8);
        $this->SetFillColor(245, 244, 239);
        $this->SetTextColor(75, 75, 75);
        $this->SetDrawColor(220, 220, 220);

        $headers = [
            'Tanggal',
            'Jenis',
            'Kategori',
            'Nominal',
            'Keterangan'
        ];

        $widths = [27, 30, 35, 38, 60];

        foreach ($headers as $index => $header) {
            $this->Cell(
                $widths[$index],
                9,
                pdfText($header),
                1,
                0,
                'C',
                true
            );
        }

        $this->Ln();
    }
}

/*
|--------------------------------------------------------------------------
| 8. MEMBUAT DOKUMEN PDF
|--------------------------------------------------------------------------
*/

$pdf = new LaporanPDF('P', 'mm', 'A4');

$pdf->AliasNbPages();
$pdf->SetMargins(10, 10, 10);
$pdf->SetAutoPageBreak(true, 22);

$pdf->AddPage();

/*
|--------------------------------------------------------------------------
| 9. INFORMASI LAPORAN
|--------------------------------------------------------------------------
*/

$pdf->SetFont('Arial', 'B', 11);
$pdf->SetTextColor(35, 35, 35);

$pdf->Cell(
    0,
    7,
    pdfText('RINGKASAN LAPORAN'),
    0,
    1
);

$pdf->SetFont('Arial', '', 9);
$pdf->SetTextColor(110, 110, 110);

$pdf->Cell(
    30,
    7,
    pdfText('Periode'),
    0,
    0
);

$pdf->SetFont('Arial', 'B', 9);
$pdf->SetTextColor(55, 55, 55);

$pdf->Cell(
    0,
    7,
    pdfText(': ' . $periodeLabel),
    0,
    1
);

$pdf->SetFont('Arial', '', 9);
$pdf->SetTextColor(110, 110, 110);

$pdf->Cell(
    30,
    7,
    pdfText('Tanggal Cetak'),
    0,
    0
);

$pdf->SetFont('Arial', 'B', 9);
$pdf->SetTextColor(55, 55, 55);

$pdf->Cell(
    0,
    7,
    pdfText(': ' . date('d-m-Y H:i')),
    0,
    1
);

$pdf->Ln(5);

/*
|--------------------------------------------------------------------------
| 10. KARTU RINGKASAN KEUANGAN
|--------------------------------------------------------------------------
*/

$summaryY = $pdf->GetY();

$cardWidth = 61;
$cardHeight = 25;
$gap = 3;

$summaryCards = [
    [
        'title' => 'TOTAL PEMASUKAN',
        'amount' => pdfRupiah($pemasukan),
        'color' => [35, 135, 91]
    ],
    [
        'title' => 'TOTAL PENGELUARAN',
        'amount' => pdfRupiah($pengeluaran),
        'color' => [205, 65, 75]
    ],
    [
        'title' => 'SALDO BERSIH',
        'amount' => pdfRupiah($saldo),
        'color' => [35, 35, 35]
    ]
];

foreach ($summaryCards as $index => $card) {

    $x = 10 + ($index * ($cardWidth + $gap));

    $pdf->SetFillColor(
        $card['color'][0],
        $card['color'][1],
        $card['color'][2]
    );

    $pdf->Rect(
    $x,
    $summaryY,
    $cardWidth,
    $cardHeight,
    'F'
);

    $pdf->SetXY($x + 3, $summaryY + 4);

    $pdf->SetFont('Arial', 'B', 7);
    $pdf->SetTextColor(255, 255, 255);

    $pdf->Cell(
        $cardWidth - 6,
        5,
        pdfText($card['title']),
        0,
        1
    );

    $pdf->SetX($x + 3);

    $pdf->SetFont('Arial', 'B', 9);

    $pdf->Cell(
        $cardWidth - 6,
        7,
        pdfText($card['amount']),
        0,
        0
    );
}

$pdf->SetY($summaryY + $cardHeight + 10);

/*
|--------------------------------------------------------------------------
| 11. TABEL DETAIL TRANSAKSI
|--------------------------------------------------------------------------
*/

$pdf->SetFont('Arial', 'B', 11);
$pdf->SetTextColor(35, 35, 35);

$pdf->Cell(
    0,
    8,
    pdfText('DETAIL TRANSAKSI'),
    0,
    1
);

$pdf->Ln(2);

$pdf->TableHeader();

$widths = [27, 30, 35, 38, 60];

$pdf->SetFont('Arial', '', 8);
$pdf->SetTextColor(65, 65, 65);
$pdf->SetDrawColor(225, 225, 225);

if (count($transaksi) === 0) {

    $pdf->Cell(
        190,
        12,
        pdfText('Tidak ada transaksi pada periode ini.'),
        1,
        1,
        'C'
    );

} else {

    foreach ($transaksi as $index => $t) {

        $isIncome = $t['type'] === 'pemasukan';

        $jenis = $isIncome
            ? 'Pemasukan'
            : 'Pengeluaran';

        $kategori = $t['kategori'] ?? '-';

        $nominal = pdfRupiah($t['amount']);

        $keterangan = trim($t['description'] ?? '');

        if ($keterangan === '') {
            $keterangan = '-';
        }

        // Warna baris selang-seling.
        if ($index % 2 === 0) {
            $pdf->SetFillColor(250, 249, 246);
        } else {
            $pdf->SetFillColor(255, 255, 255);
        }

        // Pastikan baris tidak terpotong ketika pindah halaman.
        $pdf->SetFont('Arial', '', 8);

        $pdf->Row(
            [
                pdfText(date('d-m-Y', strtotime($t['transaction_date']))),
                pdfText($jenis),
                pdfText($kategori),
                pdfText($nominal),
                pdfText($keterangan)
            ],
            $widths,
            ['C', 'C', 'L', 'R', 'L']
        );
    }
}

/*
|--------------------------------------------------------------------------
| 12. INFORMASI PENUTUP
|--------------------------------------------------------------------------
*/

$pdf->Ln(7);

$pdf->SetFont('Arial', 'I', 8);
$pdf->SetTextColor(130, 130, 130);

$pdf->MultiCell(
    0,
    5,
    pdfText(
        'Dokumen ini dibuat secara otomatis melalui Sistem Pelaporan Keuangan. ' .
        'Pastikan data transaksi telah sesuai dengan catatan akun kamu.'
    ),
    0,
    'L'
);

/*
|--------------------------------------------------------------------------
| 13. OUTPUT PDF
|--------------------------------------------------------------------------
*/

$namaFile = 'Laporan_Keuangan_' . $periode . '_' . date('Ymd_His') . '.pdf';

$pdf->Output('D', $namaFile);
exit;
