# Changelog

## V2

- `db_transaction` menjaga ownership dengan savepoint atau identitas transaksi server. Kegagalan commit dan rollback yang belum bisa dipastikan memiliki outcome terpisah.
- `warningPolicy` mengatur diagnostik MySQL pada INSERT, UPDATE, batch, bulk, dan SQL custom dengan opt-in. `atomicWarnings` menyediakan scope transaksional untuk mutasi tunggal.
- `db_insert` menerima output by-reference opsional `generatedId` pada `pdo_mysql`. `db_last_insert_id` pada MySQL dapat membaca ID sesi ketika ID native menjadi 0 selepas diagnostik.
- `db_exists` memakai constant projection untuk proyeksi bawaan pada query sederhana, termasuk dengan whitelist kolom. DISTINCT, GROUP BY, HAVING, dan OFFSET kompleks mempertahankan semantik proyeksi yang dibutuhkan.
- Jalur kondisi tunggal, validasi identifier, logging nonaktif, dan prepare/execute disederhanakan. Multi-row INSERT memakai placeholder posisi dan tetap melakukan binding bertipe untuk semua nilai.
- PostgreSQL COPY menggunakan chunk default 5.000 baris yang dibatasi ukuran payload dan dapat dikonfigurasi. `AUTO` tetap memakai BATCH ketika developer tidak meminta semantik native secara eksplisit.
- Hasil bulk menambahkan `rowsRolledBack`, `rowsSkipped`, dan `rowsWithUnknownOutcome`. Kegagalan cursor dan transaksi mempertahankan kedua exception jika cleanup ikut gagal.
- CLI menambahkan driver wajib yang dapat dikonfigurasi, exit code untuk driver absen dan argumen salah, keluaran JSON per skenario, serta reproduksi perbandingan dari snapshot runtime V1.
- PoC menambahkan referensi transfer unik, uji saldo kurang, nested rollback, rekonsiliasi decimal text dan minor units, serta simulasi kontensi dua koneksi SQLite.

## V1

Baseline proyek adalah commit `ae6e2e17ab0125a74ad061786d1819c7df5abd41`. Versi ini memperkenalkan 16 fungsi publik, query builder, transaksi callback, batch, bulk copy, PostgreSQL COPY, test runner, dan benchmark tanpa dependency eksternal.
