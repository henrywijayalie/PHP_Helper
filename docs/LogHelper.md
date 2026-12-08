# LogHelper V1

Pemisahan log berdasarkan folder sumber error PHP. Satu error.log per direktori, bukan berdasarkan URL atau entry point.

## Penggunaan

```php
require_once __DIR__ . '/PHP_Helper/helper.php';

$logger = LogHelper::register(
    projectRoot: 'D:/mis-core',
    logRoot: 'D:/mis-core-logs',
    timezone: 'Asia/Jakarta'
);
```

Daftarkan satu kali di bootstrap setiap request/CLI script. Memuat helper.php tidak mengaktifkan handler.

## Referensi API

| Method | Return / fungsi |
|---|---|
| LogHelper::register(string $projectRoot, ?string $logRoot = null, string $timezone = 'Asia/Jakarta', bool $respectErrorReporting = true, ?callable $redact = null) | LogHelper; mendaftarkan error dan shutdown handler |
| $logger->exception(Throwable $error) | bool; mencatat exception yang ditangani |
| $logger->error(string $message, string $file, int $line) | bool; mencatat error aplikasi |

onError dan onShutdown merupakan callback internal, bukan API yang perlu dipanggil oleh aplikasi.

## Routing log

| Lokasi sumber | Tujuan dengan logRoot D:/mis-core-logs |
|---|---|
| D:/mis-core/UI/index.php | D:/mis-core-logs/UI/error.log |
| D:/mis-core/API/getData.php | D:/mis-core-logs/API/error.log |
| D:/mis-core/Backend/Process.php | D:/mis-core-logs/Backend/error.log |
| D:/mis-core/modul/Kepatuhan/InhernKredit.php | D:/mis-core-logs/modul/Kepatuhan/error.log |

Jika logRoot null, log ditulis di direktori file sumber. Sumber di luar project atau tidak dapat di-resolve masuk _external/error.log. Gunakan nama _external sebagai folder cadangan.

```text
[20-Nov-2026 10:32:03] PHP Warning:  Division by zero in D:\mis-core\modul\Kepatuhan\InhernKredit.php on line 89
```

Contoh format saja; PHP 8 dapat melaporkan DivisionByZeroError sebagai fatal error.

## Exception yang ditangani

```php
try {
    // Operasi aplikasi.
} catch (Throwable $e) {
    $written = $logger->exception($e);
    // Tangani atau teruskan exception sesuai kebutuhan.
}

$logger->error('Invalid transaction amount', __FILE__, __LINE__);
```

## Kontrak dan batasan

- Menangkap warning, notice, deprecation dan fatal yang dapat diamati sesudah registrasi. Error sebelum bootstrap, process kill, sebagian OOM dan fatal di shutdown berikutnya tidak dijamin tertangkap.
- Default menghormati error_reporting dan suppression. Handler sebelumnya dirantai; handler yang dipasang sesudah registrasi dapat mengubah cakupan.
- File append dengan flock, fallback native jika gagal menulis; native fatal log masih dapat muncul. Tidak otomatis mengubah konfigurasi PHP.
- Gunakan logRoot di luar document root, izin filesystem ketat, redaksi pesan sesuai kebutuhan. Callback redaksi tidak melindungi seluruh native fallback atau nama path.
- Rotasi, retensi, kuota, alert belum tersedia. Windows, web SAPI dan network filesystem belum diuji independen. Jangan commit log aktual.

[Source](../LogHelper/LogHelper.php) · [Dokumentasi asli](../LogHelper/README.md) · [Test](../LogHelper/LogHelperTest.php) · [Laporan](../LogHelper/TEST_REPORT.txt)
