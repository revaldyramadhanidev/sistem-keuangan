# Sistem Keuangan

Aplikasi pengelolaan keuangan berbasis PHP Native dan MySQL untuk membantu pengguna mencatat transaksi serta memantau kondisi keuangan melalui dashboard dan laporan.

## Fitur

### Admin
- Dashboard ringkasan data keuangan.
- Manajemen pengguna.
- Manajemen kategori transaksi.
- Pengelolaan dan pemantauan transaksi.
- Laporan keuangan.
- Ekspor laporan ke PDF dan Excel.
- Pengaturan akun dan pengelolaan password pengguna.

### User
- Dashboard pengguna.
- Pencatatan dan pengelolaan transaksi.
- Pengelolaan kategori transaksi.
- Riwayat dan laporan transaksi.
- Ekspor laporan ke PDF dan Excel.
- Pengaturan akun dan password.

## Teknologi

- PHP Native
- MySQL
- HTML, CSS, dan JavaScript
- Bootstrap 5.3.3
- Bootstrap Icons 1.11.3
- Chart.js
- FPDF
- Composer (untuk dependensi PHP)

## Persyaratan

- PHP 8.x (sesuaikan dengan versi yang didukung dependensi proyek)
- MySQL atau MariaDB
- Apache
- Composer
- XAMPP atau lingkungan server PHP/MySQL lainnya

## Instalasi

1. Clone repository:

   ```bash
   git clone https://github.com/revaldyramadhanidev/sistem-keuangan.git
   ```

2. Pindahkan folder proyek ke direktori web server, misalnya `htdocs` pada XAMPP.

3. Masuk ke direktori proyek:

   ```bash
   cd sistem-keuangan
   ```

4. Pasang dependensi Composer:

   ```bash
   composer install
   ```

5. Buat database baru melalui phpMyAdmin atau MySQL.

6. Siapkan struktur tabel database sesuai skema proyek. Jika file SQL skema disediakan, impor file tersebut ke database yang baru dibuat.

7. Siapkan `config/database.php` secara lokal menggunakan pengaturan host, username, password, dan nama database milikmu. File ini tidak disertakan dalam repository karena berisi konfigurasi lokal. Jangan unggah kredensial database ke repository publik.

8. Jalankan Apache dan MySQL melalui XAMPP.

9. Buka aplikasi melalui browser, misalnya:

   ```text
   http://localhost/sistem-keuangan/
   ```

## Struktur Direktori

```text
sistem-keuangan/
├── admin/       # Halaman dan proses untuk Admin
├── assets/      # CSS dan aset pendukung, termasuk FPDF
├── auth/        # Login dan logout
├── config/      # Helper dan konfigurasi lokal
├── partials/    # Komponen layout
├── user/        # Halaman dan proses untuk User
├── composer.json
├── composer.lock
├── index.php
└── README.md
```

## Keamanan dan Data

- Gunakan database lokal atau database khusus demo.
- Jangan memasukkan data pribadi, kredensial, password, atau dump database produksi ke repository publik.
- Buat akun awal secara lokal dan jangan menyimpan kredensial aktif di repository.
- Sesuaikan konfigurasi server sebelum aplikasi digunakan di lingkungan produksi.

## Pengembang

**Revaldy Ramadhani**

Repository: https://github.com/revaldyramadhanidev/sistem-keuangan

---

Dibuat sebagai proyek portofolio pengembangan aplikasi web.
