<?php

declare(strict_types=1);

ini_set('zend.exception_ignore_args', '1');

final class BenchCounters
{
    public int $prepare = 0;
    public int $execute = 0;
    public int $direct = 0;

    public function reset(): void
    {
        $this->prepare = $this->execute = $this->direct = 0;
    }
}

final class BenchStatement extends PDOStatement
{
    protected function __construct(private readonly BenchCounters $counters)
    {
    }

    public function execute(?array $params = null): bool
    {
        ++$this->counters->execute;
        return parent::execute($params);
    }
}

final class BenchPdo extends PDO
{
    public function __construct(
        string $dsn,
        ?string $user,
        ?string $password,
        array $options,
        private readonly BenchCounters $counters,
    ) {
        $options[PDO::ATTR_STATEMENT_CLASS] = [BenchStatement::class, [$counters]];
        parent::__construct($dsn, $user, $password, $options);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->counters->prepare;
        return parent::prepare($query, $options);
    }

    public function exec(string $statement): int|false
    {
        ++$this->counters->direct;
        return parent::exec($statement);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        ++$this->counters->direct;
        return parent::query($query, $fetchMode, ...$fetchModeArgs);
    }
}

function benchConnection(string $driver, ?BenchCounters $counters = null): ?PDO
{
    if (!in_array($driver, PDO::getAvailableDrivers(), true)) {
        return null;
    }
    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
    if ($driver === 'sqlite') {
        return $counters === null ? new PDO('sqlite::memory:', options: $options)
            : new BenchPdo('sqlite::memory:', null, null, $options, $counters);
    }
    $prefix = 'QH_TEST_' . strtoupper($driver);
    $dsn = getenv($prefix . '_DSN');
    if (!$dsn || !str_starts_with($dsn, $driver . ':')) {
        return null;
    }
    $user = getenv($prefix . '_USER') ?: null;
    $password = getenv($prefix . '_PASSWORD') ?: null;
    if ($driver === 'mysql') {
        $options[PDO::ATTR_EMULATE_PREPARES] = false;
    }
    if ($counters !== null) {
        return new BenchPdo($dsn, $user, $password, $options, $counters);
    }
    return method_exists(PDO::class, 'connect')
        ? PDO::connect($dsn, $user, $password, $options)
        : new PDO($dsn, $user, $password, $options);
}

function benchRows(int $size): Generator
{
    for ($id = 1; $id <= $size; ++$id) {
        yield ['id' => $id, 'amount' => $id % 2 === 0 ? 149 : -211];
    }
}

function benchSqlite(?BenchCounters $counters = null): PDO
{
    $db = benchConnection('sqlite', $counters);
    $db->exec('CREATE TABLE ledger (id INT PRIMARY KEY, amount INT NOT NULL)');
    return $db;
}

function benchExpectedSum(int $rows): int
{
    $even = intdiv($rows, 2);
    return $even * 149 - ($rows - $even) * 211;
}

function benchVerify(PDO $db, int $size): void
{
    $expected = [$size, benchExpectedSum($size), 1, $size, 0];
    $row = $db->query(
        'SELECT COUNT(*), SUM(amount), MIN(id), MAX(id),
           SUM(CASE WHEN amount = CASE WHEN id % 2 = 0 THEN 149 ELSE -211 END THEN 0 ELSE 1 END)
         FROM ledger',
    )->fetch(PDO::FETCH_NUM);
    if ($expected !== array_map('intval', $row)) {
        throw new LogicException('Stored benchmark rows failed verification.');
    }
}

