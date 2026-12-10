
<?php
/*
|--------------------------------------------------------------------------
| 1. AUTHENTICATION
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/auth_check.php';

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
| 2. HANYA IZINKAN POST
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: daftar_transaksi.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| 3. VALIDASI CSRF TOKEN
|--------------------------------------------------------------------------
*/

$csrfToken = $_POST['csrf_token'] ?? '';

if (
    !is_string($csrfToken) ||
    empty($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $csrfToken)
) {
    $_SESSION['error'] = 'Permintaan tidak valid. Silakan coba kembali.';
    header("Location: daftar_transaksi.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| 4. AMBIL AKSI
|--------------------------------------------------------------------------
*/

$aksi = $_POST['aksi'] ?? '';

if (!is_string($aksi)) {
    $aksi = '';
}

/*
|--------------------------------------------------------------------------
| 5. HELPER VALIDASI TANGGAL
|--------------------------------------------------------------------------
*/

function validasiTanggalTransaksi(string $tanggal): bool
{
    $date = DateTime::createFromFormat('!Y-m-d', $tanggal);
    $errors = DateTime::getLastErrors();

    return (
        $date !== false &&
        $date->format('Y-m-d') === $tanggal &&
        (
            $errors === false ||
            (
                $errors['warning_count'] === 0 &&
                $errors['error_count'] === 0
            )
        )
    );
}

/*
|--------------------------------------------------------------------------
| 6. EDIT TRANSAKSI
|--------------------------------------------------------------------------
*/

if ($aksi === 'edit') {

    /*
    |--------------------------------------------------------------------------
    | AMBIL DATA FORM
    |--------------------------------------------------------------------------
    */

    $id = filter_var(
        $_POST['id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $tanggal = $_POST['transaction_date'] ?? '';
    $type = $_POST['type'] ?? '';
    $kategori = filter_var(
        $_POST['category_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $rawAmount = $_POST['amount'] ?? '';
    $desc = $_POST['description'] ?? '';

    /*
    |--------------------------------------------------------------------------
    | VALIDASI FORMAT INPUT
    |--------------------------------------------------------------------------
    */

    if (
        !is_string($tanggal) ||
        !is_string($type) ||
        !is_string($rawAmount) ||
        !is_string($desc)
    ) {
        $_SESSION['error'] = 'Format data transaksi tidak valid.';
        header("Location: daftar_transaksi.php");
        exit;
    }

    $tanggal = trim($tanggal);
    $type = trim($type);
    $rawAmount = trim($rawAmount);
    $desc = trim($desc);

    /*
    |--------------------------------------------------------------------------
    | VALIDASI ID TRANSAKSI
    |--------------------------------------------------------------------------
    */

    if (!$id || $id <= 0) {
        $_SESSION['error'] = 'ID transaksi tidak valid.';
        header("Location: daftar_transaksi.php");
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDASI TANGGAL
    |--------------------------------------------------------------------------
    */

    if (!validasiTanggalTransaksi($tanggal)) {
        $_SESSION['error'] = 'Tanggal transaksi tidak valid.';
        header("Location: daftar_transaksi.php");
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDASI JENIS TRANSAKSI
    |--------------------------------------------------------------------------
    */

    if (!in_array($type, ['pemasukan', 'pengeluaran'], true)) {
        $_SESSION['error'] = 'Jenis transaksi tidak valid.';
        header("Location: daftar_transaksi.php");
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDASI NOMINAL
    |--------------------------------------------------------------------------
    */

    // Menghapus titik pemisah ribuan dan karakter selain angka.
    // Contoh:
    // 1000000   menjadi 1000000
    // 1.000.000 menjadi 1000000

    $amountClean = preg_replace('/[^0-9]/', '', $rawAmount);

    // Pastikan nominal bukan kosong atau hanya angka nol.
    if (
        $amountClean === '' ||
        ltrim($amountClean, '0') === ''
    ) {
        $_SESSION['error'] = 'Nominal transaksi harus lebih dari Rp 0.';
        header("Location: daftar_transaksi.php");
        exit;
    }

    /*
     * Nominal dipertahankan sebagai string angka.
     * Ini menghindari kehilangan presisi akibat konversi float.
     * MySQL akan menyimpan nilainya sesuai tipe kolom amount.
     */

    $amount = $amountClean;

    /*
    |--------------------------------------------------------------------------
    | VALIDASI KETERANGAN
    |--------------------------------------------------------------------------
    */

    if (function_exists('mb_strlen')) {
        $panjangDesc = mb_strlen($desc, 'UTF-8');
    } else {
        $panjangDesc = strlen($desc);
    }

    if ($panjangDesc > 1000) {
        $_SESSION['error'] = 'Keterangan transaksi maksimal 1000 karakter.';
        header("Location: daftar_transaksi.php");
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDASI KATEGORI
    |--------------------------------------------------------------------------
    */

    if (!$kategori || $kategori <= 0) {
        $_SESSION['error'] = 'Silakan pilih kategori transaksi.';
        header("Location: daftar_transaksi.php");
        exit;
    }

    // Pastikan kategori sesuai dengan jenis transaksi.
    $stmtKategori = mysqli_prepare(
        $conn,
        "SELECT id
         FROM categories
         WHERE id = ? AND type = ?
         LIMIT 1"
    );

    if (!$stmtKategori) {
        error_log('Edit Transaksi: Gagal menyiapkan validasi kategori.');

        $_SESSION['error'] = 'Terjadi kesalahan saat memeriksa kategori.';
        header("Location: daftar_transaksi.php");
        exit;
    }

    mysqli_stmt_bind_param(
        $stmtKategori,
        'is',
        $kategori,
        $type
    );

    if (!mysqli_stmt_execute($stmtKategori)) {

        error_log(
            'Edit Transaksi Kategori: ' . mysqli_stmt_error($stmtKategori)
        );

        mysqli_stmt_close($stmtKategori);

        $_SESSION['error'] = 'Gagal memeriksa kategori transaksi.';
        header("Location: daftar_transaksi.php");
        exit;
    }

    $resultKategori = mysqli_stmt_get_result($stmtKategori);

    if (!$resultKategori) {

        error_log('Edit Transaksi: Gagal memperoleh hasil kategori.');

        mysqli_stmt_close($stmtKategori);

        $_SESSION['error'] = 'Terjadi kesalahan saat memeriksa kategori.';
        header("Location: daftar_transaksi.php");
        exit;
    }

    $kategoriValid = mysqli_fetch_assoc($resultKategori);

    mysqli_stmt_close($stmtKategori);

    if (!$kategoriValid) {
        $_SESSION['error'] = 'Kategori tidak sesuai dengan jenis transaksi.';
        header("Location: daftar_transaksi.php");
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | CEK KEPEMILIKAN TRANSAKSI
    |--------------------------------------------------------------------------
    */

    $stmtCek = mysqli_prepare(
        $conn,
        "SELECT id
         FROM transactions
         WHERE id = ? AND user_id = ?
         LIMIT 1"
    );

    if (!$stmtCek) {
        error_log('Edit Transaksi: Gagal menyiapkan pengecekan kepemilikan.');

        $_SESSION['error'] = 'Terjadi kesalahan saat memeriksa transaksi.';
        header("Location: daftar_transaksi.php");
        exit;
    }

    mysqli_stmt_bind_param(
        $stmtCek,
        'ii',
        $id,
        $user_id
    );

    if (!mysqli_stmt_execute($stmtCek)) {

        error_log(
            'Edit Transaksi Cek: ' . mysqli_stmt_error($stmtCek)
        );

        mysqli_stmt_close($stmtCek);

        $_SESSION['error'] = 'Gagal memeriksa kepemilikan transaksi.';
        header("Location: daftar_transaksi.php");
        exit;
    }

    $resultCek = mysqli_stmt_get_result($stmtCek);

    if (!$resultCek) {

        error_log('Edit Transaksi: Gagal memperoleh hasil pengecekan transaksi.');

        mysqli_stmt_close($stmtCek);

        $_SESSION['error'] = 'Terjadi kesalahan saat memeriksa transaksi.';
        header("Location: daftar_transaksi.php");
        exit;
    }

    $transaksi = mysqli_fetch_assoc($resultCek);

    mysqli_stmt_close($stmtCek);

    if (!$transaksi) {
        $_SESSION['error'] = 'Transaksi tidak ditemukan atau akses tidak diizinkan.';
        header("Location: daftar_transaksi.php");
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | UPDATE TRANSAKSI
    |--------------------------------------------------------------------------
    */

    $stmtUpdate = mysqli_prepare(
        $conn,
        "UPDATE transactions
         SET
            transaction_date = ?,
            type = ?,
            category_id = ?,
            amount = ?,
            description = ?
         WHERE id = ? AND user_id = ?"
    );

    if (!$stmtUpdate) {
        error_log('Edit Transaksi: Gagal menyiapkan query update.');

        $_SESSION['error'] = 'Transaksi gagal diperbarui.';
        header("Location: daftar_transaksi.php");
        exit;
    }

    /*
     * Urutan parameter:
     * tanggal       = s
     * type          = s
     * kategori      = i
     * amount        = s
     * description   = s
     * id transaksi  = i
     * id user       = i
     *
     * Total: ssissii
     */

    mysqli_stmt_bind_param(
        $stmtUpdate,
        'ssissii',
        $tanggal,
        $type,
        $kategori,
        $amount,
        $desc,
        $id,
        $user_id
    );

    if (mysqli_stmt_execute($stmtUpdate)) {

        $_SESSION['success'] = 'Transaksi berhasil diperbarui.';

    } else {

        error_log(
            'Edit Transaksi: ' . mysqli_stmt_error($stmtUpdate)
        );

        $_SESSION['error'] = 'Gagal memperbarui transaksi. Silakan coba kembali.';
    }

    mysqli_stmt_close($stmtUpdate);

    header("Location: daftar_transaksi.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| 7. HAPUS TRANSAKSI
|--------------------------------------------------------------------------
*/

if ($aksi === 'hapus') {

    /*
    |--------------------------------------------------------------------------
    | VALIDASI ID
    |--------------------------------------------------------------------------
    */

    $id = filter_var(
        $_POST['id'] ?? null,
        FILTER_VALIDATE_INT
    );

    if (!$id || $id <= 0) {
        $_SESSION['error'] = 'ID transaksi tidak valid.';
        header("Location: daftar_transaksi.php");
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | DELETE TRANSAKSI
    |--------------------------------------------------------------------------
    */

    // user_id memastikan user hanya menghapus transaksi miliknya sendiri.

    $stmtDelete = mysqli_prepare(
        $conn,
        "DELETE FROM transactions
         WHERE id = ? AND user_id = ?"
    );

    if (!$stmtDelete) {
        error_log('Hapus Transaksi: Gagal menyiapkan query delete.');

        $_SESSION['error'] = 'Transaksi gagal dihapus.';
        header("Location: daftar_transaksi.php");
        exit;
    }

    mysqli_stmt_bind_param(
        $stmtDelete,
        'ii',
        $id,
        $user_id
    );

    if (mysqli_stmt_execute($stmtDelete)) {

        if (mysqli_stmt_affected_rows($stmtDelete) > 0) {

            $_SESSION['success'] = 'Transaksi berhasil dihapus.';

        } else {

            $_SESSION['error'] = 'Transaksi tidak ditemukan atau akses tidak diizinkan.';
        }

    } else {

        error_log(
            'Hapus Transaksi: ' . mysqli_stmt_error($stmtDelete)
        );

        $_SESSION['error'] = 'Gagal menghapus transaksi. Silakan coba kembali.';
    }

    mysqli_stmt_close($stmtDelete);

    header("Location: daftar_transaksi.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| 8. AKSI TIDAK DIKENAL
|--------------------------------------------------------------------------
*/

$_SESSION['error'] = 'Aksi transaksi tidak dikenal.';

header("Location: daftar_transaksi.php");
exit;
