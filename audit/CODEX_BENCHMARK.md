# Benchmark independen issue #1

Target `5edddf1b31dfafc8aefcafdfae3ed67bcf5e326f`, PHP 8.3.0 Windows x64. Jalur database memakai SQLite 3.40.0 in-memory dan MySQL 8.2.0 InnoDB pada instance loopback terisolasi. Semua angka berasal dari pengukuran audit ini.

## Native PDO dan QueryHelper

Satu warm-up dan 20 sampel per mode. Setup, seed, serta pemeriksaan hasil berada di luar timer. Kedua mode memakai prepared statements, skema dan data yang sama, chunk 250 dan satu transaksi untuk write. Native mempersiapkan setiap chunk. QueryHelper dapat menggunakan ulang statement dan melakukan diagnosis warning untuk MySQL. Untuk bulk, kedua input berupa generator single-pass. Stream MySQL memakai buffering default PDO.

| Engine | Workload | Ukuran | Mode | Median ms | P95 ms | Delta peak PHP, byte |
|---|---|---:|---|---:|---:|---:|
| SQLite | SELECT | 1.000 | PDO | 4,486 | 4,881 | 1.368 |
| SQLite | SELECT | 1.000 | Helper | 21,204 | 22,519 | 5.248 |
| SQLite | Batch | 5.000 | PDO | 8,886 | 9,992 | 158.232 |
| SQLite | Batch | 5.000 | Helper | 9,192 | 10,831 | 292.336 |
| SQLite | Bulk | 5.000 | PDO | 8,721 | 9,513 | 158.232 |
| SQLite | Bulk | 5.000 | Helper | 11,138 | 11,335 | 293.464 |
| SQLite | Stream | 10.000 | PDO | 4,469 | 4,573 | 1.384 |
| SQLite | Stream | 10.000 | Helper | 8,845 | 10,263 | 4.232 |
| MySQL | SELECT | 1.000 | PDO | 265,972 | 494,191 | 44.384 |
| MySQL | SELECT | 1.000 | Helper | 316,314 | 470,911 | 43.552 |
| MySQL | Batch | 5.000 | PDO | 42,671 | 50,394 | 192.072 |
| MySQL | Batch | 5.000 | Helper | 44,434 | 52,599 | 310.256 |
| MySQL | Bulk | 5.000 | PDO | 42,640 | 66,308 | 192.072 |
| MySQL | Bulk | 5.000 | Helper | 45,755 | 53,835 | 311.384 |
| MySQL | Stream | 10.000 | PDO | 7,526 | 8,708 | 366.944 |
| MySQL | Stream | 10.000 | Helper | 11,270 | 13,545 | 369.792 |

Seluruh 320 sampel terukur lolos count, total signed amount, rentang primary key dan pemeriksaan nilai per ID pada database. Stream juga memeriksa urutan ID. Helper bulk diverifikasi berstatus completed dan committed. P95 memakai nearest-rank. Median SELECT SQLite sekitar 4,73× native dan median MySQL sekitar 1,19× native pada fixture ini. [Sampel mentah per workload](evidence/query-benchmark.ndjson).

## CSV dan PDF

Satu warm-up dan tiga sampel independen per ukuran. CSV mengukur ekspor file dan pembacaan kembali dalam satu timer, termasuk verifikasi ordinal dan nilai per baris selama stream. PDF mengukur layout dan save. Verifikasi PDF terpisah dengan PyMuPDF memeriksa urutan seluruh ID, judul, header tabel yang berulang, footer, serta nomor halaman di setiap halaman. P95 tiga sampel tidak dilaporkan.

| Helper | Baris | Sampel ms | Median ms | Baris/s | Delta peak PHP, byte | Output, byte | Halaman |
|---|---:|---|---:|---:|---:|---:|---:|
| CSV | 100.000 | 651,621 / 631,354 / 642,894 | 642,894 | 155.547 | 11.728 | 988.909 | — |
| CSV | 1.000.000 | 6.407,941 / 6.502,270 / 7.021,624 | 6.502,270 | 153.792 | 11.728 | 10.888.910 | — |
| PDF | 100 | 128,168 / 13,947 / 16,196 | 16,196 | — | 526.560 | 8.626 | 6 |
| PDF | 1.000 | 65,359 / 64,209 / 99,534 | 65,359 | — | 1.193.968 | 70.643 | 53 |
| PDF | 10.000 | 670,930 / 638,587 / 618,470 | 638,587 | — | 7.970.832 | 695.179 | 527 |

CSV merekonsiliasi jumlah 250.000 dan 2.500.000 minor units. Verifikasi signature dan byte PDF dilengkapi ekstraksi item per halaman. Audit visual pada halaman pertama dan terakhir fixture 100 baris memeriksa wrapping, grid, header, dan footer. Delta peak menunjukkan allocator PHP di atas baseline sesudah setup. RSS proses, buffer native, memori engine, dan daya tahan I/O produksi tidak diukur. [Sampel CSV/PDF](evidence/assets-benchmark.ndjson) · [Render halaman pertama](evidence/pdf-first.png) · [Render halaman terakhir](evidence/pdf-last.png).

## Reproduksi

```powershell
php -d extension=pdo_sqlite audit/BenchmarkAudit.php query
# Berikan folder kosong yang dapat ditulis untuk fixture.
php audit/BenchmarkAudit.php assets D:/temp/issue1-benchmark
python audit/PdfVisual.py D:/temp/issue1-benchmark
```

Gunakan variabel `QH_TEST_MYSQL_DSN`, `QH_TEST_MYSQL_USER`, dan `QH_TEST_MYSQL_PASSWORD` untuk MySQL fixture. Benchmark tidak menyentuh schema bisnis. Simpan data audit sintetis di luar folder dokumen publik.
