# Mini Project — Login & Master User (MySQL)

Contoh aplikasi PHP native yang menggunakan ketujuh helper melalui satu entry point. Database **MySQL 8.x**, PDO dengan driver pdo_mysql, InnoDB, PHP 8.2+. Tidak ada SQLite, Composer, framework, atau password bawaan.

## Menu

- Login: username/password, session ID regeneration, CSRF, pesan gagal generik.
- Dashboard: nama, role, tanggal Indonesia; admin melihat total user dan user aktif.
- Master User (ADMIN): tambah, daftar dengan pagination, edit username/nama/role/status/password, hapus dengan konfirmasi POST.
- Logout: POST + CSRF, penghancuran server session dan cookie.

USER biasa hanya bisa mengakses Dashboard. Role dan status diperiksa ulang dari MySQL pada setiap protected request. Password, perubahan role dan status menaikkan auth_version agar session lama tidak berlaku. Admin tidak boleh menghapus, menonaktifkan atau menurunkan role dirinya sendiri. Perubahan privileged memeriksa actor dalam transaksi dengan row lock.

## 1. Siapkan database khusus

Buat database kosong dengan user aplikasi terpisah (jalankan sebagai administrator database). Ganti placeholder password dengan password kuat buatan Anda. Jangan menggunakan database produksi.

```sql
CREATE DATABASE php_helper_demo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'php_helper_app'@'127.0.0.1' IDENTIFIED BY 'REPLACE_WITH_STRONG_DB_PASSWORD';
GRANT SELECT, INSERT, UPDATE, DELETE ON php_helper_demo.* TO 'php_helper_app'@'127.0.0.1';
```

Import schema sebagai administrator atau user migration yang memiliki hak CREATE TABLE. Dari root repository:

```sh
mysql -u root -p php_helper_demo < examples/login-crud/schema.sql
```

Di PowerShell, gunakan MySQL client interaktif: `mysql -u root -p php_helper_demo`, lalu jalankan `SOURCE examples/login-crud/schema.sql;` dari root repository. Sesuaikan account host dengan konfigurasi MySQL Anda. Gunakan strict SQL mode dan InnoDB.

## 2. Konfigurasi (PowerShell)

Dari root repository:

```powershell
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '3306'
$env:DB_NAME = 'php_helper_demo'
$env:DB_USER = 'php_helper_app'
$env:DB_PASSWORD = 'REPLACE_WITH_YOUR_DB_PASSWORD'
$env:APP_LOCAL_HTTP = '1'
php -m
```

Pastikan PDO dan pdo_mysql tersedia. DB_PASSWORD harus diisi melalui konfigurasi runtime yang aman; jangan commit nilai sebenarnya. APP_LOCAL_HTTP=1 hanya untuk HTTP loopback development; hapus pada HTTPS production. Opsional: APP_LOG_ROOT menunjuk direktori log absolut writable di luar document root; error aplikasi dicatat dengan pesan disamarkan.

## 3. Buat admin pertama

Tentukan sendiri password minimal 12 byte dan maksimal 72 byte, tanpa NUL. Environment variable harus hanya tersedia bagi proses tepercaya.

```powershell
$env:APP_ADMIN_PASSWORD = 'REPLACE_WITH_YOUR_ADMIN_PASSWORD'
php examples/login-crud/create-admin.php admin "Administrator"
Remove-Item Env:APP_ADMIN_PASSWORD
```

Password disimpan dengan password_hash(PASSWORD_DEFAULT), bukan plaintext. Username harus unik. Tidak ada seed credential.

## 4. Jalankan

```powershell
php -S 127.0.0.1:8080 -t examples/login-crud/public
```

Buka http://127.0.0.1:8080/login.php. Login memakai username dan password yang dibuat sebelumnya. Untuk Apache/IIS/Nginx, atur document root ke folder public dan pasang aplikasi pada root URL; contoh ini menggunakan path absolut /login.php dan /index.php. Jangan mengekspos folder repository, bootstrap, schema, test, atau create-admin.php lewat web.

## 5. Pengujian

```powershell
php -l examples/login-crud/bootstrap.php
php -l examples/login-crud/create-admin.php
php -l examples/login-crud/public/login.php
php -l examples/login-crud/public/index.php
php SessionHelper/SessionHelperTest.php
python SessionHelper/SessionHelperHttpTest.py
```

End-to-end (khusus database fixture, server sudah berjalan, admin aktif):

```powershell
$env:APP_TEST_ADMIN_USER = 'admin'
$env:APP_TEST_ADMIN_PASSWORD = 'YOUR_CREATED_ADMIN_PASSWORD'
python examples/login-crud/HttpTest.py
Remove-Item Env:APP_TEST_ADMIN_PASSWORD
```

Test runner menggunakan Python 3 stdlib, default http://127.0.0.1:8080, membuat user fixture unik, menguji login, akses ADMIN/USER, CSRF, CRUD dan logout, lalu menghapus fixture jika memungkinkan. Jika gagal, bersihkan fixture di database uji. Jangan jalankan pada production.

## Status dan batasan

SessionHelper: local PHP 8.4.24, 46 CLI + 11 HTTP PASS. Mini project MySQL: source dan runner tersedia; **live MySQL end-to-end NOT TESTED** karena environment pembuat tidak memiliki pdo_mysql atau MySQL server. Jangan menganggap suite SessionHelper sebagai bukti CRUD MySQL sudah lulus.

Contoh ini bukan production authentication system. Perlu rate limiting/brute-force protection terpusat, MFA/recovery bila dibutuhkan, audit log perubahan user, kebijakan password, monitoring, pengujian concurrency/deadlock, TLS, backup, dan hardening deployment. Logout hanya membatalkan session yang digunakan; perubahan password/role/status membatalkan akses session lama pada request berikutnya melalui auth_version. Session timeout berasal dari awal session termasuk waktu sebelum login. Akses database dibatasi oleh hak user aplikasi, bukan UI saja.

[Lihat dokumentasi SessionHelper](../../docs/SessionHelper.md) · [QueryHelper V2](../../docs/QueryHelper.md)
