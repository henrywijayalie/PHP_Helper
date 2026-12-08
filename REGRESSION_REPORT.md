# Laporan regresi V2

Baseline V1 dari commit `ae6e2e17ab0125a74ad061786d1819c7df5abd41` dijalankan sebelum perubahan runtime. Hasilnya 94 PASS, 0 FAIL, 4 NOT TESTED. V2 mempertahankan skenario dan expected result V1 dan menambahkan 34 hasil PASS. Hasil akhir 128 PASS, 0 FAIL, 4 NOT TESTED. [Hasil per skenario](TEST_REPORT.md).

| Area | Bukti |
|---|---|
| V1 public API, CRUD dan query builder | Skenario V1 untuk CRUD, kondisi, JOIN, DISTINCT, pagination, bulk, logging, streaming, dan transaksi tetap lulus. |
| Kepemilikan transaksi | Callback commit dan restart, rollback dan restart dengan Throwable, nested scope replacement, dan MySQL implicit DDL commit terdeteksi. |
| Fault injection | Begin, prepare, bind, execute, fetch, dan close yang mengembalikan false dilaporkan sebagai exception. Commit yang telah dijalankan dengan acknowledgement hilang dilaporkan `commitUnknown`. Rollback gagal mencatat `rollbackUnknown`. Dua penyebab tetap tersedia saat fetch dan close sama-sama gagal. |
| Integritas MySQL | Warning non-strict single dan batch terdeteksi, ERROR dapat rollback, LOG hanya meneruskan jumlah, IGNORE mengikuti server, dan ID dapat diambil sebelum driver mengganti diagnostic state. |
| SQL custom | Literal dan komentar dipertahankan. Kasus SQLite unbound NULL dan PostgreSQL dollar quote dibandingkan dengan perilaku native PDO. |
| Validasi dan lifecycle | Byte NUL, UTF-8 invalid, qualified alias, wildcard, non-finite float dan payload besar diuji. Sebanyak 64 set koneksi, statement, dan generator yang sudah dilepas dapat dibersihkan. |
| Bulk dan native COPY | Cancel awal/akhir, exception sumber dan transform, pemetaan case-sensitive, LOB caller, cross-database, COPY identity dan escaping teruji. |
| PoC | Saldo 37.450 dan 22.550 minor units. Empat entry pada tiap arsip. Debit −12.650 dan kredit 12.650. Saldo kurang, referensi ganda, nested rollback, dan kontensi dua koneksi terkendali. |

## Verifikasi CLI

| Skenario | Exit code aktual |
|---|---:|
| Suite strict dengan SQLite, MySQL, dan PostgreSQL sebagai driver wajib | 0 |
| Suite strict dengan semua driver, saat MariaDB dan SQL Server tidak tersedia | 1 |
| Suite tanpa fixture yang dapat digunakan | 1 |
| Argumen suite tidak dikenal | 2 |
| Benchmark strict dengan workload SQLite, MySQL, dan PostgreSQL yang direkam | 0 |
| Benchmark saat seluruh workload berstatus NOT TESTED | 1 |
| Benchmark `--runs=0` | 2 |

Pengujian integrasi memakai tiga engine nyata di fixture lokal terisolasi. Fault injection memakai SQLite dan subclass PDO/PDOStatement. MariaDB, SQL Server, serta PHP 8.2, 8.4, dan 8.5 berstatus NOT TESTED. [Kompatibilitas](COMPATIBILITY.md).
