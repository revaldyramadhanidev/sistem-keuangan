
<?php
/*
|--------------------------------------------------------------------------
| 1. AUTHENTICATION
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/auth_check.php';

/*
|--------------------------------------------------------------------------
| 2. RESPONSE HEADER
|--------------------------------------------------------------------------
*/

header('Content-Type: text/html; charset=UTF-8');

/*
|--------------------------------------------------------------------------
| 3. VALIDASI JENIS TRANSAKSI
|--------------------------------------------------------------------------
*/

$type = $_GET['type'] ?? '';

$allowedTypes = [
    'pemasukan',
    'pengeluaran'
];

if (
    !is_string($type) ||
    !in_array($type, $allowedTypes, true)
) {
    echo '<option value="">Pilih jenis transaksi terlebih dahulu</option>';
    exit;
}

/*
|--------------------------------------------------------------------------
| 4. AMBIL KATEGORI DENGAN PREPARED STATEMENT
|--------------------------------------------------------------------------
*/

$stmt = mysqli_prepare(
    $conn,
    "SELECT id, name
     FROM categories
     WHERE type = ?
     ORDER BY name ASC"
);

if (!$stmt) {

    error_log('Get Kategori: Gagal menyiapkan query kategori.');

    http_response_code(500);

    echo '<option value="">Gagal memuat kategori</option>';
    exit;
}

/*
|--------------------------------------------------------------------------
| 5. EKSEKUSI QUERY
|--------------------------------------------------------------------------
*/

mysqli_stmt_bind_param($stmt, 's', $type);

if (!mysqli_stmt_execute($stmt)) {

    error_log('Get Kategori: ' . mysqli_stmt_error($stmt));

    mysqli_stmt_close($stmt);

    http_response_code(500);

    echo '<option value="">Gagal memuat kategori</option>';
    exit;
}

/*
|--------------------------------------------------------------------------
| 6. AMBIL HASIL QUERY
|--------------------------------------------------------------------------
*/

$result = mysqli_stmt_get_result($stmt);

if (!$result) {

    error_log('Get Kategori: Gagal mengambil hasil query.');

    mysqli_stmt_close($stmt);

    http_response_code(500);

    echo '<option value="">Gagal memuat kategori</option>';
    exit;
}

/*
|--------------------------------------------------------------------------
| 7. TAMPILKAN KATEGORI
|--------------------------------------------------------------------------
*/

echo '<option value="">-- Pilih Kategori --</option>';

if (mysqli_num_rows($result) > 0) {

    while ($kategori = mysqli_fetch_assoc($result)) {

        $kategoriId = (int) $kategori['id'];

        $namaKategori = htmlspecialchars(
            (string) $kategori['name'],
            ENT_QUOTES,
            'UTF-8'
        );

        echo '<option value="' . $kategoriId . '">';
        echo $namaKategori;
        echo '</option>';
    }

} else {

    echo '<option value="" disabled>';
    echo 'Belum ada kategori tersedia';
    echo '</option>';
}

/*
|--------------------------------------------------------------------------
| 8. TUTUP STATEMENT
|--------------------------------------------------------------------------
*/

mysqli_stmt_close($stmt);

