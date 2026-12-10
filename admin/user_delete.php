
<?php
/**
 * admin/user_delete.php
 * Penghapusan akun dengan verifikasi password admin.
 * Riwayat transaksi tidak boleh ikut terhapus.
 */

require_once __DIR__ . '/auth_check.php';

function redirectUsers(string $status): void
{
    header('Location: users.php?status=' . rawurlencode($status));
    exit;
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

if (($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Akses ditolak.');
}

$currentUserId = (int) ($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);

if ($currentUserId <= 0) {
    redirectUsers('invalid_session');
}

// Pastikan CSRF tersedia
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Ambil ID target
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
} else {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Metode tidak diizinkan.');
}

if (!$id || $id < 1) {
    redirectUsers('invalid_id');
}

if ($currentUserId === (int) $id) {
    redirectUsers('cannot_delete_self');
}

try {
    // Ambil akun yang akan dihapus
    $stmt = mysqli_prepare(
        $conn,
        "SELECT id, name, email, role, status
         FROM users
         WHERE id = ?
         LIMIT 1"
    );

    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan query akun.');
    }

    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $target = $result ? mysqli_fetch_assoc($result) : null;

    mysqli_stmt_close($stmt);

    if (!$target) {
        redirectUsers('account_not_found');
    }

    if (!in_array($target['role'], ['admin', 'user'], true)) {
        redirectUsers('invalid_role');
    }

    // ==========================================
    // PROSES PENGHAPUSAN
    // ==========================================

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        // Validasi CSRF
        $sessionToken = $_SESSION['csrf_token'] ?? '';
        $postedToken = $_POST['csrf_token'] ?? '';

        if (
            !is_string($sessionToken) ||
            $sessionToken === '' ||
            !is_string($postedToken) ||
            !hash_equals($sessionToken, $postedToken)
        ) {
            redirectUsers('csrf_error');
        }

        // Password admin wajib diisi
        $adminPassword = $_POST['admin_password'] ?? '';

        if (!is_string($adminPassword) || $adminPassword === '') {
            redirectUsers('password_required');
        }

        // Ambil password hash admin yang sedang login
        $stmt = mysqli_prepare(
            $conn,
            "SELECT password, role, status
             FROM users
             WHERE id = ?
             LIMIT 1"
        );

        if (!$stmt) {
            throw new RuntimeException('Gagal memeriksa password admin.');
        }

        mysqli_stmt_bind_param($stmt, 'i', $currentUserId);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $currentAdmin = $result ? mysqli_fetch_assoc($result) : null;

        mysqli_stmt_close($stmt);

        if (
            !$currentAdmin ||
            $currentAdmin['role'] !== 'admin' ||
            $currentAdmin['status'] !== 'aktif'
        ) {
            redirectUsers('invalid_session');
        }

        // Verifikasi password menggunakan hash database
        if (!password_verify($adminPassword, $currentAdmin['password'])) {
            redirectUsers('wrong_password');
        }

        // ==========================================
        // MULAI TRANSAKSI DATABASE
        // ==========================================

        mysqli_begin_transaction($conn);

        try {
            // Kunci akun target selama pemeriksaan
            $stmt = mysqli_prepare(
                $conn,
                "SELECT id, role, status
                 FROM users
                 WHERE id = ?
                 FOR UPDATE"
            );

            if (!$stmt) {
                throw new RuntimeException('Gagal mengunci akun target.');
            }

            mysqli_stmt_bind_param($stmt, 'i', $id);
            mysqli_stmt_execute($stmt);

            $result = mysqli_stmt_get_result($stmt);
            $lockedTarget = $result ? mysqli_fetch_assoc($result) : null;

            mysqli_stmt_close($stmt);

            if (!$lockedTarget) {
                throw new RuntimeException('Akun target tidak ditemukan.');
            }

            // Pastikan role belum berubah
            if (!in_array($lockedTarget['role'], ['admin', 'user'], true)) {
                throw new RuntimeException('Role akun tidak valid.');
            }

            // Cek admin aktif terakhir
            if (
                $lockedTarget['role'] === 'admin' &&
                $lockedTarget['status'] === 'aktif'
            ) {
                $stmt = mysqli_prepare(
                    $conn,
                    "SELECT COUNT(*) AS total
                     FROM users
                     WHERE role = 'admin'
                     AND status = 'aktif'"
                );

                if (!$stmt) {
                    throw new RuntimeException('Gagal memeriksa admin aktif.');
                }

                mysqli_stmt_execute($stmt);
                $result = mysqli_stmt_get_result($stmt);
                $countRow = mysqli_fetch_assoc($result);

                mysqli_stmt_close($stmt);

                if ((int) $countRow['total'] <= 1) {
                    throw new RuntimeException('last_active_admin');
                }
            }

            // Pastikan tidak ada riwayat transaksi
            $stmt = mysqli_prepare(
                $conn,
                "SELECT COUNT(*) AS total
                 FROM transactions
                 WHERE user_id = ?"
            );

            if (!$stmt) {
                throw new RuntimeException('Gagal memeriksa transaksi.');
            }

            mysqli_stmt_bind_param($stmt, 'i', $id);
            mysqli_stmt_execute($stmt);

            $result = mysqli_stmt_get_result($stmt);
            $transactionRow = mysqli_fetch_assoc($result);

            mysqli_stmt_close($stmt);

            if ((int) $transactionRow['total'] > 0) {
                throw new RuntimeException('has_transactions');
            }

            // Hapus akun target
            $stmt = mysqli_prepare(
                $conn,
                "DELETE FROM users WHERE id = ? LIMIT 1"
            );

            if (!$stmt) {
                throw new RuntimeException('Gagal menyiapkan penghapusan.');
            }

            mysqli_stmt_bind_param($stmt, 'i', $id);
            mysqli_stmt_execute($stmt);

            $deleted = mysqli_stmt_affected_rows($stmt);

            mysqli_stmt_close($stmt);

            if ($deleted !== 1) {
                throw new RuntimeException('delete_failed');
            }

            mysqli_commit($conn);

            redirectUsers('deleted');

        } catch (Throwable $e) {
            mysqli_rollback($conn);

            if ($e->getMessage() === 'last_active_admin') {
                redirectUsers('last_active_admin');
            }

            if ($e->getMessage() === 'has_transactions') {
                redirectUsers('has_transactions');
            }

            error_log('User Delete Transaction Error: ' . $e->getMessage());

            redirectUsers('delete_failed');
        }
    }

} catch (Throwable $e) {
    error_log('User Delete Error: ' . $e->getMessage());
    redirectUsers('delete_failed');
}

