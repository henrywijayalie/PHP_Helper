# PHP Native Enterprise Query Helper V2

Dalam koleksi PHP_Helper, panggil `require_once __DIR__ . '/PHP_Helper/helper.php';` dari aplikasi. Seluruh API QueryHelper tersedia tanpa inisialisasi koneksi otomatis. Bagian di bawah mempertahankan referensi API asli V2; contoh standalone tetap dapat dijalankan dari root repository.

Query Helper menjalankan SQL dengan PDO dan menyediakan builder untuk SELECT dan CRUD, transaksi callback, pagination, streaming, batch insert, dan bulk copy lintas database. Runtime berada di satu file `QueryHelper.php`. Aplikasi menyediakan koneksi dan tetap dapat menggunakan PDO secara langsung.

## Mulai

Gunakan PHP 8.2 atau lebih baru dan aktifkan driver PDO sesuai database. Salin `QueryHelper.php`, lalu muat dengan `require_once`. Composer, framework, ORM, dan koneksi internet tidak diperlukan. Memuat file hanya mendeklarasikan API.

```php
require_once __DIR__ . '/QueryHelper.php';

$pdo = new PDO('sqlite::memory:', options: [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$pdo->exec('PRAGMA foreign_keys = ON');
db_execute($pdo, 'CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
db_insert($pdo, 'customers', ['id' => 1, 'name' => 'Henry']);
$customer = db_select_one($pdo, 'customers', ['id' => 1]);
```

Gunakan `ERRMODE_EXCEPTION` agar diagnosis driver tersedia sebagai exception internal. `ERRMODE_SILENT` juga didukung melalui pengecekan hasil PDO. Pilih native prepared statements pada driver yang menyediakan pengaturan tersebut. Atur charset koneksi dan kolom untuk Unicode, misalnya `utf8mb4` pada MySQL. Gunakan driver dan tipe kolom yang sesuai dengan storage, presisi, dan timezone aplikasi. [Matriks kompatibilitas dan konfigurasi PDO](../COMPATIBILITY.md).

## Referensi API

PDO adalah parameter pertama. SQL atau tabel adalah parameter kedua. Opsi berada di akhir. Daftar, record, dan opsi yang bertipe array dapat diisi dengan sintaks PHP `[]`.

| Signature | Hasil dan edge case |
|---|---|
| `db_query(PDO $pdo, string $sql, array $params = [], array $options = []): PDOStatement` | Statement sudah dieksekusi. Caller memiliki cursor dan dapat melakukan fetch atau menutupnya. |
| `db_select(PDO $pdo, string\|array $table, array $where = [], array $options = []): array` | Baris asosiatif. Hasil kosong berupa `[]`. |
| `db_select_one(PDO $pdo, string\|array $table, array $where = [], array $options = []): ?array` | Satu baris asosiatif atau `null` jika kosong. Limit internal 1. |
| `db_scalar(PDO $pdo, string $sql, array $params = [], ?bool &$found = null, array $options = []): mixed` | Kolom pertama baris pertama. `$found` membedakan SQL NULL (`true`) dan hasil kosong (`false`). |
| `db_execute(PDO $pdo, string $sql, array $params = [], array $options = []): int` | `rowCount()` driver untuk SQL non-query, termasuk hasil sah 0. |
| `db_insert(PDO $pdo, string $table, array $data, array $options = [], ?string &$generatedId = null): int` | Affected rows. Kolom yang absen memakai default database. Nilai `null` dibind sebagai SQL NULL. Output opsional `generatedId` mengambil ID dari statement pada `pdo_mysql`. |
| `db_insert_batch(PDO $pdo, string $table, iterable $records, array $options = []): int` | Jumlah baris yang terverifikasi saat fungsi berhasil. Sumber kosong menghasilkan 0. Pada transaksi caller, baris masih menunggu commit. |
| `db_bulkCopy(PDO $pdo, string $table, iterable\|PDOStatement $source, array $options = []): array` | Status, penghitung, dan ringkasan bulk copy. Lihat state transaksi di bawah. |
| `db_update(PDO $pdo, string $table, array $data, array $where = [], array $options = []): int` | Affected rows. `data` kosong ditolak. |
| `db_delete(PDO $pdo, string $table, array $where = [], array $options = []): int` | Affected rows. Predikat tanpa filter efektif membutuhkan `allowMass`. |
| `db_exists(PDO $pdo, string\|array $table, array $where = [], array $options = []): bool` | `true` saat SELECT menghasilkan baris. Proyeksi bawaan memakai konstanta pada query sederhana. Limit internal 1. |
| `db_count(PDO $pdo, string\|array $table, array $where = [], array $options = []): int` | Jumlah baris hasil query. DISTINCT, GROUP BY, dan HAVING diperhitungkan. COUNT di luar rentang integer PHP melempar `OverflowException`. |
| `db_paginate(PDO $pdo, string\|array $table, array $where = [], int $page = 1, int $pageSize = 25, array $options = []): array` | Data, nomor halaman, ukuran, total opsional, dan indikator navigasi. |
| `db_stream(PDO $pdo, string $sql, array $params = [], array $options = []): Generator` | Baris asosiatif diambil bertahap. Eksekusi dimulai pada iterasi pertama. |
| `db_transaction(PDO $pdo, callable $callback, array $options = []): mixed` | Hasil callback `function (PDO $pdo): mixed` setelah commit atau setelah scope savepoint selesai. |
| `db_last_insert_id(PDO $pdo, ?string $sequence = null, array $options = []): string` | ID driver sebagai string. Pada MySQL, nilai native 0 memicu pembacaan ID sesi. Untuk ID statement yang pasti pada MySQL, isi output `generatedId`. |

