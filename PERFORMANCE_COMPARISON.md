# Perbandingan performa V1, V2, dan PDO native

Semua angka adalah median milidetik dari workload terverifikasi. Baseline V1 dijalankan di proses PHP tersendiri. Untuk SQLite, kolom PDO memakai prepare per operasi. Baseline dengan statement reuse tersedia di laporan benchmark. Untuk PostgreSQL, perbandingan memakai PDO prepared batch dan PDO COPY langsung.

| Workload | Baris / eksekusi | Native PDO | V1 | V2 | V2 / PDO | Perubahan V2 vs V1 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| select-helper | 100 | 0.726 | 2.970 | 3.053 | 4.205 | 2.791% |
| select-helper | 1000 | 6.433 | 31.444 | 24.680 | 3.836 | -21.511% |
| select-helper | 10000 | 59.736 | 305.233 | 255.217 | 4.272 | -16.386% |
| select-helper-logging | 10000 | 59.736 | 320.709 | 277.676 | 4.648 | -13.418% |
| exists-helper | 1000 | 4.194 | 123.417 | 17.842 | 4.254 | -85.544% |
| single-helper | 1000 | 3.927 | 16.219 | 14.423 | 3.673 | -11.073% |
| batch-helper | 10000 | 16.699 | 69.483 | 20.330 | 1.217 | -70.742% |
| batch-helper | 100000 | 201.759 | 715.202 | 191.946 | 0.951 | -73.162% |
| bulk-sqlite | 10000 | 16.699 | 72.952 | 22.084 | 1.322 | -69.727% |
| bulk-sqlite | 100000 | 201.759 | 722.312 | 237.571 | 1.178 | -67.110% |
| bulk-sqlite | 1000000 | 1990.212 | 7865.657 | 2349.866 | 1.181 | -70.125% |
| fetch-all | 100000 | 53.961 | 53.176 | 54.516 | 1.010 | 2.519% |
| stream | 100000 | 54.887 | 87.247 | 85.798 | 1.563 | -1.660% |
| bulk-prepared | 10000 | — | 59.388 | 46.859 | — | -21.097% |
| nested-helper | 1000 | 6.136 | 27.316 | 25.817 | 4.208 | -5.486% |
| cross | 100000 | — | 637.379 | 601.909 | — | -5.565% |
| pgsql-batch | 100000 | 313.390 | 555.791 | 489.878 | 1.563 | -11.859% |
| pgsql-native | 100000 | 221.238 | 522.013 | 438.921 | 1.984 | -15.918% |
| warning-enabled | 10000 | — | 121.816 | 83.722 | — | -31.272% |
| warning-disabled | 10000 | — | — | 97.718 | — | — |

## Hasil terhadap target

- SELECT 1.000 dan 10.000 membaik 21,5% dan 16,4% dari V1 yang diulang di lingkungan ini. Pada 10.000 eksekusi, V2 masih 4,27× dari native PDO dan menambah 19,55 µs per query. Jalur SELECT masih di atas target relatif 2–3× dan target tambahan 10–15 µs. Sampel 100 eksekusi lebih lambat 2,8% dibanding V1.
- Single INSERT turun dari 16,219 menjadi 14,423 ms untuk 1.000 baris. Rasionya terhadap PDO prepare-per-call masih 3,67×.
- Batch INSERT turun 70,7% pada 10.000 baris dan 73,2% pada 100.000 baris. Target ≤2× tercapai terhadap PDO prepare-per-batch. Baseline PDO dengan statement reuse masih lebih cepat, dengan median 6,842 dan 72,782 ms, atau sekitar 2,97× dan 2,64× lebih cepat daripada waktu operasi helper pada workload yang sama.
- Bulk SQLite sejuta baris turun dari 7,866 s ke 2,350 s. EXISTS dengan BLOB 512 KiB memakai median 17,842 ms untuk 1.000 probe dengan separuh probe menemukan baris. V1 memakai 123,417 ms.
- PostgreSQL COPY turun dari 522,013 ms ke 438,921 ms untuk 100.000 record. Chunk default berubah dari 500 ke 5.000 row dan fungsi serializer dibentuk sekali per chunk. Peak allocator V2 mencapai 3,584 MiB untuk workload tersebut. PDO COPY langsung menyelesaikan fixture integer yang sama dalam 221,238 ms ketika harness memakai serializer khusus untuk dua kolom integer.
- Per 10.000 baris MySQL, diagnosis menambah 20 eksekusi statement yang tercatat. Median ERROR 83,722 ms dan IGNORE 97,718 ms pada tiga run ini. Urutan median itu belum cukup untuk mengisolasi biaya warning pada waktu eksekusi. Jumlah prepare/execute dari run terpisah menunjukkan operasi yang ditambahkan.

