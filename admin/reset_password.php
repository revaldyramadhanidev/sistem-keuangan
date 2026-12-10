<?php
/**
 * admin/reset_password.php
 * Reset password akun admin/user ke password sementara acak.
 * Password sementara ditampilkan satu kali melalui session flash.
 */
require_once __DIR__ . '/auth_check.php';

// auth_check.php sudah mengelola session dan koneksi database ($conn).

function resetRedirect(string $status): void
{
    header('Location: users.php?status=' . rawurlencode($status));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Metode permintaan tidak diizinkan.');
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Akses ditolak.');
}

// Validasi CSRF token.
$sessionToken = $_SESSION['csrf_token'] ?? '';
$postedToken = $_POST['csrf_token'] ?? '';

if (
    !is_string($sessionToken) ||
    $sessionToken === '' ||
    !is_string($postedToken) ||
    !hash_equals($sessionToken, $postedToken)
) {
    http_response_code(403);
    exit('Token keamanan tidak valid. Muat ulang halaman lalu coba lagi.');
}

// Validasi ID akun.
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    resetRedirect('invalid_id');
}

// Jangan izinkan admin mereset password akunnya sendiri lewat fitur ini.
$currentUserId = (int) ($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);

if ($currentUserId === (int) $id) {
    resetRedirect('cannot_reset_self');
}

try {
    // Pastikan akun target memang ada dan memiliki role yang didukung.
    $stmt = mysqli_prepare(
        $conn,
        "SELECT id, name, role FROM users WHERE id = ? LIMIT 1"
    );

    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan pemeriksaan akun.');
    }

    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $target = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($stmt);

    if (!$target) {
        resetRedirect('account_not_found');
    }

    if (!in_array($target['role'], ['admin', 'user'], true)) {
        resetRedirect('invalid_role');
    }

    // Buat password sementara acak yang sulit ditebak.
    // 12 byte menghasilkan 16 karakter Base64 URL-safe.
    $temporaryPassword = rtrim(
        strtr(base64_encode(random_bytes(12)), '+/', '-_'),
        '='
    );

    $passwordHash = password_hash($temporaryPassword, PASSWORD_DEFAULT);

    if ($passwordHash === false) {
        throw new RuntimeException('Gagal membuat hash password.');
    }

    $stmt = mysqli_prepare(
        $conn,
        "UPDATE users SET password = ? WHERE id = ? LIMIT 1"
    );

    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan perubahan password.');
    }

    mysqli_stmt_bind_param($stmt, 'si', $passwordHash, $id);
    mysqli_stmt_execute($stmt);
    $updated = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);

    // affected_rows bisa 0 jika nilai hash kebetulan sama; akun tetap ditemukan.
    if ($updated < 0) {
        throw new RuntimeException('Password gagal diperbarui.');
    }

    // Simpan untuk ditampilkan sekali di halaman users.php.
    $_SESSION['reset_password_flash'] = [
        'name' => (string) $target['name'],
        'password' => $temporaryPassword,
    ];

    // Rotasi token setelah aksi berhasil.
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    resetRedirect('password_reset');

} catch (Throwable $e) {
    error_log('Reset Password Error: ' . $e->getMessage());
    resetRedirect('reset_failed');
}
