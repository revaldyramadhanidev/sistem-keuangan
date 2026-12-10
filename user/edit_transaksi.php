
<?php
/*
|--------------------------------------------------------------------------
| 1. AUTHENTICATION
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/helpers.php';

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
| 2. VALIDASI ID TRANSAKSI
|--------------------------------------------------------------------------
*/

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    $_SESSION['error'] = 'ID transaksi tidak valid.';
    header("Location: daftar_transaksi.php");
    exit;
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
| 4. HELPER OUTPUT
|--------------------------------------------------------------------------
*/

function edit_transaksi_e($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

/*
|--------------------------------------------------------------------------
| 5. FORMAT NOMINAL RUPIAH
|--------------------------------------------------------------------------
| Database dapat mengembalikan DECIMAL sebagai string:
| Contoh: 1000000.00
|
| Hilangkan bagian desimal terlebih dahulu, baru format ribuan.
| Jangan menghapus seluruh karakter non-digit secara langsung
| karena titik desimal juga akan ikut terhapus.
|--------------------------------------------------------------------------
*/

function edit_transaksi_format_rupiah($value): string
{
    // Ambil bagian sebelum tanda desimal.
    $integerPart = explode('.', (string) $value)[0];

    // Sisakan angka saja.
    $digits = preg_replace('/\D/', '', $integerPart);

    if ($digits === '') {
        return '0';
    }

    // Format pemisah ribuan tanpa mengubah nilai aslinya.
    return preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $digits);
}

/*
|--------------------------------------------------------------------------
| 6. AMBIL DATA TRANSAKSI MILIK USER
|--------------------------------------------------------------------------
*/

$stmt = mysqli_prepare(
    $conn,
    "SELECT
        id,
        user_id,
        category_id,
        transaction_date,
        type,
        amount,
        description
     FROM transactions
     WHERE id = ? AND user_id = ?
     LIMIT 1"
);

if (!$stmt) {
    error_log('Edit Transaksi: Gagal menyiapkan query transaksi.');

    $_SESSION['error'] = 'Terjadi kesalahan saat mengambil transaksi.';
    header("Location: daftar_transaksi.php");
    exit;
}

mysqli_stmt_bind_param($stmt, 'ii', $id, $user_id);

if (!mysqli_stmt_execute($stmt)) {
    error_log('Edit Transaksi: ' . mysqli_stmt_error($stmt));

    mysqli_stmt_close($stmt);

    $_SESSION['error'] = 'Gagal mengambil data transaksi.';
    header("Location: daftar_transaksi.php");
    exit;
}

$result = mysqli_stmt_get_result($stmt);

if (!$result) {
    error_log('Edit Transaksi: Gagal memperoleh hasil query.');

    mysqli_stmt_close($stmt);

    $_SESSION['error'] = 'Terjadi kesalahan saat membaca transaksi.';
    header("Location: daftar_transaksi.php");
    exit;
}

$t = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);