Contoh semua fungsi tersedia di [Example.php](../Example.php). Angka affected rows mengikuti driver dan opsi koneksi. MySQL dapat melaporkan baris yang berubah atau baris yang cocok melalui konfigurasi `PDO::MYSQL_ATTR_FOUND_ROWS`. Untuk ID yang harus berasal dari satu statement, gunakan SQL custom seperti `INSERT … RETURNING id` pada PostgreSQL atau `OUTPUT INSERTED.id` pada SQL Server dan baca hasilnya melalui `db_scalar` atau `db_query`.

### Binding parameter

```php
$stmt = db_query($pdo, 'SELECT * FROM customers WHERE id = :id', ['id' => 1]);
try {
    $customer = $stmt->fetch(PDO::FETCH_ASSOC);
} finally {
    $stmt->closeCursor();
}
```

| Nilai PHP | Binding |
|---|---|
| `int`, `bool`, `null`, `string` | `PARAM_INT`, `PARAM_BOOL`, `PARAM_NULL`, `PARAM_STR` sesuai tipe |
| Float finite | String dengan sampai 17 digit signifikan dan pemisah desimal independen locale |
| Decimal dan BIGINT di luar rentang PHP | Kirim string sejak sumber. Helper mempertahankan digit dan skala string. Kolom tujuan mengendalikan representasi database. |
| `DateTimeInterface` | String `Y-m-d H:i:s.u` dalam timezone objek. Offset timezone dikirim melalui string eksplisit bila dibutuhkan. |
| Binary, BLOB, bytea | `new DbParam($bytes, PDO::PARAM_LOB)` atau stream baca |
| Binding eksplisit | `new DbParam($value, PDO::PARAM_INT)` dan tipe di atas. Nilai harus sudah bertipe sesuai. |

Named params menerima `'id'` atau `':id'` dan membutuhkan nama unik setelah normalisasi. Positional params menerima indeks berurutan mulai dari 0 atau 1. Gunakan satu gaya placeholder dalam satu statement dan placeholder berbeda untuk nilai yang dipakai beberapa kali. SQL custom diteruskan utuh. Deteksi placeholder yang hilang atau berlebih di SQL mengikuti PDO. SQLite pada pengujian PHP 8.3 membaca placeholder yang belum dibind sebagai NULL. PDO PostgreSQL 8.3 pada pengujian juga menolak kombinasi token tertentu di dollar-quoted literal seperti parser native PDO. Gunakan binding eksplisit untuk NULL dan uji SQL custom pada versi driver aplikasi.

### Identifier dan whitelist

Segmen identifier berisi huruf ASCII, digit, dan underscore, dengan huruf atau underscore sebagai karakter awal. `schema.table`, `alias.column`, dan qualified wildcard untuk SELECT didukung dalam batas dialek. Helper memberi quoting setiap segmen. Identifier yang diberikan mempertahankan kapitalisasi.

