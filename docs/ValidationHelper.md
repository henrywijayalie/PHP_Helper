# ValidationHelper V1

Validasi input tanpa mutasi atau coercion data. Helper tidak melakukan sanitasi, otorisasi atau verifikasi registry eksternal.

## Penggunaan

```php
require_once __DIR__ . '/PHP_Helper/helper.php';

$errors = ValidationHelper::validate($_POST, [
    'email' => ['required', 'email'],
    'nik' => ['required', 'nik'],
    'amount' => ['required', ['decimal', 2]],
    'name' => ['required', ['length', 1, 100]],
    'status' => [['oneOf', ['ACTIVE', 'INACTIVE']]],
]);

if ($errors !== []) {
    // Tangani validation error sesuai aplikasi.
}
```

## Referensi API

Semua metode public static. Validator individual mengembalikan bool. Nilai diperiksa tanpa diubah.

| Method | Semantik |
|---|---|
| required($value) | Menolak null, string kosong setelah trim, array kosong; 0 dan false diterima |
| integer($value) | PHP int atau string integer bertanda, maksimal 256 karakter untuk string; bukan cek range PHP |
| decimal($value, $maxScale = null) | int atau desimal string, maks 256 digit, skala hingga 128 |
| email($value) | Sintaks email melalui filter PHP, maks 254 byte |
| ip($value) | IPv4/IPv6 valid |
| url($value) | URL HTTP/HTTPS tanpa kredensial, maks 2048 byte |
| date($value) | string tanggal kalender dalam empat format DateHelper |
| length($value, $min = 0, $max = 1048576) | UTF-8 code point length dalam rentang |
| oneOf($value, $allowed) | strict comparison terhadap array opsi |
| nik($value) | string tepat 16 digit |
| validate(array $data, array $schema) | array field => daftar rule yang gagal |

## Contoh

```php
ValidationHelper::integer('00123'); // true
ValidationHelper::decimal('12.345', 2); // false
ValidationHelper::nik('1234567890123456'); // true: format saja
ValidationHelper::date('29/02/2025'); // false
ValidationHelper::oneOf('1', [1]); // false

$errors = ValidationHelper::validate(
    ['email' => 'invalid', 'amount' => '1.234'],
    ['email' => ['required', 'email'], 'amount' => [['decimal', 2]]]
);
// ['email' => ['email'], 'amount' => ['decimal']]
```

## Kontrak dan batasan

- Schema merupakan konfigurasi developer tepercaya. Nama rule tidak dikenal atau opsi tidak valid merupakan programming error.
- Field absen atau null melewati rule opsional, tetapi gagal required. String kosong yang hadir tetap diuji. Field ekstra tidak ditolak otomatis.
- NIK hanya format, email tidak memverifikasi kepemilikan, URL tidak menjamin tujuan aman dan bukan proteksi SSRF. Gunakan kontrol outbound terpisah.
- Validasi bukan SQL injection protection. Gunakan parameter binding pada QueryHelper dan output escaping sesuai konteks.
- Tetapkan batas nilai, kewenangan akses, dan field yang diterima sesuai domain aplikasi.

[Source](../Utilities/ValidationHelper.php) · [Suite test](../Utilities/UtilitiesTest.php) · [Laporan pengujian](../Utilities/TEST_REPORT.txt)
