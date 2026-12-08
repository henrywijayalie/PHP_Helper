# Hasil benchmark Query Helper

PHP 8.3.0 Windows 64-bit. Setiap skenario mendapat satu warm-up dan 3 pengukuran independen. Setup, warm-up, serta verifikasi dikeluarkan dari waktu.

SQLite memakai fixture in-memory. Pembanding INSERT memakai satu transaksi per skenario dan tabel dengan primary key yang sama. SELECT native dan helper sama-sama prepare, bind, fetch, dan close pada setiap operasi. Native PDO batch menyiapkan setiap statement. Helper dapat memakai ulang statement dengan jumlah baris yang sama. Peak MiB adalah kenaikan maksimum allocator PHP selama satu pengukuran. Buffer native, memori server, dan proses di luar PHP berada di luar angka tersebut. P95 membutuhkan minimal 20 run berhasil. Process RSS dan round trip protokol belum diukur. Hitungan prepare, execute dan SQL langsung berasal dari run PDO berinstrumentasi yang terpisah. Hitungan SQL langsung mencakup query/exec pada PDO, dengan begin/commit dan PostgreSQL COPY di luar metrik.

| Workload | Database | Baris / eksekusi | Total ms | Rata-rata ms | Median ms | P95 ms | Peak MiB | Baris/s | Error % | Prepare / Execute / Direct | Status |
|---|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---|
| select-pdo | SQLite 3.40.0 | 100 | 2.173 | 0.724 | 0.726 | — | 0.002 | 138045.279 | 0.000 | 100 / 100 / 0 | PASS |
| select-pdo | SQLite 3.40.0 | 1000 | 19.338 | 6.446 | 6.433 | — | 0.002 | 155138.176 | 0.000 | 1000 / 1000 / 0 | PASS |
| select-pdo | SQLite 3.40.0 | 10000 | 177.135 | 59.045 | 59.736 | — | 0.002 | 169362.829 | 0.000 | 10000 / 10000 / 0 | PASS |
| select-pdo-reuse | SQLite 3.40.0 | 100 | 0.489 | 0.163 | 0.163 | — | 0.002 | 613120.785 | 0.000 | 1 / 100 / 0 | PASS |
| select-pdo-reuse | SQLite 3.40.0 | 1000 | 4.930 | 1.643 | 1.552 | — | 0.002 | 608568.647 | 0.000 | 1 / 1000 / 0 | PASS |
| select-pdo-reuse | SQLite 3.40.0 | 10000 | 52.994 | 17.665 | 17.279 | — | 0.002 | 566103.959 | 0.000 | 1 / 10000 / 0 | PASS |
| select-helper | SQLite 3.40.0 | 100 | 9.003 | 3.001 | 3.053 | — | 0.005 | 33321.116 | 0.000 | 100 / 100 / 0 | PASS |
| select-helper | SQLite 3.40.0 | 1000 | 76.521 | 25.507 | 24.680 | — | 0.005 | 39204.719 | 0.000 | 1000 / 1000 / 0 | PASS |
| select-helper | SQLite 3.40.0 | 10000 | 779.765 | 259.922 | 255.217 | — | 0.005 | 38473.110 | 0.000 | 10000 / 10000 / 0 | PASS |
| select-helper-logging | SQLite 3.40.0 | 10000 | 858.121 | 286.040 | 277.676 | — | 0.007 | 34960.088 | 0.000 | 10000 / 10000 / 0 | PASS |
| exists-pdo | SQLite 3.40.0 | 1000 | 12.837 | 4.279 | 4.194 | — | 0.001 | 233706.745 | 0.000 | 1000 / 1000 / 0 | PASS |
| exists-helper | SQLite 3.40.0 | 1000 | 54.327 | 18.109 | 17.842 | — | 0.004 | 55221.262 | 0.000 | 1000 / 1000 / 0 | PASS |
| single-pdo | SQLite 3.40.0 | 1000 | 11.781 | 3.927 | 3.927 | — | 0.001 | 254642.991 | 0.000 | 1000 / 1000 / 0 | PASS |
| single-pdo-reuse | SQLite 3.40.0 | 1000 | 4.250 | 1.417 | 1.404 | — | 0.002 | 705915.572 | 0.000 | 1 / 1000 / 0 | PASS |
| single-helper | SQLite 3.40.0 | 1000 | 43.412 | 14.471 | 14.423 | — | 0.007 | 69104.839 | 0.000 | 1000 / 1000 / 3 | PASS |
| batch-pdo | SQLite 3.40.0 | 10000 | 50.739 | 16.913 | 16.699 | — | 0.120 | 591266.987 | 0.000 | 21 / 21 / 0 | PASS |
| batch-pdo | SQLite 3.40.0 | 100000 | 611.223 | 203.741 | 201.759 | — | 0.120 | 490819.548 | 0.000 | 201 / 201 / 0 | PASS |
| batch-pdo | SQLite 3.40.0 | 1000000 | 5933.557 | 1977.852 | 1990.212 | — | 0.120 | 505598.961 | 0.000 | 2005 / 2005 / 0 | PASS |
| batch-pdo-reuse | SQLite 3.40.0 | 10000 | 21.227 | 7.076 | 6.842 | — | 0.202 | 1413281.073 | 0.000 | 2 / 21 / 0 | PASS |
| batch-pdo-reuse | SQLite 3.40.0 | 100000 | 218.898 | 72.966 | 72.782 | — | 0.202 | 1370501.329 | 0.000 | 2 / 201 / 0 | PASS |
| batch-pdo-reuse | SQLite 3.40.0 | 1000000 | 2363.322 | 787.774 | 783.614 | — | 0.202 | 1269399.707 | 0.000 | 2 / 2005 / 0 | PASS |
| batch-helper | SQLite 3.40.0 | 10000 | 60.401 | 20.134 | 20.330 | — | 0.542 | 496682.985 | 0.000 | 2 / 21 / 3 | PASS |
| batch-helper | SQLite 3.40.0 | 100000 | 580.403 | 193.468 | 191.946 | — | 0.542 | 516882.324 | 0.000 | 2 / 201 / 3 | PASS |
| bulk-sqlite | SQLite 3.40.0 | 10000 | 66.524 | 22.175 | 22.084 | — | 0.544 | 450965.065 | 0.000 | 2 / 21 / 3 | PASS |
| bulk-sqlite | SQLite 3.40.0 | 100000 | 710.458 | 236.819 | 237.571 | — | 0.544 | 422262.703 | 0.000 | 2 / 201 / 3 | PASS |
| bulk-sqlite | SQLite 3.40.0 | 1000000 | 7072.557 | 2357.519 | 2349.866 | — | 0.544 | 424174.742 | 0.000 | 2 / 2005 / 3 | PASS |
| fetch-all | SQLite 3.40.0 | 100000 | 181.424 | 60.475 | 54.516 | — | 40.628 | 1653589.529 | 0.000 | 1 / 1 / 0 | PASS |
| fetch-all-pdo | SQLite 3.40.0 | 100000 | 162.115 | 54.038 | 53.961 | — | 39.863 | 1850537.057 | 0.000 | 0 / 0 / 1 | PASS |
| stream | SQLite 3.40.0 | 100000 | 262.136 | 87.379 | 85.798 | — | 0.004 | 1144444.105 | 0.000 | 1 / 1 / 0 | PASS |
| stream-pdo | SQLite 3.40.0 | 100000 | 165.145 | 55.048 | 54.887 | — | 0.003 | 1816587.625 | 0.000 | 0 / 0 / 1 | PASS |
| bulk-prepared | SQLite 3.40.0 | 10000 | 142.089 | 47.363 | 46.859 | — | 0.328 | 211135.720 | 0.000 | 1 / 10000 / 3 | PASS |
| nested-pdo | SQLite 3.40.0 | 1000 | 18.484 | 6.161 | 6.136 | — | 0.003 | 162299.898 | 0.000 | 1000 / 1000 / 2000 | PASS |
| nested-helper | SQLite 3.40.0 | 1000 | 77.616 | 25.872 | 25.817 | — | 0.008 | 38651.924 | 0.000 | 1000 / 1000 / 2003 | PASS |
| cross | SQLite 3.40.0 → PostgreSQL 15.5 | 100000 | 1789.480 | 596.493 | 601.909 | — | 0.671 | 167646.439 | 0.000 | 2 / 201 / 3 | PASS |
| pgsql-batch | PostgreSQL 15.5 | 100000 | 1475.725 | 491.908 | 489.878 | — | 0.671 | 203289.908 | 0.000 | 1 / 200 / 3 | PASS |
| pgsql-batch-pdo | PostgreSQL 15.5 | 100000 | 938.272 | 312.757 | 313.390 | — | 0.329 | 319736.810 | 0.000 | 1 / 200 / 0 | PASS |
| pgsql-native | PostgreSQL 15.5 | 100000 | 1300.287 | 433.429 | 438.921 | — | 3.584 | 230718.242 | 0.000 | — | PASS |
| pgsql-native-pdo | PostgreSQL 15.5 | 100000 | 686.168 | 228.723 | 221.238 | — | 0.321 | 437210.457 | 0.000 | — | PASS |
| warning-enabled | MySQL 8.2.0 | 10000 | 267.470 | 89.157 | 83.722 | — | 0.572 | 112162.154 | 0.000 | 2 / 40 / 3 | PASS |
| warning-disabled | MySQL 8.2.0 | 10000 | 317.561 | 105.854 | 97.718 | — | 0.572 | 94470.128 | 0.000 | 1 / 20 / 3 | PASS |

## Overhead SELECT yang terukur

- 100 eksekusi, selisih median 23.27 µs per SELECT.
- 1000 eksekusi, selisih median 18.25 µs per SELECT.
- 10000 eksekusi, selisih median 19.55 µs per SELECT.
