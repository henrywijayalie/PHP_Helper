# Kompatibilitas database

Runtime memerlukan PHP 8.2 atau lebih baru dengan PDO dan ekstensi driver tujuan. Pengujian V2 memakai PHP 8.3.0 Windows x64. PHP 8.2, 8.4, dan 8.5 belum tersedia untuk eksekusi di lingkungan ini. Gunakan laporan uji untuk cakupan yang telah dieksekusi.

| Database | PDO | Implementasi | Bukti runtime |
|---|---|---|---|
| SQLite | `pdo_sqlite` | CRUD, SELECT, pagination, savepoint, batch, bulk BATCH/PREPARED | SQLite 3.40.0 diuji. Fixture in-memory, termasuk RIGHT/FULL JOIN dan transaksi deferred FK. |
| MySQL | `pdo_mysql` | CRUD, SELECT, pagination, savepoint, batch, bulk BATCH/PREPARED, warning policy dan ID statement opsional | MySQL 8.2.0 diuji pada instance lokal terisolasi dengan InnoDB dan native prepares. Pengujian mencakup non-strict warning dan implicit DDL commit. |
| MariaDB | `pdo_mysql` | Jalur dialek MySQL. Kemampuan server dan driver dapat berbeda. | NOT TESTED. Instance MariaDB terisolasi tidak tersedia pada pelaksanaan ini. |
| PostgreSQL | `pdo_pgsql` | CRUD, SELECT, pagination, savepoint, batch, bulk BATCH/PREPARED, dan COPY FROM STDIN | PostgreSQL 15.5 diuji pada instance lokal terisolasi. COPY diuji melalui API PDO PHP 8.3. |
| SQL Server | `pdo_sqlsrv` | Dialek identifier, TOP/OFFSET/FETCH, COUNT_BIG, savepoint, batch fallback dan binding binary. Scope transaksi V2 membutuhkan SQL Server 2016+. | NOT TESTED. Ekstensi `pdo_sqlsrv` tidak tersedia pada runtime pengujian. Suite menyediakan kasus tambahan untuk output ID, Unicode, binary, DECIMAL, BIGINT dan XACT_ABORT. |

Rincian per skenario dan hasil transfer SQLite ke MySQL dan PostgreSQL ada di [TEST_REPORT.md](TEST_REPORT.md).

## Perbedaan dialek

| Perilaku | SQLite | MySQL/MariaDB | PostgreSQL | SQL Server |
|---|---|---|---|---|
| Quoting | `[identifier]` | Backtick | Kutip ganda | `[identifier]` |
| Tabel qualified | `main.table` atau database attached | `database.table` | `schema.table` | Hingga `database.schema.table` |
| RIGHT/FULL JOIN | SQLite 3.39+ | RIGHT tersedia. FULL OUTER ditolak oleh builder. | Keduanya tersedia | Implemented. NOT TESTED. |
| Pagination | LIMIT/OFFSET, offset-only memakai LIMIT -1 | LIMIT/OFFSET, offset-only memakai LIMIT maksimum unsigned | LIMIT/OFFSET, offset-only didukung | TOP tanpa offset. OFFSET/FETCH memakai ORDER BY dan membutuhkan SQL Server 2012+. |
| Batas parameter helper | 999 | 65.535 | 65.535 | 2.100 |
| Savepoint dan guard | SAVEPOINT, ROLLBACK TO, RELEASE | SAVEPOINT, ROLLBACK TO, RELEASE | SAVEPOINT, ROLLBACK TO, RELEASE | SAVE TRANSACTION dan ROLLBACK TRANSACTION untuk nested. `CURRENT_TRANSACTION_ID()` dan `XACT_STATE()` mengecek scope. |
| Native bulk | Tidak tersedia | Tidak diimplementasikan | COPY text melalui API PDO yang tersedia | Tidak diimplementasikan |
| Generated ID | ROWID atau INTEGER PRIMARY KEY | Output `generatedId` membaca ID dari statement sebelum diagnostik. `db_last_insert_id` memakai ID sesi bila driver mengembalikan 0. | Sequence eksplisit atau RETURNING | PDO lastInsertId atau OUTPUT INSERTED. NOT TESTED. |

