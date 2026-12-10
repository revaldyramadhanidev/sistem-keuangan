<?php
/*
|--------------------------------------------------------------------------
| 1. AUTHENTICATION
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/helpers.php';

// Pastikan hanya User yang dapat mengakses halaman ini.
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
| 2. INISIALISASI DATA DASHBOARD
|--------------------------------------------------------------------------
*/

// Gunakan string untuk menjaga presisi nominal DECIMAL MySQL.
$pemasukan = '0';
$pengeluaran = '0';
$saldo = '0';

$recent = false;
$dashboardQueryError = false;

/*
|--------------------------------------------------------------------------
| 3. TOTAL PEMASUKAN, PENGELUARAN DAN SALDO
|--------------------------------------------------------------------------
| Hasil DECIMAL MySQL dipertahankan sebagai string.
| Tidak menggunakan float agar nominal besar tetap akurat.
|--------------------------------------------------------------------------
*/

$stmt = mysqli_prepare(
    $conn,
    "SELECT
        COALESCE(
            SUM(
                CASE
                    WHEN type = 'pemasukan' THEN amount
                    ELSE 0
                END
            ),
            0
        ) AS total_pemasukan,

        COALESCE(
            SUM(
                CASE
                    WHEN type = 'pengeluaran' THEN amount
                    ELSE 0
                END
            ),
            0
        ) AS total_pengeluaran,

        COALESCE(
            SUM(
                CASE
                    WHEN type = 'pemasukan' THEN amount
                    WHEN type = 'pengeluaran' THEN -amount
                    ELSE 0
                END
            ),
            0
        ) AS saldo

     FROM transactions
     WHERE user_id = ?"
);

if (!$stmt) {

    error_log(
        'Dashboard User: Gagal menyiapkan query ringkasan keuangan.'
    );

    $dashboardQueryError = true;

} else {

    mysqli_stmt_bind_param($stmt, 'i', $user_id);

    if (!mysqli_stmt_execute($stmt)) {

        error_log(
            'Dashboard User Ringkasan: ' . mysqli_stmt_error($stmt)
        );

        $dashboardQueryError = true;

    } else {

        $resultSummary = mysqli_stmt_get_result($stmt);

        if ($resultSummary) {

            $summary = mysqli_fetch_assoc($resultSummary);

            if ($summary) {

                $pemasukan = (string) $summary['total_pemasukan'];

                $pengeluaran = (string) $summary['total_pengeluaran'];

                $saldo = (string) $summary['saldo'];

            }

        } else {

            error_log(
                'Dashboard User: Gagal mengambil hasil ringkasan keuangan.'
            );

            $dashboardQueryError = true;
        }
    }

    mysqli_stmt_close($stmt);
}

/*
|--------------------------------------------------------------------------
| 4. TRANSAKSI TERAKHIR + KATEGORI
|--------------------------------------------------------------------------
*/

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

     LEFT JOIN categories c
        ON t.category_id = c.id

     WHERE t.user_id = ?

     ORDER BY
        t.transaction_date DESC,
        t.id DESC

     LIMIT 5"
);

if (!$stmt) {

    error_log(
        'Dashboard User: Gagal menyiapkan query transaksi terakhir.'
    );

    $dashboardQueryError = true;

} else {

    mysqli_stmt_bind_param($stmt, 'i', $user_id);

    if (!mysqli_stmt_execute($stmt)) {

        error_log(
            'Dashboard User Transaksi: ' . mysqli_stmt_error($stmt)
        );

        $dashboardQueryError = true;

    } else {

        $recent = mysqli_stmt_get_result($stmt);

        if (!$recent) {

            error_log(
                'Dashboard User: Gagal mengambil transaksi terakhir.'
            );

            $dashboardQueryError = true;
        }
    }

    mysqli_stmt_close($stmt);
}

/*
|--------------------------------------------------------------------------
| 5. HELPER OUTPUT
|--------------------------------------------------------------------------
*/

