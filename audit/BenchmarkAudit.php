<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/QueryHelper.php';
require_once dirname(__DIR__) . '/CsvHelper/CsvHelper.php';
require_once dirname(__DIR__) . '/PdfHelper/PdfHelper.php';

function auditRows(int $count): Generator
{
    for ($id = 1; $id <= $count; ++$id) {
        yield ['id' => $id, 'amount' => $id % 2 === 0 ? 12 : -7];
    }
}

function auditSum(int $rows): int
{
    return 12 * intdiv($rows, 2) - 7 * ($rows - intdiv($rows, 2));
}

function auditInsertNative(PDO $db, iterable $source, int $batchSize = 250): int
{
    $db->beginTransaction();
    try {
        $insert = static function (array $rows) use ($db): int {
            $sql = 'INSERT INTO ledger (id,amount) VALUES ' . implode(',', array_fill(0, count($rows), '(?,?)'));
            $stmt = $db->prepare($sql);
            $i = 1;
            foreach ($rows as $row) {
                $stmt->bindValue($i++, $row['id'], PDO::PARAM_INT);
                $stmt->bindValue($i++, $row['amount'], PDO::PARAM_INT);
            }
            $stmt->execute();
            $count = $stmt->rowCount();
            $stmt->closeCursor();
            return $count;
        };
        $batch = [];
        $written = 0;
        foreach ($source as $row) {
            $batch[] = $row;
            if (count($batch) === $batchSize) {
                $written += $insert($batch);
                $batch = [];
            }
        }
        if ($batch !== []) {
            $written += $insert($batch);
        }
        $db->commit();
        return $written;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

function auditMeasurements(int $runs, callable $fixture, callable $operation, callable $verify): array
{
    $samples = $memory = [];
    $observed = null;
    for ($i = -1; $i < $runs; ++$i) {
        $resource = $fixture();
        $initial = memory_get_usage();
        memory_reset_peak_usage();
        $start = hrtime(true);
        $result = $operation($resource);
        $ms = (hrtime(true) - $start) / 1e6;
        $delta = memory_get_peak_usage() - $initial;
        $observed = $verify($resource, $result, $i === $runs - 1);
        unset($resource, $result);
        if ($i >= 0) {
            $samples[] = $ms;
            $memory[] = $delta;
        }
    }
    $sorted = $samples;
    sort($sorted);
    $half = intdiv($runs, 2);
    $median = $runs % 2 === 0 ? ($sorted[$half - 1] + $sorted[$half]) / 2 : $sorted[$half];
    return ['samplesMs'=>$samples, 'medianMs'=>$median, 'p95Ms'=>$runs >= 20 ? $sorted[(int)ceil(.95*$runs)-1] : null,
        'peakPhpBytes'=>max($memory), 'verification'=>$observed];
}

function auditBenchQuery(): void
{
    foreach (['sqlite','mysql'] as $driver) {
        if (!in_array($driver, PDO::getAvailableDrivers(), true) || ($driver === 'mysql' && !getenv('QH_TEST_MYSQL_DSN'))) {
            echo json_encode(compact('driver') + ['status'=>'NOT TESTED']), PHP_EOL;
            continue;
        }
        foreach (['select'=>1000,'batch'=>5000,'bulk'=>5000,'stream'=>10000] as $kind=>$size) {
            foreach (['PDO','Helper'] as $mode) {
                $fixture = static function () use ($driver, $kind, $size): PDO {
                    $db = $driver === 'sqlite' ? new PDO('sqlite::memory:') : new PDO(
                        getenv('QH_TEST_MYSQL_DSN'), getenv('QH_TEST_MYSQL_USER'), getenv('QH_TEST_MYSQL_PASSWORD'),
                        [PDO::ATTR_EMULATE_PREPARES=>false],
                    );
                    $db->exec('CREATE TEMPORARY TABLE ledger (id INT PRIMARY KEY, amount INT NOT NULL)'
                        . ($driver === 'mysql' ? ' ENGINE=InnoDB' : ''));
                    if ($kind === 'select' || $kind === 'stream') {
                        auditInsertNative($db, auditRows($size));
                    }
                    return $db;
                };
                $operation = static function (PDO $db) use ($kind, $size, $mode): mixed {
                    if ($kind === 'batch' || $kind === 'bulk') {
                        if ($mode === 'PDO') {
                            return auditInsertNative($db, auditRows($size));
                        }
                        return $kind === 'batch' ? db_insert_batch($db, 'ledger', auditRows($size), ['batchSize'=>250])
                            : db_bulkCopy($db, 'ledger', auditRows($size), ['batchSize'=>250]);
                    }
                    if ($kind === 'select') {
                        $sum = 0;
                        for ($id = 1; $id <= $size; ++$id) {
                            if ($mode === 'Helper') {
                                $r = db_select_one($db, 'ledger', ['id'=>$id], ['columns'=>['amount']]);
                                $sum += (int)$r['amount'];
                            } else {
                                $stmt = $db->prepare('SELECT amount FROM ledger WHERE id = ? LIMIT 1');
                                $stmt->bindValue(1, $id, PDO::PARAM_INT);
                                $stmt->execute();
                                $sum += (int)$stmt->fetchColumn();
                                $stmt->closeCursor();
                            }
                        }
                        return [$size,$sum];
                    }
                    $rows = $mode === 'Helper' ? db_stream($db, 'SELECT id,amount FROM ledger ORDER BY id')
                        : $db->query('SELECT id,amount FROM ledger ORDER BY id', PDO::FETCH_ASSOC);
                    $sum = $read = 0;
                    foreach ($rows as $row) {
                        if ((int)$row['id'] !== ++$read) {
                            throw new LogicException('Streaming order or identity mismatch.');
                        }
                        $sum += (int)$row['amount'];
                    }
                    if ($rows instanceof PDOStatement) {
                        $rows->closeCursor();
                    }
                    return [$read,$sum];
                };
                $verify = static function (PDO $db, mixed $result) use ($size, $kind): array {
                    $values = $db->query('SELECT COUNT(*),SUM(amount),MIN(id),MAX(id),SUM(CASE WHEN amount = '
                        . 'CASE WHEN id % 2 = 0 THEN 12 ELSE -7 END THEN 0 ELSE 1 END) FROM ledger')->fetch(PDO::FETCH_NUM);
                    $actual = array_map('intval', $values);
                    if (is_array($result) && isset($result['status'])) {
                        if ($result['status'] !== 'completed' || $result['transactionOutcome'] !== 'committed') {
                            throw new LogicException('Bulk state mismatch.');
                        }
                        $result = $result['rowsCommitted'];
                    }
                    $expected = in_array($kind, ['select','stream'], true) ? [$size,auditSum($size)] : $size;
                    if ($actual !== [$size,auditSum($size),1,$size,0] || $result !== $expected || $db->inTransaction()) {
                        throw new LogicException('Count, amount, identity, outcome or row checksum mismatch.');
                    }
                    return ['rows'=>$actual[0], 'amount'=>$actual[1], 'range'=>[$actual[2],$actual[3]], 'mismatches'=>$actual[4],
                        'database'=>$db->getAttribute(PDO::ATTR_SERVER_VERSION)];
                };
                $metrics = auditMeasurements(20, $fixture, $operation, $verify);
                echo json_encode(compact('driver','kind','size','mode') + $metrics + ['php'=>PHP_VERSION,'status'=>'PASS'], JSON_THROW_ON_ERROR), PHP_EOL;
            }
        }
    }
}

function auditBenchAssets(string $directory): void
{
    foreach ([100000,1000000] as $size) {
        $fixture = static fn () => $directory . '/csv-' . bin2hex(random_bytes(8)) . '.csv';
        $work = static function (string $path) use ($size): array {
            $start = hrtime(true);
            $written = CsvHelper::save($path, auditRows($size), ['id'=>'id','amount'=>'amount'], bom:true);
            $writeMs = (hrtime(true) - $start) / 1e6;
            $start = hrtime(true);
            $count = $sum = 0;
            foreach (CsvHelper::stream($path) as $row) {
                if ($row['id'] !== (string)++$count || $row['amount'] !== ($count % 2 === 0 ? '12' : '-7')) {
                    throw new LogicException('CSV order or exact value mismatch.');
                }
                $sum += (int)$row['amount'];
            }
            return [$written,$count,$sum,$writeMs,(hrtime(true) - $start) / 1e6];
        };
        $verify = static function (string $path, array $state) use ($size): array {
            $bytes = filesize($path);
            $stream = fopen($path, 'rb');
            try {
                $bom = fread($stream, 3) === "\xef\xbb\xbf";
            } finally {
                fclose($stream);
                unlink($path);
            }
            if (array_slice($state,0,3) !== [$size,$size,auditSum($size)] || !$bom) {
                throw new LogicException('CSV total or BOM mismatch.');
            }
            return ['rows'=>$state[1],'amount'=>$state[2],'bytes'=>$bytes,'lastWriteMs'=>$state[3],'lastReadMs'=>$state[4]];
        };
        echo json_encode(['kind'=>'csv','size'=>$size] + auditMeasurements(3,$fixture,$work,$verify), JSON_THROW_ON_ERROR), PHP_EOL;
    }
    foreach ([100,1000,10000] as $size) {
        $fixture = static fn () => $directory . '/pdf-' . $size . '.pdf';
        $work = static function (string $path) use ($size): int {
            $rows = (static function () use ($size): Generator {
                foreach (auditRows($size) as $row) {
                    yield ['AUD' . str_pad((string)$row['id'], 5, '0', STR_PAD_LEFT),
                        'Synthetic note with wrapping to verify two lines at this width', $row['amount']];
                }
            })();
            return PdfHelper::create()->addHeader('Audit ledger')->addFooter('Fixture only')
                ->addTable(['Identifier','Item description','Amount'], $rows, [40,85,35], ['L','L','R'])->save($path);
        };
        $verify = static function (string $path, int $bytes, bool $last): array {
            $pdf = file_get_contents($path);
            if (strlen($pdf) !== $bytes || !str_starts_with($pdf,'%PDF-') || !str_ends_with(rtrim($pdf),'%%EOF')) {
                throw new LogicException('Invalid PDF signature or byte count.');
            }
            if (!$last) {
                unlink($path);
            }
            return ['bytes'=>$bytes];
        };
        echo json_encode(['kind'=>'pdf','size'=>$size] + auditMeasurements(3,$fixture,$work,$verify), JSON_THROW_ON_ERROR), PHP_EOL;
    }
}

if (($argv[1] ?? '') === 'query') {
    auditBenchQuery();
} elseif (($argv[1] ?? '') === 'assets' && is_dir($argv[2] ?? '')) {
    auditBenchAssets(realpath($argv[2]));
} else {
    fwrite(STDERR, "Usage: BenchmarkAudit.php query | assets EXISTING_TEMP_DIR\n");
    exit(2);
}