if (!$t) {
    $_SESSION['error'] = 'Transaksi tidak ditemukan atau akses tidak diizinkan.';
    header("Location: daftar_transaksi.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| 7. VALIDASI JENIS TRANSAKSI
|--------------------------------------------------------------------------
*/

if (!in_array($t['type'], ['pemasukan', 'pengeluaran'], true)) {
    $_SESSION['error'] = 'Jenis transaksi tidak valid.';
    header("Location: daftar_transaksi.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| 8. AMBIL KATEGORI SESUAI JENIS TRANSAKSI
|--------------------------------------------------------------------------
*/

$stmtKategori = mysqli_prepare(
    $conn,
    "SELECT id, name
     FROM categories
     WHERE type = ?
     ORDER BY name ASC"
);

if (!$stmtKategori) {
    error_log('Edit Transaksi: Gagal menyiapkan query kategori.');

    $_SESSION['error'] = 'Gagal mengambil kategori transaksi.';
    header("Location: daftar_transaksi.php");
    exit;
}

mysqli_stmt_bind_param($stmtKategori, 's', $t['type']);

if (!mysqli_stmt_execute($stmtKategori)) {
    error_log('Edit Transaksi: ' . mysqli_stmt_error($stmtKategori));

    mysqli_stmt_close($stmtKategori);

    $_SESSION['error'] = 'Gagal mengambil kategori transaksi.';
    header("Location: daftar_transaksi.php");
    exit;
}

$kategori = mysqli_stmt_get_result($stmtKategori);

if (!$kategori) {
    error_log('Edit Transaksi: Gagal memperoleh hasil kategori.');

    mysqli_stmt_close($stmtKategori);

    $_SESSION['error'] = 'Terjadi kesalahan saat membaca kategori.';
    header("Location: daftar_transaksi.php");
    exit;
}

mysqli_stmt_close($stmtKategori);

/*
|--------------------------------------------------------------------------
| 9. NOMINAL UNTUK FORM
|--------------------------------------------------------------------------
*/

$amountFormatted = edit_transaksi_format_rupiah($t['amount']);

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Transaksi | Sistem Keuangan</title>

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

<!-- USER SIDEBAR DAN TOPBAR -->

<?php include __DIR__ . '/../partials/header_user.php'; ?>


<!-- MAIN CONTENT -->

<main class="user-dashboard edit-transaction-page">

    <!-- ALERT ERROR -->

    <?php if (isset($_SESSION['error'])): ?>

        <div class="alert alert-danger alert-dismissible fade show" role="alert">

            <i class="bi bi-exclamation-circle-fill me-2"></i>

            <?= edit_transaksi_e($_SESSION['error']); ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
                aria-label="Close"
            ></button>

        </div>

        <?php unset($_SESSION['error']); ?>

    <?php endif; ?>


    <!-- PAGE HEADING -->

    <div class="transaction-page-heading">

        <div>

            <span class="dashboard-eyebrow">
                FINANCIAL MANAGEMENT
            </span>

            <h4 class="dashboard-title">
                Edit Transaksi
            </h4>

            <p class="dashboard-description">
                Perbarui informasi transaksi keuangan kamu.
            </p>

        </div>

        <div class="transaction-heading-icon">
            <i class="bi bi-pencil-square"></i>
        </div>

    </div>


    <!-- EDIT FORM CARD -->

    <div class="card transaction-form-card edit-form-card">

        <div class="card-body">

            <div class="form-section-heading">

                <div class="form-section-icon">
                    <i class="bi bi-pencil-square"></i>
                </div>

                <div>

                    <h5>
                        Form Edit Transaksi
                    </h5>

                    <p>
                        Ubah informasi transaksi yang ingin diperbarui.
                    </p>

                </div>

            </div>


            <!-- FORM EDIT -->

            <form
                method="POST"
                action="proses_transaksi.php"
                id="formEditTransaksi"
            >

                <!-- CSRF TOKEN -->

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= edit_transaksi_e($_SESSION['csrf_token']); ?>"
                >

                <!-- AKSI -->

                <input
                    type="hidden"
                    name="aksi"
                    value="edit"
                >

                <!-- ID TRANSAKSI -->

                <input
                    type="hidden"
                    name="id"
                    value="<?= (int) $t['id']; ?>"
                >


                <div class="row g-4">

                    <!-- TANGGAL -->

                    <div class="col-md-6">

                        <label for="transaction_date" class="form-label">

                            Tanggal Transaksi

                            <span class="required-mark">*</span>

                        </label>

                        <div class="input-icon-wrapper">

                            <i class="bi bi-calendar3"></i>

                            <input
                                type="date"
                                name="transaction_date"
                                id="transaction_date"
                                class="form-control"
                                value="<?= edit_transaksi_e($t['transaction_date']); ?>"
                                required
                            >

                        </div>

                        <small class="form-help">
                            Perbarui tanggal terjadinya transaksi.
                        </small>

                    </div>


                    <!-- JENIS TRANSAKSI -->

                    <div class="col-md-6">

                        <label for="type" class="form-label">

                            Jenis Transaksi

                            <span class="required-mark">*</span>

                        </label>

                        <div class="input-icon-wrapper">

                            <i class="bi bi-arrow-left-right"></i>

                            <select
                                name="type"
                                id="type"
                                class="form-select"
                                required
                            >

                                <option
                                    value="pemasukan"
                                    <?= $t['type'] === 'pemasukan' ? 'selected' : ''; ?>
                                >
                                    Pemasukan
                                </option>

                                <option
                                    value="pengeluaran"
                                    <?= $t['type'] === 'pengeluaran' ? 'selected' : ''; ?>
                                >
                                    Pengeluaran
                                </option>

                            </select>

                        </div>

                        <small class="form-help">
                            Pilih jenis transaksi yang sesuai.
                        </small>

                    </div>


                    <!-- KATEGORI -->

                    <div class="col-md-6">

                        <label for="category_id" class="form-label">

                            Kategori

                            <span class="required-mark">*</span>

                        </label>

                        <div class="input-icon-wrapper">

                            <i class="bi bi-tags"></i>

                            <select
                                name="category_id"
                                id="category_id"
                                class="form-select"
                                required
                            >

                                <option value="">
                                    -- Pilih Kategori --
                                </option>

                                <?php while ($c = mysqli_fetch_assoc($kategori)): ?>

                                    <option
                                        value="<?= (int) $c['id']; ?>"
                                        <?= (int) $t['category_id'] === (int) $c['id'] ? 'selected' : ''; ?>
                                    >
                                        <?= edit_transaksi_e($c['name']); ?>
                                    </option>

                                <?php endwhile; ?>

                            </select>

                        </div>

                        <small class="form-help" id="editKategoriHelp">
                            Kategori mengikuti jenis transaksi yang dipilih.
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
                                name="amount"
                                id="amount"
                                class="form-control"
                                value="<?= edit_transaksi_e($amountFormatted); ?>"
                                placeholder="Contoh: 1.000.000"
                                inputmode="numeric"
                                autocomplete="off"
                                required
                            >

                        </div>

                        <small class="form-help">
                            Masukkan nominal transaksi tanpa simbol Rupiah.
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
                            ><?= edit_transaksi_e($t['description']); ?></textarea>

                        </div>

                        <small class="form-help">
                            Perbarui keterangan transaksi jika diperlukan.
                        </small>

                    </div>

                </div>


                <!-- FORM ACTION -->

                <div class="transaction-form-actions">

                    <a
                        href="daftar_transaksi.php"
                        class="btn btn-reset-transaction"
                    >

                        <i class="bi bi-arrow-left me-2"></i>

                        Kembali

                    </a>


                    <button
                        type="submit"
                        class="btn btn-save-transaction"
                        id="btnUpdate"
                    >

                        <i class="bi bi-save me-2"></i>

                        Simpan Perubahan

                    </button>

                </div>

            </form>

        </div>

    </div>

</main>


<!-- FOOTER -->

<?php include __DIR__ . '/../partials/footer.php'; ?>


<!-- BOOTSTRAP JAVASCRIPT -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>


<script>

/*
|--------------------------------------------------------------------------
| 1. FORMAT RUPIAH OTOMATIS
|--------------------------------------------------------------------------
*/

const amountInput = document.getElementById('amount');

amountInput.addEventListener('input', function () {

    let value = this.value.replace(/\D/g, '');

    if (value === '') {
        this.value = '';
        return;
    }

    // Hilangkan nol di depan.
    value = value.replace(/^0+(?=\d)/, '');

    this.value = new Intl.NumberFormat('id-ID', {
        maximumFractionDigits: 0
    }).format(value);

});


/*
|--------------------------------------------------------------------------
| 2. KATEGORI DINAMIS BERDASARKAN JENIS TRANSAKSI
|--------------------------------------------------------------------------
*/

const typeSelect = document.getElementById('type');
const categorySelect = document.getElementById('category_id');
const kategoriHelp = document.getElementById('editKategoriHelp');

typeSelect.addEventListener('change', function () {

    const type = this.value;

    categorySelect.disabled = true;

    categorySelect.innerHTML = `
        <option value="">Memuat kategori...</option>
    `;

    kategoriHelp.textContent = 'Sedang mengambil data kategori...';

    fetch('get_kategori.php?type=' + encodeURIComponent(type))
        .then(response => {

            if (!response.ok) {
                throw new Error('Gagal mengambil kategori.');
            }

            return response.text();

        })
        .then(data => {

            categorySelect.innerHTML = data;
            categorySelect.disabled = false;

            kategoriHelp.textContent =
                'Silakan pilih kategori yang sesuai dengan jenis transaksi.';

        })
        .catch(error => {

            console.error(error);

            categorySelect.innerHTML = `
                <option value="">Gagal memuat kategori</option>
            `;

            categorySelect.disabled = true;

            kategoriHelp.textContent =
                'Terjadi kesalahan saat mengambil kategori.';

        });

});


/*
|--------------------------------------------------------------------------
| 3. VALIDASI SEBELUM UPDATE
|--------------------------------------------------------------------------
*/

document.getElementById('formEditTransaksi').addEventListener('submit', function (event) {

    const amount = amountInput.value.replace(/\D/g, '');

    if (amount === '' || /^0+$/.test(amount)) {

        event.preventDefault();

        alert('Nominal transaksi harus lebih dari Rp 0.');

        amountInput.focus();

        return;
    }

    if (!categorySelect.value || categorySelect.disabled) {

        event.preventDefault();

        alert('Silakan pilih kategori transaksi.');

        categorySelect.focus();

        return;
    }

});

</script>

</body>
</html>
