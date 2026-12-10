
<?php

// ==========================================
// AUTHENTICATION
// ==========================================

require_once __DIR__ . '/auth_check.php';

// Session dan koneksi database sudah dikelola auth_check.php.

// ==========================================
// HELPER RESPONSE
// ==========================================

function prosesResponse($message, $redirect)
{
    echo '<script>';
    echo 'alert(' . json_encode(
        $message,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    ) . ');';
    echo 'window.location.href = ' . json_encode($redirect) . ';';
    echo '</script>';
    exit;
}

// ==========================================
// VALIDASI REQUEST
// ==========================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: users.php');
    exit;
}

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../auth/login.php');
    exit;
}

$aksi = $_POST['aksi'] ?? '';

if (!in_array($aksi, ['tambah', 'edit'], true)) {
    prosesResponse('Aksi tidak valid.', 'users.php');
}

// ==========================================
// CSRF VALIDATION
// ==========================================

$csrfToken = $_POST['csrf_token'] ?? '';

if (
    !is_string($csrfToken) ||
    empty($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $csrfToken)
) {
    prosesResponse(
        'Sesi formulir tidak valid atau sudah kedaluwarsa. Silakan ulangi.',
        $aksi === 'tambah' ? 'user_tambah.php' : 'users.php'
    );
}

// ==========================================
// AMBIL INPUT
// ==========================================

$name = trim($_POST['name'] ?? '');
$email = strtolower(trim($_POST['email'] ?? ''));

// ==========================================
// VALIDASI NAMA
// ==========================================

if (
    mb_strlen($name) < 3 ||
    mb_strlen($name) > 100
) {
    prosesResponse(
        'Nama harus terdiri dari 3 sampai 100 karakter.',
        $aksi === 'tambah' ? 'user_tambah.php' : 'users.php'
    );
}

if (!preg_match("/^[\p{L}\p{M}\s.'-]+$/u", $name)) {
    prosesResponse(
        'Nama mengandung karakter yang tidak diperbolehkan.',
        $aksi === 'tambah' ? 'user_tambah.php' : 'users.php'
    );
}

// ==========================================
// VALIDASI EMAIL
// ==========================================

if (
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    strlen($email) > 100
) {
    prosesResponse(
        'Format email tidak valid atau terlalu panjang.',
        $aksi === 'tambah' ? 'user_tambah.php' : 'users.php'
    );
}

// ==========================================
// CEK EMAIL DUPLIKAT
// ==========================================

$id = 0;

if ($aksi === 'edit') {

    $id = filter_var(
        $_POST['id'] ?? null,
        FILTER_VALIDATE_INT
    );

    if (!$id || $id < 1) {
        prosesResponse('ID akun tidak valid.', 'users.php');
    }
}