## Profiling sebelum dan sesudah

Microprofile SQLite memakai 200 warm-up per tugas dan median lima run, masing-masing 3.000 operasi. Angka bersifat per tugas terisolasi dan dapat tumpang tindih. Jangan menjumlahkannya untuk mengestimasi latency end-to-end.

| Komponen | V1 µs | V2 µs |
| --- | ---: | ---: |
| Options | 0,529 | 0,586 |
| Baca driver PDO | 0,086 | 0,089 |
| Baca mode error PDO | 0,074 | 0,074 |
| Context dasar | 1,234 | 1,492 |
| Context dengan whitelist | 5,530 | 5,364 |
| Identifier qualified | 1,727 | 2,018 |
| Normalisasi named params | 1,472 | 1,445 |
| Kompilasi satu kondisi | 4,212 | 2,987 |
| Build SELECT | 12,526 | 7,859 |
| Normalisasi baris batch | 0,989 | 0,781 |
| Escaping satu field COPY teks | 0,653 | 0,634 |
| Prepare, bind, execute, fetch dan close | 7,097 | 7,130 |
| Transaksi kosong | 6,294 | 8,138 |
| SELECT helper tanpa logger | 34,525 | 24,650 |
| SELECT helper dengan logger no-op | 33,663 | 30,946 |

Builder dan lifecycle statement masih merupakan komponen terbesar yang terukur setelah optimasi. Biaya membaca atribut PDO kurang dari 0,1 µs per atribut. Helper mempertahankan pembacaan langsung untuk menghindari cache atribut koneksi. Transaksi kosong bertambah sekitar 1,84 µs pada microprofile setelah pemeriksaan ownership diperkuat. Native PDO tersedia untuk query berulang yang sudah diketahui bentuknya dan memerlukan statement reuse di aplikasi.

## Reproduksi

Benchmark memakai PHP 8.3.0 Windows 64-bit dan fixture SQLite 3.40.0, MySQL 8.2.0, dan PostgreSQL 15.5. V1 memakai salinan utuh `QueryHelper.php` dari commit `ae6e2e17ab0125a74ad061786d1819c7df5abd41`. SHA-256 snapshot checkout CRLF adalah `1f85ea8380780935523da1658d33244d98120ed96fc7b4cd9ff2e3e329e1ee3f`. Arsip Git LF dengan source identik memakai SHA-256 `37a4616cc9e097b0ea9fab2a3e22e2847ce00ee6b93adc00b2538e65f60f465e`. Harness yang sama menjalankan V1 dan V2 dalam proses terpisah. Seluruh 39 workload yang tersedia pada V1 lulus. Opsi IGNORE untuk warning belum ada pada V1. V2 meluluskan 40 workload.

Persiapkan DSN fixture sesuai README. Contoh PowerShell ini memakai archive Git agar file V1 disalin tanpa konversi encoding. File JSON menyimpan hasil aktual masing-masing proses.

```powershell
git archive --format=zip -o qh-v1.zip ae6e2e17ab0125a74ad061786d1819c7df5abd41 QueryHelper.php
Expand-Archive -LiteralPath qh-v1.zip -DestinationPath qh-v1
$utf8 = [Text.UTF8Encoding]::new($false)
$here = (Get-Location).Path
$v1 = php -d extension=pdo_sqlite -d extension=pdo_pgsql Benchmark.php --runs=3 --helper=qh-v1/QueryHelper.php
[IO.File]::WriteAllLines((Join-Path $here 'qh-v1.json'), [string[]] $v1, $utf8)
$v2 = php -d extension=pdo_sqlite -d extension=pdo_pgsql Benchmark.php --runs=3
[IO.File]::WriteAllLines((Join-Path $here 'qh-v2.json'), [string[]] $v2, $utf8)
php Benchmark.php --results=qh-v2.json --compare=qh-v1.json
php -d extension=pdo_sqlite Benchmark.php --profile --helper=qh-v1/QueryHelper.php
php -d extension=pdo_sqlite Benchmark.php --profile
```

Angka V1 historis dalam spesifikasi, misalnya 372,604 ms untuk SELECT 10.000, tetap menjadi referensi historis. Pengulangan workload tersebut di sini memberi 305,233 ms pada V1. Perbandingan di atas memakai hasil ulang pada fixture dan runtime yang sama. P95, RSS proses, dan round trip protokol tidak diukur dalam laporan ini. [Laporan benchmark](BENCHMARK_REPORT.md).
