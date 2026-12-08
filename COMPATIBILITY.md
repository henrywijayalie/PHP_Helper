# Kompatibilitas database

Runtime memerlukan PHP 8.2 atau lebih baru dengan PDO dan ekstensi driver tujuan. Pengujian yang tercatat memakai PHP 8.3.0 Windows x64. Versi PHP minimum dinyatakan berdasarkan fitur bahasa yang dipakai. Gunakan laporan uji untuk cakupan yang telah dieksekusi.

| Database | PDO | Implementasi | Bukti runtime |
|---|---|---|---|
| SQLite | `pdo_sqlite` | CRUD, SELECT, pagination, savepoint, batch, bulk BATCH/PREPARED | SQLite 3.40.0 diuji. Fixture in-memory, termasuk RIGHT/FULL JOIN dan transaksi deferred FK. |
| MySQL | `pdo_mysql` | CRUD, SELECT, pagination, savepoint, batch, bulk BATCH/PREPARED, pemeriksaan diagnostik warning | MySQL 8.2.0 diuji pada instance lokal terisolasi dengan InnoDB dan native prepares. |
| MariaDB | `pdo_mysql` | Jalur dialek MySQL. Kemampuan server dan driver dapat berbeda. | NOT TESTED. Instance MariaDB terisolasi tidak tersedia pada pelaksanaan ini. |
| PostgreSQL | `pdo_pgsql` | CRUD, SELECT, pagination, savepoint, batch, bulk BATCH/PREPARED, dan COPY FROM STDIN | PostgreSQL 15.5 diuji pada instance lokal terisolasi. COPY diuji melalui API PDO PHP 8.3. |
| SQL Server | `pdo_sqlsrv` | Dialek identifier, TOP/OFFSET/FETCH, savepoint, batch dan bulk fallback. Binding binary memiliki cabang driver. | NOT TESTED. Ekstensi `pdo_sqlsrv` tidak tersedia pada runtime pengujian. |

Rincian per skenario dan hasil transfer SQLite ke MySQL dan PostgreSQL ada di [TEST_REPORT.md](TEST_REPORT.md).

## Perbedaan dialek

| Perilaku | SQLite | MySQL/MariaDB | PostgreSQL | SQL Server |
|---|---|---|---|---|
| Quoting | `[identifier]` | Backtick | Kutip ganda | `[identifier]` |
| Tabel qualified | `main.table` atau database attached | `database.table` | `schema.table` | Hingga `database.schema.table` |
| RIGHT/FULL JOIN | SQLite 3.39+ | RIGHT tersedia. FULL OUTER ditolak oleh builder. | Keduanya tersedia | Implemented. NOT TESTED. |
| Pagination | LIMIT/OFFSET, offset-only memakai LIMIT -1 | LIMIT/OFFSET, offset-only memakai LIMIT maksimum unsigned | LIMIT/OFFSET, offset-only didukung | TOP tanpa offset. OFFSET/FETCH memakai ORDER BY dan membutuhkan SQL Server 2012+. |
| Batas parameter helper | 999 | 65.535 | 65.535 | 2.100 |
| Savepoint | SAVEPOINT, ROLLBACK TO, RELEASE | SAVEPOINT, ROLLBACK TO, RELEASE | SAVEPOINT, ROLLBACK TO, RELEASE | SAVE TRANSACTION dan ROLLBACK TRANSACTION nama savepoint. RELEASE terpisah tidak tersedia. |
| Native bulk | Tidak tersedia | Tidak diimplementasikan | COPY text melalui API PDO yang tersedia | Tidak diimplementasikan |
| Generated ID | ROWID atau INTEGER PRIMARY KEY | Ambil nilai auto-increment segera. Untuk INSERT multi-row, driver lazimnya melaporkan ID pertama. | Sequence eksplisit atau RETURNING | PDO lastInsertId atau OUTPUT INSERTED. Diuji setelah driver tersedia. |

