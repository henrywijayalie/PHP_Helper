# Mini Project — Login & Master User (MySQL)

Contoh aplikasi PHP native yang menggunakan kedelapan helper melalui satu entry point. Database **MySQL 8.x**, PDO dengan driver pdo_mysql, InnoDB, PHP 8.2+. Tidak ada SQLite, Composer, framework, atau password bawaan.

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

## 2. Konfigurasi file .env

Dari root repository:

```powershell
Copy-Item examples/login-crud/.env.example examples/login-crud/.env
```

Edit examples/login-crud/.env menggunakan editor. Isi password MySQL sesuai akun yang dibuat pada langkah 1.

```ini
APP_ENV=development
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=php_helper_demo
DB_USER=php_helper_app
DB_PASSWORD="ISI_PASSWORD_MYSQL_ANDA"
SESSION_IDLE_TIMEOUT=900
SESSION_ABSOLUTE_TIMEOUT=28800
SESSION_SECURE=false
SESSION_SAMESITE=Lax
SESSION_NAME=PHHELPERDEMO
APP_LOG_ROOT=""
```

EnvHelper membaca file ini langsung tanpa environment variable OS. File .env aktual tidak boleh di-commit; .gitignore mengabaikannya. Hanya .env.example masuk repository. Simpan di luar public/ dengan izin baca terbatas. Password kosong hanya diizinkan pada APP_ENV=development dan harus didefinisikan secara eksplisit; gunakan password kuat untuk akun database. Jika APP_LOG_ROOT diisi, direktori harus sudah ada, writable dan di luar public/. Gunakan single quote untuk path Windows atau escape backslash dalam double quote.

SESSION_SECURE=false hanya untuk development loopback, jangan gunakan di balik reverse proxy yang mengekspos aplikasi. Untuk deployment HTTPS atur APP_ENV=production dan SESSION_SECURE=true. Nama/timeout session dibaca dari .env. Route login contoh tetap /login.php.

Pastikan driver PDO MySQL tersedia dengan `php -m`.

## 3. Buat admin pertama

Gunakan password sendiri minimal 12 byte, maksimal 72 byte, tanpa NUL. Password tidak disimpan di .env maupun diteruskan melalui environment variable atau argument command line.

```powershell
python examples/login-crud/create-admin.py admin "Administrator"
```

Wrapper Python 3 bersifat opsional, meminta password dengan input tersembunyi serta konfirmasi, lalu meneruskannya ke stdin PHP. Jika tidak menggunakan Python, jalankan `php examples/login-crud/create-admin.php admin "Administrator"` lalu masukkan password melalui stdin; input terminal langsung mungkin terlihat. Aplikasi PHP tidak memerlukan Python saat runtime.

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
php EnvHelper/EnvHelperTest.php
php SessionHelper/SessionHelperTest.php
python SessionHelper/SessionHelperHttpTest.py
```

End-to-end (khusus database fixture, server sudah berjalan, admin aktif):

```powershell
python examples/login-crud/HttpTest.py
```

Test runner meminta username admin dan password secara interaktif (password tersembunyi) menggunakan Python 3 stdlib, default http://127.0.0.1:8080, membuat user fixture unik, menguji login, akses ADMIN/USER, CSRF, CRUD dan logout, lalu menghapus fixture jika memungkinkan. Jika gagal, bersihkan fixture di database uji. Jangan jalankan pada production.

## Status dan batasan

EnvHelper: PHP 8.4.24 CLI, 40 PASS, 0 FAIL. SessionHelper: local PHP 8.4.24, 46 CLI + 11 HTTP PASS. Mini project MySQL: source dan runner tersedia; **live MySQL end-to-end NOT TESTED** karena environment pembuat tidak memiliki pdo_mysql atau MySQL server. Jangan menganggap suite SessionHelper sebagai bukti CRUD MySQL sudah lulus.

Contoh ini bukan production authentication system. Perlu rate limiting/brute-force protection terpusat, MFA/recovery bila dibutuhkan, audit log perubahan user, kebijakan password, monitoring, pengujian concurrency/deadlock, TLS, backup, dan hardening deployment. Logout hanya membatalkan session yang digunakan; perubahan password/role/status membatalkan akses session lama pada request berikutnya melalui auth_version. Session timeout berasal dari awal session termasuk waktu sebelum login. Akses database dibatasi oleh hak user aplikasi, bukan UI saja.

[Lihat dokumentasi SessionHelper](../../docs/SessionHelper.md) · [QueryHelper V2](../../docs/QueryHelper.md)
