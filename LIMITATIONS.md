# Batasan implementasi

| Area | Cakupan saat ini |
|---|---|
| Driver dan versi | SQLite 3.40.0, MySQL 8.2.0, dan PostgreSQL 15.5 sudah diuji pada PHP 8.3.0. MariaDB, SQL Server, PHP 8.2 secara langsung, dan API subclass PostgreSQL 8.4+ berstatus NOT TESTED. |
| Bahasa SQL | Builder mencakup subset SELECT dan CRUD. Gunakan SQL custom untuk CTE, UNION, window function, subquery ekspresi kompleks, upsert, RETURNING/OUTPUT, stored procedure, atau update berbasis ekspresi. |
| SQL custom | Developer memegang struktur SQL, izin operasi, dan kecocokan placeholder. Native PDO dapat menerima parameter yang tidak dibind dengan semantik driver tertentu. |
| Identifier | Identifier builder memakai segmen ASCII, panjang per driver, dan jumlah segmen terbatas. Nama fisik dengan spasi atau Unicode perlu SQL custom. Alias proyeksi unik diperlukan untuk derived query tertentu dan untuk sumber bulk. |
| Mutasi massal | Guard membuktikan konstanta dari kondisi builder seperti NOT IN kosong dan grup Boolean. Predikat yang cakupannya bergantung data, schema, trigger, atau SQL custom ditentukan aplikasi. |
| Pagination | Offset dapat mahal pada halaman jauh. Total dan data dapat berubah di antara dua statement. Keyset pagination belum diimplementasikan. |
| Memori | Driver bisa menampung hasil di buffer native. Array sumber sudah berada di memori, ukuran satu record bisa melampaui target `batchBytes`, dan PDO bisa materialize LOB. Benchmark mengukur allocator PHP, dengan buffer native dan memori database di luar angka. |
| Batas batch | Adaptasi memakai batas bind, target payload, estimasi SQL 256 KiB, dan maksimal 1.000 record per statement. Batas packet, server variable, column, dan payload per driver tetap berlaku. |
| Native bulk | COPY PostgreSQL hanya untuk sumber yang bisa dikonversi ke teks COPY dengan aman. Binary harus berupa string `DbParam(..., PDO::PARAM_LOB)`; LOB stream gunakan BATCH. PDO COPY hanya memberi boolean. Baris yang di-skip trigger tidak bisa dihitung dari API tersebut. Native MySQL/MariaDB LOAD DATA dan SQL Server bulk loading belum diimplementasikan. |
| Mapping dan identity | Map nama secara eksplisit. Exact duplicate key dalam literal associative array sudah ditimpa oleh PHP sebelum helper menerima opsi; helper mendeteksi kolom tujuan yang tersisa dan berbeda hanya kapitalisasi. Helper tidak mencari metadata identity atau mereset sequence; omit kolom tersebut atau atur sesi dan schema sendiri. |
| Tipe cross-database | Transform menerapkan konversi yang dipilih aplikasi. Data yang sudah diubah menjadi float oleh driver atau storage sumber tidak dapat dikembalikan presisinya. Kolom tujuan bisa membulatkan, mengubah collation, atau menerapkan timezone. Gunakan charset/transcoding dan schema yang sesuai. |
| MySQL diagnostics | Pemeriksaan warning menambah satu diagnostic execution untuk setiap prepared batch INSERT. Pada NONE atau engine nontransaksional, perubahan dari statement yang telah diterima server bisa bertahan meski warning memicu exception. |
| Transaksi | Atomicity bergantung driver, engine, schema, dan konfigurasi. DDL bisa melakukan implicit commit. SQL Server dapat menolak rollback ke savepoint pada transaksi uncommittable. Transaksi tujuan bulk tidak mencakup source database. |
| Savepoint caller | Setelah savepoint sukses, outer transaction tetap perlu commit caller. Jika cleanup gagal atau status commit tidak diketahui, lakukan rekonsiliasi. Callback perlu menjaga state koneksi yang dipakai helper. |
| Cancellation dan jadwal | Cancellation bersifat kooperatif pada batas batch. Untuk putus jaringan, timeout aktif, dan blocking, gunakan driver dan konfigurasi database. Native cancel statement, retry otomatis, dan instrumen round trip protokol belum tersedia. |
| Observability | Logging bawaan bersifat metadata-only. Audit trail, log nilai secara eksplisit, dan retensi data berada di aplikasi. Penggunaan logger yang melakukan query pada PDO yang sama dapat merusak state cursor atau transaksi. |

Lihat [matriks perilaku driver](COMPATIBILITY.md), [benchmark aktual](BENCHMARK_REPORT.md), dan [referensi API](README.md).