```php
$rows = db_select($pdo, ['customers', 'c'], ['c.id' => 1], [
    'columns' => [['c.id', 'customer_id'], 'c.name'],
    'tableWhitelist' => ['customers'],
    'columnWhitelist' => ['c.id', 'c.name'],
]);
```

Whitelist mencocokkan string tepat seperti yang diberikan ke builder. Untuk ORDER BY menggunakan alias, sertakan alias tersebut di `columnWhitelist`. Saat whitelist kolom aktif, pilih kolom satu per satu. Alias deklarasi divalidasi sebagai identifier. Aplikasi memutuskan tabel, kolom, dan baris mana yang diizinkan oleh kebijakan akses.

`DbRaw` menerima ekspresi yang ditulis developer untuk projection, GROUP BY, dan operand kiri kondisi baca. Gunakan bentuk `[new DbRaw('COUNT(*)'), 'total']` untuk alias. Fragmen bersifat parameter-free. Helper menolak token yang menyerupai placeholder, termasuk pada literal. Untuk argumen dinamis pada raw expression, CTE, UNION, window function, stored procedure, atau mutasi dengan ekspresi SET, gunakan `db_query` atau `db_execute` dengan SQL developer dan binding terpisah.

### WHERE, HAVING, dan JOIN

```php
$where = ['AND', [
    ['u.status' => 'ACTIVE'],
    ['OR', [
        ['u.balance', '>', '1000000.00'],
        ['u.role', '=', 'ADMIN'],
    ]],
    ['NOT', ['u.id', 'IN', [10, 22]]],
    ['u.deleted_at', 'IS NULL'],
]];

$options = [
    'columns' => ['u.id', 'u.name', ['r.name', 'role_name']],
    'joins' => [
        ['INNER', ['roles', 'r'], ['u.role_id', '=', new DbColumn('r.id')]],
        ['LEFT', ['profiles', 'p'], ['AND', [
            ['p.user_id', '=', new DbColumn('u.id')],
            ['p.enabled', '=', true],
        ]]],
    ],
    'orderBy' => [['u.name', 'ASC'], ['u.id', 'DESC']],
];
$rows = db_select($pdo, ['users', 'u'], $where, $options);
```

| Bentuk | Semantik |
|---|---|
| `['status' => 'ACTIVE', 'role' => 'ADMIN']` | Kesetaraan dengan AND |
| `['amount', '>=', '20.50']` | `=`, `!=`, `<>`, `>`, `<`, `>=`, `<=`, `LIKE`, `NOT LIKE` |
| `['id', 'IN', [1, 2]]` | `IN` dan `NOT IN` menerima list. Daftar kosong berarti false untuk IN dan true untuk NOT IN. |
| `['amount', 'BETWEEN', ['20', '50']]` | BETWEEN dan NOT BETWEEN membutuhkan dua nilai |
| `['deleted_at', 'IS NULL']` | IS NULL atau IS NOT NULL tanpa operand nilai |
| `['deleted_at' => null]` | `=` + NULL menjadi IS NULL. `!=` dan `<>` + NULL menjadi IS NOT NULL. |
| `['AND', [$a, $b]]`, `['OR', [$a, $b]]`, `['NOT', $a]` | Grup bertingkat dan negasi. Grup kosong ditolak. |

NULL dalam list IN, NOT IN, atau BETWEEN ditolak. Gabungkan dengan `IS NULL` atau `IS NOT NULL` melalui grup eksplisit untuk mengendalikan SQL three-valued logic. Nama kolom di sisi kanan kondisi SELECT memakai `DbColumn`. String biasa dibind sebagai nilai. LIKE mengikuti wildcard SQL. Escape pola literal secara eksplisit dengan SQL custom bila aplikasi membutuhkan pencarian karakter `%` atau `_` apa adanya.

Builder membatasi kedalaman kondisi pada 24 tingkat dan jumlah node pada 4.096. Opsi `maxParameters` dapat menurunkan batas dialek.

