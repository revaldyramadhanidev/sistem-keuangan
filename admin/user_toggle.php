<?php
/**
 * admin/user_toggle.php
 * Mengubah status akun admin/user dengan validasi POST, CSRF,
 * prepared statement, dan perlindungan administrator aktif terakhir.
 */

require_once __DIR__ . '/auth_check.php';

// auth_check.php sudah mengelola session dan koneksi database ($conn).

function toggleRedirect(string $status): void
{
    header('Location: users.php?status=' . rawurlencode($status));
    exit;
}

// Hanya menerima POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Metode permintaan tidak diizinkan.');
}

// Pastikan sesi adalah administrator.
if (($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Akses ditolak.');
}

// Validasi CSRF dengan memastikan token berupa string.
$sessionToken = $_SESSION['csrf_token'] ?? '';
$postedToken  = $_POST['csrf_token'] ?? '';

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
    toggleRedirect('invalid_id');
}

// Cegah admin mengubah status akunnya sendiri.
$currentUserId = (int) ($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);

if ($currentUserId === (int) $id) {
    toggleRedirect('cannot_toggle_self');
}

try {
    mysqli_begin_transaction($conn);

    /*
     * Kunci baris administrator selama transaksi.
     * Ini membantu mencegah dua permintaan bersamaan menonaktifkan
     * administrator aktif terakhir.
     */
    $lockAdmins = mysqli_prepare(
        $conn,
        "SELECT id, status FROM users WHERE role = 'admin' FOR UPDATE"
    );

    if (!$lockAdmins) {
        throw new RuntimeException('Gagal mengunci data administrator.');
    }

    mysqli_stmt_execute($lockAdmins);
    $adminResult = mysqli_stmt_get_result($lockAdmins);

    $activeAdminCount = 0;

    if ($adminResult) {
        while ($adminRow = mysqli_fetch_assoc($adminResult)) {
            if ($adminRow['status'] === 'aktif') {
                $activeAdminCount++;
            }
        }
    }

    mysqli_stmt_close($lockAdmins);

    // Ambil dan kunci akun target.
    $stmt = mysqli_prepare(
        $conn,
        "SELECT id, role, status FROM users WHERE id = ? LIMIT 1 FOR UPDATE"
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
        mysqli_rollback($conn);
        toggleRedirect('account_not_found');
    }

    if (!in_array($target['role'], ['admin', 'user'], true)) {
        mysqli_rollback($conn);
        toggleRedirect('invalid_role');
    }

    $statusBaru = ($target['status'] === 'aktif') ? 'nonaktif' : 'aktif';

    // Jangan sampai administrator aktif terakhir dinonaktifkan.
    if (
        $target['role'] === 'admin' &&
        $target['status'] === 'aktif' &&
        $activeAdminCount <= 1
    ) {
        mysqli_rollback($conn);
        toggleRedirect('last_active_admin');
    }

    $update = mysqli_prepare(
        $conn,
        "UPDATE users SET status = ? WHERE id = ? LIMIT 1"
    );

    if (!$update) {
        throw new RuntimeException('Gagal menyiapkan perubahan status.');
    }

    mysqli_stmt_bind_param($update, 'si', $statusBaru, $id);
    mysqli_stmt_execute($update);
    $affected = mysqli_stmt_affected_rows($update);
    mysqli_stmt_close($update);

    if ($affected !== 1) {
        throw new RuntimeException('Status akun tidak berhasil diperbarui.');
    }

    mysqli_commit($conn);

    toggleRedirect($statusBaru === 'aktif' ? 'account_activated' : 'account_deactivated');

} catch (Throwable $e) {
    mysqli_rollback($conn);
    error_log('User Toggle Error: ' . $e->getMessage());
    toggleRedirect('toggle_failed');
}
