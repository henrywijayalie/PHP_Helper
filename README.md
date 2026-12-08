# PHP Helper

**Integrated release candidate 1.0.0-rc.2 (prepared, not yet published)** — [release notes, installation and package details](RELEASE.md). All named distribution ZIPs for RC.2 and later exclude Python files and caches. Python test/build tools are available only in the developer checkout. Full source is for maintainers; deploy the customer runtime package rather than the vendor license generator to customer servers. Production banking approval and full deployment integration tests remain pending.

Koleksi helper modular PHP native, minimum PHP 8.2. Tanpa Composer, framework, ORM, atau dependency pihak ketiga. QueryHelper memerlukan PDO dan driver database yang dipilih aplikasi saat koneksi digunakan.

## Instalasi dan penggunaan

Salin atau checkout seluruh struktur repository; jangan menyalin helper.php saja karena hub memerlukan file modul. Letakkan folder PHP_Helper di lokasi yang dapat dibaca aplikasi (idealnya di luar document root).

```php
require_once __DIR__ . '/PHP_Helper/helper.php';
```

Sesuaikan path dengan lokasi repository. Hub memuat tiga belas modul dengan require_once dan path __DIR__, tanpa koneksi, output, registrasi log otomatis, perubahan timezone, atau konfigurasi aplikasi. Penggunaan standalone setiap modul tetap didukung.

```php
require_once __DIR__ . '/PHP_Helper/helper.php';

$date = DateHelper::toCore('20/12/2026');
$amount = NumberHelper::add('1500000.50', '250000.25');
$masked = StringHelper::mask('1234567890');
$valid = ValidationHelper::email('user@example.com');
```

Daftarkan LogHelper secara eksplisit dan satu kali di bootstrap bila dibutuhkan:

```php
$logger = LogHelper::register(
    projectRoot: __DIR__,
    logRoot: 'D:/application-logs'
);
```

Gunakan direktori log yang writable dan berada di luar document root. Untuk QueryHelper, aplikasi menyediakan PDO sendiri:

```php
// Contoh fixture SQLite; aktifkan pdo_sqlite.
$pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
db_execute($pdo, 'CREATE TABLE nasabah (id INTEGER PRIMARY KEY, nama TEXT NOT NULL)');
db_insert($pdo, 'nasabah', ['id' => 1, 'nama' => 'Henry']);
$nasabah = db_select_one($pdo, 'nasabah', ['id' => 1]);
```

## Dokumentasi per helper

| Helper | Versi | Fungsi | Dokumentasi |
|---|---|---|---|
| QueryHelper | V2 | PDO, CRUD, query builder, transaksi, pagination, streaming, bulk copy | [API lengkap](docs/QueryHelper.md) |
| LogHelper | V1 | PHP error dan warning berdasarkan direktori sumber | [API dan konfigurasi](docs/LogHelper.md) |
| DateHelper | V1 | Kalender, format Indonesia, terbilang tanggal, yyyyMMdd | [API dan contoh](docs/DateHelper.md) |
| NumberHelper | V1 | Desimal eksak, pembulatan, format, terbilang angka | [API dan contoh](docs/NumberHelper.md) |
| StringHelper | V1 | UTF-8, masking, escaping, kemiripan | [API dan contoh](docs/StringHelper.md) |
| ValidationHelper | V1 | Validasi individual dan schema | [API dan contoh](docs/ValidationHelper.md) |
| SessionHelper | V1 | Session login, idle/absolute timeout, guard UI/API, cookie dan logout | [API dan konfigurasi](docs/SessionHelper.md) |
| EnvHelper | V1 | Konfigurasi file .env immutable, akses string/int/bool | [API dan format file](docs/EnvHelper.md) |
| LicenseHelper | V3 | Online license check once after login, session gate | [API dan arsitektur](docs/LicenseHelper.md) |
| ComponentHelper | V1 | Reusable form controls, scoped CSS, jQuery typed value API | [API dan contoh](docs/ComponentHelper.md) |

| CsvHelper | V1 | Streaming CSV import/export | [API dan contoh](docs/CsvHelper.md) |