Untuk `db_update()` dan `db_delete()`, `allowMass` default `false`. WHERE kosong, NOT IN kosong, dan konstanta true yang terbukti dari komposisi kondisi diblokir. Mutasi hanya menerima kolom yang divalidasi dan nilai yang dibind. Predikat seperti `id > 0` tetap berpotensi menjangkau semua baris aplikasi.

### Opsi SELECT dan pagination

| Opsi | Default dan format |
|---|---|
| `columns` | `['*']`. List identifier, `DbRaw`, atau `[expression, alias]`. |
| `distinct` | `false` |
| `joins` | `[]`. `[type, table, condition]` atau `['CROSS', table]`. |
| `groupBy`, `having` | `[]` masing-masing. GROUP BY menerima list identifier/DbRaw. HAVING memakai format WHERE. |
| `orderBy` | `[]`. List nama kolom yang default ASC, atau pasangan kolom dan ASC/DESC. |
| `limit`, `offset` | `null`. LIMIT berupa integer positif dan OFFSET integer nonnegatif. `db_select_one` dan `db_exists` menetapkan limit 1. |
| `maxPageSize` | `100`, dapat diatur antara 1 dan 10.000 pada `db_paginate`. |
| `withTotal` | `true` pada `db_paginate`. Opsi `false` membaca maksimal `pageSize+1` baris untuk mendeteksi halaman berikutnya. |

`db_count` menerima `columns`, `distinct`, `joins`, `groupBy`, dan `having`. Untuk COUNT dari proyeksi kompleks, beri setiap kolom keluaran nama yang unik dan beri alias pada agregat. COUNT menghitung hasil query utuh melalui subquery. LIMIT, OFFSET, dan ORDER BY ditangani oleh SELECT data.

`db_exists` memakai `SELECT 1` atau `SELECT TOP (1) 1` pada proyeksi bawaan tanpa DISTINCT, GROUP BY, atau HAVING. Whitelist tabel, predicate, JOIN, dan ORDER BY tetap berlaku. Proyeksi eksplisit dan query kompleks dipertahankan agar agregasi, DISTINCT dengan OFFSET, dan alias ORDER BY memiliki semantik yang sama seperti V1.

`db_paginate` menerima opsi SELECT selain `limit` dan `offset`. Susun ORDER BY deterministik dengan tie-breaker unik seperti primary key. Hasil memuat `data`, `page`, `pageSize`, `totalRecords`, `totalPages`, `hasNextPage`, dan `hasPreviousPage`. Hasil kosong dengan COUNT memiliki total halaman 0. Nomor di luar jangkauan tetap dipertahankan dan `data` kosong. Dengan COUNT, `hasPreviousPage` menandakan adanya halaman lebih awal saat total lebih dari 0. Tanpa COUNT, kedua total bernilai `null` dan `hasPreviousPage` mengikuti nomor halaman. COUNT dan SELECT adalah dua statement. Snapshot antar-statement mengikuti isolation level yang dipilih caller.

### Streaming dan statement lifecycle

```php
$stream = db_stream($pdo, 'SELECT id, name FROM customers ORDER BY id');
try {
    foreach ($stream as $customer) {
        // Process a row.
        break;
    }
} finally {
    unset($stream);
}
```

Cursor ditutup setelah iterasi selesai atau generator dilepas. Jika generator masih direferensikan setelah `break`, cursor dapat tetap aktif. PDO bisa melakukan buffering hasil di driver. Pengaturan buffering tetap berada pada caller.

### Transaksi dan batch insert

```php
$account = db_transaction($pdo, function (PDO $pdo): array {
    db_insert($pdo, 'accounts', ['owner_id' => 1, 'balance_minor' => 10000]);
    $id = db_last_insert_id($pdo);
    return db_select_one($pdo, 'accounts', ['id' => $id]);
});
```

Callback menerima PDO dan harus menyerahkan pengelolaan scope kepada helper. SQLite, MySQL, dan PostgreSQL memakai savepoint penjaga sebelum commit dan savepoint scope sebelum rollback. SQL Server memakai identitas transaksi server serta `XACT_STATE()` dan memerlukan SQL Server 2016+ untuk pengelolaan transaksi helper. Pada scope milik caller, helper memakai savepoint. Commit atau rollback native di dalam callback bisa menyelesaikan transaksi lebih awal. Saat scope hilang atau terganti, helper menghentikan proses penyelesaian dan melaporkan error kepemilikan. Pemeriksaan savepoint yang gagal dapat membuat transaksi pengganti PostgreSQL masuk state failed. Caller perlu menuntaskan state tersebut sebelum memakai koneksi kembali.

