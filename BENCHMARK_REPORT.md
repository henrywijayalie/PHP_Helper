# Hasil benchmark Query Helper

PHP 8.3.0 Windows 64-bit. Setiap skenario mendapat satu warm-up dan 3 pengukuran independen. Setup, warm-up, serta verifikasi dikeluarkan dari waktu.

SQLite memakai fixture in-memory. Pembanding INSERT memakai satu transaksi per skenario dan tabel dengan primary key yang sama. SELECT native dan helper sama-sama prepare, bind, fetch, dan close pada setiap operasi. Native PDO batch menyiapkan setiap statement. Helper dapat memakai ulang statement dengan jumlah baris yang sama. Peak MiB adalah kenaikan maksimum allocator PHP selama satu pengukuran. Buffer native, memori server, dan proses di luar PHP berada di luar angka tersebut. P95 membutuhkan minimal 20 run berhasil. Round trip protokol belum diukur.

| Workload | Database | Baris / eksekusi | Total ms | Rata-rata ms | Median ms | P95 ms | Peak MiB | Baris/s | Error % | Status |
|---|---|---:|---:|---:|---:|---:|---:|---:|---:|---|
| select-pdo | SQLite 3.40.0 | 100 | 1.792 | 0.597 | 0.594 | — | 0.002 | 167410.714 | 0.000 | PASS |
| select-pdo | SQLite 3.40.0 | 1000 | 18.604 | 6.201 | 6.130 | — | 0.002 | 161253.910 | 0.000 | PASS |
| select-pdo | SQLite 3.40.0 | 10000 | 182.888 | 60.963 | 60.973 | — | 0.002 | 164034.819 | 0.000 | PASS |
| select-helper | SQLite 3.40.0 | 100 | 11.068 | 3.689 | 3.581 | — | 0.005 | 27104.189 | 0.000 | PASS |
| select-helper | SQLite 3.40.0 | 1000 | 109.923 | 36.641 | 36.316 | — | 0.005 | 27291.931 | 0.000 | PASS |
| select-helper | SQLite 3.40.0 | 10000 | 1117.813 | 372.604 | 369.281 | — | 0.005 | 26838.128 | 0.000 | PASS |
| single-pdo | SQLite 3.40.0 | 1000 | 13.730 | 4.577 | 4.439 | — | 0.001 | 218504.410 | 0.000 | PASS |
| single-helper | SQLite 3.40.0 | 1000 | 64.511 | 21.504 | 20.128 | — | 0.007 | 46503.553 | 0.000 | PASS |
| batch-pdo | SQLite 3.40.0 | 10000 | 76.099 | 25.366 | 24.711 | — | 0.120 | 394222.278 | 0.000 | PASS |
| batch-pdo | SQLite 3.40.0 | 100000 | 629.477 | 209.826 | 191.061 | — | 0.120 | 476585.891 | 0.000 | PASS |
| batch-helper | SQLite 3.40.0 | 10000 | 216.836 | 72.279 | 72.097 | — | 0.618 | 138353.601 | 0.000 | PASS |
| batch-helper | SQLite 3.40.0 | 100000 | 2300.334 | 766.778 | 754.103 | — | 0.618 | 130415.844 | 0.000 | PASS |
| bulk-sqlite | SQLite 3.40.0 | 10000 | 231.678 | 77.226 | 76.177 | — | 0.619 | 129489.900 | 0.000 | PASS |
| bulk-sqlite | SQLite 3.40.0 | 100000 | 2331.702 | 777.234 | 775.488 | — | 0.619 | 128661.359 | 0.000 | PASS |
| bulk-sqlite | SQLite 3.40.0 | 1000000 | 24144.448 | 8048.149 | 8051.022 | — | 0.619 | 124252.170 | 0.000 | PASS |
| fetch-all | SQLite 3.40.0 | 100000 | 201.036 | 67.012 | 55.494 | — | 40.628 | 1492270.041 | 0.000 | PASS |
| stream | SQLite 3.40.0 | 100000 | 290.162 | 96.721 | 88.757 | — | 0.004 | 1033904.485 | 0.000 | PASS |
| cross | SQLite 3.40.0 → PostgreSQL 15.5 | 100000 | 2101.697 | 700.566 | 670.186 | — | 0.841 | 142741.767 | 0.000 | PASS |
| pgsql-batch | PostgreSQL 15.5 | 100000 | 1968.788 | 656.263 | 644.575 | — | 0.841 | 152378.050 | 0.000 | PASS |
| pgsql-native | PostgreSQL 15.5 | 100000 | 1890.279 | 630.093 | 630.788 | — | 0.363 | 158706.705 | 0.000 | PASS |

## Overhead SELECT yang terukur

- 100 eksekusi, selisih median 29.87 µs per SELECT.
- 1000 eksekusi, selisih median 30.19 µs per SELECT.
- 10000 eksekusi, selisih median 30.83 µs per SELECT.
