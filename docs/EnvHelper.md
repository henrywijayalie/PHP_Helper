# EnvHelper V1

Parser konfigurasi file .env native PHP 8.2+, tanpa Composer. Tidak membaca atau mengubah environment variable OS, tidak menulis $_ENV atau $_SERVER, dan tidak menggunakan eval atau interpolasi variabel. Memuat helper.php hanya mendeklarasikan class.

## Penggunaan

```php
require_once __DIR__ . '/PHP_Helper/helper.php';

$config = EnvHelper::load(__DIR__ . '/.env');
$host = $config->required('DB_HOST');
$port = $config->getInt('DB_PORT', 3306);
$password = $config->required('DB_PASSWORD', true);
$secure = $config->getBool('SESSION_SECURE', true);
```

Objek konfigurasi immutable dan independen per file. Tidak ada cache global; perubahan file dibaca pada load berikutnya.

## Referensi API

| Method | Return / fungsi |
|---|---|
| EnvHelper::load(string $path): EnvHelper | Membaca file lokal dan memvalidasi seluruh format; gagal dengan exception jika tidak valid |
| has(string $key): bool | Key ada, termasuk nilai kosong |
| get(string $key, ?string $default = null): ?string | String asli atau default jika key absen |
| required(string $key, bool $allowEmpty = false): string | Key wajib; kosong/whitespace ditolak kecuali allowEmpty |
| getInt(string $key, ?int $default = null): int | Integer dalam rentang PHP, tanpa leading zero atau tanda plus |
| getBool(string $key, ?bool $default = null): bool | true/false, 1/0, yes/no, on/off (case-insensitive) |

Default bertipe dipakai hanya saat key absen. Nilai ada tetapi invalid selalu melempar exception.

## Format file

```ini
# komentar
DB_HOST=127.0.0.1
DB_PORT=3306
DB_PASSWORD='password#dengan=karakter'
APP_NAME="PHP Helper Demo"
WINDOWS_PATH='D:\logs\app'
SESSION_SECURE=true
EMPTY=
```

- Key uppercase ASCII: huruf/underscore awal, berikutnya huruf/digit/underscore. Duplikat ditolak.
- UTF-8, BOM opsional, LF atau CRLF. Maksimal 64 KiB dan 1.024 assignment.
- Komentar diawali #; komentar inline unquoted harus di awal value atau didahului whitespace. Setelah quote penutup, komentar harus didahului whitespace.
- Single quote literal; double quote hanya mendukung escape backslash dan double quote. Untuk path Windows, single quote paling mudah. Tidak ada multiline, export, substitusi variabel, shell evaluation, atau escape lain.
- Unquoted value dipertahankan sebagai string dengan whitespace luar dibuang. Quote yang bercampur di unquoted value ditolak. Empty tidak dianggap missing.
- Error parser hanya menunjukkan nomor baris, bukan value. var_dump objek hanya menampilkan key, serialization ditolak; bukan jaminan bahwa secrets tidak dapat dibaca dari memory, reflection, var_export, atau stack trace.

## Security

Gunakan path .env yang ditentukan developer, bukan request. Simpan file di luar document root, batasi izin baca OS, jangan commit file aktual dan jangan mencetak isi konfigurasi. Template .env.example boleh di-commit tanpa kredensial sungguhan. Aplikasi tetap perlu memvalidasi domain setting seperti range port, path, dan izin database. Parser ini sengaja hanya mendukung subset dotenv yang terdokumentasi, bukan pengganti kompatibel penuh library lain.

## Testing

```sh
php EnvHelper/EnvHelperTest.php
```

PHP 8.4.24 CLI Linux: 40 PASS, 0 FAIL. Source dan test di GitHub cocok dengan blob SHA hasil pengujian lokal. PHP 8.2/8.3/8.5 dan Windows belum diuji runtime secara langsung; CRLF, UTF-8 BOM dan string path Windows diuji secara lokal.

[Source](../EnvHelper/EnvHelper.php) · [Test](../EnvHelper/EnvHelperTest.php) · [Test report](../EnvHelper/TEST_REPORT.txt)