Jika callback melempar Throwable dan rollback terverifikasi, Throwable asli diteruskan. Jika cleanup gagal, `DbTransactionException::getPrevious()` menyimpan penyebab asli, `cleanupError` menyimpan penyebab cleanup, dan `outcome` membedakan `commitUnknown` dari `rollbackUnknown`. Perlakukan outcome tersebut sebagai kondisi rekonsiliasi sebelum retry. DDL implicit commit dan tabel nontransaksional tunduk pada aturan database. Callback native adalah kode tepercaya, termasuk kode yang dapat mengubah konfigurasi dan transaksi.

### Warning dan generated ID MySQL

Pada `pdo_mysql`, `db_insert`, `db_update`, `db_insert_batch`, dan prepared bulk default memakai `warningPolicy => 'ERROR'`. `db_execute` mengikuti PDO kecuali policy dipilih secara eksplisit. Diagnostik dibaca sesudah DML dan sebelum SQL atau logger lain. SELECT biasa tidak menambah statement diagnostik.

| `warningPolicy` | Perilaku |
|---|---|
| `ERROR` | Melempar `DbWarningException` jika driver melaporkan warning atau note. Exception memuat `warningCount`. |
| `LOG` | Membutuhkan `logger`. Event membawa `warningCount` tanpa pesan atau nilai, dan operasi tetap mengikuti hasil dari database. |
| `IGNORE` | Menyerahkan warning kepada driver. Ini adalah default untuk SQL custom, dan opsi yang tersedia untuk driver non-MySQL. |

Untuk single INSERT, UPDATE, atau SQL custom dengan ERROR, helper memakai savepoint ketika caller memiliki transaksi. Pada autocommit, warning bisa muncul setelah data tersimpan. Gunakan `atomicWarnings => true` untuk membuka transaksi sebelum satu mutasi, atau kelola scope transaksi melalui `db_transaction`. Pada batch/bulk, pengembalian data mengikuti mode ALL/BATCH/NONE. Gunakan engine dan SQL mode yang sesuai serta kolom dengan precision, scale, dan charset yang benar.

```php
$id = null;
$affected = db_insert($mysqlPdo, 'customers', ['name' => 'Henry'], [
    'warningPolicy' => 'ERROR',
    'atomicWarnings' => true,
], $id);
```

`$id` memuat ID asli dari driver untuk statement tersebut, termasuk ID yang disediakan eksplisit jika driver melaporkannya. Nilainya tetap `null` jika fungsi melempar exception. `db_last_insert_id` pada MySQL membaca `LAST_INSERT_ID()` jika nilai PDO sudah 0 setelah diagnostik atau statement lain. Nilai sesi tersebut dapat berasal dari INSERT sebelumnya dan bukan bukti bahwa suatu record sudah commit. Untuk PostgreSQL atau SQL Server, gunakan RETURNING atau OUTPUT saat ID perlu terikat pada statement.

### Batch insert

`db_insert_batch` membaca iterable satu kali. Setiap record harus memiliki himpunan kolom identik. Urutan key bebas. `batchSize` default 500 dan `batchBytes` default 4 MiB. Dialek, jumlah parameter, estimasi ukuran statement, dan batas 1.000 baris menurunkan ukuran batch apabila diperlukan. Ambang byte dihitung dari data yang sudah ditambahkan dan dapat dilewati oleh satu record besar. Gunakan `db_bulkCopy` untuk PDOStatement yang menjadi sumber transfer.

| `transactionMode` | Perilaku batch insert dan bulk copy |
|---|---|
| `ALL` | Default. Satu transaksi, atau satu savepoint pada transaksi caller. Gagal atau batal sebelum selesai akan memicu rollback untuk database dan engine transaksional. |
| `BATCH` | Transaksi independen per batch. Batch terdahulu yang sudah commit tetap ada. Ditolak jika caller telah membuka transaksi. |
| `NONE` | Helper menjalankan statement dalam state koneksi yang diwarisi, termasuk autocommit atau transaksi caller. |

