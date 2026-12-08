# License Client Demo (customer)

Contoh terpisah yang menyimulasikan login berhasil, tanpa database dan tanpa autentikasi nyata. Hanya menunjukkan satu request validasi setelah login dan menu server-side saat valid. Untuk login aktual lihat ../login-crud.

1. Salin .env.example menjadi .env, isi LICENSE_SERVER_URL HTTPS vendor.
2. Letakkan license.lic yang diterbitkan vendor di samping .env.
3. Arahkan web server hanya ke public/. Buka index.php, klik Simulate successful login.
4. Jika valid, menu dirender. Jika tidak, hanya halaman locked dan logout. Refresh tidak menghubungi license server. Logout dan login ulang untuk cek kembali.

SESSION_SECURE=false hanya untuk loopback HTTP development. Pada HTTPS gunakan true. Jangan gunakan simulasi autentikasi ini untuk aplikasi bisnis atau production. Deployment customer hanya membutuhkan helper hub/runtime validator, bukan folder license-server, issuer, test, atau private key.