Parameter limits di tabel adalah batas konservatif helper, bukan deteksi live terhadap konfigurasi setiap koneksi. Gunakan `maxParameters` untuk menurunkannya saat dibutuhkan. SQLite menggunakan bracket quoting supaya nama kolom tidak dikenali sebagai literal string ketika nama tersebut keliru. Identifier PostgreSQL yang sudah dikutip mengikuti case persis. Pada pagination dengan derived table yang memuat JOIN, alias proyeksi perlu unik, terutama pada MySQL dan SQL Server. [SQLite limits](https://www.sqlite.org/limits.html) · [SQLite 3.39 release notes](https://www.sqlite.org/releaselog/3_39_0.html) · [SQL Server OFFSET/FETCH](https://learn.microsoft.com/en-us/sql/t-sql/queries/select-order-by-clause-transact-sql) · [PDO lastInsertId](https://www.php.net/manual/en/pdo.lastinsertid.php).

## Pengaturan koneksi

- **SQLite.** Aktifkan `PRAGMA foreign_keys = ON` per koneksi apabila skema membutuhkan foreign key. Tipe TEXT atau integer minor units mempertahankan angka finansial secara eksak. NUMERIC affinity dapat mengonversi representasi menjadi floating point.
- **MySQL/MariaDB.** Gunakan InnoDB, strict SQL mode, native prepares, dan charset `utf8mb4` pada koneksi dan skema yang sesuai. Pengujian warning mencakup INSERT, UPDATE, batch, bulk, dan SQL custom dengan opt-in. `SHOW COUNT(*) WARNINGS` disiapkan sebelum DML. Local bulk memakai fallback prepared batch. MySQL dapat memperlakukan `LOAD DATA LOCAL` seperti IGNORE, dan MariaDB mendokumentasikan perbedaan strict mode pada jalur LOCAL. Keamanan file dan semantik warning/duplikat menjadi alasan mempertahankan fallback. [MySQL diagnostics](https://dev.mysql.com/doc/refman/8.0/en/show-warnings.html) · [MySQL LOAD DATA](https://dev.mysql.com/doc/refman/8.0/en/load-data.html) · [MariaDB LOAD DATA](https://mariadb.com/docs/server/reference/sql-statements/data-manipulation/inserting-loading-data/load-data-into-tables-or-index/load-data-infile).
- **PostgreSQL.** Gunakan client/server encoding yang sesuai. PDO dengan native prepares dapat menulis `BYTEA` menggunakan `DbParam(..., PDO::PARAM_LOB)`. Fetch `BYTEA` dapat menghasilkan stream. Explicit sequence name atau RETURNING memudahkan pengambilan identity. Native COPY tersedia melalui `pgsqlCopyFromArray` pada PHP 8.2/8.3 dan `Pdo\Pgsql::copyFromArray` pada PHP 8.4+. Pada PHP 8.5+, helper memerlukan metode baru agar terhindar dari alias deprecated. Gunakan objek driver `Pdo\Pgsql` atau `PDO::connect` sesuai versi. API baru belum diuji di runtime ini. [PDO PostgreSQL](https://www.php.net/manual/en/ref.pdo-pgsql.php) · [PDO COPY method](https://www.php.net/manual/en/pdo-pgsql.copyfromarray.php) · [PostgreSQL COPY](https://www.postgresql.org/docs/15/sql-copy.html).
- **SQL Server.** Gunakan kolom Unicode seperti `NVARCHAR`, encoding UTF-8 di driver, dan native prepares. Prepared batch membatasi 2.100 bind dan 1.000 row. Builder batch memerlukan affected-row count yang sesuai, termasuk perilaku trigger dan `NOCOUNT`. Binary binding memakai `PDO::SQLSRV_ENCODING_BINARY`. `CURRENT_TRANSACTION_ID()` pada SQL Server 2016+ dapat membaca ID transaksi sesi tanpa grant server tambahan. Scope akan gagal jika identitas tidak bisa diperiksa. `XACT_STATE()` melindungi transaksi caller yang uncommittable. PDO_SQLSRV mendukung TVP dengan tipe tabel yang didefinisikan aplikasi. V2 mempertahankan BATCH/PREPARED karena tipe staging/TVP dan semantik pemasukan bergantung skema. [SQLSRV prepare and encoding](https://learn.microsoft.com/en-us/sql/connect/php/pdo-prepare) · [CURRENT_TRANSACTION_ID](https://learn.microsoft.com/en-us/sql/t-sql/functions/current-transaction-id-transact-sql) · [XACT_STATE](https://learn.microsoft.com/en-us/sql/t-sql/functions/xact-state-transact-sql) · [PDO_SQLSRV TVP](https://learn.microsoft.com/en-us/sql/connect/php/use-table-valued-parameters).

Koneksi, transport encryption, opsi TLS, timezone sesi, isolation level, SQL mode, dan buffering dikendalikan aplikasi. Helper memakai pengaturan yang sudah dipilih caller. [Batasan implementasi](LIMITATIONS.md).