Jika `db_insert_batch` gagal, helper melempar exception. Pada BATCH dan NONE, caller perlu melakukan rekonsiliasi bagian yang mungkin telah tersimpan. Gunakan bulk copy bila memerlukan penghitung parsial.

### Bulk copy

```php
$source = db_query($sourcePdo, 'SELECT id, name, balance FROM customers ORDER BY id');
$result = db_bulkCopy($destinationPdo, 'customers_archive', $source, [
    'columnMapping' => [
        'customer_id' => 'id',
        'customer_name' => 'name',
        'customer_balance' => 'balance',
    ],
    'batchSize' => 500,
    'onProgress' => static function (array $progress): void {
        // Publish aggregate counters.
    },
]);
```

Sumber menerima array baris asosiatif, Iterator, Generator, atau PDOStatement. Contoh CSV dan dua database tersedia di [BulkCopyExample.php](../BulkCopyExample.php). Gunakan dua koneksi untuk source database yang masih memiliki cursor aktif. Untuk PDOStatement dari native PDO, isi `sourcePdo`. Isi `sourcePdo` juga bila provider database disembunyikan oleh iterable custom. Setelah transfer mulai, helper memiliki cursor dari PDOStatement sumber dan menutupnya selama cleanup.

`columnMapping` berbentuk `destination => source`. `autoMap` default `true` memakai nama kolom yang sama apabila mapping eksplisit absen. Semua baris setelah transform memakai himpunan key yang konsisten. Mapping eksplisit dapat memilih sebagian kolom. Alias sumber hasil SELECT harus unik. SQL NULL dipertahankan bila dipetakan. Hilangkan kolom identity dan kolom default dari mapping untuk menyerahkan nilainya ke database. Untuk menjaga identity sumber, map nilai secara eksplisit dan siapkan skema/sesi tujuan sesuai dialek. Pada PostgreSQL COPY, nilai untuk kolom identity yang disertakan akan dipakai oleh server.

| `strategy` | Cara kerja |
|---|---|
| `AUTO` | Default memilih BATCH untuk memperoleh row count yang diverifikasi melalui PDO. |
| `BATCH` | Multi-row INSERT terparameterisasi. Statement berukuran sama dapat dipakai ulang selama transfer. |
| `PREPARED` | Satu prepared INSERT per baris, dengan satu statement yang dipakai ulang. Commit tetap mengikuti mode transaksi. |
| `NATIVE` | PostgreSQL PDO COPY FROM STDIN, dipilih secara eksplisit. Ukuran default 5.000 baris, dibatasi 10.000 baris dan target `batchBytes`. Pakai `batchSize` untuk mengatur frekuensi progres dan cancellation. PDO COPY mengembalikan boolean sehingga row count biasanya `null`. |

| Opsi tambahan | Default dan perilaku |
|---|---|
| `onProgress`, `cancel`, `transform` | `null`. Progress menerima ringkasan. Cancel menerima ringkasan dan harus mengembalikan bool. Transform menerima record dan nomor sumber mulai dari 1, lalu mengembalikan record asosiatif. |
| `progressEveryBatches`, `totalRows` | `1` dan `null`. Total opsional berasal dari caller. Progress dipanggil setelah setiap interval batch, sebelum commit ALL. |
| `maxRecords` | `null`. Jika record berikutnya melampaui batas, operasi gagal sesuai mode transaksi. |
| `continueOnError`, `maxErrors` | `false` dan `10` (batas 1–1.000). Mode lanjut hanya untuk BATCH transactions dengan prepared INSERT. Lanjut sebatas SQLSTATE kelas 22/23 pada execute dan setelah rollback batch terkonfirmasi. Berhenti saat batas error tercapai. |

Cancel diperiksa sebelum membaca sumber dan setelah tiap batch. Return mencatat `status = cancelled` dan outcome transaksi. Statement yang sedang berjalan selesai menurut driver. Progress callback atau transform yang melempar exception menghentikan operasi dan mengikuti mode rollback. Gunakan `DbBulkCopyException::$result` untuk progres pada kegagalan transfer. Kesalahan opsi atau mapping sebelum transfer langsung melempar exception validasi. Callback dilarang mengubah state transaksi atau konfigurasi koneksi yang sedang dipakai.

