# License Server & Generator — Vendor only

PHP 8.2+, MySQL 8.x/InnoDB, OpenSSL. Generator melalui browser, tanpa CLI wajib. Vendor menyimpan encrypted license token fingerprint serta periode. Customer hanya memiliki validator dan license.lic. Jangan deploy folder ini pada server customer.

1. Buat database dan user MySQL di panel hosting. Import schema.sql melalui phpMyAdmin.
2. Salin .env.example menjadi .env di luar document root. Isi DB credentials, LICENSE_ENCRYPTION_KEY (64 karakter hex acak dari password manager, 32 byte), VENDOR_ACCESS_TOKEN (secret acak independen minimal 32 karakter). Jangan gunakan placeholder.
3. Arahkan domain HTTPS vendor ke public/ saja. Private code dan .env tidak boleh diakses HTTP. Untuk reverse proxy, HTTPS harus ditandai benar oleh server tepercaya. Local generator HTTP hanya untuk loopback dengan VENDOR_LOCAL_HTTP=true; API client tetap memerlukan HTTPS. Lindungi generate.php tambahan dengan akses jaringan terbatas/password protection hosting dan rate limiting.
4. Buka generate.php, masukkan vendor token, userId, start date, end date. Submit menghasilkan license.lic setelah INSERT registry sukses. Transfer file kepada customer melalui saluran aman.
5. URL validate.php dimasukkan ke .env customer. Tidak perlu mengirim encryption key, generator, atau DB credentials vendor.
6. Perpanjangan: generate file baru. Jika ingin menonaktifkan token lama, set revoked_at di row fingerprint yang sesuai melalui phpMyAdmin. Pencabutan efektif pada login berikutnya; expiry session tetap berlaku.

Registry menyimpan SHA-256 dari string Base64 canonical (tanpa newline), user_id, starts_on, expires_on dan revoked_at. Generator memakai AES-256-GCM; API tidak decrypt. Tidak menyimpan raw token pada registry. Jika file hilang setelah download, generate baru dan revoke row lama. Beberapa token per customer diizinkan untuk renewal. Jangan mengekspos secret atau token pada access/error logging.

API POST JSON {"token":"..."} memberi result valid/status/expiresAt/expiresOn. Konfigurasi timezone tetap Asia/Jakarta. Jangan gunakan DB produksi lain untuk fixture. Database vendor dan customer adalah dua database berbeda.

Status: source tersedia; MySQL live dan HTTPS deployment belum diuji. Gunakan checklist pada docs/LicenseHelper.md dan test runner sebelum produksi.
