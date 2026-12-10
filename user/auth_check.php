
<?php
/*
|--------------------------------------------------------------------------
| 1. SESSION
|--------------------------------------------------------------------------
*/

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| 2. DATABASE CONNECTION
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../config/database.php';

/*
|--------------------------------------------------------------------------
| 3. CEK LOGIN
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION['user_id']) ||
    empty($_SESSION['user_id'])
) {
    header("Location: ../auth/login.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| 4. VALIDASI ROLE
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'user'
) {
    header("Location: ../auth/login.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| 5. AMBIL USER ID
|--------------------------------------------------------------------------
*/

$user_id = (int) $_SESSION['user_id'];

if ($user_id <= 0) {
    session_unset();
    session_destroy();

    header("Location: ../auth/login.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| 6. CEK STATUS USER
|--------------------------------------------------------------------------
*/

$stmt = mysqli_prepare(
    $conn,
    "SELECT id, status
     FROM users
     WHERE id = ?
     LIMIT 1"
);

if (!$stmt) {
    error_log('User Auth: Gagal menyiapkan query pengecekan user.');

    http_response_code(500);
    exit('Terjadi kesalahan pada sistem. Silakan coba kembali.');
}

mysqli_stmt_bind_param($stmt, 'i', $user_id);

if (!mysqli_stmt_execute($stmt)) {

    error_log('User Auth: ' . mysqli_stmt_error($stmt));

    mysqli_stmt_close($stmt);

    http_response_code(500);
    exit('Terjadi kesalahan saat memeriksa akun.');

}

$result = mysqli_stmt_get_result($stmt);

$user = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);

/*
|--------------------------------------------------------------------------
| 7. TANGANI USER TIDAK ADA / NONAKTIF
|--------------------------------------------------------------------------
*/

if (!$user || $user['status'] !== 'aktif') {

    session_unset();
    session_destroy();

    header("Location: ../auth/login.php?blocked=1");
    exit;

}

/*
|--------------------------------------------------------------------------
| 8. AUTENTIKASI BERHASIL
|--------------------------------------------------------------------------
*/

// Variabel $conn dan $user_id tersedia
// untuk digunakan oleh halaman User.
