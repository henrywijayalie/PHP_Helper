<?php

declare(strict_types=1);

require_once __DIR__ . '/QueryHelper.php';

ini_set('zend.exception_ignore_args', '1');

function benchConnection(string $driver): ?PDO
{
    if (!in_array($driver, PDO::getAvailableDrivers(), true)) {
        return null;
    }
    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
    if ($driver === 'sqlite') {
        return new PDO('sqlite::memory:', options: $options);
    }
    $dsn = getenv('QH_TEST_PGSQL_DSN');
    if (!$dsn || !str_starts_with($dsn, 'pgsql:')) {
        return null;
    }
    $user = getenv('QH_TEST_PGSQL_USER') ?: null;
    $password = getenv('QH_TEST_PGSQL_PASSWORD') ?: null;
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

function benchSqlite(): PDO
{
    $db = benchConnection('sqlite');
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

function benchNativeInsert(PDO $db, int $size, int $chunk): int
{
    $db->beginTransaction();
    try {
        for ($offset = 0; $offset < $size; $offset += $chunk) {
            $count = min($chunk, $size - $offset);
            $placeholders = implode(', ', array_fill(0, $count, '(?, ?)'));
            $stmt = $db->prepare('INSERT OR ABORT INTO ledger (id, amount) VALUES ' . $placeholders);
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

function benchSelect(PDO $db, int $size, bool $helper): int
{
    $checksum = 0;
    for ($id = 1; $id <= $size; ++$id) {
        if ($helper) {
            $row = db_select_one($db, 'ledger', ['id' => $id], ['columns' => ['id', 'amount']]);
        } else {
            $stmt = $db->prepare('SELECT [id], [amount] FROM [ledger] WHERE [id] = :p0 LIMIT 1');
            $stmt->bindValue(':p0', $id, PDO::PARAM_INT);
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $stmt->closeCursor();
        }
        $checksum += (int) $row['id'] + (int) $row['amount'];
    }
    return $checksum;
}

function benchRead(PDO $db, bool $stream): array
{
    $sql = 'SELECT id, amount FROM ledger ORDER BY id';
    $records = $stream ? db_stream($db, $sql) : db_query($db, $sql)->fetchAll(PDO::FETCH_ASSOC);
    $count = $sum = 0;
    foreach ($records as $row) {
        ++$count;
        $sum += (int) $row['id'] + (int) $row['amount'];
    }
    return [$count, $sum];
}

function benchPrepare(string $case, int $size): ?array
{
    $postgres = str_starts_with($case, 'pgsql-') || $case === 'cross';
    $db = $postgres ? benchConnection('pgsql') : benchConnection('sqlite');
    if ($db === null || ($case === 'cross' && !in_array('sqlite', PDO::getAvailableDrivers(), true))) {
        return null;
    }
    if ($case === 'pgsql-native' && !is_callable([$db, 'copyFromArray']) && !is_callable([$db, 'pgsqlCopyFromArray'])) {
        return null;
    }
    $db->exec('CREATE TEMPORARY TABLE ledger (id INT PRIMARY KEY, amount INT NOT NULL)');
    $read = in_array($case, ['select-pdo', 'select-helper', 'fetch-all', 'stream'], true);
    if ($read) {
        db_insert_batch($db, 'ledger', benchRows($size));
    }
    $source = null;
    if ($case === 'cross') {
        $source = benchSqlite();
        db_insert_batch($source, 'ledger', benchRows($size));
    }
    $action = static fn () => match ($case) {
        'select-pdo' => benchSelect($db, $size, false),
        'select-helper' => benchSelect($db, $size, true),
        'single-pdo' => benchNativeInsert($db, $size, 1),
        'single-helper' => db_transaction($db, static function ($db) use ($size): int {
            $inserted = 0;
            foreach (benchRows($size) as $row) {
                $inserted += db_insert($db, 'ledger', $row);
            }
            return $inserted;
        }),
        'batch-pdo' => benchNativeInsert($db, $size, 499),
        'batch-helper' => db_insert_batch($db, 'ledger', benchRows($size)),
        'bulk-sqlite', 'pgsql-batch' => db_bulkCopy($db, 'ledger', benchRows($size))['rowsCommitted'],
        'pgsql-native' => db_bulkCopy($db, 'ledger', benchRows($size), ['strategy' => 'NATIVE'])['rowsAttempted'],
        'fetch-all' => benchRead($db, false),
        'stream' => benchRead($db, true),
        'cross' => db_bulkCopy($db, 'ledger', db_query($source, 'SELECT id, amount FROM ledger ORDER BY id'))['rowsCommitted'],
    };
    $version = (string) $db->getAttribute(PDO::ATTR_SERVER_VERSION);
    $backend = $case === 'cross'
        ? 'SQLite ' . $source->getAttribute(PDO::ATTR_SERVER_VERSION) . ' → PostgreSQL ' . $version
        : ($postgres ? 'PostgreSQL ' : 'SQLite ') . $version;
    return [$db, $action, $backend, $read];
}

function benchSample(string $case, int $size): ?array
{
    $fixture = benchPrepare($case, $size);
    if ($fixture === null) {
        return null;
    }
    [$db, $action, $backend, $read] = $fixture;
    gc_collect_cycles();
    memory_reset_peak_usage();
    $memory = memory_get_usage();
    $started = hrtime(true);
    $result = $action();
    $duration = (hrtime(true) - $started) / 1e6;
    $peak = memory_get_peak_usage() - $memory;
    $expectedChecksum = intdiv($size * ($size + 1), 2) + benchExpectedSum($size);
    $expected = match ($case) {
        'select-pdo', 'select-helper' => $expectedChecksum,
        'fetch-all', 'stream' => [$size, $expectedChecksum],
        default => $size,
    };
    if ($result !== $expected) {
        throw new LogicException('Operation count or read checksum failed verification.');
    }
    if (!$read) {
        benchVerify($db, $size);
    }
    return [$duration, $peak, $backend];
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
        'errorRate' => 100 * $errors / $runs,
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
    echo "P95 membutuhkan minimal 20 run berhasil. Round trip protokol belum diukur.\n\n";
    echo "| Workload | Database | Baris / eksekusi | Total ms | Rata-rata ms | Median ms | P95 ms | Peak MiB | Baris/s | Error % | Status |\n";
    echo "|---|---|---:|---:|---:|---:|---:|---:|---:|---:|---|\n";
    $format = static fn (?float $value) => $value === null ? '—' : number_format($value, 3, '.', '');
    foreach ($results as $result) {
        $metrics = [];
        foreach (['totalMs', 'avgMs', 'medianMs', 'p95Ms', 'peakMiB', 'rowsPerSecond', 'errorRate'] as $key) {
            $metrics[] = $format($result[$key] ?? null);
        }
        echo "| {$result['case']} | {$result['backend']} | {$result['rows']} | ", implode(' | ', $metrics), " | {$result['status']} |\n";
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

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    if (PHP_INT_SIZE < 8) {
        fwrite(STDERR, "Benchmark membutuhkan PHP 64-bit untuk checksum jutaan baris.\n");
        exit(1);
    }
    $runs = 3;
    foreach ($argv as $arg) {
        if (preg_match('/\A--runs=([0-9]{1,2})\z/', $arg, $matches)) {
            $runs = max(1, (int) $matches[1]);
        }
    }
    $workloads = [
        'select-pdo' => [100, 1000, 10000],
        'select-helper' => [100, 1000, 10000],
        'single-pdo' => [1000],
        'single-helper' => [1000],
        'batch-pdo' => [10000, 100000],
        'batch-helper' => [10000, 100000],
        'bulk-sqlite' => [10000, 100000, 1000000],
        'fetch-all' => [100000],
        'stream' => [100000],
        'cross' => [100000],
        'pgsql-batch' => [100000],
        'pgsql-native' => [100000],
    ];
    $results = [];
    foreach ($workloads as $case => $sizes) {
        foreach ($sizes as $size) {
            $results[] = benchCase($case, $size, $runs);
        }
    }
    if (in_array('--markdown', $argv, true)) {
        benchReport($results, $runs);
    } else {
        echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
    }
    if (in_array('FAIL', array_column($results, 'status'), true)) {
        exit(1);
    }
}
