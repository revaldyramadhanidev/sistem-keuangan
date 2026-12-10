<?php
require_once __DIR__ . '/auth_check.php';

// auth_check.php sudah mengelola session dan koneksi database ($conn).
if (($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Akses ditolak.');
}

// Endpoint penghapusan hanya menerima POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: categories.php');
    exit;
}

// Validasi CSRF.
$submittedToken = $_POST['csrf_token'] ?? '';

if (
    !is_string($submittedToken) ||
    empty($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $submittedToken)
) {
    header('Location: categories.php?status=invalid');
    exit;
}

// Validasi ID kategori.
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header('Location: categories.php?status=invalid');
    exit;
}

try {
    // Mulai transaksi agar pemeriksaan dan penghapusan berjalan berurutan.
    mysqli_begin_transaction($conn);

    // Pastikan kategori tersedia dan kunci baris selama proses.
    $categoryStmt = mysqli_prepare(
        $conn,
        "SELECT id FROM categories WHERE id = ? LIMIT 1 FOR UPDATE"
    );

    if (!$categoryStmt) {
        throw new RuntimeException('Gagal menyiapkan pemeriksaan kategori.');
    }

    mysqli_stmt_bind_param($categoryStmt, 'i', $id);
    mysqli_stmt_execute($categoryStmt);
    mysqli_stmt_store_result($categoryStmt);

    $categoryExists = mysqli_stmt_num_rows($categoryStmt) === 1;
    mysqli_stmt_close($categoryStmt);

    if (!$categoryExists) {
        mysqli_rollback($conn);
        header('Location: categories.php?status=invalid');
        exit;
    }

    // Kategori tidak boleh dihapus jika masih dipakai transaksi.
    $usageStmt = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) FROM transactions WHERE category_id = ?"
    );

    if (!$usageStmt) {
        throw new RuntimeException('Gagal menyiapkan pemeriksaan transaksi.');
    }

    mysqli_stmt_bind_param($usageStmt, 'i', $id);
    mysqli_stmt_execute($usageStmt);
    mysqli_stmt_bind_result($usageStmt, $usageCount);
    mysqli_stmt_fetch($usageStmt);
    mysqli_stmt_close($usageStmt);

    if ((int) $usageCount > 0) {
        mysqli_rollback($conn);
        header('Location: categories.php?status=used');
        exit;
    }

    // Hapus kategori dengan prepared statement.
    $deleteStmt = mysqli_prepare(
        $conn,
        "DELETE FROM categories WHERE id = ?"
    );

    if (!$deleteStmt) {
        throw new RuntimeException('Gagal menyiapkan penghapusan kategori.');
    }

    mysqli_stmt_bind_param($deleteStmt, 'i', $id);
    $deleted = mysqli_stmt_execute($deleteStmt);
    $affectedRows = mysqli_stmt_affected_rows($deleteStmt);
    mysqli_stmt_close($deleteStmt);

    if (!$deleted || $affectedRows !== 1) {
        throw new RuntimeException('Penghapusan kategori tidak berhasil.');
    }

    mysqli_commit($conn);

    // Buat token baru setelah operasi berhasil.
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    header('Location: categories.php?status=deleted');
    exit;

} catch (Throwable $e) {
    mysqli_rollback($conn);
    error_log('Penghapusan kategori gagal: ' . $e->getMessage());

    header('Location: categories.php?status=failed');
    exit;
}
