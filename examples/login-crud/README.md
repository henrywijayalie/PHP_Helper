# Mini Project — Login & Master User (MySQL)

Contoh aplikasi PHP native yang menggunakan kesembilan helper melalui satu entry point. Database **MySQL 8.x**, PDO dengan driver pdo_mysql, InnoDB, PHP 8.2+. Tidak ada SQLite, Composer, framework, atau password bawaan.

## Menu

- Login: username/password, session ID regeneration, CSRF, pesan gagal generik.
- Dashboard: nama, role, tanggal Indonesia; admin melihat total user dan user aktif.
- Master User (ADMIN): tambah, daftar dengan pagination, edit username/nama/role/status/password, hapus dengan konfirmasi POST.
- Logout: POST + CSRF, penghancuran server session dan cookie.

USER biasa hanya bisa mengakses Dashboard. Role dan status diperiksa ulang dari MySQL pada setiap protected request. Password, perubahan role dan status menaikkan auth_version agar session lama tidak berlaku. Admin tidak boleh menghapus, menonaktifkan atau menurunkan role dirinya sendiri. Perubahan privileged memeriksa actor dalam transaksi dengan row lock.

## Instalasi tanpa terminal (localhost dan shared hosting)

Persyaratan: web server PHP 8.2+, PDO MySQL, session storage writable, MySQL 8.x/InnoDB, akses File Manager/FTP dan phpMyAdmin atau panel database setara. Tidak perlu PowerShell, SSH, Python, Composer atau environment variable OS.

### 1. Upload dan siapkan database

**Shared hosting / cPanel:** simpan folder PHP_Helper di luar public_html. Salin hanya isi examples/login-crud/public/ ke public_html. Struktur yang didukung langsung oleh _bootstrap.php:

```text
/home/username/
  PHP_Helper/
    helper.php
    ... seluruh modul ...
    examples/login-crud/
      .env
      bootstrap.php
      schema.sql
      public/
  public_html/
    _bootstrap.php
    login.php
    index.php
    setup.php
    style.css
```

Aktifkan tampilan hidden files pada File Manager. Jangan upload seluruh repo ke public_html. Jika panel mendukung document root khusus, alternatifnya arahkan domain langsung ke PHP_Helper/examples/login-crud/public. Untuk localhost gunakan Apache/IIS/Nginx dengan document root tersebut, atau mapping yang hanya mengekspos folder public. Simpan private files di luar document root global. Jangan mengandalkan .gitignore untuk menolak akses HTTP.

Buat database dan user MySQL melalui panel hosting, hubungkan user ke database, lalu import schema.sql melalui tab Import di phpMyAdmin. Gunakan database baru yang kosong. Nama database dan username cPanel mungkin memakai prefix akun; salin nama lengkapnya. Runtime hanya memerlukan SELECT, INSERT, UPDATE, DELETE; import schema dilakukan oleh user yang memiliki CREATE. Gunakan strict SQL mode. Untuk instalasi yang sudah berjalan sebelum penambahan app_installation, backup dan import migration-lock-existing.sql sekali (jangan import schema ulang); migration mengunci setup permanen.

### 2. Isi file .env

Melalui File Manager, copy .env.example menjadi .env di PHP_Helper/examples/login-crud/ lalu edit. Gunakan nama dan password MySQL yang sebenarnya.

```ini
APP_ENV=production
APP_BASE_PATH=""
SETUP_TOKEN="GANTI_DENGAN_TOKEN_ACAK_MINIMAL_24_KARAKTER"
DB_HOST=localhost
DB_PORT=3306
DB_NAME=nama_database
DB_USER=nama_user_database
DB_PASSWORD="password_database"
SESSION_IDLE_TIMEOUT=900
SESSION_ABSOLUTE_TIMEOUT=28800
SESSION_SECURE=true
SESSION_SAMESITE=Lax
SESSION_NAME=PHHELPERDEMO
APP_LOG_ROOT=""
LICENSE_PATH=license.lic
LICENSE_SERVER_URL=https://license.example.com/validate.php
```

Token harus rahasia, unik dan acak (gunakan password manager, jangan gunakan contoh literal); hanya dipakai sekali untuk setup. Kosongkan setelah berhasil. EnvHelper membaca .env langsung, tanpa getenv/putenv. Jangan commit atau taruh di direktori yang bisa diakses HTTP.

Untuk localhost HTTP, atur APP_ENV=development dan SESSION_SECURE=false; hanya untuk loopback. Pada HTTPS hosting gunakan production/true. APP_BASE_PATH kosong jika URL berada di root domain; jika URL /demo/login.php maka isi APP_BASE_PATH=/demo. Untuk subfolder, map hanya public ke /demo dan sesuaikan path private bootstrap pada _bootstrap.php jika folder fisik berbeda. APP_LOG_ROOT opsional, harus sudah ada, writable, dan di luar public/document root. DB_PASSWORD kosong hanya diperbolehkan di development.

### 3. Buat administrator dari browser

