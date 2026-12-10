
<?php
require_once __DIR__ . '/auth_check.php';

// Pastikan hanya admin yang dapat mengakses
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit;
}

// Hanya menerima request POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: users.php?status=invalid");
    exit;
}

// Validasi CSRF
$csrfToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['csrf_token'] ?? '';

if (
    empty($csrfToken) ||
    empty($sessionToken) ||
    !hash_equals($sessionToken, $csrfToken)
) {
    header("Location: users.php?status=csrf_error");
    exit;
}

// Validasi ID
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header("Location: users.php?status=invalid");
    exit;
}

// Ambil data user menggunakan prepared statement
$stmt = mysqli_prepare(
    $conn,
    "SELECT id, role FROM users WHERE id = ? LIMIT 1"
);

if (!$stmt) {
    error_log("Prepare user delete failed: " . mysqli_error($conn));
    header("Location: users.php?status=failed");
    exit;
}

mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$user = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);

// Pastikan akun ditemukan
if (!$user) {
    header("Location: users.php?status=not_found");
    exit;
}

// Admin tidak boleh dihapus melalui fitur ini
if ($user['role'] !== 'user') {
    header("Location: users.php?status=protected");
    exit;
}

// Periksa apakah user masih memiliki transaksi
$stmt = mysqli_prepare(
    $conn,
    "SELECT COUNT(*) AS total FROM transactions WHERE user_id = ?"
);

if (!$stmt) {
    error_log("Prepare transaction check failed: " . mysqli_error($conn));
    header("Location: users.php?status=failed");
    exit;
}

mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$transactionData = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);

if ((int) $transactionData['total'] > 0) {
    header("Location: users.php?status=has_transactions");
    exit;
}

// Hapus akun user yang tidak memiliki transaksi
$stmt = mysqli_prepare(
    $conn,
    "DELETE FROM users WHERE id = ? AND role = 'user'"
);

if (!$stmt) {
    error_log("Prepare user delete failed: " . mysqli_error($conn));
    header("Location: users.php?status=failed");
    exit;
}

mysqli_stmt_bind_param($stmt, "i", $id);
$success = mysqli_stmt_execute($stmt);

$affectedRows = mysqli_stmt_affected_rows($stmt);

mysqli_stmt_close($stmt);

if ($success && $affectedRows === 1) {
    header("Location: users.php?status=deleted");
    exit;
}

header("Location: users.php?status=failed");
exit;
