
<?php
/*
|--------------------------------------------------------------------------
| 1. AUTHENTICATION
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/helpers.php';

// Pastikan hanya user yang dapat mengakses halaman ini.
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
| 2. HELPER VALIDASI TANGGAL
|--------------------------------------------------------------------------
*/

function transaksi_validasi_tanggal(string $tanggal): bool
{
    $date = DateTime::createFromFormat('!Y-m-d', $tanggal);
    $errors = DateTime::getLastErrors();

    return (
        $date !== false &&
        $date->format('Y-m-d') === $tanggal &&
        (
            $errors === false ||
            (
                $errors['warning_count'] === 0 &&
                $errors['error_count'] === 0
            )
        )
    );
}

/*
|--------------------------------------------------------------------------
| 3. CSRF TOKEN
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/*
|--------------------------------------------------------------------------
| 4. PROSES SIMPAN TRANSAKSI
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan'])) {

    /*
    |--------------------------------------------------------------------------
    | VALIDASI CSRF
    |--------------------------------------------------------------------------
    */

    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfToken) ||
        empty($_SESSION['csrf_token']) ||
        !is_string($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $csrfToken)
    ) {
        $_SESSION['error'] = 'Permintaan tidak valid. Silakan coba kembali.';
        header("Location: transaksi.php");
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | AMBIL INPUT FORM
    |--------------------------------------------------------------------------
    */

    $tanggal = $_POST['tanggal'] ?? '';
    $kategoriInput = $_POST['category_id'] ?? '';
    $type = $_POST['type'] ?? '';
    $rawAmount = $_POST['amount'] ?? '';
    $desc = $_POST['description'] ?? '';

    /*
    |--------------------------------------------------------------------------
    | VALIDASI TIPE INPUT
    |--------------------------------------------------------------------------
    */

    if (
        !is_string($tanggal) ||
        !is_string($kategoriInput) ||
        !is_string($type) ||
        !is_string($rawAmount) ||
        !is_string($desc)
    ) {
        $_SESSION['error'] = 'Format data transaksi tidak valid.';
        header("Location: transaksi.php");
        exit;
    }

    $tanggal = trim($tanggal);
    $kategoriInput = trim($kategoriInput);
    $type = trim($type);
    $rawAmount = trim($rawAmount);
    $desc = trim($desc);

    /*
    |--------------------------------------------------------------------------
    | VALIDASI JENIS TRANSAKSI
    |--------------------------------------------------------------------------
    */

    if (!in_array($type, ['pemasukan', 'pengeluaran'], true)) {
        $_SESSION['error'] = 'Jenis transaksi tidak valid.';
        header("Location: transaksi.php");
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDASI TANGGAL
    |--------------------------------------------------------------------------
    */

    if (!transaksi_validasi_tanggal($tanggal)) {
        $_SESSION['error'] = 'Tanggal transaksi tidak valid.';
        header("Location: transaksi.php");
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDASI KATEGORI
    |--------------------------------------------------------------------------
    */

    $kategori = filter_var(
        $kategoriInput,
        FILTER_VALIDATE_INT
    );

    if (!$kategori || $kategori <= 0) {
        $_SESSION['error'] = 'Silakan pilih kategori transaksi.';
        header("Location: transaksi.php");
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDASI NOMINAL
    |--------------------------------------------------------------------------
    */

    // Menghapus karakter selain angka.
    // Contoh:
    // 1000000   menjadi 1000000
    // 1.000.000 menjadi 1000000

    $amountClean = preg_replace('/[^0-9]/', '', $rawAmount);

    if (
        $amountClean === '' ||
        ltrim($amountClean, '0') === ''
    ) {
        $_SESSION['error'] = 'Nominal transaksi harus lebih dari Rp 0.';
        header("Location: transaksi.php");
        exit;
    }

    // Kolom database menggunakan DECIMAL(12,2),
    // sehingga maksimal 10 digit sebelum angka desimal.
    // Contoh nominal terbesar: 9.999.999.999
    if (strlen($amountClean) > 10) {
        $_SESSION['error'] = 'Nominal transaksi maksimal Rp 9.999.999.999.';
        header("Location: transaksi.php");
        exit;
    }

    // Simpan sebagai string numerik agar tidak kehilangan presisi.
    $amount = $amountClean;

    /*
    |--------------------------------------------------------------------------
    | VALIDASI KETERANGAN
    |--------------------------------------------------------------------------
    */

    $panjangDesc = function_exists('mb_strlen')
        ? mb_strlen($desc, 'UTF-8')
        : strlen($desc);

    if ($panjangDesc > 1000) {
        $_SESSION['error'] = 'Keterangan transaksi maksimal 1000 karakter.';
        header("Location: transaksi.php");
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDASI KATEGORI BERDASARKAN JENIS
    |--------------------------------------------------------------------------
    */

    $stmtKategori = mysqli_prepare(
        $conn,
        "SELECT id
         FROM categories
         WHERE id = ? AND type = ?
         LIMIT 1"
    );

    if (!$stmtKategori) {

        error_log('Tambah Transaksi: Gagal menyiapkan validasi kategori.');

        $_SESSION['error'] = 'Terjadi kesalahan saat memeriksa kategori.';
        header("Location: transaksi.php");
        exit;
    }

    mysqli_stmt_bind_param(
        $stmtKategori,
        'is',
        $kategori,
        $type
    );

    if (!mysqli_stmt_execute($stmtKategori)) {

        error_log(
            'Tambah Transaksi Kategori: ' . mysqli_stmt_error($stmtKategori)
        );

        mysqli_stmt_close($stmtKategori);

        $_SESSION['error'] = 'Gagal memeriksa kategori transaksi.';
        header("Location: transaksi.php");
        exit;
    }

    $resultKategori = mysqli_stmt_get_result($stmtKategori);

    if (!$resultKategori) {

        error_log('Tambah Transaksi: Gagal mengambil hasil kategori.');

        mysqli_stmt_close($stmtKategori);

        $_SESSION['error'] = 'Terjadi kesalahan saat membaca kategori.';
        header("Location: transaksi.php");
        exit;
    }

    $kategoriValid = mysqli_fetch_assoc($resultKategori);

    mysqli_stmt_close($stmtKategori);

    if (!$kategoriValid) {
        $_SESSION['error'] = 'Kategori tidak sesuai dengan jenis transaksi.';
        header("Location: transaksi.php");
        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | SIMPAN TRANSAKSI
    |--------------------------------------------------------------------------
    */

    $stmtSimpan = mysqli_prepare(
        $conn,
        "INSERT INTO transactions
            (user_id, category_id, type, amount, description, transaction_date)
         VALUES (?, ?, ?, ?, ?, ?)"
    );

    if (!$stmtSimpan) {

        error_log('Tambah Transaksi: Gagal menyiapkan penyimpanan transaksi.');

        $_SESSION['error'] = 'Transaksi gagal disiapkan. Silakan coba kembali.';
        header("Location: transaksi.php");
        exit;
    }

    /*
     * Urutan parameter:
     * user_id       = i
     * category_id   = i
     * type          = s
     * amount        = s
     * description   = s
     * tanggal       = s
     *
     * Total: iissss
     */

    mysqli_stmt_bind_param(
        $stmtSimpan,
        'iissss',
        $user_id,
        $kategori,
        $type,
        $amount,
        $desc,
        $tanggal
    );

    if (mysqli_stmt_execute($stmtSimpan)) {

        mysqli_stmt_close($stmtSimpan);

        $_SESSION['success'] = 'Transaksi berhasil disimpan!';

        header("Location: transaksi.php");
        exit;

    } else {

        error_log(
            'Tambah Transaksi: ' . mysqli_stmt_error($stmtSimpan)
        );

        mysqli_stmt_close($stmtSimpan);

        $_SESSION['error'] = 'Transaksi gagal disimpan. Silakan coba kembali.';

        header("Location: transaksi.php");
        exit;
    }
}

/*
|--------------------------------------------------------------------------
| 5. HELPER OUTPUT
|--------------------------------------------------------------------------
*/

function transaksi_e($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

/*
|--------------------------------------------------------------------------
| 6. AMBIL TRANSAKSI TERAKHIR
|--------------------------------------------------------------------------
*/

$recent = false;

$stmtRecent = mysqli_prepare(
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
     ORDER BY t.transaction_date DESC, t.id DESC
     LIMIT 5"
);

if ($stmtRecent) {

    mysqli_stmt_bind_param($stmtRecent, 'i', $user_id);

    if (mysqli_stmt_execute($stmtRecent)) {

        $recent = mysqli_stmt_get_result($stmtRecent);

        if (!$recent) {
            error_log('Tambah Transaksi: Gagal mengambil hasil riwayat transaksi.');
        }

    } else {

        error_log(
            'Tambah Transaksi Riwayat: ' . mysqli_stmt_error($stmtRecent)
        );
    }

    mysqli_stmt_close($stmtRecent);

} else {

    error_log('Tambah Transaksi: Query riwayat transaksi gagal.');
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Tambah Transaksi | Sistem Keuangan</title>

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

<main class="user-dashboard transaction-page">

    <!-- =====================================
         ALERT SUCCESS
    ====================================== -->

    <?php if (isset($_SESSION['success'])): ?>

        <div class="alert alert-success alert-dismissible fade show" role="alert">

            <i class="bi bi-check-circle-fill me-2"></i>

            <?= transaksi_e($_SESSION['success']); ?>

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

            <?= transaksi_e($_SESSION['error']); ?>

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
                Tambah Transaksi
            </h4>

            <p class="dashboard-description">
                Catat pemasukan dan pengeluaran keuangan kamu dengan mudah.
            </p>

        </div>

        <div class="transaction-heading-icon">
            <i class="bi bi-wallet2"></i>
        </div>

    </div>


    <!-- =====================================
         FORM TAMBAH TRANSAKSI
    ====================================== -->

    <div class="card transaction-form-card">

        <div class="card-body">

            <div class="form-section-heading">

                <div class="form-section-icon">
                    <i class="bi bi-plus-circle"></i>
                </div>

                <div>

                    <h5>
                        Form Transaksi Baru
                    </h5>

                    <p>
                        Lengkapi informasi transaksi di bawah ini.
                    </p>

                </div>

            </div>


            <form method="POST" action="transaksi.php" id="formTransaksi">

                <!-- CSRF TOKEN -->

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= transaksi_e($_SESSION['csrf_token']); ?>"
                >


                <div class="row g-4">

                    <!-- TANGGAL -->

                    <div class="col-md-6">

                        <label for="tanggal" class="form-label">
                            Tanggal Transaksi
                            <span class="required-mark">*</span>
                        </label>

                        <div class="input-icon-wrapper">

                            <i class="bi bi-calendar3"></i>

                            <input
                                type="date"
                                name="tanggal"
                                id="tanggal"
                                class="form-control"
                                required
                            >

                        </div>

                        <small class="form-help">
                            Pilih tanggal terjadinya transaksi.
                        </small>

                    </div>


                    <!-- JENIS TRANSAKSI -->

                    <div class="col-md-6">

                        <label for="typeTransaksi" class="form-label">
                            Jenis Transaksi
                            <span class="required-mark">*</span>
                        </label>

                        <div class="input-icon-wrapper">

                            <i class="bi bi-arrow-left-right"></i>

                            <select
                                name="type"
                                id="typeTransaksi"
                                class="form-select"
                                required
                            >

                                <option value="">
                                    -- Pilih Jenis Transaksi --
                                </option>

                                <option value="pemasukan">
                                    Pemasukan
                                </option>

                                <option value="pengeluaran">
                                    Pengeluaran
                                </option>

                            </select>

                        </div>

                        <small class="form-help">
                            Tentukan apakah transaksi termasuk pemasukan atau pengeluaran.
                        </small>

                    </div>


                    <!-- KATEGORI -->

                    <div class="col-md-6">

                        <label for="kategoriSelect" class="form-label">
                            Kategori
                            <span class="required-mark">*</span>
                        </label>

                        <div class="input-icon-wrapper">

                            <i class="bi bi-tags"></i>

                            <select
                                name="category_id"
                                id="kategoriSelect"
                                class="form-select"
                                required
                                disabled
                            >

                                <option value="">
                                    Pilih jenis transaksi terlebih dahulu
                                </option>

                            </select>

                        </div>

                        <small class="form-help" id="kategoriHelp">
                            Kategori akan muncul setelah jenis transaksi dipilih.
                        </small>

                    </div>


                    <!-- NOMINAL -->

                    <div class="col-md-6">

                        <label for="amount" class="form-label">
                            Nominal Transaksi
                            <span class="required-mark">*</span>
                        </label>

                        <div class="input-icon-wrapper amount-input-wrapper">

                            <span class="currency-prefix">
                                Rp
                            </span>

                            <input
                                type="text"
                                id="amount"
                                name="amount"
                                class="form-control"
                                placeholder="Contoh: 1.000.000"
                                inputmode="numeric"
                                autocomplete="off"
                                required
                            >

                        </div>

                        <small class="form-help">
                            Masukkan nominal tanpa simbol Rupiah.
                        </small>

                    </div>


                    <!-- KETERANGAN -->

                    <div class="col-12">

                        <label for="description" class="form-label">
                            Keterangan
                        </label>

                        <div class="input-icon-wrapper textarea-wrapper">

                            <i class="bi bi-card-text"></i>

                            <textarea
                                name="description"
                                id="description"
                                class="form-control"
                                rows="4"
                                placeholder="Tuliskan keterangan transaksi..."
                            ></textarea>

                        </div>

                        <small class="form-help">
                            Tambahkan informasi singkat mengenai transaksi (opsional).
                        </small>

                    </div>

                </div>


                <!-- FORM ACTION -->

                <div class="transaction-form-actions">

                    <button
                        type="reset"
                        class="btn btn-reset-transaction"
                        id="btnReset"
                    >

                        <i class="bi bi-arrow-counterclockwise me-2"></i>

                        Reset Form

                    </button>


                    <button
                        type="submit"
                        name="simpan"
                        value="1"
                        class="btn btn-save-transaction"
                        id="btnSimpan"
                    >

                        <i class="bi bi-save me-2"></i>

                        Simpan Transaksi

                    </button>

                </div>

            </form>

        </div>

    </div>


    <!-- =====================================
         TRANSAKSI TERAKHIR
    ====================================== -->

    <div class="card transaction-history-card">

        <div class="card-body">

            <div class="transaction-history-heading">

                <div>

                    <span class="section-eyebrow">
                        RIWAYAT KEUANGAN
                    </span>

                    <h5>
                        Transaksi Terakhir
                    </h5>

                    <p>
                        Lima transaksi terakhir yang kamu catat.
                    </p>

                </div>

                <div class="history-icon">
                    <i class="bi bi-clock-history"></i>
                </div>

            </div>


            <!-- TABLE -->

            <div class="table-responsive">

                <table class="table transaction-table align-middle">

                    <thead>

                        <tr>

                            <th>Tanggal</th>

                            <th>Jenis</th>

                            <th>Kategori</th>

                            <th>Nominal</th>

                            <th>Keterangan</th>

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

                                $isIncome = $jenisTransaksi === 'pemasukan';

                                $badgeClass = $isIncome
                                    ? 'badge-income'
                                    : 'badge-expense';

                                $labelJenis = $isIncome
                                    ? 'Pemasukan'
                                    : 'Pengeluaran';

                                ?>

                                <tr>

                                    <!-- TANGGAL -->

                                    <td class="transaction-date">
                                        <?= transaksi_e($t['transaction_date']); ?>
                                    </td>


                                    <!-- JENIS -->

                                    <td>

                                        <span class="transaction-badge <?= $badgeClass; ?>">

                                            <i class="bi <?= $isIncome
                                                ? 'bi-arrow-down-left'
                                                : 'bi-arrow-up-right'; ?> me-1"></i>

                                            <?= transaksi_e($labelJenis); ?>

                                        </span>

                                    </td>


                                    <!-- KATEGORI -->

                                    <td>

                                        <span class="category-badge">
                                            <?= transaksi_e($t['kategori'] ?? '-'); ?>
                                        </span>

                                    </td>


                                    <!-- NOMINAL -->

                                    <td class="transaction-amount">
                                        <?= rupiah($t['amount']); ?>
                                    </td>


                                    <!-- KETERANGAN -->

                                    <td class="transaction-description">
                                        <?= transaksi_e($t['description']); ?>
                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>


            <!-- BUTTON LIHAT SEMUA -->

            <div class="transaction-history-footer">

                <a
                    href="daftar_transaksi.php"
                    class="btn btn-view-transactions"
                >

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


<!-- =====================================
     LOAD KATEGORI DINAMIS
====================================== -->

<script>

const typeTransaksi = document.getElementById('typeTransaksi');
const kategoriSelect = document.getElementById('kategoriSelect');
const kategoriHelp = document.getElementById('kategoriHelp');

let kategoriRequest = null;

typeTransaksi.addEventListener('change', function () {

    const type = this.value;

    kategoriSelect.innerHTML = '';

    if (!type) {

        kategoriSelect.disabled = true;

        kategoriSelect.innerHTML = `
            <option value="">
                Pilih jenis transaksi terlebih dahulu
            </option>
        `;

        kategoriHelp.textContent =
            'Kategori akan muncul setelah jenis transaksi dipilih.';

        return;
    }

    kategoriSelect.disabled = true;

    kategoriSelect.innerHTML = `
        <option value="">
            Memuat kategori...
        </option>
    `;

    kategoriHelp.textContent = 'Sedang mengambil data kategori...';

    const controller = new AbortController();

    if (kategoriRequest) {
        kategoriRequest.abort();
    }

    kategoriRequest = controller;

    fetch('get_kategori.php?type=' + encodeURIComponent(type), {
        signal: controller.signal
    })
        .then(response => {

            if (!response.ok) {
                throw new Error('Gagal mengambil kategori.');
            }

            return response.text();

        })
        .then(data => {

            // Pastikan respons masih sesuai dengan jenis yang dipilih.
            if (typeTransaksi.value !== type) {
                return;
            }

            kategoriSelect.innerHTML = data;
            kategoriSelect.disabled = false;

            if (kategoriSelect.options.length <= 1) {

                kategoriHelp.textContent =
                    'Belum ada kategori untuk jenis transaksi ini.';

            } else {

                kategoriHelp.textContent =
                    'Silakan pilih kategori yang sesuai.';

            }

        })
        .catch(error => {

            if (error.name === 'AbortError') {
                return;
            }

            console.error(error);

            kategoriSelect.innerHTML = `
                <option value="">
                    Gagal memuat kategori
                </option>
            `;

            kategoriSelect.disabled = true;

            kategoriHelp.textContent =
                'Terjadi kesalahan. Silakan pilih jenis transaksi kembali.';

        });

});


/* =====================================
   FORMAT RUPIAH OTOMATIS
===================================== */

const amountInput = document.getElementById('amount');

amountInput.addEventListener('input', function () {

    let value = this.value.replace(/\D/g, '');

    if (value === '') {
        this.value = '';
        return;
    }

    this.value = new Intl.NumberFormat('id-ID').format(value);

});


/* =====================================
   RESET FORM
===================================== */

document.getElementById('btnReset').addEventListener('click', function () {

    if (kategoriRequest) {
        kategoriRequest.abort();
        kategoriRequest = null;
    }

    setTimeout(() => {

        kategoriSelect.disabled = true;

        kategoriSelect.innerHTML = `
            <option value="">
                Pilih jenis transaksi terlebih dahulu
            </option>
        `;

        kategoriHelp.textContent =
            'Kategori akan muncul setelah jenis transaksi dipilih.';

        amountInput.value = '';

    }, 0);

});


/* =====================================
   VALIDASI FORM SEBELUM SUBMIT
===================================== */

document.getElementById('formTransaksi').addEventListener('submit', function (event) {

    const amount = amountInput.value.replace(/\D/g, '');

    if (!amount || /^0+$/.test(amount)) {

        event.preventDefault();

        alert('Nominal transaksi harus lebih dari Rp 0.');

        amountInput.focus();

        return;
    }

    if (!kategoriSelect.value || kategoriSelect.disabled) {

        event.preventDefault();

        alert('Silakan pilih kategori transaksi.');

        kategoriSelect.focus();

        return;
    }

});

</script>

</body>
</html>
