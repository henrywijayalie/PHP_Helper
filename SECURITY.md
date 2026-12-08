# Threat model Query Helper

Query Helper melindungi boundary antara value, identifier builder, dan SQL yang dikendalikan developer. Pengujian keamanan memakai data sintetis pada fixture terisolasi. Bukti pengujian dan cakupan driver tercatat di [TEST_REPORT.md](TEST_REPORT.md).

| Ancaman | Kendali helper | Kendali aplikasi dan database |
|---|---|---|
| Input pengguna menyisipkan struktur SQL melalui nilai | Prepared statement. Binding bertipe. Placeholder unik per statement pada builder. | Gunakan SQL yang ditulis developer dan native prepares bila tersedia. Validasi tiap field berdasarkan domain. |
| Identifier, alias, JOIN, operator, atau urutan yang diubah request | Validasi segmen ASCII, quoting dialek, daftar operator, ASC/DESC, batas kondisi, dan whitelist tabel/kolom opsional. | Petakan filter/sort publik ke daftar field yang disetujui. Gunakan izin database dan scope tenant. |
| Akses data lintas tenant melalui identifier yang secara sintaks sah | Whitelist builder membatasi nama yang boleh dikompilasi. | Terapkan otorisasi per aksi dan baris, RBAC, kredensial dengan least privilege, dan policy database yang sesuai. |
| UPDATE/DELETE tak sengaja menjangkau semua baris | Empty WHERE dan ekspresi Boolean yang terbukti true ditolak kecuali `allowMass=true`. Raw expression dan pembanding kolom tidak tersedia pada predicate mutasi builder. | Pastikan kondisi bisnis dan scope target benar. SQL custom, trigger, cascade, dan kondisi luas perlu review aplikasi. |
| Rekaman parsial atau ganda karena percobaan ulang | Default ALL, savepoint pada nested transaction, penjagaan ownership, dan outcome commit/rollback yang bisa eksplisit unknown. | Rekonsiliasi tujuan sebelum percobaan ulang. Gunakan idempotency key/unique constraint sesuai domain. |
| Truncation, pembulatan, mapping keliru, atau salah tipe finansial | Binding ketat, preservasi string eksak, konsistensi key, mapping eksplisit, verifikasi affected rows untuk prepared bulk, dan warning policy `pdo_mysql` sebelum logger berjalan. | Gunakan `atomicWarnings` atau transaksi bila rollback diperlukan. Cocokkan charset, precision dan scale, tipe binary, dan timezone. Verifikasi count, total, serta representasi ETL. |
| Penyelesaian transaksi pengganti | Savepoint penjaga atau ID transaksi server diverifikasi sebelum helper commit/rollback. Kegagalan ownership dan cleanup disimpan terpisah. | Callback dengan native PDO merupakan kode tepercaya. Perlakukan implicit commit, operasi DDL, dan hasil tidak pasti sebagai batas scope. |
| Sensitif bocor melalui logging, exception, atau data observability | Logger hanya mendapat metadata dan ringkasan. Pesan luar exception bersifat generik. SQLSTATE dibatasi ke bentuk yang valid. | Batasi akses trace, sanitasi error chain, atur `display_errors=Off` dan `zend.exception_ignore_args=On` di produksi, serta lakukan retensi dan penghapusan log sesuai kebijakan. |
| Data besar membuka resource exhaustion | Batas depth, node, parameter, chunk dan estimasi ukuran statement. Bulk membaca single-pass. | Tetapkan batas data dan waktu pada request. Gunakan `maxRecords`; atur timeout koneksi/query melalui driver. Perhitungkan buffering dan LOB individual. |
| Driver belum tervalidasi atau perubahan versi | Kemampuan diketahui dipilih per dialek, unsupported native strategy ditolak, dan suite bisa dijalankan ulang. | Jalankan test menggunakan versi driver, server, schema, dan opsi koneksi yang dipakai saat produksi. |

## Boundary SQL custom

Berikan `db_query`, `db_execute`, `db_scalar`, dan `db_stream` SQL yang dibentuk developer. Nama identifier dan token struktur berasal dari kode atau mapping whitelist. Binding digunakan pada data input. `DbRaw` menandai fragmen SQL developer yang dipercaya, bisa melewati whitelist identifier dalam fragmen tersebut, dan hanya menerima fragmen parameter-free. SQL custom bisa menjalankan operasi apa pun yang diizinkan koneksi. Perlindungan mass mutation berlaku di builder CRUD. Regression tests memeriksa identifier Unicode, byte NUL, UTF-8 tidak valid, nama dengan control character, wildcard, alias dan prefix qualified, batas kondisi, binding non-finite, serta payload binary.

## Penanganan error

Gunakan `stage`, `sqlState`, `warningCount`, serta status bulk untuk log operasional. Rantai `getPrevious()` dan `cleanupError` tersedia untuk diagnosis terbatas dan dapat berisi SQL, nilai baris, atau pesan dari callback. Kembalikan pesan aplikasi generik ke pengguna. Gunakan agregat progres untuk observability ETL. Pisahkan data diagnostik dari application audit trail dan kontrol akses log. Query Helper hanya melaporkan warning dari jalur driver yang diimplementasikan. Tipe kolom dan aturan server tetap menentukan apakah transformasi nilai menimbulkan diagnostik.

## Tanggung jawab aplikasi

Authentication, authorization, role-based access control, perlindungan CSRF dan XSS, validasi business logic, permissions database, enkripsi, backup, dan audit trail tetap dikelola aplikasi dan platform. Aplikasi finansial juga mengelola concurrency, idempotency, accounting controls, dan rekonsiliasi. PoC hanya mencakup transfer sintetis dengan integer minor units dan verifikasi yang dapat dijalankan ulang.
