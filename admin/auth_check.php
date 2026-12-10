<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../auth/login.php'); exit;
}

$userId = (int) $_SESSION['user_id'];
$stmt = mysqli_prepare($conn, "SELECT role, status FROM users WHERE id = ? LIMIT 1");
if (!$stmt) { http_response_code(500); exit('Terjadi kesalahan sistem.'); }
mysqli_stmt_bind_param($stmt, 'i', $userId);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$user = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$user || $user['role'] !== 'admin' || $user['status'] !== 'aktif') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    header('Location: ../auth/login.php'); exit;
}
$_SESSION['role'] = 'admin';
