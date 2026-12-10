
<?php
/*
|--------------------------------------------------------------------------
| 1. AUTHENTICATION
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/helpers.php';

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
| 2. CSRF TOKEN
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/*
|--------------------------------------------------------------------------
| 3. HELPER OUTPUT
|--------------------------------------------------------------------------
*/

function daftar_transaksi_e($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

/*
|--------------------------------------------------------------------------
| 4. AMBIL DATA TRANSAKSI
|--------------------------------------------------------------------------
*/

$data = false;
$totalTransaksi = 0;

$stmt = mysqli_prepare(
    $conn,
    "SELECT
        t.id,
        t.transaction_date,
        t.type,
        t.amount,
        t.description,
        c.name AS kategori
     FROM transactions t
     LEFT JOIN categories c ON t.category_id = c.id
     WHERE t.user_id = ?
     ORDER BY t.transaction_date DESC, t.id DESC"
);

if ($stmt) {

    mysqli_stmt_bind_param($stmt, 'i', $user_id);

    if (mysqli_stmt_execute($stmt)) {

        $data = mysqli_stmt_get_result($stmt);

        if ($data !== false) {
            $totalTransaksi = mysqli_num_rows($data);
        }

    } else {

        error_log(
            'Daftar Transaksi: ' . mysqli_stmt_error($stmt)
        );

    }

    mysqli_stmt_close($stmt);

} else {

    error_log(
        'Daftar Transaksi: Gagal menyiapkan query transaksi.'
    );

}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Daftar Transaksi | Sistem Keuangan</title>

    <!-- BOOTSTRAP CSS -->

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <!-- BOOTSTRAP ICONS -->

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
        rel="stylesheet"
    >

    <!-- USER CUSTOM CSS -->

    <link
        rel="stylesheet"
        href="../assets/css/user.css"
    >

</head>

<body class="user-page">

<!-- =====================================
     USER SIDEBAR DAN TOPBAR
====================================== -->

<?php include __DIR__ . '/../partials/header_user.php'; ?>


<!-- =====================================
     MAIN CONTENT
====================================== -->

<main class="user-dashboard transaction-list-page">

    <!-- =====================================
         ALERT SUCCESS
    ====================================== -->

    <?php if (isset($_SESSION['success'])): ?>

        <div class="alert alert-success alert-dismissible fade show" role="alert">

            <i class="bi bi-check-circle-fill me-2"></i>

            <?= daftar_transaksi_e($_SESSION['success']); ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
                aria-label="Close"
            ></button>

        </div>

        <?php unset($_SESSION['success']); ?>

    <?php endif; ?>


    <!-- =====================================
         ALERT ERROR
    ====================================== -->

    <?php if (isset($_SESSION['error'])): ?>

        <div class="alert alert-danger alert-dismissible fade show" role="alert">

            <i class="bi bi-exclamation-circle-fill me-2"></i>

            <?= daftar_transaksi_e($_SESSION['error']); ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
                aria-label="Close"
            ></button>

        </div>

        <?php unset($_SESSION['error']); ?>

    <?php endif; ?>


    <!-- =====================================
         PAGE HEADING
    ====================================== -->

    <div class="transaction-page-heading">

        <div>

            <span class="dashboard-eyebrow">
                FINANCIAL MANAGEMENT
            </span>

            <h4 class="dashboard-title">
                Daftar Transaksi
            </h4>

            <p class="dashboard-description">
                Kelola dan pantau seluruh pemasukan serta pengeluaran kamu.
            </p>

        </div>

        <div class="transaction-heading-icon">
            <i class="bi bi-receipt"></i>
        </div>

    </div>


    <!-- =====================================
         TRANSACTION LIST CARD
    ====================================== -->

    <div class="card transaction-list-card">

        <div class="card-body">

            <!-- =====================================
                 TABLE HEADER
            ====================================== -->

            <div class="transaction-list-heading">

                <div>

                    <span class="section-eyebrow">
                        RIWAYAT KEUANGAN
                    </span>

                    <h5>
                        Semua Transaksi
                    </h5>

                    <p>
                        Daftar seluruh transaksi yang sudah kamu catat.
                    </p>

                </div>

                <a
                    href="transaksi.php"
                    class="btn btn-add-transaction"
                >

                    <i class="bi bi-plus-lg me-2"></i>

                    Tambah Transaksi

                </a>

            </div>


            <!-- =====================================
                 TOTAL TRANSAKSI
            ====================================== -->

            <?php if ($data !== false): ?>

                <div class="transaction-total-info">

                    <i class="bi bi-database-check me-2"></i>

                    Menampilkan

                    <strong>
                        <?= number_format($totalTransaksi, 0, ',', '.'); ?>
                    </strong>

                    transaksi milik akun kamu.

                </div>

            <?php endif; ?>


            <!-- =====================================
                 TRANSACTION TABLE
            ====================================== -->

            <div class="table-responsive">

                <table class="table transaction-table align-middle">

                    <thead>

                        <tr>

                            <th>No.</th>

                            <th>Tanggal</th>

                            <th>Jenis</th>

                            <th>Kategori</th>

                            <th>Nominal</th>

                            <th>Keterangan</th>

                            <th class="text-center">Aksi</th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php if ($data === false): ?>

                            <!-- QUERY ERROR -->

                            <tr>

                                <td colspan="7" class="text-center py-5">

                                    <i class="bi bi-exclamation-circle empty-icon text-danger"></i>

                                    <p class="empty-text text-danger mb-0">
                                        Gagal memuat data transaksi.
                                    </p>

                                    <small class="text-muted">
                                        Silakan muat ulang halaman atau coba beberapa saat lagi.
                                    </small>

                                </td>

                            </tr>


                        <?php elseif ($totalTransaksi === 0): ?>

                            <!-- EMPTY DATA -->

                            <tr>

                                <td colspan="7" class="text-center py-5">

                                    <i class="bi bi-inbox empty-icon"></i>

                                    <p class="empty-text mb-3">
                                        Belum ada transaksi yang tercatat.
                                    </p>

                                    <a
                                        href="transaksi.php"
                                        class="btn btn-add-transaction"
                                    >

                                        <i class="bi bi-plus-lg me-2"></i>

                                        Buat Transaksi Pertama

                                    </a>

                                </td>

                            </tr>


                        <?php else: ?>

                            <!-- DATA TRANSAKSI -->

                            <?php $no = 1; ?>

                            <?php while ($t = mysqli_fetch_assoc($data)): ?>

                                <?php

                                $jenisTransaksi = $t['type'] ?? '';

                                $isIncome = $jenisTransaksi === 'pemasukan';

                                $isExpense = $jenisTransaksi === 'pengeluaran';

                                $badgeClass = $isIncome
                                    ? 'badge-income'
                                    : 'badge-expense';

                                $labelJenis = $isIncome
                                    ? 'Pemasukan'
                                    : ($isExpense ? 'Pengeluaran' : 'Tidak diketahui');

                                $iconJenis = $isIncome
                                    ? 'bi-arrow-down-left'
                                    : 'bi-arrow-up-right';

                                $amountClass = $isIncome
                                    ? 'amount-income'
                                    : 'amount-expense';

                                ?>

                                <tr>

                                    <!-- NOMOR -->

                                    <td class="transaction-number">

                                        <?= $no++; ?>

                                    </td>


                                    <!-- TANGGAL -->

                                    <td class="transaction-date">

                                        <?= daftar_transaksi_e($t['transaction_date']); ?>

                                    </td>


                                    <!-- JENIS -->

                                    <td>

                                        <span class="transaction-badge <?= $badgeClass; ?>">

                                            <i class="bi <?= $iconJenis; ?> me-1"></i>

                                            <?= daftar_transaksi_e($labelJenis); ?>

                                        </span>

                                    </td>


                                    <!-- KATEGORI -->

                                    <td>

                                        <span class="category-badge">

                                            <?= daftar_transaksi_e($t['kategori'] ?? '-'); ?>

                                        </span>

                                    </td>


                                    <!-- NOMINAL -->

                                    <td class="transaction-amount <?= $amountClass; ?>">

                                        <?= rupiah($t['amount']); ?>

                                    </td>


                                    <!-- KETERANGAN -->

                                    <td class="transaction-description">

                                        <?= daftar_transaksi_e(
                                            !empty($t['description'])
                                                ? $t['description']
                                                : '-'
                                        ); ?>

                                    </td>


                                    <!-- AKSI -->

                                    <td class="transaction-actions">

                                        <div class="d-flex justify-content-center align-items-center gap-2">

                                            <!-- EDIT -->

                                            <a
                                                href="edit_transaksi.php?id=<?= (int) $t['id']; ?>"
                                                class="btn btn-edit-transaction"
                                                title="Edit Transaksi"
                                                aria-label="Edit transaksi"
                                            >

                                                <i class="bi bi-pencil-square"></i>

                                            </a>


                                            <!-- HAPUS -->

                                            <form
                                                method="POST"
                                                action="proses_transaksi.php"
                                                class="delete-transaction-form"
                                                onsubmit="return confirm('Yakin ingin menghapus transaksi ini? Data yang dihapus tidak dapat dikembalikan.');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= daftar_transaksi_e($_SESSION['csrf_token']); ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="aksi"
                                                    value="hapus"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="id"
                                                    value="<?= (int) $t['id']; ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    class="btn btn-delete-transaction"
                                                    title="Hapus Transaksi"
                                                    aria-label="Hapus transaksi"
                                                >

                                                    <i class="bi bi-trash3"></i>

                                                </button>

                                            </form>

                                        </div>

                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>


            <!-- =====================================
                 TABLE FOOTER
            ====================================== -->

            <div class="transaction-list-footer">

                <span>

                    <i class="bi bi-shield-check me-1"></i>

                    Data transaksi hanya menampilkan milik akun kamu.

                </span>

                <a
                    href="transaksi.php"
                    class="btn btn-view-transactions"
                >

                    <i class="bi bi-plus-lg me-2"></i>

                    Tambah Transaksi

                </a>

            </div>

        </div>

    </div>

</main>


<!-- =====================================
     FOOTER
====================================== -->

<?php include __DIR__ . '/../partials/footer.php'; ?>


<!-- =====================================
     BOOTSTRAP JAVASCRIPT
====================================== -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>
