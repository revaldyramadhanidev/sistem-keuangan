<?php
/*
|--------------------------------------------------------------------------
| 1. SESSION
|--------------------------------------------------------------------------
*/

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| 2. DATABASE CONNECTION
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../config/database.php';

/*
|--------------------------------------------------------------------------
| 3. AMBIL DATA SESSION
|--------------------------------------------------------------------------
*/

$userId = isset($_SESSION['user_id'])
    ? (int) $_SESSION['user_id']
    : 0;

$sessionToken = $_SESSION['session_token'] ?? '';

/*
|--------------------------------------------------------------------------
| 4. HAPUS TOKEN MILIK SESSION INI SAJA
|--------------------------------------------------------------------------
*/

if ($userId > 0 && $sessionToken !== '') {

    $stmt = mysqli_prepare(
        $conn,
        "UPDATE users
         SET session_token = NULL
         WHERE id = ?
         AND session_token = ?
         LIMIT 1"
    );

    if ($stmt) {
        mysqli_stmt_bind_param(
            $stmt,
            'is',
            $userId,
            $sessionToken
        );

        if (!mysqli_stmt_execute($stmt)) {
            error_log('Logout: ' . mysqli_stmt_error($stmt));
        }

        mysqli_stmt_close($stmt);
    } else {
        error_log('Logout: Gagal menyiapkan query penghapusan token.');
    }
}

/*
|--------------------------------------------------------------------------
| 5. HAPUS SESSION PHP
|--------------------------------------------------------------------------
*/

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

session_destroy();

/*
|--------------------------------------------------------------------------
| 6. REDIRECT
|--------------------------------------------------------------------------
*/

header('Location: login.php');
exit;