| Field hasil | Arti |
|---|---|
| `status` | `completed`, `partiallyCompleted`, `cancelled`, atau `failed`. |
| `transactionOutcome` | `committed`, `perBatch`, `pendingCallerCommit`, `rolledBack`, `rolledBackToSavepoint`, `unmanaged`, `pending`, `commitUnknown`, atau `rollbackUnknown`. |
| `rowsRead` dan `rowsAttempted` | Baris yang diterima dari sumber dan baris yang dikirim ke jalur eksekusi. Baris yang gagal binding atau prepare dapat masuk hitungan attempted. |
| `rowsExecuted` dan `rowsCommitted` | Affected rows yang teramati, termasuk hasil statement yang kemudian bisa di-rollback, dan baris yang diketahui sudah commit. Committed tetap 0 saat ALL dikelola helper dan masih berjalan. `null` menandai commit atau row count yang belum diketahui. |
| `rowsFailed`, `failedBatches`, `batchesProcessed`, `errors` | Gagal per baris bernilai `null` jika batch gagal setelah attempt dan hasil per baris tak diketahui. Error summary hanya berisi nomor batch dan SQLSTATE yang tersedia. |
| `rowsRolledBack`, `rowsSkipped`, `rowsWithUnknownOutcome` | Baris terverifikasi yang ikut rollback, baris dari batch yang dilewati melalui continue-on-error, serta penghitung ketidakpastian. `null` menunjukkan jumlah yang belum dapat ditentukan. COPY native dapat memiliki outcome transaksi yang diketahui dengan jumlah baris yang tetap belum diketahui. |
| `elapsedMs`, `rowsPerSecond`, `strategyUsed`, `transactionMode`, `totalRows` | Waktu monotonic, laju berdasarkan rowsExecuted, strategi, mode, dan total opsional. |

Contoh pemulihan partial completion adalah merekonsiliasi primary key dan data tujuan memakai `rowsCommitted` serta error ringkasan sebelum aplikasi memutuskan apakah akan melanjutkan. Transfer dua database mengelola transaksi tujuan. Konsistensi snapshot sumber dikelola lewat koneksi sumber.

### Exception dan logging

| Exception | Perilaku |
|---|---|
| `InvalidArgumentException` atau `TypeError` | Opsi, tipe argumen, struktur kondisi, identifier, binding, atau kemampuan driver tidak kompatibel. |
| `DbQueryException` | Tahap kegagalan ada pada `stage` dan SQLSTATE yang tersedia ada pada `sqlState`. PDOException asli dapat diakses melalui `getPrevious()` untuk diagnosis terbatas. |
| `DbTransactionException` | Kegagalan asli dan cleanup transaction tersedia terpisah. |
| `DbCursorException` | Kegagalan asli tersedia melalui `getPrevious()`. Kegagalan menutup cursor tersedia melalui `cleanupError`. |
| `DbWarningException` | Diagnostik MySQL/MariaDB dilaporkan melalui jumlah warning dan tahap. |
| `DbBulkCopyException` | Progres melalui `result`. Kegagalan penyebab tersedia melalui `getPrevious()`. |
| Throwable callback | Callback transaksi meneruskan Throwable asli setelah cleanup berhasil. |

`logger` default `null`, `slowMs` default `100.0`, dan whitelist default `null`. `maxParameters` default memakai batas dialek. Callback logging menerima metadata operasi, driver, tahap, status, durasi, slow flag, SQLSTATE, dan penghitung yang sesuai. Execution dan consume dicatat terpisah. Pada stream, `fetchMs` mengecualikan waktu kode consumer ketika generator sedang yield. Exception logger diisolasi dari hasil operasi database.

Raw SQL, nilai parameter, record, dan pesan PDO tidak masuk event logger. Original exception chain dan stack trace tetap merupakan data internal aplikasi. Lindungi tampilan error di produksi dan gunakan `zend.exception_ignore_args=On` untuk mengurangi data pada stack trace. [Threat model dan tanggung jawab aplikasi](../SECURITY.md).

## Menjalankan contoh dan verifikasi

