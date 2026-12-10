<?php
/*
|--------------------------------------------------------------------------
| REDIRECT LEGACY DELETE HANDLER
|--------------------------------------------------------------------------
| Penghapusan transaksi sekarang dipusatkan melalui
| proses_transaksi.php agar validasi dan CSRF konsisten.
*/

require_once __DIR__ . '/auth_check.php';

header("Location: daftar_transaksi.php");
exit;