| PdfHelper | V1 | PDF reports via bundled FPDF 1.9.0 | [API dan contoh](docs/PdfHelper.md) |

| EncryptionHelper | V1 | AES-256-GCM, HMAC, Argon2id, secure tokens | [API dan contoh](docs/EncryptionHelper.md) |

## Struktur

```text
PHP_Helper/
  helper.php
  HelperHubTest.php
  QueryHelper.php
  QueryHelperTest.php
  Benchmark.php
  Example.php
  BulkCopyExample.php
  ProofOfConcept.php
  ComponentHelper/
    ComponentHelper.php
    ComponentHelperTest.php
    BrowserTest.py
    TEST_REPORT.txt
    assets/
      component-helper.css
      component-helper.js
  LogHelper/
    LogHelper.php
    LogHelperTest.php
    README.md
    TEST_REPORT.txt
  LicenseHelper/
    LicenseHelper.php
    LicenseHelperTest.php
    TEST_REPORT.txt
  EnvHelper/
    EnvHelper.php
    EnvHelperTest.php
    TEST_REPORT.txt
  SessionHelper/
    SessionHelper.php
    SessionHelperTest.php
    SessionHelperHttpTest.py
    TEST_REPORT.txt
  Utilities/
    DateHelper.php
    NumberHelper.php
    StringHelper.php
    ValidationHelper.php
    UtilitiesTest.php
    README.md
    TEST_REPORT.txt
  EncryptionHelper/
    EncryptionHelper.php
    EncryptionHelperTest.php
  docs/
    EncryptionHelper.md
    QueryHelper.md
    LogHelper.md
    DateHelper.md
    NumberHelper.md
    StringHelper.md
    ValidationHelper.md
    SessionHelper.md
    EnvHelper.md
    LicenseHelper.md
    ComponentHelper.md
  examples/
    login-crud/  # Login, dashboard, Master User CRUD (MySQL)
    license-server/  # Vendor only: generator and validation API
    license-client/  # Separate client-side example
    component-demo/ # Standalone form controls demo
```

Dokumen audit QueryHelper tetap berada di root untuk mempertahankan struktur V2 dan kompatibilitas runner yang ada.

## Pengujian

Jalankan dari root repository:

```sh
php -l helper.php
php HelperHubTest.php
php EncryptionHelper/EncryptionHelperTest.php
php LogHelper/LogHelperTest.php
php EnvHelper/EnvHelperTest.php
php ComponentHelper/ComponentHelperTest.php
php LicenseHelper/LicenseHelperTest.php
php SessionHelper/SessionHelperTest.php
python SessionHelper/SessionHelperHttpTest.py
php Utilities/UtilitiesTest.php
php QueryHelperTest.php
```

HelperHubTest memeriksa loading dua belas modul, 16 fungsi QueryHelper, repeat inclusion, tidak adanya output, timezone/error handler, serta operasi dasar utilitas. Smoke test SQLite CRUD dijalankan apabila driver tersedia; jika tidak, dilaporkan NOT TESTED. Test runner masing-masing tetap merupakan pemeriksaan yang lebih lengkap.

Laporan historis sebelum penambahan SessionHelper: loader dan smoke test non-database lulus 28 pemeriksaan pada PHP 8.4.24 CLI dengan salinan lokal QueryHelper V1 dan helper V1 lainnya. Checkout V2 gabungan belum dapat dieksekusi di lingkungan lokal tersebut karena akses GitHub langsung dan driver PDO tidak tersedia. Jalankan ulang test pada branch integrasi ini sebelum deployment. Status pengujian V2 asli ada pada laporan Codex, bukan bukti uji ulang integrasi.

SessionHelper V1 diuji secara lokal: 46 CLI dan 11 HTTP PASS pada PHP 8.4.24. Integration test hub yang diperluas perlu dijalankan ulang terhadap checkout lengkap. [Laporan SessionHelper](SessionHelper/TEST_REPORT.txt).

EnvHelper V1: 40 PASS, 0 FAIL pada PHP 8.4.24 CLI. [Laporan](EnvHelper/TEST_REPORT.txt).

## Konfigurasi aplikasi web

Gunakan file .env lokal di luar document root, bukan environment variable OS:

```php
$config = EnvHelper::load(__DIR__ . '/.env');
$host = $config->required('DB_HOST');
$port = $config->getInt('DB_PORT', 3306);
```

Tidak ada pembacaan atau modifikasi environment OS oleh EnvHelper. .env aktual diabaikan Git; commit hanya .env.example. Runner audit QueryHelper historis tetap dipertahankan sesuai baseline Codex.

## Mini project: Login & Master User

[Contoh aplikasi MySQL](examples/login-crud/README.md) menyediakan login, Dashboard, Master User CRUD, logout, schema MySQL 8.x, installer admin satu kali melalui browser, dan runner HTTP end-to-end. Instalasi standar menggunakan File Manager/FTP, .env, dan phpMyAdmin; tidak membutuhkan terminal. Seluruh helper dimuat melalui helper.php. Konfigurasi aplikasi dibaca dari .env dan password admin dibuat melalui form setup (CLI/stdin opsional). MySQL end-to-end belum diuji pada environment pembuat karena pdo_mysql dan server MySQL tidak tersedia.

## License server (vendor only)

[Generator dan API validasi](examples/license-server/README.md) berada di deployment vendor terpisah. Jangan menyalin folder vendor ke customer. [Contoh validator](examples/license-client/README.md) tidak membutuhkan signing/decryption keys. Aplikasi customer membaca license.lic di samping .env dan memanggil server HTTPS sekali setelah login berhasil; aktivitas berikutnya memeriksa hasil session. Jika license invalid atau server tidak tersedia, login dan logout tetap diizinkan, tetapi business access ditolak. V1/V2 token offline tidak kompatibel dan harus diterbitkan ulang.

## Reusable UI components

[ComponentHelper V1](docs/ComponentHelper.md) renders dropdown, date, datetime, radio, checkbox, and checkbox group with scoped CSS and consistent jQuery get/set/getData/validate/setOptions APIs. Frontend demo uses the official pinned jQuery 4.1.0 full-build HTTPS CDN with SRI; browser internet access is required. Component CSS/JS remain local. [Demo](examples/component-demo/README.md). Historical tests: 23 PHP + 21 Chromium checks passed with jQuery 3.6.1; 4.1.0 runtime regression pending. Existing login CRUD UI is unchanged.

## CSV

[CsvHelper](docs/CsvHelper.md) menyediakan export streaming dan import CSV native. [Demo](examples/csv-demo/public/index.php). Included in the prepared RC.2 packages; not in historical RC.1.

## PDF

[PdfHelper](docs/PdfHelper.md) creates reports with tables, pagination and local images. [Demo](examples/pdf-demo/public/index.php). No Composer; bundled FPDF license retained. Included in the prepared RC.2 packages; not in historical RC.1.

## Dokumen teknis

- [QueryHelper compatibility](COMPATIBILITY.md) · [Security](SECURITY.md) · [Limitations](LIMITATIONS.md)
- [Audit remediation](AUDIT_REMEDIATION.md) · [Regression report](REGRESSION_REPORT.md)
- [QueryHelper test report](TEST_REPORT.md) · [Benchmark](BENCHMARK_REPORT.md) · [Performance comparison](PERFORMANCE_COMPARISON.md) · [Changelog](CHANGELOG.md)
- [LogHelper original docs](LogHelper/README.md) · [Test report](LogHelper/TEST_REPORT.txt)
- [Utilities original docs](Utilities/README.md) · [Test report](Utilities/TEST_REPORT.txt)

## Baseline integrasi

| Modul | Commit sumber |
|---|---|
| QueryHelper V2 | 97ff4d674450cbfe507621b2024941936efa841e |
| LogHelper V1 | 1d8320a82fb78ca3a3a691debb68b43679a54289 |
| Utilities V1 | 68163608f29ef07d2746ad58f2d57d2e7e046bec |

Jangan menganggap helper yang dimuat sebagai otomatis aktif. Koneksi, hak akses, konfigurasi log, error handling bisnis dan data integrity tetap dikelola aplikasi. QueryHelper V2 belum mendapat persetujuan audit independen untuk production banking.