Parameter limits di tabel adalah batas konservatif helper, bukan deteksi live terhadap konfigurasi setiap koneksi. Gunakan `maxParameters` untuk menurunkannya saat dibutuhkan. SQLite menggunakan bracket quoting supaya nama kolom tidak dikenali sebagai literal string ketika nama tersebut keliru. Identifier PostgreSQL yang sudah dikutip mengikuti case persis. Pada pagination dengan derived table yang memuat JOIN, alias proyeksi perlu unik, terutama pada MySQL dan SQL Server. [SQLite limits](https://www.sqlite.org/limits.html) · [SQLite 3.39 release notes](https://www.sqlite.org/releaselog/3_39_0.html) · [SQL Server OFFSET/FETCH](https://learn.microsoft.com/en-us/sql/t-sql/queries/select-order-by-clause-transact-sql) · [PDO lastInsertId](https://www.php.net/manual/en/pdo.lastinsertid.php).

## Pengaturan koneksi

- **SQLite.** Aktifkan `PRAGMA foreign_keys = ON` per koneksi apabila skema membutuhkan foreign key. Tipe TEXT atau integer minor units mempertahankan angka finansial secara eksak. NUMERIC affinity dapat mengonversi representasi menjadi floating point.
- **MySQL/MariaDB.** Gunakan InnoDB dan strict SQL mode. Aktifkan `charset=utf8mb4` pada DSN dan pakai kolom dengan charset yang sesuai. Preferensikan `PDO::ATTR_EMULATE_PREPARES => false`. Batch dan bulk mengecek jumlah diagnostic server segera setelah INSERT dengan statement `SHOW COUNT(*) WARNINGS` yang disiapkan lebih dulu. Engine nontransaksional dan NONE memiliki keterbatasan rollback. [MySQL diagnostics](https://dev.mysql.com/doc/refman/8.0/en/show-warnings.html).
- **PostgreSQL.** Gunakan client/server encoding yang sesuai. PDO dengan native prepares dapat menulis `BYTEA` menggunakan `DbParam(..., PDO::PARAM_LOB)`. Fetch `BYTEA` dapat menghasilkan stream. Explicit sequence name atau RETURNING memudahkan pengambilan identity. Native COPY tersedia melalui `pgsqlCopyFromArray` pada PHP 8.2/8.3 dan `Pdo\Pgsql::copyFromArray` pada PHP 8.4+. Pada PHP 8.5+, helper memerlukan metode baru agar terhindar dari alias deprecated. Gunakan objek driver `Pdo\Pgsql` atau `PDO::connect` sesuai versi. API baru belum diuji di runtime ini. [PDO PostgreSQL](https://www.php.net/manual/en/ref.pdo-pgsql.php) · [PDO COPY method](https://www.php.net/manual/en/pdo-pgsql.copyfromarray.php) · [PostgreSQL COPY](https://www.postgresql.org/docs/15/sql-copy.html).
- **SQL Server.** Gunakan kolom Unicode yang sesuai seperti `NVARCHAR`, encoding UTF-8 di driver, dan native prepares. Builder batch membutuhkan affected-row count yang sesuai. Periksa `NOCOUNT` dan rowcount yang dikembalikan trigger/driver. Binary binding memakai `PDO::SQLSRV_ENCODING_BINARY` pada cabang `bindParam`. Periksa XACT_STATE pada transaksi yang tidak dapat commit, khususnya dengan XACT_ABORT. [SQLSRV prepare and encoding](https://learn.microsoft.com/en-us/sql/connect/php/pdo-prepare) · [SAVE TRANSACTION](https://learn.microsoft.com/en-us/sql/t-sql/language-elements/save-transaction-transact-sql) · [XACT_STATE](https://learn.microsoft.com/en-us/sql/t-sql/functions/xact-state-transact-sql).

Koneksi, transport encryption, opsi TLS, timezone sesi, isolation level, SQL mode, dan buffering dikendalikan aplikasi. Helper memakai pengaturan yang sudah dipilih caller. [Batasan implementasi](LIMITATIONS.md).
