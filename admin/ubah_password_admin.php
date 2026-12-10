
<?php
require_once __DIR__ . '/auth_check.php';

// Pastikan hanya menerima POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: pengaturan_admin.php");
    exit;
}

// Validasi CSRF
if (
    !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    die("Permintaan tidak valid. Silakan muat ulang halaman.");
}

// Ambil input
$passwordLama = $_POST['password_lama'] ?? '';
$passwordBaru = $_POST['password_baru'] ?? '';
$konfirmasi = $_POST['konfirmasi_password'] ?? '';
$adminId = (int) $_SESSION['user_id'];

// Validasi input kosong
if (
    $passwordLama === '' ||
    $passwordBaru === '' ||
    $konfirmasi === ''
) {
    header("Location: pengaturan_admin.php?status=empty");
    exit;
}

// Validasi kecocokan password
if ($passwordBaru !== $konfirmasi) {
    header("Location: pengaturan_admin.php?status=password_mismatch");
    exit;
}

// Minimal 12 karakter
if (strlen($passwordBaru) < 12) {
    header("Location: pengaturan_admin.php?status=password_weak");
    exit;
}

// Ambil password admin dengan prepared statement
$stmt = mysqli_prepare(
    $conn,
    "SELECT password FROM users WHERE id = ? AND role = 'admin' LIMIT 1"
);

mysqli_stmt_bind_param($stmt, "i", $adminId);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$admin = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

// Pastikan akun ditemukan
if (!$admin) {
    die("Akun admin tidak ditemukan.");
}

// Verifikasi password lama
if (!password_verify($passwordLama, $admin['password'])) {
    header("Location: pengaturan_admin.php?status=wrong_old_password");
    exit;
}

// Hash password baru
$passwordHash = password_hash($passwordBaru, PASSWORD_DEFAULT);

// Update password
$stmt = mysqli_prepare(
    $conn,
    "UPDATE users SET password = ? WHERE id = ? AND role = 'admin'"
);

mysqli_stmt_bind_param($stmt, "si", $passwordHash, $adminId);
$success = mysqli_stmt_execute($stmt);
mysqli_stmt_close($stmt);

if (!$success) {
    header("Location: pengaturan_admin.php?status=update_failed");
    exit;
}

// Regenerasi token CSRF
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

// Logout setelah password berhasil diganti
session_unset();
session_destroy();

header("Location: ../auth/login.php?status=password_changed");
exit;
