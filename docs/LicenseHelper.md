# LicenseHelper V3 — Online validation once per login

PHP 8.2+, OpenSSL dan outbound HTTPS (allow_url_fopen), tanpa Composer. Hub hanya memuat validator, tidak memuat issuer. Customer tidak menerima kode generator, encryption key, atau akses registry MySQL vendor.

## Format

Plaintext vendor: `userId|masa_berlaku_start|masa_berlaku_end`, tanggal YYYY-MM-DD. userId adalah ID customer/perusahaan, bukan ID akun login. AES-256-GCM dengan nonce acak 12 byte, tag 16 byte, AAD PHL3. File license.lic memuat satu string Base64 dari magic PHL3 + nonce + tag + ciphertext; newline akhir opsional. Ini ciphertext, bukan hash satu arah. Vendor menyimpan SHA-256 token dan metadata periode di registry MySQL ketika generator menerbitkan file. API tidak perlu decrypt: lookup fingerprint, cek status pencabutan dan tanggal Asia/Jakarta (inklusif).

## Konfigurasi customer

Simpan .env dan license.lic di direktori private yang sama, di luar document root. Contoh:

```ini
LICENSE_PATH=license.lic
LICENSE_SERVER_URL=https://license.example.com/validate.php
```

## Flow

```php
// Setelah autentikasi username/password sukses dan session ID diregenerasi:
$result = LicenseHelper::validateAtLogin(
    __DIR__ . '/license.lic',
    $config->required('LICENSE_SERVER_URL')
);
SessionHelper::set('app_license', $result);

// Di setiap route bisnis, setelah auth dan sebelum membaca/menulis data:
$status = LicenseHelper::sessionStatus(SessionHelper::get('app_license'));
if (!$status['valid']) {
    http_response_code(403);
    // Render halaman locked tanpa menu atau respons JSON untuk API.
    exit;
}
```

Login/logout tidak diblokir. Login gagal tidak melakukan request. Tidak ada retry, polling, request pada refresh, atau request pada klik menu. File hilang/invalid ditolak lokal tanpa koneksi. Server unreachable/malformed response fail-closed. Session state hilang/invalid ditolak. Guard harus digunakan pada semua route bisnis, termasuk API, export, background work yang memakai autentikasi aplikasi. Jangan hanya sembunyikan menu.

## API

| Method | Kegunaan |
|---|---|
| token(string $contents): ?string | Validasi framing Base64, bukan bukti keaslian |
| validateAtLogin(string $path, string $serverUrl): array | Baca file, POST token satu kali ke HTTPS URL tepercaya, parse keputusan |
| sessionStatus(mixed $cached, ?int $now=null): array | Pemeriksaan hasil session dan expiry timestamp, tanpa network/file |
| acceptResponse(string $body): array | Parser internal response HTTPS, bukan autentikasi sendiri |

Result: valid (bool), status (string), expiresAt (int/null, Unix seconds batas eksklusif), expiresOn (string/null, tanggal terakhir berlaku). Status VALID, MISSING, INVALID, UNREGISTERED, NOT_YET_VALID, EXPIRED, REVOKED, CONFIG_ERROR, SERVER_UNAVAILABLE, INVALID_SESSION.

## Request/response

POST application/json ke validate.php: {"token":"<isi license.lic>"}. Tidak mengirim username/password, akun login, atau business data. API hanya menerima token; HTTP 200 untuk keputusan, 4xx/503 untuk kegagalan request/server. HTTPS wajib dengan verifikasi sertifikat, redirect ditolak. Stream timeout 5 detik per operasi I/O, bukan jaminan hard deadline total. Jika hosting memblokir outbound HTTPS atau allow_url_fopen, aplikasi terkunci setelah login.

## Limitasi

Pencabutan, penggantian atau penghapusan license.lic setelah login baru diketahui ketika login ulang; expiry tetap diperiksa setiap request dengan jam server customer tanpa network. Session timeout tetap mengikuti SessionHelper. Token adalah bearer credential; bisa disalin ke deployment lain, karena tidak ada domain/device binding. Satu perusahaan per aplikasi adalah aturan deployment, bukan enforced copy prevention. Customer yang mengontrol source, session storage atau jam server dapat bypass. Jangan catat token ke log, jaga file, HTTPS, ACL dan registry. Endpoint vendor perlu proteksi rate limiting. Format offline lama tidak kompatibel dan perlu reissue.

[Generator vendor](../examples/license-server/README.md) · [Contoh validator](../examples/license-client/README.md) · [Mini project login CRUD](../examples/login-crud/README.md)