// ==========================================
// HALAMAN KONFIRMASI
// GET hanya menampilkan halaman, tidak menghapus.
// ==========================================
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Konfirmasi Penghapusan | Sistem Keuangan</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
          rel="stylesheet">

    <link rel="stylesheet" href="../assets/css/admin.css">

    <style>
        .delete-confirm-wrapper {
            max-width: 560px;
            margin: 55px auto;
            padding: 0 15px;
        }

        .delete-confirm-card {
            background: #fff;
            border: 1px solid #eee;
            border-radius: 14px;
            padding: 30px;
            box-shadow: 0 8px 30px rgba(0,0,0,.06);
        }

        .delete-warning-icon {
            width: 60px;
            height: 60px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            background: #fff0ef;
            color: #c04b43;
            font-size: 27px;
            margin-bottom: 20px;
        }

        .delete-account-info {
            background: #f8f8f6;
            border: 1px solid #eee;
            border-radius: 9px;
            padding: 15px;
            margin: 20px 0;
        }

        .delete-account-info small {
            color: #888;
        }

        .delete-password-input {
            height: 45px;
        }

        .btn-confirm-delete {
            background: #bd4841;
            color: #fff;
            border: none;
        }

        .btn-confirm-delete:hover {
            background: #a53630;
            color: #fff;
        }
    </style>
</head>

<body class="admin-page">

<?php require_once __DIR__ . '/../partials/header_admin.php'; ?>

<main class="dashboard-content">

    <div class="delete-confirm-wrapper">

        <div class="delete-confirm-card">

            <div class="delete-warning-icon">
                <i class="bi bi-shield-exclamation"></i>
            </div>

            <h3 class="fw-bold mb-2">Konfirmasi Penghapusan</h3>

            <p class="text-muted small">
                Tindakan ini membutuhkan verifikasi password administrator
                yang sedang login.
            </p>

            <div class="delete-account-info">
                <small>Akun yang akan dihapus</small>

                <h5 class="fw-bold mt-2 mb-1">
                    <?= e($target['name']); ?>
                </h5>

                <div class="text-muted small">
                    <?= e($target['email']); ?>
                </div>

                <div class="mt-2">
                    <span class="badge bg-secondary">
                        <?= e(strtoupper($target['role'])); ?>
                    </span>

                    <span class="badge <?= $target['status'] === 'aktif' ? 'bg-success' : 'bg-danger'; ?>">
                        <?= e(ucfirst($target['status'])); ?>
                    </span>
                </div>
            </div>

            <div class="alert alert-warning small">
                <i class="bi bi-exclamation-triangle-fill me-1"></i>
                Akun yang memiliki riwayat transaksi tidak dapat dihapus.
                Riwayat keuangan tidak akan ikut dihapus.
            </div>

            <form method="POST" action="user_delete.php">

                <input type="hidden" name="id"
                       value="<?= (int) $target['id']; ?>">

                <input type="hidden" name="csrf_token"
                       value="<?= e($_SESSION['csrf_token']); ?>">

                <div class="mb-3">
                    <label class="form-label fw-semibold">
                        Password Administrator
                    </label>

                    <input
                        type="password"
                        name="admin_password"
                        class="form-control delete-password-input"
                        placeholder="Masukkan password akun Anda"
                        autocomplete="current-password"
                        required
                        autofocus
                    >

                    <small class="text-muted">
                        Masukkan password akun admin yang sedang login.
                    </small>
                </div>

                <div class="d-flex gap-2 justify-content-end mt-4">

                    <a href="users.php"
                       class="btn btn-light border">
                        Batal
                    </a>

                    <button type="submit"
                            class="btn btn-confirm-delete px-4"
                            onclick="return confirm('Apakah Anda yakin ingin menghapus akun ini?');">
                        <i class="bi bi-trash me-1"></i>
                        Verifikasi & Hapus
                    </button>

                </div>

            </form>

        </div>

    </div>

    <?php include __DIR__ . '/../partials/footer.php'; ?>

</main>

</body>
</html>