Buka https://domain-anda/setup.php (atau URL subfolder yang dikonfigurasi). Masukkan SETUP_TOKEN yang ada di .env, username, nama, password (12–72 byte) dan konfirmasi. Form memakai CSRF dan POST; token tidak masuk URL. Setup menolak token kosong/pendek, token salah, database yang sudah punya user, atau installation state yang sudah selesai. Pembuatan admin dan penandaan selesai dilakukan dalam satu transaksi dengan row lock.

Setelah berhasil, browser diarahkan ke login. Buka login.php, masuk dengan akun baru, lalu gunakan Dashboard dan Master User. Kosongkan SETUP_TOKEN di .env dan, jika tidak dibutuhkan, hapus setup.php dari direktori publik. Database tetap menyimpan status instalasi; mengubah token tidak membuka installer kembali. Jangan reset installation state untuk recovery admin.

### Opsional: development tooling

Jika tersedia, developer dapat menjalankan PHP built-in server dari root repository: php -S 127.0.0.1:8080 -t examples/login-crud/public. Pada checkout repository developer, CLI create-admin.php dan wrapper create-admin.py tersedia sebagai alternatif installer pertama, memakai lock database yang sama. File Python tidak disertakan dalam ZIP release; gunakan setup.php di browser. Semua perintah ini opsional, bukan persyaratan instalasi atau runtime.

## License validation

LicenseHelper V3 memeriksa lisensi online sekali setelah username/password valid. Letakkan license.lic di samping .env dan isi LICENSE_SERVER_URL HTTPS milik vendor. Generator berada di examples/license-server dan tidak boleh ikut deployment customer. Login/logout tetap dapat digunakan bila lisensi hilang, expired, belum aktif, revoked, tidak terdaftar, atau server gagal. Dashboard, Master User, dan POST CRUD ditolak server-side dengan HTTP 403 sebelum bisnis dijalankan; menu tidak dirender. Session menyimpan hasil, dan expiry diperiksa lokal tanpa request baru. Setelah renewal atau recovery server, logout dan login ulang. Revocation atau penggantian file baru diketahui pada login berikutnya. Format offline lama harus diterbitkan ulang. [Dokumentasi](../../docs/LicenseHelper.md).

## Pengujian developer (opsional)

```powershell
php -l examples/login-crud/bootstrap.php
php -l examples/login-crud/create-admin.php
php -l examples/login-crud/public/login.php
php -l examples/login-crud/public/index.php
php EnvHelper/EnvHelperTest.php
php LicenseHelper/LicenseHelperTest.php
php SessionHelper/SessionHelperTest.php
python SessionHelper/SessionHelperHttpTest.py
```

End-to-end (khusus database fixture, server lokal root URL sudah berjalan, admin aktif, dan license.lic terdaftar serta valid pada server HTTPS vendor):

```powershell
python examples/login-crud/HttpTest.py
```

Test runner meminta username admin dan password secara interaktif (password tersembunyi) menggunakan Python 3 stdlib, default http://127.0.0.1:8080, membuat user fixture unik, menguji login, akses ADMIN/USER, CSRF, CRUD dan logout, lalu menghapus fixture jika memungkinkan. Jika gagal, bersihkan fixture di database uji. Jangan jalankan pada production.

### Checklist setup web (manual, database fixture baru)

- Token kosong: setup 404; token salah dengan CSRF valid: 403; CSRF salah: 403.
- Token benar dengan password invalid atau konfirmasi salah: tidak ada user yang dibuat.
- Token benar dan data valid: satu admin tersimpan, installed_at terisi, redirect login.
- Akses setup kembali atau submit paralel: tidak boleh membuat admin kedua. Uji juga kegagalan DB sebelum commit dan pastikan kedua perubahan rollback.
- Uji login, logout, CRUD ADMIN/USER, redirect dan link pada root dan subfolder.
- Pastikan URL .env dan bootstrap privat tidak dapat diakses dari HTTP.

Checklist setup dan deployment ini belum dieksekusi terhadap MySQL atau hosting nyata.

## Status dan batasan

EnvHelper: PHP 8.4.24 CLI, 40 PASS, 0 FAIL. SessionHelper: local PHP 8.4.24, 46 CLI + 11 HTTP PASS. Mini project MySQL: source dan runner tersedia; **live MySQL end-to-end, browser setup dan deployment shared hosting NOT TESTED** karena environment pembuat tidak memiliki pdo_mysql atau MySQL server. Jangan menganggap suite SessionHelper sebagai bukti CRUD MySQL sudah lulus.

Contoh ini bukan production authentication system. Perlu rate limiting/brute-force protection terpusat, MFA/recovery bila dibutuhkan, audit log perubahan user, kebijakan password, monitoring, pengujian concurrency/deadlock, TLS, backup, dan hardening deployment. Logout hanya membatalkan session yang digunakan; perubahan password/role/status membatalkan akses session lama pada request berikutnya melalui auth_version. Session timeout berasal dari awal session termasuk waktu sebelum login. Akses database dibatasi oleh hak user aplikasi, bukan UI saja.

[Lihat dokumentasi SessionHelper](../../docs/SessionHelper.md) · [QueryHelper V2](../../docs/QueryHelper.md)