function benchNativeInsert(PDO $db, int $size, int $chunk, bool $reuse = false): int
{
    $db->beginTransaction();
    try {
        $stmt = null;
        $preparedRows = 0;
        $verb = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? 'INSERT OR ABORT' : 'INSERT';
        for ($offset = 0; $offset < $size; $offset += $chunk) {
            $count = min($chunk, $size - $offset);
            if (!$reuse || $preparedRows !== $count) {
                $placeholders = implode(', ', array_fill(0, $count, '(?, ?)'));
                $stmt = $db->prepare($verb . ' INTO ledger (id, amount) VALUES ' . $placeholders);
                $preparedRows = $count;
            }
            for ($index = 0; $index < $count; ++$index) {
                $id = $offset + $index + 1;
                $stmt->bindValue($index * 2 + 1, $id, PDO::PARAM_INT);
                $stmt->bindValue($index * 2 + 2, $id % 2 === 0 ? 149 : -211, PDO::PARAM_INT);
            }
            $stmt->execute();
            $stmt->closeCursor();
        }
        $db->commit();
        return $size;
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

function benchSelect(PDO $db, int $size, bool $helper, bool $reuse = false, bool $logging = false): int
{
    $checksum = 0;
    $sql = 'SELECT [id], [amount] FROM [ledger] WHERE [id] = :p0 LIMIT 1';
    $stmt = $reuse ? $db->prepare($sql) : null;
    $options = ['columns' => ['id', 'amount']];
    if ($logging) {
        $options['logger'] = static fn () => null;
    }
    for ($id = 1; $id <= $size; ++$id) {
        if ($helper) {
            $row = db_select_one($db, 'ledger', ['id' => $id], $options);
        } else {
            if (!$reuse) {
                $stmt = $db->prepare($sql);
            }
            $stmt->bindValue(':p0', $id, PDO::PARAM_INT);
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();
        }
        $checksum += (int) $row['id'] + (int) $row['amount'];
    }
    return $checksum;
}

function benchRead(PDO $db, bool $stream, bool $native = false): array
{
    $sql = 'SELECT id, amount FROM ledger ORDER BY id';
    $stmt = null;
    if ($native) {
        $stmt = $db->query($sql);
        $records = $stream ? (static function () use ($stmt): Generator {
            while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
                yield $row;
            }
        })() : $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $records = $stream ? db_stream($db, $sql) : db_query($db, $sql)->fetchAll(PDO::FETCH_ASSOC);
    }
    $count = $sum = 0;
    foreach ($records as $row) {
        ++$count;
        $sum += (int) $row['id'] + (int) $row['amount'];
    }
    $stmt?->closeCursor();
    return [$count, $sum];
}

function benchExists(PDO $db, int $queries, bool $helper): int
{
    $found = 0;
    for ($id = 1; $id <= $queries; ++$id) {
        $key = ($id % 2) + 1;
        if ($helper) {
            $found += (int) db_exists($db, 'ledger', ['id' => $key]);
            continue;
        }
        $stmt = $db->prepare('SELECT 1 FROM ledger WHERE id = ? LIMIT 1');
        $stmt->bindValue(1, $key, PDO::PARAM_INT);
        $stmt->execute();
        $found += (int) ($stmt->fetch(PDO::FETCH_NUM) !== false);
        $stmt->closeCursor();
    }
    return $found;
}

function benchNested(PDO $db, int $size, bool $helper): int
{
    $insert = static function () use ($db, $size, $helper): int {
        $written = 0;
        foreach (benchRows($size) as $row) {
            if ($helper) {
                $written += db_transaction($db, static fn () => db_insert($db, 'ledger', $row));
                continue;
            }
            $db->exec('SAVEPOINT bench_inner');
            $stmt = $db->prepare('INSERT OR ABORT INTO ledger (id, amount) VALUES (?, ?)');
            $stmt->bindValue(1, $row['id'], PDO::PARAM_INT);
            $stmt->bindValue(2, $row['amount'], PDO::PARAM_INT);
            $stmt->execute();
            $written += $stmt->rowCount();
            $stmt->closeCursor();
            $db->exec('RELEASE SAVEPOINT bench_inner');
        }
        return $written;
    };
    if ($helper) {
        return db_transaction($db, $insert);
    }
    $db->beginTransaction();
    try {
        $result = $insert();
        $db->commit();
        return $result;
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

function benchPrepare(string $case, int $size, ?BenchCounters $counters = null): ?array
{
    $postgres = str_starts_with($case, 'pgsql-') || $case === 'cross';
    $mysql = str_starts_with($case, 'warning-');
    if ($case === 'warning-disabled' && !class_exists(DbWarningException::class)) {
        return null;
    }
    $driver = $postgres ? 'pgsql' : ($mysql ? 'mysql' : 'sqlite');
    $db = benchConnection($driver, $counters);
    if ($db === null || ($case === 'cross' && !in_array('sqlite', PDO::getAvailableDrivers(), true))) {
        return null;
    }
    if (in_array($case, ['pgsql-native', 'pgsql-native-pdo'], true)
        && !is_callable([$db, 'copyFromArray']) && !is_callable([$db, 'pgsqlCopyFromArray'])
    ) {
        return null;
    }
    $exists = str_starts_with($case, 'exists-');
    $payload = $exists ? ', payload BLOB' : '';
    $engine = $mysql ? ' ENGINE=InnoDB' : '';
    $db->exec("CREATE TEMPORARY TABLE ledger (id INT PRIMARY KEY, amount INT NOT NULL$payload)$engine");
    $read = $exists || str_starts_with($case, 'select-') || str_starts_with($case, 'fetch-all')
        || str_starts_with($case, 'stream');
    if ($read) {
        if ($exists) {
            $db->exec('INSERT INTO ledger VALUES (1, -211, zeroblob(524288))');
        } else {
            benchNativeInsert($db, $size, 499, true);
        }
    }
    $source = null;
    if ($case === 'cross') {
        $source = benchSqlite($counters);
        benchNativeInsert($source, $size, 499, true);
    }
    $action = static fn () => match ($case) {
        'select-pdo' => benchSelect($db, $size, false),
        'select-pdo-reuse' => benchSelect($db, $size, false, true),
        'select-helper' => benchSelect($db, $size, true),
        'select-helper-logging' => benchSelect($db, $size, true, false, true),
        'exists-pdo' => benchExists($db, $size, false),
        'exists-helper' => benchExists($db, $size, true),
        'single-pdo' => benchNativeInsert($db, $size, 1),
        'single-pdo-reuse' => benchNativeInsert($db, $size, 1, true),
        'single-helper' => db_transaction($db, static function ($db) use ($size): int {
            $inserted = 0;
            foreach (benchRows($size) as $row) {
                $inserted += db_insert($db, 'ledger', $row);
            }
            return $inserted;
        }),
        'batch-pdo' => benchNativeInsert($db, $size, 499),
        'batch-pdo-reuse' => benchNativeInsert($db, $size, 499, true),
        'batch-helper' => db_insert_batch($db, 'ledger', benchRows($size)),
        'warning-enabled' => db_insert_batch($db, 'ledger', benchRows($size)),
        'warning-disabled' => db_insert_batch($db, 'ledger', benchRows($size), ['warningPolicy' => 'IGNORE']),
        'bulk-prepared' => db_bulkCopy($db, 'ledger', benchRows($size), ['strategy' => 'PREPARED'])['rowsCommitted'],
        'nested-pdo' => benchNested($db, $size, false),
        'nested-helper' => benchNested($db, $size, true),
        'bulk-sqlite', 'pgsql-batch' => db_bulkCopy($db, 'ledger', benchRows($size))['rowsCommitted'],
        'pgsql-batch-pdo' => benchNativeInsert($db, $size, 500, true),
        'pgsql-native' => db_bulkCopy($db, 'ledger', benchRows($size), ['strategy' => 'NATIVE'])['rowsAttempted'],
        'pgsql-native-pdo' => benchNativeCopy($db, $size),
        'fetch-all' => benchRead($db, false),
        'fetch-all-pdo' => benchRead($db, false, true),
        'stream' => benchRead($db, true),
        'stream-pdo' => benchRead($db, true, true),
        'cross' => db_bulkCopy($db, 'ledger', db_query($source, 'SELECT id, amount FROM ledger ORDER BY id'))['rowsCommitted'],
    };
    $version = (string) $db->getAttribute(PDO::ATTR_SERVER_VERSION);
    $backend = $case === 'cross'
        ? 'SQLite ' . $source->getAttribute(PDO::ATTR_SERVER_VERSION) . ' → PostgreSQL ' . $version
        : ($postgres ? 'PostgreSQL ' : ($mysql ? 'MySQL ' : 'SQLite ')) . $version;
    return [$db, $action, $backend, $read];
}

function benchNativeCopy(PDO $db, int $size): int
{
    $method = is_callable([$db, 'copyFromArray']) ? 'copyFromArray' : 'pgsqlCopyFromArray';
    $db->beginTransaction();
    try {
        $lines = [];
        foreach (benchRows($size) as $row) {
            $lines[] = $row['id'] . "\t" . $row['amount'];
            if (count($lines) === 5000) {
                if (!$db->$method('ledger', $lines, "\t", '~', 'id, amount')) {
                    throw new RuntimeException('Native COPY baseline failed.');
                }
                $lines = [];
            }
        }
        if ($lines !== [] && !$db->$method('ledger', $lines, "\t", '~', 'id, amount')) {
            throw new RuntimeException('Native COPY baseline failed.');
        }
        $db->commit();
        return $size;
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

function benchSample(string $case, int $size, ?BenchCounters $counters = null): ?array
{
    $fixture = benchPrepare($case, $size, $counters);
    if ($fixture === null) {
        return null;
    }
    [$db, $action, $backend, $read] = $fixture;
    gc_collect_cycles();
    memory_reset_peak_usage();
    $memory = memory_get_usage();
    $counters?->reset();
    $started = hrtime(true);
    $result = $action();
    $duration = (hrtime(true) - $started) / 1e6;
    $peak = memory_get_peak_usage() - $memory;
    $counts = $counters === null ? null : [$counters->prepare, $counters->execute, $counters->direct];
    $expectedChecksum = intdiv($size * ($size + 1), 2) + benchExpectedSum($size);
    $expected = match (true) {
        str_starts_with($case, 'select-') => $expectedChecksum,
        str_starts_with($case, 'exists-') => intdiv($size, 2),
        str_starts_with($case, 'fetch-all') || str_starts_with($case, 'stream') => [$size, $expectedChecksum],
        default => $size,
    };
    if ($result !== $expected) {
        throw new LogicException('Operation count or read checksum failed verification.');
    }
    if ($db->inTransaction()) {
        throw new LogicException('Benchmark left a transaction active.');
    }
    if (!$read) {
        benchVerify($db, $size);
    }
    return [$duration, $peak, $backend, $counts];
}

function benchCase(string $case, int $size, int $runs): array
{
    $base = ['case' => $case, 'rows' => $size, 'status' => 'NOT TESTED', 'backend' => '-'];
    $durations = $peaks = [];
    $errors = 0;
    try {
        if (benchSample($case, min(1000, $size)) === null) {
            return $base;
        }
    } catch (Throwable $error) {
        return ['status' => 'FAIL', 'warmupError' => $error::class] + $base;
    }
    for ($run = 0; $run < $runs; ++$run) {
        try {
            [$duration, $peak, $base['backend']] = benchSample($case, $size);
            $durations[] = $duration;
            $peaks[] = $peak;
        } catch (Throwable) {
            ++$errors;
        }
    }
    $counts = null;
    $attempts = $runs;
    if ($errors === 0 && !in_array($case, ['pgsql-native', 'pgsql-native-pdo'], true)) {
        ++$attempts;
        try {
            [, , , $counts] = benchSample($case, $size, new BenchCounters());
        } catch (Throwable) {
            ++$errors;
        }
    }
    sort($durations);
    $sampleCount = count($durations);
    $middle = intdiv($sampleCount, 2);
    $median = $sampleCount === 0 ? null
        : ($sampleCount % 2 === 0 ? ($durations[$middle - 1] + $durations[$middle]) / 2 : $durations[$middle]);
    $total = array_sum($durations);
    return [
        'status' => $errors === 0 ? 'PASS' : 'FAIL',
        'runs' => $runs,
        'errors' => $errors,
        'totalMs' => $total,
        'avgMs' => $sampleCount === 0 ? null : $total / $sampleCount,
        'medianMs' => $median,
        'p95Ms' => $sampleCount >= 20 ? $durations[(int) ceil(0.95 * $sampleCount) - 1] : null,
        'peakMiB' => $peaks === [] ? null : max($peaks) / 1048576,
        'rowsPerSecond' => $total <= 0 ? null : $size * $sampleCount * 1000 / $total,
        'errorRate' => 100 * $errors / $attempts,
        'prepareCount' => $counts[0] ?? null,
        'executeCount' => $counts[1] ?? null,
        'directCount' => $counts[2] ?? null,
    ] + $base;
}

function benchReport(array $results, int $runs): void
{
    echo "# Hasil benchmark Query Helper\n\n";
    echo 'PHP ', PHP_VERSION, ' ', PHP_OS_FAMILY, ' ', PHP_INT_SIZE * 8, "-bit. ";
    echo "Setiap skenario mendapat satu warm-up dan $runs pengukuran independen. Setup, warm-up, serta verifikasi dikeluarkan dari waktu.\n\n";
    echo "SQLite memakai fixture in-memory. Pembanding INSERT memakai satu transaksi per skenario dan tabel dengan primary key yang sama. ";
    echo "SELECT native dan helper sama-sama prepare, bind, fetch, dan close pada setiap operasi. ";
    echo "Native PDO batch menyiapkan setiap statement. Helper dapat memakai ulang statement dengan jumlah baris yang sama. ";
    echo "Peak MiB adalah kenaikan maksimum allocator PHP selama satu pengukuran. Buffer native, memori server, dan proses di luar PHP berada di luar angka tersebut. ";
    echo "P95 membutuhkan minimal 20 run berhasil. Process RSS dan round trip protokol belum diukur. ";
    echo "Hitungan prepare, execute dan SQL langsung berasal dari run PDO berinstrumentasi yang terpisah. ";
    echo "Hitungan SQL langsung mencakup query/exec pada PDO, dengan begin/commit dan PostgreSQL COPY di luar metrik.\n\n";
    echo "| Workload | Database | Baris / eksekusi | Total ms | Rata-rata ms | Median ms | P95 ms | Peak MiB | Baris/s | Error % | Prepare / Execute / Direct | Status |\n";
    echo "|---|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---|\n";
    $format = static fn (?float $value) => $value === null ? '—' : number_format($value, 3, '.', '');
    foreach ($results as $result) {
        $metrics = [];
        foreach (['totalMs', 'avgMs', 'medianMs', 'p95Ms', 'peakMiB', 'rowsPerSecond', 'errorRate'] as $key) {
            $metrics[] = $format($result[$key] ?? null);
        }
        $counts = isset($result['prepareCount'])
            ? "{$result['prepareCount']} / {$result['executeCount']} / {$result['directCount']}" : '—';
        echo "| {$result['case']} | {$result['backend']} | {$result['rows']} | ", implode(' | ', $metrics),
            " | $counts | {$result['status']} |\n";
    }
    echo "\n## Overhead SELECT yang terukur\n\n";
    $baselines = [];
    foreach ($results as $result) {
        $size = $result['rows'];
        if ($result['case'] === 'select-pdo' && $result['status'] === 'PASS') {
            $baselines[$size] = $result['medianMs'];
        } elseif ($result['case'] === 'select-helper' && $result['status'] === 'PASS' && isset($baselines[$size])) {
            $delta = ($result['medianMs'] - $baselines[$size]) * 1000 / $size;
            printf("- %d eksekusi, selisih median %.2f µs per SELECT.\n", $size, $delta);
        }
    }
}

function benchCompare(array $v1, array $v2): void
{
    $before = $after = [];
    foreach ($v1 as $row) {
        $before[$row['case']][$row['rows']] = $row;
    }
    foreach ($v2 as $row) {
        $after[$row['case']][$row['rows']] = $row;
    }
    $native = [
        'select-helper' => 'select-pdo', 'select-helper-logging' => 'select-pdo',
        'exists-helper' => 'exists-pdo', 'single-helper' => 'single-pdo',
        'batch-helper' => 'batch-pdo', 'bulk-sqlite' => 'batch-pdo',
        'fetch-all' => 'fetch-all-pdo', 'stream' => 'stream-pdo', 'nested-helper' => 'nested-pdo',
        'pgsql-batch' => 'pgsql-batch-pdo', 'pgsql-native' => 'pgsql-native-pdo',
    ];
    $median = static fn (?array $row): ?float => ($row['status'] ?? null) === 'PASS' ? $row['medianMs'] : null;
    $format = static fn (?float $value): string => $value === null ? '—' : number_format($value, 3, '.', '');
    echo "# Perbandingan performa V1, V2, dan PDO native\n\n";
    echo "Semua angka adalah median milidetik dari workload terverifikasi. Baseline V1 dijalankan di proses PHP tersendiri. ";
    echo "Untuk SQLite, kolom PDO memakai prepare per operasi. Baseline dengan statement reuse tersedia di laporan benchmark. ";
    echo "Untuk PostgreSQL, perbandingan memakai PDO prepared batch dan PDO COPY langsung.\n\n";
    echo "| Workload | Baris / eksekusi | Native PDO | V1 | V2 | V2 / PDO | Perubahan V2 vs V1 |\n";
    echo "|---|---:|---:|---:|---:|---:|---:|\n";
    foreach ($after as $case => $sizes) {
        if (str_contains($case, '-pdo')) {
            continue;
        }
        foreach ($sizes as $size => $result) {
            $base = $median($after[$native[$case] ?? ''][$size] ?? null);
            $old = $median($before[$case][$size] ?? null);
            $new = $median($result);
            $ratio = empty($base) || $new === null ? null : $new / $base;
            $delta = empty($old) || $new === null ? null : 100 * ($new / $old - 1);
            echo "| $case | $size | ", $format($base), ' | ', $format($old), ' | ', $format($new),
                ' | ', $format($ratio), ' | ', $delta === null ? '—' : $format($delta) . '%', " |\n";
        }
    }
}

function benchProfile(): bool
{
    $db = benchConnection('sqlite');
    if ($db === null) {
        fwrite(STDERR, "Profiling requires pdo_sqlite.\n");
        return false;
    }
    $db->exec('CREATE TABLE ledger (id INT PRIMARY KEY, amount INT, payload BLOB)');
    $db->exec('INSERT INTO ledger VALUES (1, 1, zeroblob(4096))');
    $options = DbhOptions::read(['columns' => ['id', 'amount']], DbhOptions::SELECT);
    $ctx = new DbhContext($db, $options);
    $writer = new DbhInsertWriter(new DbhContext($db, DbhOptions::read([], DbhOptions::BATCH)), 'ledger', 'BATCH');
    $copy = new ReflectionMethod(DbhInsertWriter::class, 'copyValue');
    $work = [
        'options' => fn () => DbhOptions::read(['columns' => ['id', 'amount']], DbhOptions::SELECT),
        'driver' => fn () => $db->getAttribute(PDO::ATTR_DRIVER_NAME),
        'error-mode' => fn () => $db->getAttribute(PDO::ATTR_ERRMODE),
        'context' => fn () => new DbhContext($db, $options),
        'whitelist-context' => fn () => new DbhContext(
            $db,
            ['tableWhitelist' => ['ledger'], 'columnWhitelist' => ['id', 'amount']] + $options,
        ),
        'identifier' => fn () => $ctx->column('ledger.id'),
        'normalize-params' => fn () => DbhParameters::custom(['id' => 1, 'amount' => '1000.100'], 999),
        'condition' => fn () => (new DbhConditions($ctx, new DbhParameters(999), true))->compile(['id' => 1]),
        'select-build' => fn () => (new DbhSelect($ctx))->build('ledger', ['id' => 1], $options),
        'batch-row-normalization' => fn () => DbhInsertWriter::row(['id', 'amount'], ['id' => 1, 'amount' => '1000.100']),
        'copy-field-escaping' => fn () => $copy->invoke($writer, ["a\t你好\\\r\nb", PDO::PARAM_STR]),
        'statement-lifecycle' => static function () use ($ctx): void {
            $stmt = DbhExecution::run($ctx, 'query', 'SELECT id FROM ledger WHERE id = :id', [':id' => [1, PDO::PARAM_INT]]);
            DbhExecution::consume($ctx, 'query', $stmt, static fn (PDOStatement $stmt) => $stmt->fetchColumn());
        },
        'transaction' => fn () => db_transaction($db, static fn () => 1),
        'select-no-logger' => fn () => db_select_one($db, 'ledger', ['id' => 1], ['columns' => ['id', 'amount']]),
        'select-logger' => fn () => db_select_one(
            $db,
            'ledger',
            ['id' => 1],
            ['columns' => ['id', 'amount'], 'logger' => static fn () => null],
        ),
    ];
    foreach ($work as $name => $task) {
        for ($i = 0; $i < 200; ++$i) {
            $task();
        }
        $samples = [];
        for ($run = 0; $run < 5; ++$run) {
            $started = hrtime(true);
            for ($i = 0; $i < 3000; ++$i) {
                $task();
            }
            $samples[] = (hrtime(true) - $started) / 3e6;
        }
        sort($samples);
        printf("%s %.3f us\n", $name, $samples[2]);
    }
    return true;
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    if (PHP_INT_SIZE < 8) {
        fwrite(STDERR, "Benchmark membutuhkan PHP 64-bit untuk checksum jutaan baris.\n");
        exit(1);
    }
    $runs = 3;
    $helper = __DIR__ . '/QueryHelper.php';
    $strict = $markdown = $profile = false;
    $required = null;
    $compare = null;
    $recorded = null;
    foreach (array_slice($argv, 1) as $arg) {
        if (preg_match('/\A--runs=([1-9][0-9]?)\z/', $arg, $matches)) {
            $runs = (int) $matches[1];
        } elseif ($arg === '--markdown') {
            $markdown = true;
        } elseif ($arg === '--strict') {
            $strict = true;
        } elseif ($arg === '--profile') {
            $profile = true;
        } elseif (str_starts_with($arg, '--helper=') && is_file(substr($arg, 9))) {
            $helper = substr($arg, 9);
        } elseif (str_starts_with($arg, '--compare=') && is_file(substr($arg, 10))) {
            $compare = substr($arg, 10);
        } elseif (str_starts_with($arg, '--results=') && is_file(substr($arg, 10))) {
            $recorded = substr($arg, 10);
        } elseif (preg_match('/\A--require=(?:sqlite|mysql|pgsql)(?:,(?:sqlite|mysql|pgsql))*\z/', $arg)) {
            $required = explode(',', substr($arg, 10));
        } else {
            fwrite(STDERR, "Invalid benchmark argument.\n");
            exit(2);
        }
    }
    require_once $helper;
    if ($profile) {
        exit(benchProfile() ? 0 : 1);
    }
    $required ??= $strict ? ['sqlite', 'mysql', 'pgsql'] : ['sqlite'];
    $workloads = [
        'select-pdo' => [100, 1000, 10000],
        'select-pdo-reuse' => [100, 1000, 10000],
        'select-helper' => [100, 1000, 10000],
        'select-helper-logging' => [10000],
        'exists-pdo' => [1000],
        'exists-helper' => [1000],
        'single-pdo' => [1000],
        'single-pdo-reuse' => [1000],
        'single-helper' => [1000],
        'batch-pdo' => [10000, 100000, 1000000],
        'batch-pdo-reuse' => [10000, 100000, 1000000],
        'batch-helper' => [10000, 100000],
        'bulk-sqlite' => [10000, 100000, 1000000],
        'fetch-all' => [100000],
        'fetch-all-pdo' => [100000],
        'stream' => [100000],
        'stream-pdo' => [100000],
        'bulk-prepared' => [10000],
        'nested-pdo' => [1000],
        'nested-helper' => [1000],
        'cross' => [100000],
        'pgsql-batch' => [100000],
        'pgsql-batch-pdo' => [100000],
        'pgsql-native' => [100000],
        'pgsql-native-pdo' => [100000],
        'warning-enabled' => [10000],
        'warning-disabled' => [10000],
    ];
    if ($recorded === null) {
        $results = [];
        foreach ($workloads as $case => $sizes) {
            foreach ($sizes as $size) {
                $results[] = benchCase($case, $size, $runs);
            }
        }
    } else {
        try {
            $results = json_decode(file_get_contents($recorded), true, flags: JSON_THROW_ON_ERROR);
            if (!is_array($results) || !array_is_list($results) || $results === []) {
                throw new InvalidArgumentException('Invalid recorded results.');
            }
            $runs = reset($results)['runs'] ?? $runs;
        } catch (Throwable) {
            fwrite(STDERR, "Recorded benchmark results could not be read.\n");
            exit(2);
        }
    }
    if ($compare !== null) {
        try {
            $baseline = json_decode(file_get_contents($compare), true, flags: JSON_THROW_ON_ERROR);
            if (!is_array($baseline) || !array_is_list($baseline) || $baseline === []) {
                throw new InvalidArgumentException('Invalid baseline.');
            }
            benchCompare($baseline, $results);
        } catch (Throwable) {
            fwrite(STDERR, "Benchmark baseline could not be read.\n");
            exit(2);
        }
    } elseif ($markdown) {
        benchReport($results, $runs);
    } else {
        echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
    }
    $statuses = array_column($results, 'status');
    if (in_array('FAIL', $statuses, true) || !in_array('PASS', $statuses, true)) {
        exit(1);
    }
    $statusByCase = [];
    foreach ($results as $result) {
        $statusByCase[$result['case']][$result['rows']] = $result['status'];
    }
    foreach ($workloads as $case => $sizes) {
        $drivers = match (true) {
            str_starts_with($case, 'warning-') => ['mysql'],
            str_starts_with($case, 'pgsql-') => ['pgsql'],
            $case === 'cross' => ['sqlite', 'pgsql'],
            default => ['sqlite'],
        };
        $supported = $case !== 'warning-disabled' || class_exists(DbWarningException::class);
        if (!$supported || array_diff($drivers, $required)) {
            continue;
        }
        foreach ($sizes as $size) {
            if (($statusByCase[$case][$size] ?? null) !== 'PASS') {
                exit(1);
            }
        }
    }
}
