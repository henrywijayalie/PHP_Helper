# SessionHelper V1

PHP native 8.2+, session cookie-only. Memuat hub tidak mengaktifkan session. Panggil sebelum output pada setiap request yang memakai session.

```php
require_once __DIR__ . '/PHP_Helper/helper.php';
SessionHelper::start(
    idleTimeout: 900,
    absoluteTimeout: 28800,
    loginRedirect: '/login.php',
    loginKey: 'user_id'
);
SessionHelper::requireLogin();
```

## Referensi API

| Method | Kontrak |
|---|---|
| start(int $idleTimeout=900, int $absoluteTimeout=28800, bool $secure=true, string $sameSite='Lax', string $name='PHPHELPERSESSID', string $cookiePath='/', string $loginRedirect='/login.php', string $loginKey='user_id'): bool | true jika session aktif; false bila session kadaluarsa atau metadata invalid dan sudah dihancurkan. |
| isActive(): bool | Session masih dikelola helper. |
| isAuthenticated(?string $key=null): bool | Identitas berupa integer positif atau string tidak kosong dan bukan '0'; bukan verifikasi database atau izin. |
| requireLogin(?string $redirect=null, ?string $key=null): void | Session tanpa identitas: redirect HTTP 303 ke login lalu exit. |
| requireLoginApi(?string $key=null): void | Session tanpa identitas: HTTP 401 JSON lalu exit. |
| get(string $key, mixed $default=null): mixed | Nilai session; NULL yang tersimpan berbeda dari key absen. |
| set(string $key, mixed $value): void | Simpan data. |
| has(string $key): bool | Key tersedia, termasuk NULL. |
| remove(string $key): void | Hapus satu key. |
| clear(): void | Hapus data aplikasi, mempertahankan metadata timeout. |
| regenerate(): void | Ganti ID session, hapus ID lama. |
| close(): void | Simpan data dan lepaskan lock session. |
| destroy(): void | Hapus data server dan expire cookie; tidak otomatis redirect. |

## Login, logout, konfigurasi

Setelah password diverifikasi oleh aplikasi: panggil regenerate(), clear(), lalu set('user_id', $id) dan close() sebelum redirect. Jangan menyimpan password/hash di session. Untuk logout gunakan POST dengan CSRF token, destroy(), lalu redirect. Jangan memanggil requireLogin pada halaman login itu sendiri. Jika start() mengembalikan false di login page, redirect ke login untuk request baru.

Cookie default Secure, HttpOnly, SameSite=Lax, host-only, lifetime browser session. Local HTTP memerlukan secure:false secara eksplisit. SameSite=None mensyaratkan Secure. Nama cookie sebaiknya unik per aplikasi. Redirect dibatasi path absolut lokal tanpa query, fragment, dot-segment, atau URL eksternal. Misalnya /mis-core/login.php. Configure sebelum output.

Idle timeout 15 menit, absolute timeout 8 jam dihitung dari awal session, termasuk waktu sebelum login. Setelan lifetime server, GC dan shared session storage tetap perlu dikonfigurasi. Session lock native dapat memblokir request paralel; close segera ketika tidak perlu menulis. Regenerasi menghapus ID lama, sehingga request paralel yang masih memakai ID lama dapat kehilangan akses. Jangan memakai native session_* secara bersamaan untuk mengubah ownership. Session ID, authentication marker, dan data session bukan bukti authorization; periksa status/role user dari database.

Helper tidak menyediakan password verification, CSRF, RBAC, login throttling, shared session revocation, atau distribusi session storage. Gunakan HTTPS, OS permissions, handler yang benar-benar mendukung strict mode, dan kontrol aplikasi. Jika session storage gagal, tangani exception dan fail closed. Jangan tampilkan detail internal kepada user.

## Pengujian

```sh
php SessionHelper/SessionHelperTest.php
python SessionHelper/SessionHelperHttpTest.py
```

[Source](../SessionHelper/SessionHelper.php) · [CLI test](../SessionHelper/SessionHelperTest.php) · [HTTP test](../SessionHelper/SessionHelperHttpTest.py) · [Test report](../SessionHelper/TEST_REPORT.txt)