function dashboard_e($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>User Dashboard | Sistem Keuangan</title>

    <!-- BOOTSTRAP CSS -->

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- BOOTSTRAP ICONS -->

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <!-- USER CUSTOM CSS -->

    <link rel="stylesheet" href="../assets/css/user.css">

</head>

<body class="user-page">

    <!-- =====================================
     USER SIDEBAR DAN TOPBAR
====================================== -->

    <?php include __DIR__ . '/../partials/header_user.php'; ?>


    <!-- =====================================
     MAIN DASHBOARD CONTENT
====================================== -->

    <main class="user-dashboard">

        <!-- =====================================
         ALERT SUCCESS
    ====================================== -->

        <?php if (isset($_SESSION['success'])): ?>

            <div class="alert alert-success alert-dismissible fade show" role="alert">

                <i class="bi bi-check-circle me-2"></i>

                <?= dashboard_e($_SESSION['success']); ?>

                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>

            </div>

            <?php unset($_SESSION['success']); ?>

        <?php endif; ?>


        <!-- =====================================
         ALERT ERROR
    ====================================== -->

        <?php if (isset($_SESSION['error'])): ?>

            <div class="alert alert-danger alert-dismissible fade show" role="alert">

                <i class="bi bi-exclamation-circle me-2"></i>

                <?= dashboard_e($_SESSION['error']); ?>

                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>

            </div>

            <?php unset($_SESSION['error']); ?>

        <?php endif; ?>


        <!-- =====================================
         ALERT DATABASE
    ====================================== -->

        <?php if ($dashboardQueryError): ?>

            <div class="alert alert-warning alert-dismissible fade show" role="alert">

                <i class="bi bi-exclamation-triangle me-2"></i>

                Sebagian data dashboard gagal dimuat. Silakan muat ulang halaman.

                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>

            </div>

        <?php endif; ?>


        <!-- =====================================
         PAGE HEADING
    ====================================== -->

        <div class="dashboard-heading mb-4">

            <div>

                <span class="dashboard-eyebrow">
                    FINANCIAL OVERVIEW
                </span>

                <h4 class="dashboard-title">
                    Dashboard
                </h4>

                <p class="dashboard-description">
                    Ringkasan kondisi keuangan dan aktivitas transaksi kamu.
                </p>

            </div>

        </div>


        <!-- =====================================
     SUMMARY CARDS
====================================== -->

        <div class="row g-3 mb-4">

            <!-- TOTAL PEMASUKAN -->

            <div class="col-md-6">

                <div class="card summary-card summary-income shadow-sm">

                    <div class="card-body">

                        <div class="d-flex justify-content-between align-items-center">

                            <div class="summary-content">

                                <span class="summary-label">
                                    Total Pemasukan
                                </span>

                                <h4 class="summary-value">
                                    <?= rupiah($pemasukan); ?>
                                </h4>

                                <span class="summary-caption">
                                    <i class="bi bi-arrow-down-left-circle me-1"></i>
                                    Akumulasi pemasukan
                                </span>

                            </div>

                            <div class="summary-icon-wrapper">
                                <i class="bi bi-wallet2 summary-icon"></i>
                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <!-- TOTAL PENGELUARAN -->

            <div class="col-md-6">

                <div class="card summary-card summary-expense shadow-sm">

                    <div class="card-body">

                        <div class="d-flex justify-content-between align-items-center">

                            <div class="summary-content">

                                <span class="summary-label">
                                    Total Pengeluaran
                                </span>

                                <h4 class="summary-value">
                                    <?= rupiah($pengeluaran); ?>
                                </h4>

                                <span class="summary-caption">
                                    <i class="bi bi-arrow-up-right-circle me-1"></i>
                                    Akumulasi pengeluaran
                                </span>

                            </div>

                            <div class="summary-icon-wrapper">
                                <i class="bi bi-cash-stack summary-icon"></i>
                            </div>

                        </div>

                    </div>

                </div>

            </div>


            <!-- SALDO AKHIR -->

            <div class="col-12">

                <div class="card summary-card summary-balance shadow-sm">

                    <div class="card-body">

                        <div class="d-flex justify-content-between align-items-center">

                            <div class="summary-content">

                                <span class="summary-label">
                                    Saldo Akhir
                                </span>

                                <h4 class="summary-value">
                                    <?= rupiah($saldo); ?>
                                </h4>

                                <span class="summary-caption">
                                    <i class="bi bi-wallet-fill me-1"></i>
                                    Pemasukan dikurangi pengeluaran
                                </span>

                            </div>

                            <div class="summary-icon-wrapper">
                                <i class="bi bi-bar-chart-line summary-icon"></i>
                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>


        <!-- =====================================
         TRANSAKSI TERAKHIR
    ====================================== -->

        <div class="card transaction-card shadow-sm">

            <div class="card-body">

                <!-- TRANSACTION HEADER -->

                <div class="transaction-header">

                    <div>

                        <span class="section-eyebrow">
                            AKTIVITAS KEUANGAN
                        </span>

                        <h5 class="transaction-title">
                            Transaksi Terakhir
                        </h5>

                        <p class="transaction-subtitle">
                            Lima transaksi terakhir yang kamu catat.
                        </p>

                    </div>

                    <div class="transaction-header-icon">
                        <i class="bi bi-clock-history"></i>
                    </div>

                </div>


                <!-- TRANSACTION TABLE -->

                <div class="table-responsive">

                    <table class="table transaction-table align-middle">

                        <thead>

                            <tr>

                                <th>Date</th>

                                <th>Type</th>

                                <th>Category</th>

                                <th>Amount</th>

                                <th>Description</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php if ($recent === false): ?>

                                <tr>

                                    <td colspan="5" class="text-center py-5">

                                        <i class="bi bi-exclamation-circle empty-icon text-danger"></i>

                                        <p class="empty-text text-danger mb-0">
                                            Gagal memuat data transaksi.
                                        </p>

                                    </td>

                                </tr>

                            <?php elseif (mysqli_num_rows($recent) === 0): ?>

                                <tr>

                                    <td colspan="5" class="text-center py-5">

                                        <i class="bi bi-inbox empty-icon"></i>

                                        <p class="empty-text mb-0">
                                            Belum ada transaksi yang tercatat.
                                        </p>

                                    </td>

                                </tr>

                            <?php else: ?>

                                <?php while ($t = mysqli_fetch_assoc($recent)): ?>

                                    <?php

                                    $jenisTransaksi = $t['type'] ?? '';

                                    $isPemasukan = $jenisTransaksi === 'pemasukan';

                                    $badgeClass = $isPemasukan
                                        ? 'badge-income'
                                        : 'badge-expense';

                                    $labelJenis = $isPemasukan
                                        ? 'Pemasukan'
                                        : 'Pengeluaran';

                                    ?>

                                    <tr>

                                        <!-- TANGGAL -->

                                        <td class="transaction-date">

                                            <?= dashboard_e($t['transaction_date']); ?>

                                        </td>


                                        <!-- JENIS TRANSAKSI -->

                                        <td>

                                            <span class="transaction-badge <?= $badgeClass; ?>">

                                                <i class="bi <?= $isPemasukan
                                                    ? 'bi-arrow-down-left'
                                                    : 'bi-arrow-up-right'; ?> me-1"></i>

                                                <?= dashboard_e($labelJenis); ?>

                                            </span>

                                        </td>


                                        <!-- KATEGORI -->

                                        <td>

                                            <span class="category-badge">

                                                <?= dashboard_e($t['kategori'] ?? '-'); ?>

                                            </span>

                                        </td>


                                        <!-- JUMLAH -->

                                        <td class="transaction-amount">

                                            <?= rupiah($t['amount']); ?>

                                        </td>


                                        <!-- DESKRIPSI -->

                                        <td class="transaction-description">

                                            <?= dashboard_e($t['description']); ?>

                                        </td>

                                    </tr>

                                <?php endwhile; ?>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>


                <!-- =====================================
                 BUTTON LIHAT SEMUA TRANSAKSI
            ====================================== -->

                <div class="transaction-footer">

                    <a href="daftar_transaksi.php" class="btn btn-view-transactions">

                        <i class="bi bi-list-ul me-2"></i>

                        Lihat Semua Transaksi

                        <i class="bi bi-arrow-right ms-2"></i>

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