```text
php Example.php
php BulkCopyExample.php
php ProofOfConcept.php
php QueryHelperTest.php
php QueryHelperTest.php --markdown
php QueryHelperTest.php --strict --require=sqlite,mysql,pgsql --json
php Benchmark.php --runs=3 --markdown
```

Aktifkan ekstensi `pdo_sqlite` untuk contoh default. Jika ekstensi sudah terpasang tetapi belum aktif pada CLI, jalankan misalnya `php -d extension=pdo_sqlite Example.php`. Untuk tes integrasi tambahan, gunakan database pengujian terisolasi. Atur `QH_TEST_MYSQL_DSN`, `QH_TEST_MARIADB_DSN`, `QH_TEST_PGSQL_DSN`, atau `QH_TEST_SQLSRV_DSN`, beserta `_USER` dan `_PASSWORD` pada prefix yang sama. Runner membuat fixture sintetis. Benchmark dan contoh bulk dapat memakai DSN PostgreSQL tersebut untuk transfer dari SQLite.

SQLite wajib secara default. `--strict` mewajibkan semua driver yang dicakup runner, sedangkan `--require=...` menetapkan driver yang wajib pada pelaksanaan tersebut. Exit code 0 menandai workload wajib lulus, 1 menandai failure, driver wajib absen, atau tak ada skenario yang lulus, dan 2 menandai argumen tidak valid. `--json` menghasilkan satu objek JSON per baris pada runner pengujian.

Proof of concept mendemonstrasikan integer minor units, penyimpanan desimal eksak sebagai teks, penolakan saldo kurang dan referensi ganda, rollback nested, rekonsiliasi, serta penulisan dari dua koneksi SQLite yang bersaing. Cakupannya fixture finansial kecil. Aturan pembukuan, otorisasi, rekonsiliasi operasional, dan concurrency control produksi berada di aplikasi.

## Arsitektur dan troubleshooting

Public API membangun context per operasi dan membaca pengaturan PDO yang dapat berubah. Dialek mengatur quoting, batas, dan pagination. Builder menyusun SQL dan kondisi dengan parameter unik per statement. Prepared batch memakai bind posisi dan memakai ulang statement sepanjang satu operasi. Bulk orchestrator memetakan, membatasi, dan mengirim chunk. Weak references melacak asal statement/generator selagi objek hidup. Pengujian lifecycle memverifikasi bahwa koneksi, cursor, dan generator yang dilepas dapat dikumpulkan. Stream LOB yang diberikan caller tetap milik caller.

| Gejala | Pemeriksaan |
|---|---|
| `could not find driver` | Jalankan `php --ini` dan `php -m`. Aktifkan ekstensi driver pada konfigurasi CLI yang sedang digunakan. |
| JOIN gagal atau paging tidak stabil | Periksa dukungan join, sintaks alias, kolom keluaran unik pada COUNT kompleks, serta tie-breaker yang unik. |
| Query gagal pada cursor aktif | Tutup cursor atau lepaskan generator. Untuk bulk dari database, gunakan koneksi sumber dan tujuan terpisah. |
| `insert warning check` atau `mutation warning check` | Rekonsiliasi perubahan jika autocommit aktif. Periksa input, kolom tujuan, dan warning policy. Gunakan diagnosis driver hanya di lingkungan aman. |
| `insert row count verification` | Periksa trigger, policy, aturan conflict, dan dukungan rowCount driver. Pada SQL Server periksa `NOCOUNT`. |
| Data desimal berubah | Periksa tipe dari koneksi sumber, precision dan scale kolom tujuan, serta binding string. SQLite menggunakan TEXT atau integer minor units untuk angka yang harus eksak. |
| `transaction cleanup` | Periksa kedua penyebab internal dan state koneksi. Pada state tidak diketahui, rekonsiliasi sebelum mengulang tulisan. |

[Perubahan V2](../CHANGELOG.md) · [Audit](../AUDIT_REMEDIATION.md) · [Regresi](../REGRESSION_REPORT.md) · [Hasil test](../TEST_REPORT.md) · [Benchmark](../BENCHMARK_REPORT.md) · [Perbandingan performa](../PERFORMANCE_COMPARISON.md) · [Kompatibilitas](../COMPATIBILITY.md) · [Batasan](../LIMITATIONS.md)
