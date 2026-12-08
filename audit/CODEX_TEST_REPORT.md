# Laporan pengujian independen issue #1

Target `5edddf1b31dfafc8aefcafdfae3ed67bcf5e326f` pada branch `audit/codex-full-helper`. Pengujian baru memakai Windows x64 pada 8 Desember 2026 WIB. Semua data sintetis. LicenseHelper hanya termuat sebagai deklarasi saat hub diuji. Suite lisensi, generator, registry, API, server, HTTPS dan enforcement berstatus **NOT TESTED**, sesuai cakupan issue. [Issue #1](https://github.com/henrywijayalie/PHP_Helper/issues/1).

## Matriks regresi

PHP 8.3 berasal dari instalasi workstation. Tiga versi lain berasal dari ZIP resmi Windows yang diekstrak ke folder fixture. Semua memakai PDO dari masing-masing runtime. MySQL 8.2.0, PostgreSQL 15.5 dan MariaDB 11.4.10 adalah instance audit loopback dengan direktori data terpisah. [Arsip PHP Windows](https://downloads.php.net/~windows/releases/).

| Helper/suite pada checkout Windows | PHP 8.2.36 | PHP 8.3.0 | PHP 8.4.28 | PHP 8.5.13 | Keterangan |
|---|---:|---:|---:|---:|---|
| Lint PHP yang dicakup | 35 PASS | 35 PASS | 35 PASS | 35 PASS | File khusus licensing dikecualikan. |
| HelperHubTest | 36 PASS | 36 PASS | 36 PASS | 36 PASS | Deklarasi hub dan smoke check helper. |
| QueryHelper, SQLite | 45 PASS | 45 PASS | 45 PASS | 45 PASS | 42 hasil integrasi dan 3 fault injection per PHP. SQLite 3.40.0 pada PHP 8.3.0, SQLite 3.54.1 pada tiga runtime portabel. |
| QueryHelper, MySQL | 42 PASS | 42 PASS | 42 PASS | 42 PASS | Termasuk transfer dari SQLite. |
| QueryHelper, PostgreSQL | 41 PASS | 41 PASS | 41 PASS | 41 PASS | Termasuk transfer dari SQLite, BYTEA, sequence, dan COPY. |
| QueryHelper, MariaDB | 42 PASS | 42 PASS | 42 PASS | 42 PASS | Schema utf8mb4. Termasuk transfer dari SQLite. |
| QueryHelper, SQL Server | 2 NOT TESTED | 2 NOT TESTED | 2 NOT TESTED | 2 NOT TESTED | Driver PDO SQL Server dan instance terisolasi tidak tersedia. |
| LogHelper | 17 PASS, 1 FAIL | 17 PASS, 1 FAIL | 17 PASS, 1 FAIL | 17 PASS, 1 FAIL | Assert native format gagal pada CRLF. Concurrent 4 × 40, chaining, redaksi, dan fatal routing lulus. |
| DateHelper | 15 PASS | 15 PASS | 15 PASS | 15 PASS | Bagian dari UtilitiesTest. |
| NumberHelper | 18 PASS | 18 PASS | 18 PASS | 18 PASS | Bagian dari UtilitiesTest. |
| StringHelper | 11 PASS | 11 PASS | 11 PASS | 11 PASS | Bagian dari UtilitiesTest. |
| ValidationHelper | 18 PASS | 18 PASS | 18 PASS | 18 PASS | Bagian dari UtilitiesTest. |
| EnvHelper | 0 PASS, 1 FAIL | 0 PASS, 1 FAIL | 0 PASS, 1 FAIL | 0 PASS, 1 FAIL | Fixture checkout menghasilkan CRCRLF. Blob Git berakhiran LF lulus 40/40 pada setiap runtime. |
| SessionHelper CLI | 46 PASS | 46 PASS | 46 PASS | 46 PASS | Session HTTP dijalankan terpisah. |
| ComponentHelper PHP | 23 PASS | 23 PASS | 23 PASS | 23 PASS | Browser dijalankan terpisah. |
| CsvHelper | 35 PASS | 35 PASS | 35 PASS | 35 PASS | Termasuk stream 100.000 baris. |
| PdfHelper | 19 PASS | 19 PASS | 19 PASS | 19 PASS | Termasuk layout, image, dan validasi file. |

QueryHelper dijalankan dengan daftar driver wajib eksplisit. Hasil integrasi akhir per PHP adalah 170 PASS, 0 FAIL, dan 2 NOT TESTED. Pada percobaan pertama MariaDB, schema default memakai latin1. Dua tes Unicode gagal pada setiap PHP dengan SQLSTATE 22007, errno 1366 pada reproduksi native. Tes yang sama lulus pada schema utf8mb4 dengan charset koneksi tetap utf8mb4. Pada PHP 8.5, suite standalone dengan display_errors aktif mencetak satu deprecation sebelum baris JSON sehingga consumer JSON ketat gagal walau proses exit 0. [Ringkasan mesin](evidence/regression-summary.ndjson) · [Temuan QA-03](CODEX_FINDINGS.md#temuan-audit-issue-1).

## Tes tambahan dan temuan

IndependentTest.php memberi **21 PASS dan 2 FAIL per runtime**. Rincian PASS per helper adalah Query 3, Date 2, Number 2, String 2, Validation 2, Env 2, Session 2, Component 2, CSV 2, PDF 1, Log 1.

| Cakupan | Aktual |
|---|---|
| Query Q-01 sampai Q-03 | Binding marker literal, nama invalid, batas pagination, release cursor, kepemilikan sesi transaksi pengganti, rekonsiliasi bulk rollback serta rollback warning non-strict MySQL lulus. Suite repository juga menguji fault commit dan rollback, warning policy, dan transfer lintas database. |
| Env E-01 dan E-02 | BOM/CRLF eksplisit, Unicode, pemisahan OS env, redaksi debug, duplicate key, CRCRLF invalid, path wrapper, dan batas byte lulus. |
| Session HTTP repository, PHP 8.3.0 | 11 PASS. Redirect, cookie Secure/HttpOnly/SameSite, API 401, fixation, idle expiry, dan logout. SE-01 juga memverifikasi absolute expiry dengan aktivitas yang masih baru. |
| Log junction Windows | PASS pada PHP 8.3.0. Pengujian membuat junction dari subdirektori log ke direktori sintetis di luar mirror root. Write ditolak dan file tujuan tidak muncul. |
| CSV C-03 | **FAIL**. Stream menyimpan 4 byte dan helper melaporkan row berhasil. |
| CSV C-04 | **FAIL terhadap ekspektasi grammar ketat**. Quote terakhir yang tidak ditutup diterima oleh validator struktural. |
| FPDF upstream | Lima blob cocok dengan tag Setasign/FPDF 1.9.0. File PHP, file lisensi, dan tiga font Helvetica. [Tree upstream](https://github.com/Setasign/FPDF/tree/1.9.0) · [Manifest sumber](../PdfHelper/vendor/fpdf/UPSTREAM.md). |
| Packaging | **FAIL**. 2 dari 12 dependency hub absen dari manifest runtime beserta 5 resource FPDF. Scan nama tracked menemukan 0 kecocokan file kredensial menurut ekstensi/dotenv yang diperiksa. Pencarian pola private key serta token AWS/GitHub pada area in-scope juga tidak menemukan kecocokan. |

POSIX ACL, deny-write pada server nyata, reverse proxy produksi, dan kontensi setup paralel belum diuji. [Temuan dan reproduksi](CODEX_FINDINGS.md).

## Browser dan integrasi MySQL

- **Komponen.** BrowserTest memberi 23 PASS pada Chromium 159.0.8154.6 melalui Playwright 1.65.3. SHA-256 byte CDN adalah `sha256-hjRvPkFLO1JGZFMXGrzdpG6TlsHDyjp4PQeqLWRcMzk=` dan cocok dengan atribut SRI. Browser mengonfirmasi jQuery 4.1.0 full build, typed get/set, leading zero, disable, event tunggal, dan label dinamis sebagai teks. Tes tambahan memakai HTTP JSON loopback dan memverifikasi `007`, 0 node markup, dan 1 event. [CDN resmi](https://code.jquery.com/jquery-4.1.0.min.js) · [Bukti browser](evidence/component-browser.json).
- **Contoh login CRUD pada MySQL 8.2.0.** Setup asli diuji pada root dan mapping server `/demo` dengan library serta .env di luar document root. Request langsung ke file privat memberi 404. Setup tanpa CSRF ditolak, setup sah membuat admin dan mengunci installer, dan login asli menolak CSRF hilang serta password salah. PHP development server memakai ini CLI yang sama agar driver PDO tersedia. Subfolder memakai mapping server ke public, sesuai skenario deployment.
- **Pascalogin.** Aplikasi audit terpisah memakai schema MySQL contoh dan identitas sintetis yang dibuat oleh setup. Fixture memeriksa login, rotasi session, role USER/ADMIN, CSRF, create, duplikat, read, update, delete, rollback, dan logout. Total **18 PASS per layout** mencakup setup asli dan aplikasi fixture. Login produksi dengan validasi lisensi dan CRUD produksi yang dijaga enforcement berstatus **NOT TESTED**. [Bukti integrasi](evidence/http-audit.ndjson).

## Reproduksi

```powershell
python audit/RunSuites.py --out D:/temp/issue1-php83 --require sqlite,mysql,mariadb,pgsql
python audit/RunSuites.py --php D:/temp/php84/php.exe --portable --out D:/temp/issue1-php84 --require sqlite,mysql,mariadb,pgsql
python SessionHelper/SessionHelperHttpTest.py
python ComponentHelper/BrowserTest.py
python audit/BrowserAudit.py
python audit/HttpAudit.py --port 53397 --password-file D:/temp/mysql-fixture-password
python audit/LogJunctionAudit.py
python audit/PackageAudit.py
```

Siapkan server disposable dan variabel `QH_TEST_<DRIVER>_DSN`, `_USER`, serta `_PASSWORD`, dengan `<DRIVER>` berupa MYSQL, MARIADB, PGSQL, atau SQLSRV. Sesuaikan daftar require dengan engine yang benar-benar disiapkan. HttpAudit.py membuat dan menghapus schema sintetis bernama `audit_crud_<random>` pada instance MySQL loopback yang ditentukan. Tes browser membutuhkan Chromium melalui Playwright dan internet untuk jQuery. Exit 1 dari IndependentTest, PackageAudit, atau runner gabungan diharapkan selama temuan yang dicatat belum ditangani. [Benchmark dan render](CODEX_BENCHMARK.md).