if ($aksi === 'tambah') {

    $stmt = mysqli_prepare(
        $conn,
        "SELECT id FROM users WHERE email = ? LIMIT 1"
    );

    if (!$stmt) {
        error_log('Email Check Prepare Error: ' . mysqli_error($conn));
        prosesResponse('Terjadi kesalahan saat memeriksa email.', 'user_tambah.php');
    }

    mysqli_stmt_bind_param($stmt, 's', $email);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_store_result($stmt);

    $emailExists = mysqli_stmt_num_rows($stmt) > 0;

    mysqli_stmt_close($stmt);

} else {

    $stmt = mysqli_prepare(
        $conn,
        "SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1"
    );

    if (!$stmt) {
        error_log('Email Check Prepare Error: ' . mysqli_error($conn));
        prosesResponse('Terjadi kesalahan saat memeriksa email.', 'users.php');
    }

    mysqli_stmt_bind_param($stmt, 'si', $email, $id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_store_result($stmt);

    $emailExists = mysqli_stmt_num_rows($stmt) > 0;

    mysqli_stmt_close($stmt);
}

if ($emailExists) {
    prosesResponse(
        'Email sudah digunakan oleh akun lain.',
        $aksi === 'tambah' ? 'user_tambah.php' : 'users.php'
    );
}

// ==========================================
// TAMBAH ADMIN / USER
// ==========================================

if ($aksi === 'tambah') {

    $password = $_POST['password'] ?? '';
    $confirmation = $_POST['password_confirmation'] ?? '';

    // Role ditentukan dari input form dan divalidasi server.
    $role = $_POST['role'] ?? '';

    if (!in_array($role, ['admin', 'user'], true)) {
        prosesResponse('Hak akses akun tidak valid.', 'user_tambah.php');
    }

    // Password minimal 12 karakter
    if (!is_string($password) || strlen($password) < 12) {
        prosesResponse(
            'Password minimal harus 12 karakter.',
            'user_tambah.php?role=' . urlencode($role)
        );
    }

    // Validasi kekuatan password
    if (
        !preg_match('/[A-Z]/', $password) ||
        !preg_match('/[a-z]/', $password) ||
        !preg_match('/[0-9]/', $password) ||
        !preg_match('/[^a-zA-Z0-9]/', $password)
    ) {
        prosesResponse(
            'Password harus mengandung huruf besar, huruf kecil, angka, dan simbol.',
            'user_tambah.php?role=' . urlencode($role)
        );
    }

    if ($password !== $confirmation) {
        prosesResponse(
            'Konfirmasi password tidak sesuai.',
            'user_tambah.php?role=' . urlencode($role)
        );
    }

    // Hash password
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

    if ($hashedPassword === false) {
        prosesResponse('Password gagal diproses.', 'user_tambah.php');
    }

    $status = 'aktif';

    // Simpan akun
    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO users (name, email, password, role, status)
         VALUES (?, ?, ?, ?, ?)"
    );

    if (!$stmt) {
        error_log('Insert Prepare Error: ' . mysqli_error($conn));
        prosesResponse('Terjadi kesalahan saat menyiapkan akun.', 'users.php');
    }

    mysqli_stmt_bind_param(
        $stmt,
        'sssss',
        $name,
        $email,
        $hashedPassword,
        $role,
        $status
    );

    $saved = mysqli_stmt_execute($stmt);

    if (!$saved) {

        $errorCode = mysqli_stmt_errno($stmt);

        error_log('Insert User Error: ' . mysqli_stmt_error($stmt));

        mysqli_stmt_close($stmt);

        if ($errorCode === 1062) {
            prosesResponse('Email sudah digunakan.', 'user_tambah.php');
        }

        prosesResponse('Gagal menambahkan akun.', 'users.php');
    }

    mysqli_stmt_close($stmt);

    // Perbarui CSRF token setelah berhasil
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    $roleName = $role === 'admin' ? 'Administrator' : 'User';

    prosesResponse(
        'Akun ' . $roleName . ' berhasil ditambahkan.',
        'users.php'
    );
}

// ==========================================
// EDIT ADMIN / USER
// ==========================================

if ($aksi === 'edit') {

    // Ambil akun yang akan diedit
    $stmt = mysqli_prepare(
        $conn,
        "SELECT id, role FROM users WHERE id = ? LIMIT 1"
    );

    if (!$stmt) {
        error_log('Edit Check Prepare Error: ' . mysqli_error($conn));
        prosesResponse('Terjadi kesalahan saat memeriksa akun.', 'users.php');
    }

    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);

    mysqli_stmt_bind_result($stmt, $targetId, $targetRole);

    $userExists = mysqli_stmt_fetch($stmt);

    mysqli_stmt_close($stmt);

    if (!$userExists) {
        prosesResponse('Akun tidak ditemukan.', 'users.php');
    }

    if (!in_array($targetRole, ['admin', 'user'], true)) {
        prosesResponse('Role akun tidak valid.', 'users.php');
    }

    // Role sengaja tidak diambil dari POST.
    // Role akun tetap dipertahankan seperti sebelumnya.

    $stmt = mysqli_prepare(
        $conn,
        "UPDATE users
         SET name = ?, email = ?
         WHERE id = ?"
    );

    if (!$stmt) {
        error_log('Update Prepare Error: ' . mysqli_error($conn));
        prosesResponse('Terjadi kesalahan saat memperbarui akun.', 'users.php');
    }

    mysqli_stmt_bind_param(
        $stmt,
        'ssi',
        $name,
        $email,
        $id
    );

    $updated = mysqli_stmt_execute($stmt);

    if (!$updated) {

        $errorCode = mysqli_stmt_errno($stmt);

        error_log('Update User Error: ' . mysqli_stmt_error($stmt));

        mysqli_stmt_close($stmt);

        if ($errorCode === 1062) {
            prosesResponse('Email sudah digunakan akun lain.', 'users.php');
        }

        prosesResponse('Gagal memperbarui akun.', 'users.php');
    }

    mysqli_stmt_close($stmt);

    // Perbarui token
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    prosesResponse(
        'Informasi akun berhasil diperbarui.',
        'users.php'
    );
}

