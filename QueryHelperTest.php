<?php

declare(strict_types=1);

require_once __DIR__ . '/QueryHelper.php';

ini_set('zend.exception_ignore_args', '1');

function qhExpectException(string $class, callable $action): Throwable
{
    try {
        $action();
    } catch (Throwable $error) {
        if ($error instanceof $class) {
            return $error;
        }
        throw new LogicException('Unexpected exception ' . $error::class, 0, $error);
    }
    throw new LogicException('Expected exception was not raised.');
}

function qhSame(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new LogicException('Unexpected synthetic fixture result.');
    }
}

function qhBinary(mixed $value): string
{
    return is_resource($value) ? stream_get_contents($value) : $value;
}

function qhDriver(PDO $pdo): string
{
    return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
}

function qhFixture(callable $connect, callable $scenario): mixed
{
    $pdo = $connect();
    $driver = qhDriver($pdo);
    $name = 'qh_test_' . bin2hex(random_bytes(6));
    $temporary = in_array($driver, ['sqlite', 'pgsql'], true) ? 'TEMPORARY ' : '';
    $text = $driver === 'sqlsrv' ? 'NVARCHAR(100)' : 'VARCHAR(100)';
    $blob = match ($driver) {
        'pgsql' => 'BYTEA',
        'sqlsrv' => 'VARBINARY(MAX)',
        default => 'BLOB',
    };
    $engine = $driver === 'mysql' ? ' ENGINE=InnoDB' : '';
    db_execute(
        $pdo,
        "CREATE {$temporary}TABLE $name (id INT PRIMARY KEY, label $text DEFAULT 'default-value',
            category INT DEFAULT 1, amount VARCHAR(100), payload $blob, CHECK (id > 0))$engine",
    );
    try {
        return $scenario($pdo, $name);
    } finally {
        if ($temporary === '') {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            db_execute($pdo, "DROP TABLE $name");
        }
    }
}

function qhConnection(string $driver): ?Closure
{
    if (!in_array($driver === 'mariadb' ? 'mysql' : $driver, PDO::getAvailableDrivers(), true)) {
        return null;
    }
    if ($driver === 'sqlite') {
        return static function (): PDO {
            $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->exec('PRAGMA foreign_keys = ON');
            return $pdo;
        };
    }
    $prefix = 'QH_TEST_' . strtoupper($driver);
    $dsn = getenv($prefix . '_DSN');
    if ($dsn === false || $dsn === '') {
        return null;
    }
    return static function () use ($prefix, $dsn, $driver): PDO {
        $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
        if ($driver === 'mysql' || $driver === 'mariadb') {
            $options[PDO::ATTR_EMULATE_PREPARES] = false;
        }
        $user = getenv($prefix . '_USER') ?: null;
        $password = getenv($prefix . '_PASSWORD') ?: null;
        $pdo = $driver === 'pgsql' && method_exists(PDO::class, 'connect')
            ? PDO::connect($dsn, $user, $password, $options)
            : new PDO($dsn, $user, $password, $options);
        $driverName = qhDriver($pdo);
        if ($driverName !== ($driver === 'mariadb' ? 'mysql' : $driver)) {
            throw new LogicException('Test DSN uses a different driver.');
        }
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $version = $pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
            if ((stripos($version, 'MariaDB') !== false) !== ($driver === 'mariadb')) {
                throw new LogicException('MySQL and MariaDB test DSNs are separate.');
            }
        }
        return $pdo;
    };
}

function qhSuiteExtras(string $driver, callable $connect): array
{
    $scenarios = [
        'Bulk cross-connection PDOStatement, caller source cursor, duplicate labels and same connection guard' => [
            [2, [1, 2], 'two', 2, 3],
            static function () use ($connect): array {
                return qhFixture($connect, static function (PDO $source, string $s) use ($connect): array {
                    db_insert_batch($source, $s, [['id' => 1, 'label' => 'one'], ['id' => 2, 'label' => 'two']]);
                    return qhFixture($connect, static function (PDO $db, string $t) use ($s, $source): array {
                        $sql = "SELECT id AS ext_id, label AS ext_label FROM $s ORDER BY id";
                        $result = db_bulkCopy($db, $t, db_query($source, $sql), [
                            'columnMapping' => ['id' => 'ext_id', 'label' => 'ext_label'],
                        ]);
                        $raw = $source->query($sql);
                        qhExpectException(InvalidArgumentException::class, fn () => db_bulkCopy($db, $t, $raw));
                        $raw->closeCursor();
                        $own = db_query($db, "SELECT id FROM $t");
                        qhExpectException(InvalidArgumentException::class, fn () => db_bulkCopy($db, $t, $own));
                        $own->closeCursor();
                        qhExpectException(InvalidArgumentException::class, fn () => db_bulkCopy(
                            $db,
                            $t,
                            db_stream($db, "SELECT id FROM $t"),
                        ));
                        $duplicate = db_query($source, "SELECT id AS duplicate, id AS duplicate FROM $s");
                        qhExpectException(DbBulkCopyException::class, fn () => db_bulkCopy(
                            $db,
                            $t,
                            $duplicate,
                            ['columnMapping' => ['id' => 'duplicate']],
                        ));
                        return [$result['rowsCommitted'], qhIds(db_select($db, $t, [], ['orderBy' => ['id']])),
                            db_select_one($db, $t, ['id' => 2])['label'], db_count($source, $s), 3];
                    });
                });
            },
        ],
        'Identity/default ID and driver-native last insert ID as string' => [
            [true, 2, 2],
            static function () use ($connect): array {
                $db = $connect();
                $driver = qhDriver($db);
                $name = 'qh_identity_' . bin2hex(random_bytes(6));
                $temporary = $driver === 'sqlsrv' ? '' : 'TEMPORARY ';
                $identity = match ($driver) {
                    'sqlite' => 'INTEGER PRIMARY KEY AUTOINCREMENT',
                    'mysql' => 'BIGINT AUTO_INCREMENT PRIMARY KEY',
                    'pgsql' => 'BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY',
                    'sqlsrv' => 'BIGINT IDENTITY(1,1) PRIMARY KEY',
                };
                db_execute($db, "CREATE {$temporary}TABLE $name (id $identity, label VARCHAR(30))");
                try {
                    db_insert($db, $name, ['label' => 'first']);
                    $id = db_last_insert_id($db, $driver === 'pgsql' ? $name . '_id_seq' : null);
                    $copy = db_bulkCopy($db, $name, [['label' => 'second']], ['columnMapping' => ['label' => 'label']]);
                    return [$id === '1', db_count($db, $name), (int) db_scalar($db, "SELECT MAX(id) FROM $name")];
                } finally {
                    if ($temporary === '') {
                        db_execute($db, "DROP TABLE $name");
                    }
                }
            },
        ],
    ];
    $scenarios += in_array($driver, ['sqlite', 'pgsql'], true) ? [
        'Commit failure from deferred constraint, confirmed rollback and usable connection' => [
            ['commit', false, 0],
            static function () use ($connect): array {
                $db = $connect();
                db_execute($db, 'CREATE TEMPORARY TABLE qh_parent (id INTEGER PRIMARY KEY)');
                db_execute($db, 'CREATE TEMPORARY TABLE qh_child (id INTEGER REFERENCES qh_parent(id) DEFERRABLE INITIALLY DEFERRED)');
                $error = qhExpectException(DbQueryException::class, fn () => db_transaction(
                    $db,
                    static fn ($db) => db_insert($db, 'qh_child', ['id' => 4]),
                ));
                return [$error->stage, $db->inTransaction(), db_count($db, 'qh_child')];
            },
        ],
    ] : [];
    if (in_array($driver, ['mysql', 'mariadb', 'pgsql'], true)) {
        $scenarios['Native DECIMAL precision and qualified identifiers'] = [
            ['9007199254740993123456789.000100', true],
            static function () use ($connect): array {
                $db = $connect();
                $pg = qhDriver($db) === 'pgsql';
                $qualified = $pg ? 'pg_temp.qh_decimal' : 'qh_decimal';
                db_execute($db, 'CREATE TEMPORARY TABLE qh_decimal (id INT PRIMARY KEY, val DECIMAL(35, 6))');
                $decimal = '9007199254740993123456789.000100';
                db_bulkCopy($db, $qualified, [['id' => 1, 'val' => new DbParam($decimal, PDO::PARAM_STR)]]);
                return [db_select_one($db, $qualified, ['id' => 1])['val'], db_exists($db, $qualified)];
            },
        ];
    }
    if ($driver === 'mysql' || $driver === 'mariadb') {
        $scenarios['Non-strict MySQL bulk truncation warning stops and rolls back ALL'] = [
            ['insert warning check', '01000', 'rolledBack', 1, 2, 0],
            static function () use ($connect): array {
                $db = $connect();
                db_execute($db, "SET SESSION sql_mode = ''");
                db_execute($db, 'CREATE TEMPORARY TABLE qh_truncation (id INT PRIMARY KEY, val VARCHAR(2)) ENGINE=InnoDB');
                $error = qhExpectException(DbBulkCopyException::class, fn () => db_bulkCopy($db, 'qh_truncation', [
                    ['id' => 1, 'val' => 'ok'], ['id' => 2, 'val' => 'too long'],
                ], ['batchSize' => 1]));
                $cause = $error->getPrevious();
                return [$cause->stage, $cause->sqlState, $error->result['transactionOutcome'],
                    $error->result['rowsExecuted'], $error->result['rowsRead'], db_count($db, 'qh_truncation')];
            },
        ];
    }
    if ($driver === 'sqlite') {
        $scenarios['Rollback failure preserves original error and records cleanup error'] = [
            [true, 'rollback', true, false],
            static function (): array {
                $db = new class ('sqlite::memory:') extends PDO {
                    public function rollBack(): bool
                    {
                        return false;
                    }

                    public function resetFixture(): bool
                    {
                        return parent::rollBack();
                    }
                };
                $cause = new RuntimeException('fixture error');
                $error = qhExpectException(DbTransactionException::class, fn () => db_transaction($db, fn () => throw $cause));
                $active = $db->inTransaction();
                $db->resetFixture();
                return [$cause === $error->getPrevious(), $error->cleanupError->stage, $active, $db->inTransaction()];
            },
        ];
        $scenarios['Fetch failure in a lazy stream is a sanitized exception'] = [
            ['fetch', false, 1],
            static function (): array {
                $db = new PDO('sqlite::memory:');
                $db->sqliteCreateFunction('qh_fetch_fixture', static function ($id): int {
                    if ($id > 1) {
                        throw new PDOException('qh_private_fetch_fixture');
                    }
                    return $id;
                });
                db_execute($db, 'CREATE TABLE qh_fetch (id INTEGER)');
                db_insert_batch($db, 'qh_fetch', [['id' => 1], ['id' => 2]]);
                $seen = 0;
                $error = qhExpectException(DbQueryException::class, static function () use ($db, &$seen): void {
                    foreach (db_stream($db, 'SELECT qh_fetch_fixture(id) FROM qh_fetch') as $row) {
                        ++$seen;
                    }
                });
                return [$error->stage, str_contains($error->getMessage(), 'qh_private_fetch_fixture'), $seen];
            },
        ];
        $scenarios['SQLite schema REPLACE policy is overridden for builder INSERT'] = [
            ['existing', 1],
            static function () use ($connect): array {
                $db = $connect();
                db_execute($db, 'CREATE TABLE qh_replace (id INT PRIMARY KEY ON CONFLICT REPLACE, label TEXT)');
                db_insert($db, 'qh_replace', ['id' => 1, 'label' => 'existing']);
                qhExpectException(DbBulkCopyException::class, fn () => db_bulkCopy(
                    $db,
                    'qh_replace',
                    [['id' => 1, 'label' => 'duplicate']],
                ));
                return [db_select_one($db, 'qh_replace')['label'], db_count($db, 'qh_replace')];
            },
        ];
    }
    $scenarios['RIGHT and FULL OUTER JOIN support or explicit rejection'] = [
        [4, $driver === 'mysql' || $driver === 'mariadb' ? 'unsupported' : 4],
        static fn () => qhFixture($connect, static function (PDO $db, string $t): array {
            qhSeed($db, $t);
            $options = static fn ($type) => ['joins' => [[$type, [$t, 'r'], ['l.id', '=', new DbColumn('r.id')]]]];
            $right = db_count($db, [$t, 'l'], [], $options('RIGHT'));
            if (qhDriver($db) === 'mysql') {
                qhExpectException(InvalidArgumentException::class, fn () => db_count($db, [$t, 'l'], [], $options('FULL OUTER')));
                return [$right, 'unsupported'];
            }
            return [$right, db_count($db, [$t, 'l'], [], $options('FULL OUTER'))];
        }),
    ];
    $scenarios['Native bulk strategy and fallback'] = [
        $driver === 'pgsql' ? ['NATIVE', null, null, true, true, true, 4] : ['unsupported', 'BATCH', 1],
        static fn () => qhFixture($connect, static function (PDO $db, string $t): array {
            if (qhDriver($db) !== 'pgsql') {
                qhExpectException(InvalidArgumentException::class, fn () => db_bulkCopy($db, $t, [['id' => 1]], ['strategy' => 'NATIVE']));
                $fallback = db_bulkCopy($db, $t, [['id' => 1]]);
                return ['unsupported', $fallback['strategyUsed'], $fallback['rowsCommitted']];
            }
            $fields = ['id', 'label', 'amount', 'payload'];
            $values = [
                [1, '~', '100000000000000000.0001', new DbParam("\0\xff", PDO::PARAM_LOB)],
                [2, "你好\r\n\t\\.\\N", null, null],
                [3, '', null, null],
                [4, null, null, null],
            ];
            $result = db_bulkCopy($db, $t, array_map(static fn ($value) => array_combine($fields, $value), $values), ['strategy' => 'NATIVE']);
            [$a, $b, $c, $d] = db_select($db, $t, [], ['orderBy' => ['id']]);
            $failed = qhExpectException(DbBulkCopyException::class, fn () => db_bulkCopy($db, $t, [['id' => 5], ['id' => 1]], [
                'strategy' => 'NATIVE', 'batchSize' => 1,
            ]));
            qhSame('rolledBack', $failed->result['transactionOutcome']);
            return [$result['strategyUsed'], $result['rowsExecuted'], $result['rowsCommitted'],
                $a['label'] === '~' && $a['amount'] === $values[0][2] && qhBinary($a['payload']) === "\0\xff",
                $b['label'] === $values[1][1], $c['label'] === '' && $d['label'] === null, db_count($db, $t)];
        }),
    ];
    return $scenarios;
}

function qhSafeError(Throwable $error): array
{
    $chain = [];
    for ($cause = $error; $cause !== null && count($chain) < 4; $cause = $cause->getPrevious()) {
        $chain[] = $cause instanceof DbQueryException
            ? [$cause::class, $cause->stage, $cause->sqlState]
            : [$cause::class];
    }
    return $chain;
}

function qhRecord(
    string $driver,
    string $version,
    string $scenario,
    mixed $expected,
    ?callable $action,
    string $kind = 'integration',
): array
{
    $status = 'NOT TESTED';
    $actual = 'driver or isolated test DSN unavailable';
    if ($action !== null) {
        try {
            $actual = $action();
            $status = $expected === $actual ? 'PASS' : 'FAIL';
        } catch (Throwable $error) {
            $actual = qhSafeError($error);
            $status = 'FAIL';
        }
    }
    preg_match('/\A(V2-[A-Z0-9-]+) /', $scenario, $id);
    return compact('driver', 'version', 'scenario', 'expected', 'actual', 'status', 'kind') + [
        'id' => $id[1] ?? 'V1-' . strtoupper(substr(hash('sha256', $scenario), 0, 8)),
        'php' => PHP_VERSION,
    ];
}

function qhRun(): array
{
    $results = [];
    $connections = [];
    foreach (['sqlite', 'mysql', 'mariadb', 'pgsql', 'sqlsrv'] as $driver) {
        $connect = qhConnection($driver);
        if ($connect === null) {
            $results[] = qhRecord($driver, '-', 'Suite integrasi lengkap', 'Semua skenario PASS', null);
            continue;
        }
        try {
            $version = (string) $connect()->getAttribute(PDO::ATTR_SERVER_VERSION);
        } catch (Throwable $error) {
            $results[] = qhRecord($driver, '-', 'Koneksi fixture', [], fn () => qhSafeError($error));
            continue;
        }
        $connections[$driver] = $connect;
        foreach (qhScenarios() as $scenario => [$expected, $test]) {
            $results[] = qhRecord($driver, $version, $scenario, $expected, fn () => qhFixture($connect, $test));
        }
        foreach (qhSuiteExtras($driver, $connect) as $scenario => [$expected, $test]) {
            $results[] = qhRecord($driver, $version, $scenario, $expected, $test);
        }
        foreach (qhV2Scenarios($driver, $connect) as $scenario => [$expected, $test]) {
            $results[] = qhRecord($driver, $version, $scenario, $expected, $test);
        }
    }
    foreach (['mysql', 'pgsql', 'mariadb', 'sqlsrv'] as $driver) {
        $source = $connections['sqlite'] ?? null;
        $destination = $connections[$driver] ?? null;
        $scenario = 'SQLite → ' . $driver . ' mapping, exact text, binary, NULL and total';
        $action = $source !== null && $destination !== null ? static fn () => qhFixture(
            $source,
            static function (PDO $from, string $s) use ($destination): array {
                $precise = '100000000000000000.0100';
                db_insert_batch($from, $s, [
                    ['id' => 1, 'label' => '你好', 'category' => 123, 'amount' => $precise, 'payload' => new DbParam("\0\xff", PDO::PARAM_LOB)],
                    ['id' => 2, 'label' => null, 'category' => -11, 'amount' => null, 'payload' => null],
                ]);
                $source = db_query($from, "SELECT id AS ext, label, amount, category, payload FROM $s ORDER BY id");
                return qhFixture($destination, static function (PDO $to, string $t) use ($source, $precise): array {
                    $result = db_bulkCopy($to, $t, $source, [
                        'columnMapping' => ['id' => 'ext', 'label' => 'label', 'amount' => 'amount',
                            'category' => 'category', 'payload' => 'payload'],
                        'transform' => static function (array $row): array {
                            if ($row['payload'] !== null) {
                                $row['payload'] = new DbParam($row['payload'], PDO::PARAM_LOB);
                            }
                            return $row;
                        },
                    ]);
                    [$first, $second] = db_select($to, $t, [], ['orderBy' => ['id']]);
                    return [$result['rowsCommitted'], $first['label'] === '你好' && $first['amount'] === $precise,
                        bin2hex(qhBinary($first['payload'])), $second['payload'] === null && $second['label'] === null,
                        (int) db_scalar($to, "SELECT SUM(category) FROM $t")];
                });
            },
        ) : null;
        $version = $destination === null ? '-' : (string) $destination()->getAttribute(PDO::ATTR_SERVER_VERSION);
        $results[] = qhRecord($driver, $version, $scenario, [2, true, '00ff', true, 112], $action);
    }
    foreach (qhV2Faults() as $scenario => [$expected, $test]) {
        $results[] = qhRecord('sqlite', 'fault fixture', $scenario, $expected, isset($connections['sqlite']) ? $test : null, 'fault injection');
    }
    return $results;
}

function qhV2Scenarios(string $driver, callable $connect): array
{
    $scenarios = [
        'V2-C001-1 Commit and restart preserve replacement transaction ownership' => [
            [true, 'rollbackUnknown', ['transaction ownership'], [1]],
            static fn () => qhFixture($connect, static function (PDO $pdo, string $table): array {
                $error = qhExpectException(DbTransactionException::class, fn () => db_transaction(
                    $pdo,
                    static function (PDO $pdo) use ($table): int {
                        db_insert($pdo, $table, ['id' => 1]);
                        $pdo->commit();
                        $pdo->beginTransaction();
                        db_insert($pdo, $table, ['id' => 2]);
                        return 42;
                    },
                ));
                $active = $pdo->inTransaction();
                $pdo->rollBack();
                return [$active, $error->outcome, [$error->getPrevious()->stage], qhIds(db_select($pdo, $table))];
            }),
        ],
        'V2-C001-2 Rollback and restart with an original Throwable' => [
            [true, true, 0],
            static fn () => qhFixture($connect, static function (PDO $pdo, string $table): array {
                $original = new DomainException('fixture intent');
                $error = qhExpectException(DbTransactionException::class, fn () => db_transaction(
                    $pdo,
                    static function (PDO $pdo) use ($table, $original): void {
                        db_insert($pdo, $table, ['id' => 1]);
                        $pdo->rollBack();
                        $pdo->beginTransaction();
                        db_insert($pdo, $table, ['id' => 2]);
                        throw $original;
                    },
                ));
                $active = $pdo->inTransaction();
                $pdo->rollBack();
                return [$active, $original === $error->getPrevious(), db_count($pdo, $table)];
            }),
        ],
        'V2-C001-3 Nested scope replacement and unexpected rollback' => [
            [true, true, [1]],
            static fn () => qhFixture($connect, static function (PDO $pdo, string $table): array {
                $pdo->beginTransaction();
                db_insert($pdo, $table, ['id' => 1]);
                $nested = qhExpectException(DbTransactionException::class, fn () => db_transaction(
                    $pdo,
                    static function (PDO $pdo) use ($table): void {
                        $pdo->commit();
                        $pdo->beginTransaction();
                        db_insert($pdo, $table, ['id' => 2]);
                    },
                ));
                $retained = $pdo->inTransaction() && $nested->getPrevious()->stage === 'transaction ownership';
                $pdo->rollBack();
                $rolled = qhExpectException(DbTransactionException::class, fn () => db_transaction(
                    $pdo,
                    static fn (PDO $pdo) => $pdo->rollBack(),
                ));
                return [$retained, !$pdo->inTransaction() && $rolled->outcome === 'rollbackUnknown', qhIds(db_select($pdo, $table))];
            }),
        ],
        'V2-C003-1 EXISTS uses constant with allowlists and preserves DISTINCT offset and grouped HAVING' => [
            [true, false, true, true],
            static fn () => qhFixture($connect, static function (PDO $pdo, string $table): array {
                qhSeed($pdo, $table);
                $allowed = ['tableWhitelist' => [$table], 'columnWhitelist' => ['id']];
                $first = db_exists($pdo, $table, ['id' => 1], $allowed);
                $distinct = db_exists($pdo, $table, [], [
                    'columns' => ['category'], 'distinct' => true, 'offset' => 2, 'orderBy' => ['category'],
                ]);
                $group = db_exists($pdo, $table, [], [
                    'columns' => ['category'], 'groupBy' => ['category'], 'having' => [new DbRaw('COUNT(*)'), '>', 1],
                ]);
                $join = db_exists($pdo, [$table, 'l'], ['l.id' => 4], [
                    'tableWhitelist' => [$table], 'columnWhitelist' => ['l.id', 'r.id'],
                    'joins' => [['INNER', [$table, 'r'], ['l.id', '=', new DbColumn('r.id')]]],
                ]);
                return [$first, $distinct, $group, $join];
            }),
        ],
        'V2-C004-1 Custom SQL literals and comments retain tokens and PDO rejects excess parameters' => [
            [':literal ?', 14, true, true],
            static function () use ($connect): array {
                $pdo = $connect();
                $literal = db_scalar($pdo, "SELECT ':literal ?' /* :comment ? */");
                $cast = qhDriver($pdo) === 'mysql' ? 'SIGNED' : 'INTEGER';
                $bound = (int) db_scalar($pdo, "SELECT CAST(? AS $cast) + CAST(? AS $cast)", [2 => 9, 1 => 5]);
                $error = qhExpectException(DbQueryException::class, fn () => db_scalar($pdo, 'SELECT ?', [1, 2]));
                $malformed = qhExpectException(InvalidArgumentException::class, fn () => db_scalar($pdo, 'SELECT ?', [-1 => 2]));
                return [$literal, $bound, $error instanceof DbQueryException, $malformed instanceof InvalidArgumentException];
            },
        ],
        'V2-SEC-1 Malformed identifiers, qualification and wildcard restrictions, large payload and invalid types' => [
            [8, 6, true, 1],
            static fn () => qhFixture($connect, static function (PDO $pdo, string $table): array {
                $bad = ["wrong\0name", "wrong\tname", "wrong\xff", '名前', str_repeat('x', 150),
                    'name..id', 'name;', 'name space'];
                foreach ($bad as $name) {
                    qhExpectException(InvalidArgumentException::class, fn () => db_select($pdo, $table, [], ['columns' => [$name]]));
                }
                $options = ['tableWhitelist' => [$table], 'columnWhitelist' => ['id']];
                $tests = [
                    fn () => db_select($pdo, [$table, 'a'], ['a.id' => 1], ['columns' => ['id']] + $options),
                    fn () => db_select($pdo, $table, [], ['columns' => ['a.*']] + $options),
                    fn () => db_select($pdo, 'other.' . $table, [], $options),
                    fn () => db_select($pdo, $table, ['OR', array_fill(0, 4096, ['id' => 1])]),
                    fn () => db_query($pdo, 'SELECT ?', [INF]),
                    fn () => db_query($pdo, 'SELECT ?', [new DbParam(1, PDO::PARAM_BOOL)]),
                ];
                foreach ($tests as $test) {
                    qhExpectException(InvalidArgumentException::class, $test);
                }
                $payload = str_repeat("\0\xff", qhDriver($pdo) === 'mysql' ? 32767 : 65536);
                db_insert($pdo, $table, ['id' => 1, 'payload' => new DbParam($payload, PDO::PARAM_LOB)]);
                $row = db_select_one($pdo, $table, ['id' => 1]);
                return [count($bad), count($tests), qhBinary($row['payload']) === $payload, db_count($pdo, $table)];
            }),
        ],
        'V2-BULK-1 Pre-read and final cancellation and source-generator exception' => [
            [0, 'cancelled', 0, 'cancelled', 2, 2, 'rolledBack', 1, 0],
            static fn () => qhFixture($connect, static function (PDO $pdo, string $table): array {
                $read = 0;
                $source = (static function () use (&$read): Generator {
                    ++$read;
                    yield ['id' => 1];
                })();
                $early = db_bulkCopy($pdo, $table, $source, ['cancel' => static fn () => true]);
                $late = db_bulkCopy($pdo, $table, qhSequence(2), [
                    'batchSize' => 1, 'cancel' => static fn (array $result): bool => $result['batchesProcessed'] === 2,
                ]);
                $broken = (static function (): Generator {
                    yield ['id' => 1];
                    throw new DomainException('fixture interruption');
                })();
                $error = qhExpectException(DbBulkCopyException::class, fn () => db_bulkCopy($pdo, $table, $broken, ['batchSize' => 1]));
                return [$read, $early['status'], $early['rowsAttempted'], $late['status'], $late['rowsExecuted'],
                    $late['rowsRolledBack'], $error->result['transactionOutcome'], $error->result['rowsRolledBack'], db_count($pdo, $table)];
            }),
        ],
        'V2-BULK-2 Case-sensitive mapping, transform failure and caller-owned LOB lifetime' => [
            [true, 'rolledBack', 1, true, 1],
            static fn () => qhFixture($connect, static function (PDO $pdo, string $table): array {
                $error = qhExpectException(DbBulkCopyException::class, fn () => db_bulkCopy(
                    $pdo,
                    $table,
                    [['ID' => 1]],
                    ['columnMapping' => ['id' => 'id']],
                ));
                $failed = qhExpectException(DbBulkCopyException::class, fn () => db_bulkCopy($pdo, $table, qhSequence(2), [
                    'batchSize' => 1,
                    'transform' => static fn (array $row, int $n) => $n === 1 ? $row : throw new DomainException('fixture failure'),
                ]));
                $stream = fopen('php://temp', 'w+b');
                try {
                    fwrite($stream, "fixture\x00");
                    rewind($stream);
                    $result = db_bulkCopy($pdo, $table, [['id' => 1, 'payload' => $stream, 'extra' => 'ignored by mapping']], [
                        'columnMapping' => ['id' => 'id', 'payload' => 'payload'],
                    ]);
                    return [$error->getPrevious() instanceof InvalidArgumentException, $failed->result['transactionOutcome'],
                        $failed->result['rowsRolledBack'], is_resource($stream), $result['rowsCommitted']];
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
            }),
        ],
    ];
    if ($driver === 'sqlite') {
        $scenarios['V2-C004-2 SQLite native unbound parameter and portable explicit NULL'] = [
            [null, true, null, true],
            static function () use ($connect): array {
                $pdo = $connect();
                $unbound = db_scalar($pdo, 'SELECT :unbound', found: $native);
                $bound = db_scalar($pdo, 'SELECT :bound', ['bound' => new DbParam(null, PDO::PARAM_NULL)], $explicit);
                return [$unbound, $native, $bound, $explicit];
            },
        ];
        $scenarios['V2-RES-1 Repeated PDO, statement and abandoned generator are collectable'] = [
            [true, true],
            static function () use ($connect): array {
                $references = [];
                for ($i = 0; $i < 64; ++$i) {
                    $db = $connect();
                    $stmt = db_query($db, 'SELECT 1');
                    $gen = db_stream($db, 'SELECT 1');
                    $gen->current();
                    $references[] = [WeakReference::create($db), WeakReference::create($stmt), WeakReference::create($gen)];
                    $stmt->closeCursor();
                    unset($gen, $stmt, $db);
                }
                gc_collect_cycles();
                foreach ($references as [$db, $stmt, $gen]) {
                    qhSame([null, null, null], [$db->get(), $stmt->get(), $gen->get()]);
                }
                return [count($references) === 64, true];
            },
        ];
    }
    if (in_array($driver, ['mysql', 'mariadb'], true)) {
        $scenarios['V2-C001-4 Implicit DDL commit and replacement scope detection'] = [
            [true, true, [1]],
            static fn () => qhFixture($connect, static function (PDO $pdo, string $table): array {
                $ddl = 'qh_ddl_' . bin2hex(random_bytes(6));
                try {
                    qhExpectException(DbTransactionException::class, fn () => db_transaction(
                        $pdo,
                        static function (PDO $pdo) use ($table, $ddl): void {
                            db_insert($pdo, $table, ['id' => 1]);
                            $pdo->exec("CREATE TABLE $ddl (id INT)");
                            $pdo->beginTransaction();
                            db_insert($pdo, $table, ['id' => 2]);
                        },
                    ));
                    $active = $pdo->inTransaction();
                    $pdo->rollBack();
                    return [$active, !$pdo->inTransaction(), qhIds(db_select($pdo, $table))];
                } finally {
                    $pdo->exec("DROP TABLE IF EXISTS $ddl");
                }
            }),
        ];
        $scenarios['V2-C002-1 ERROR atomic single insert and caller savepoint UPDATE; LOG and IGNORE'] = [
            [true, true, 1, 'ok', 'to', 'to', 3, false],
            static function () use ($connect): array {
                $pdo = $connect();
                $pdo->exec("SET SESSION sql_mode = ''");
                $pdo->exec('CREATE TEMPORARY TABLE qh_warn (id INT PRIMARY KEY, val VARCHAR(2)) ENGINE=InnoDB');
                $insert = qhExpectException(DbWarningException::class, fn () => db_insert(
                    $pdo,
                    'qh_warn',
                    ['id' => 1, 'val' => 'too long'],
                    ['atomicWarnings' => true],
                ));
                qhSame(0, db_count($pdo, 'qh_warn'));
                $pdo->beginTransaction();
                db_insert($pdo, 'qh_warn', ['id' => 1, 'val' => 'ok']);
                $update = qhExpectException(DbWarningException::class, fn () => db_update(
                    $pdo,
                    'qh_warn',
                    ['val' => 'too long'],
                    ['id' => 1],
                ));
                qhSame(true, $pdo->inTransaction());
                $pdo->commit();
                $warnings = 0;
                $containsValue = false;
                db_insert($pdo, 'qh_warn', ['id' => 2, 'val' => 'too long'], [
                    'warningPolicy' => 'LOG',
                    'logger' => static function (array $event) use (&$warnings, &$containsValue): void {
                        $warnings += $event['warningCount'] ?? 0;
                        $containsValue = $containsValue || str_contains(json_encode($event, JSON_THROW_ON_ERROR), 'too long');
                    },
                ]);
                db_insert($pdo, 'qh_warn', ['id' => 3, 'val' => 'too long'], ['warningPolicy' => 'IGNORE']);
                $values = array_column(db_select($pdo, 'qh_warn', [], ['orderBy' => ['id']]), 'val');
                return [$insert->warningCount > 0, $update->warningCount > 0, $warnings, ...$values, db_count($pdo, 'qh_warn'),
                    $containsValue];
            },
        ];
        $scenarios['V2-C002-2 Explicit custom warning control and statement-scoped insert ID'] = [
            ['1', '40', true, 'ok', 'to', 3],
            static function () use ($connect): array {
                $pdo = $connect();
                $pdo->exec("SET SESSION sql_mode = ''");
                $pdo->exec('CREATE TEMPORARY TABLE qh_warn_id (id INT PRIMARY KEY AUTO_INCREMENT, val VARCHAR(2)) ENGINE=InnoDB');
                $first = $explicit = null;
                db_insert($pdo, 'qh_warn_id', ['val' => 'ok'], ['atomicWarnings' => true], $first);
                db_insert($pdo, 'qh_warn_id', ['id' => 40, 'val' => 'ok'], generatedId: $explicit);
                $error = qhExpectException(DbWarningException::class, fn () => db_execute(
                    $pdo,
                    'UPDATE qh_warn_id SET val = ? WHERE id = 1',
                    ['too long'],
                    ['warningPolicy' => 'ERROR', 'atomicWarnings' => true],
                ));
                db_execute($pdo, 'INSERT INTO qh_warn_id (id, val) VALUES (?, ?)', [41, 'too long']);
                return [$first, $explicit, $error->warningCount > 0, db_select_one($pdo, 'qh_warn_id', ['id' => 1])['val'],
                    db_select_one($pdo, 'qh_warn_id', ['id' => 41])['val'], db_count($pdo, 'qh_warn_id')];
            },
        ];
    }
    if ($driver === 'pgsql') {
        $scenarios['V2-C004-3 PostgreSQL dollar quotes, casts, JSON operator escaping and missing parameters'] = [
            ['quoted text', true, 1, true],
            static function () use ($connect): array {
                $pdo = $connect();
                $literal = db_scalar($pdo, 'SELECT $text$quoted text$text$');
                $sql = 'SELECT $text$:in_quote ?$text$';
                try {
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute();
                    $native = $stmt->fetchColumn();
                    $stmt->closeCursor();
                    $same = $native === db_scalar($pdo, $sql);
                } catch (PDOException $nativeError) {
                    $wrapped = qhExpectException(DbQueryException::class, fn () => db_scalar($pdo, $sql));
                    $same = $wrapped->sqlState === ($nativeError->errorInfo[0] ?? $nativeError->getCode());
                }
                $exists = db_scalar($pdo, 'SELECT CASE WHEN :json::jsonb ?? :name THEN 1 ELSE 0 END', ['json' => '{"name":1}', 'name' => 'name']);
                $error = qhExpectException(DbQueryException::class, fn () => db_scalar($pdo, 'SELECT :id::int'));
                return [$literal, $same, (int) $exists, $error instanceof DbQueryException];
            },
        ];
        $scenarios['V2-PG-1 RETURNING, explicit identity and native COPY escape and chunk paths'] = [
            [1, 'NATIVE', null, 2, true],
            static function () use ($connect): array {
                $pdo = $connect();
                $pdo->exec('CREATE TEMP TABLE qh_identity_v2 (id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY, val TEXT)');
                $id = db_scalar($pdo, 'INSERT INTO qh_identity_v2 (val) VALUES (?) RETURNING id', ['first']);
                $value = "\\.\r\n\t你好";
                $copy = db_bulkCopy($pdo, 'qh_identity_v2', [['id' => 9, 'val' => $value]], ['strategy' => 'NATIVE']);
                return [(int) $id, $copy['strategyUsed'], $copy['rowsCommitted'], db_count($pdo, 'qh_identity_v2'),
                    db_select_one($pdo, 'qh_identity_v2', ['id' => 9])['val'] === $value];
            },
        ];
    }
    if ($driver === 'sqlsrv') {
        $scenarios['V2-SQLSRV-1 OUTPUT, NVARCHAR, VARBINARY, exact DECIMAL/BIGINT and multi-row cap'] = [
            [1, '你好', '00ff', '9007199254740993123.000100', '9223372036854775807', 1001, 1001],
            static fn () => qhFixture($connect, static function (PDO $pdo, string $table): array {
                $name = $table . '_typed';
                $pdo->exec("CREATE TABLE [$name] ([id] BIGINT IDENTITY PRIMARY KEY, [name] NVARCHAR(25),
                    [bytes] VARBINARY(MAX), [amount] DECIMAL(30,6), [large] BIGINT)");
                try {
                    $id = db_scalar($pdo, "INSERT INTO [$name] ([name], [amount], [large]) OUTPUT INSERTED.id VALUES (?, ?, ?)", [
                        '你好', '9007199254740993123.000100', '9223372036854775807',
                    ]);
                    db_update($pdo, $name, ['bytes' => new DbParam("\0\xff", PDO::PARAM_LOB)], ['id' => (int) $id]);
                    $row = db_select_one($pdo, $name, ['id' => (int) $id]);
                    $batch = db_insert_batch($pdo, $table, qhSequence(1001), ['batchSize' => 1500]);
                    return [(int) $id, $row['name'], bin2hex(qhBinary($row['bytes'])), (string) $row['amount'],
                        (string) $row['large'], $batch, db_count($pdo, $table)];
                } finally {
                    $pdo->exec("DROP TABLE [$name]");
                }
            }),
        ];
        $scenarios['V2-SQLSRV-2 XACT_ABORT preserves caller ownership of uncommittable transaction'] = [
            [-1, true, 0],
            static fn () => qhFixture($connect, static function (PDO $pdo, string $table): array {
                $pdo->exec('SET XACT_ABORT ON');
                $pdo->beginTransaction();
                try {
                    db_insert($pdo, $table, ['id' => 1]);
                    qhExpectException(DbTransactionException::class, fn () => db_transaction(
                        $pdo,
                        static fn () => db_insert($pdo, $table, ['id' => 1]),
                    ));
                    $state = (int) db_scalar($pdo, 'SELECT XACT_STATE()');
                    $active = $pdo->inTransaction();
                } finally {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $pdo->exec('SET XACT_ABORT OFF');
                }
                return [$state, $active, db_count($pdo, $table)];
            }),
        ];
    }
    return $scenarios;
}

function qhV2Faults(): array
{
    return [
        'V2-FAULT-1 Begin false and commit false without losing original scope' => [
            ['begin transaction', 'commit', true, 0],
            static function (): array {
                $pdo = new class ('sqlite::memory:') extends PDO {
                    public string $fault = 'begin';

                    public function beginTransaction(): bool
                    {
                        return $this->fault === 'begin' ? false : parent::beginTransaction();
                    }

                    public function commit(): bool
                    {
                        return $this->fault === 'commit' ? false : parent::commit();
                    }
                };
                $begin = qhExpectException(DbQueryException::class, fn () => db_transaction($pdo, static fn () => throw new LogicException()));
                $pdo->fault = 'commit';
                $pdo->exec('CREATE TABLE fixture (id INT PRIMARY KEY)');
                $commit = qhExpectException(DbQueryException::class, fn () => db_transaction(
                    $pdo,
                    static fn () => db_insert($pdo, 'fixture', ['id' => 1]),
                ));
                return [$begin->stage, $commit->stage, !$pdo->inTransaction(), db_count($pdo, 'fixture')];
            },
        ],
        'V2-FAULT-2 Commit acknowledgement lost and rollback failure retain bulk outcomes' => [
            ['commitUnknown', null, 'commit', 'rollbackUnknown', null, 'rollback'],
            static function (): array {
                $pdo = new class ('sqlite::memory:') extends PDO {
                    public string $fault = 'commit';

                    public function commit(): bool
                    {
                        if ($this->fault === 'commit') {
                            parent::commit();
                            throw new PDOException('fixture connection interrupted');
                        }
                        return parent::commit();
                    }

                    public function rollBack(): bool
                    {
                        return $this->fault === 'rollback' ? false : parent::rollBack();
                    }
                };
                $pdo->exec('CREATE TABLE fixture (id INT PRIMARY KEY)');
                $commit = qhExpectException(DbBulkCopyException::class, fn () => db_bulkCopy($pdo, 'fixture', qhSequence(1)));
                $pdo->fault = 'rollback';
                $rollback = qhExpectException(DbBulkCopyException::class, fn () => db_bulkCopy(
                    $pdo,
                    'fixture',
                    [['id' => 7], ['id' => 7]],
                    ['batchSize' => 1],
                ));
                $pdo->fault = '';
                $pdo->rollBack();
                return [$commit->result['transactionOutcome'], $commit->result['rowsCommitted'],
                    $commit->getPrevious()->getPrevious()->stage, $rollback->result['transactionOutcome'],
                    $rollback->result['rowsCommitted'], $rollback->getPrevious()->cleanupError->stage];
            },
        ],
        'V2-FAULT-3 Prepare, bind, execute, fetch and close false; preserves paired errors' => [
            ['prepare', 'bind', 'execute', 'fetch', 'close cursor', 'fetch', 'close cursor'],
            static function (): array {
                $fault = new stdClass();
                $fault->mode = '';
                $pdo = new class ('sqlite::memory:') extends PDO {
                    public bool $failPrepare = false;
                    public function prepare(string $query, array $options = []): PDOStatement|false
                    {
                        return $this->failPrepare ? false : parent::prepare($query, $options);
                    }
                };
                $pdo->setAttribute(PDO::ATTR_STATEMENT_CLASS, [QhFaultStatement::class, [$fault]]);
                $pdo->failPrepare = true;
                $stages = [qhExpectException(DbQueryException::class, fn () => db_query($pdo, 'SELECT ?', [1]))->stage];
                $pdo->failPrepare = false;
                foreach (['bind', 'execute', 'fetch', 'close'] as $mode) {
                    $fault->mode = $mode;
                    $stages[] = qhExpectException(DbQueryException::class, fn () => db_scalar($pdo, 'SELECT ?', [1]))->stage;
                }
                $fault->mode = 'both';
                $both = qhExpectException(DbCursorException::class, fn () => db_scalar($pdo, 'SELECT ?', [1]));
                return [...$stages, $both->getPrevious()->stage, $both->cleanupError->stage];
            },
        ],
    ];
}

final class QhFaultStatement extends PDOStatement
{
    protected function __construct(private readonly stdClass $fault)
    {
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        return $this->fault->mode === 'bind' ? false : parent::bindValue($param, $value, $type);
    }

    public function execute(?array $params = null): bool
    {
        return $this->fault->mode === 'execute' ? false : parent::execute($params);
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return in_array($this->fault->mode, ['fetch', 'both'], true) ? false : parent::fetch($mode, $cursorOrientation, $cursorOffset);
    }

    public function errorCode(): ?string
    {
        return in_array($this->fault->mode, ['fetch', 'both'], true) ? 'HY000' : parent::errorCode();
    }

    public function closeCursor(): bool
    {
        return in_array($this->fault->mode, ['close', 'both'], true) ? false : parent::closeCursor();
    }
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $strict = $markdown = $json = false;
    $drivers = ['sqlite', 'mysql', 'mariadb', 'pgsql', 'sqlsrv'];
    $required = null;
    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--strict') {
            $strict = true;
        } elseif ($arg === '--markdown') {
            $markdown = true;
        } elseif ($arg === '--json') {
            $json = true;
        } elseif (str_starts_with($arg, '--require=')) {
            $required = explode(',', substr($arg, 10));
            if (array_diff($required, $drivers)) {
                fwrite(STDERR, "Invalid required driver.\n");
                exit(2);
            }
        } else {
            fwrite(STDERR, "Invalid test argument.\n");
            exit(2);
        }
    }
    if ($markdown && $json) {
        fwrite(STDERR, "Choose one output format.\n");
        exit(2);
    }
    $required ??= $strict ? $drivers : ['sqlite'];
    $results = qhRun();
    if ($markdown) {
        echo "# Hasil pengujian Query Helper\n\n";
        echo "Fixture dibuat pada database lokal terisolasi. Nilai pada tabel berasal dari data sintetis.\n\n";
        echo "| ID | Tipe | PHP | Driver | Versi DB | Skenario | Harapan | Aktual | Status |\n";
        echo "|---|---|---|---|---|---|---|---|---|\n";
        foreach ($results as $row) {
            $expected = json_encode($row['expected'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $actual = json_encode($row['actual'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            echo "| {$row['id']} | {$row['kind']} | {$row['php']} | {$row['driver']} | {$row['version']} | {$row['scenario']} | "
                . "`$expected` | `$actual` | {$row['status']} |\n";
        }
    } else {
        foreach ($results as $row) {
            echo json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
        }
    }
    $counts = array_count_values(array_column($results, 'status'));
    if (!$json) {
        echo PHP_EOL, 'PASS ', $counts['PASS'] ?? 0, ' · FAIL ', $counts['FAIL'] ?? 0, ' · NOT TESTED ', $counts['NOT TESTED'] ?? 0, PHP_EOL;
    }
    $executed = array_unique(array_column(array_filter($results, static fn ($row) => $row['status'] === 'PASS'), 'driver'));
    if (isset($counts['FAIL']) || !isset($counts['PASS']) || array_diff($required, $executed)) {
        exit(1);
    }
}

function qhSeed(PDO $pdo, string $name): void
{
    db_insert_batch($pdo, $name, [
        ['id' => 1, 'label' => 'alpha', 'category' => 1],
        ['category' => 2, 'label' => 'beta', 'id' => 2],
        ['id' => 3, 'label' => null, 'category' => 1],
        ['id' => 4, 'label' => 'alpine', 'category' => 2],
    ]);
}

function qhIds(array $rows): array
{
    return array_map('intval', array_column($rows, 'id'));
}

function qhSequence(int $size): Generator
{
    for ($id = 1; $id <= $size; ++$id) {
        yield ['id' => $id];
    }
}

function qhScenarios(): array
{
    return [
        'CRUD; SELECT without, with one, with several predicates; SELECT one and empty' => [
            [4, [2], [4], 2, [], null, 1, 0, 1, 0, true, false, 3],
            static function (PDO $db, string $t): array {
                qhSeed($db, $t);
                return [
                    count(db_select($db, $t)),
                    qhIds(db_select($db, $t, ['label' => 'beta'])),
                    qhIds(db_select($db, $t, ['label' => 'alpine', 'category' => 2])),
                    (int) db_select_one($db, $t, ['id' => 2])['id'],
                    db_select($db, $t, ['id' => 90]),
                    db_select_one($db, $t, ['id' => 90]),
                    db_update($db, $t, ['category' => 9], ['id' => 1]),
                    db_update($db, $t, ['category' => 7], ['id' => 90]),
                    db_delete($db, $t, ['id' => 4]),
                    db_delete($db, $t, ['id' => 90]),
                    db_exists($db, $t, ['id' => 1]),
                    db_exists($db, $t, ['id' => 90]),
                    db_count($db, $t),
                ];
            },
        ],
        'Custom query, named/zero/one-based binding, scalar NULL/absent, execute' => [
            [1, 1, 12, null, true, null, false, 1, 'changed'],
            static function (PDO $db, string $t): array {
                qhSeed($db, $t);
                $stmt = db_query($db, "SELECT id FROM $t WHERE id = :id", [':id' => 1]);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                $stmt->closeCursor();
                $null = db_scalar($db, "SELECT label FROM $t WHERE id = ?", [3], $foundNull);
                $absent = db_scalar($db, "SELECT label FROM $t WHERE id = ?", [1 => 9], $foundAbsent);
                $read = db_scalar($db, "SELECT category FROM $t WHERE id = ?", [1]);
                $updated = db_execute($db, "UPDATE $t SET label = :label WHERE id = :id", ['label' => 'changed', 'id' => 1]);
                return [count($rows), (int) $rows[0]['id'], (int) $read + 11, $null, $foundNull, $absent, $foundAbsent,
                    $updated, db_scalar($db, "SELECT label FROM $t WHERE id = ?", [1])];
            },
        ],
        'WHERE comparisons, ranges, IN, NULL, nested Boolean logic' => [
            [[1, 2, 3, 4], [1, 3], [1, 2, 4], [1, 4], [2], [1], [3], [1, 2, 4], [2, 3, 4], [1, 2, 4], [1, 3]],
            static function (PDO $db, string $t): array {
                qhSeed($db, $t);
                $run = static fn ($where) => qhIds(db_select($db, $t, $where, ['orderBy' => ['id']]));
                return [
                    $run(['OR', [['id', '>=', 3], ['id', '<=', 2]]]),
                    $run(['AND', [['id', '!=', 2], ['id', '<>', 4]]]),
                    $run(['OR', [['id', '>', 3], ['id', '<', 3]]]),
                    $run(['label', 'LIKE', 'al%']),
                    $run(['label', 'NOT LIKE', 'al%']),
                    $run(['AND', [['id', 'IN', [1, 2]], ['id', 'NOT IN', [2, 3]]]]),
                    $run(['label', '=', null]),
                    $run(['label', 'IS NOT NULL']),
                    $run(['OR', [['id', 'BETWEEN', [2, 3]], ['id', '>', 3]]]),
                    $run(['OR', [['id', 'NOT BETWEEN', [2, 3]], ['id', '=', 2]]]),
                    $run(['NOT', ['OR', [['id' => 2], ['id' => 4]]]]),
                ];
            },
        ],
        'Empty IN/NOT IN, explicit NULL, unsafe operators/operands/depth/parameter count' => [
            [0, 4, 1, 3, 8],
            static function (PDO $db, string $t): array {
                qhSeed($db, $t);
                $deep = ['id' => 1];
                for ($i = 0; $i < 25; ++$i) {
                    $deep = ['NOT', $deep];
                }
                $invalid = [
                    ['id', 'IN', [1, null]], ['id', 'NOT IN', [null]], ['id', '<', null],
                    ['id', 'BETWEEN', [1]], ['label', 'IS NULL', null], ['AND', []],
                    ['OR', [['id' => 1], 'bad']], $deep,
                ];
                foreach ($invalid as $where) {
                    qhExpectException(InvalidArgumentException::class, fn () => db_select($db, $t, $where));
                }
                qhExpectException(InvalidArgumentException::class, fn () => db_select(
                    $db,
                    $t,
                    ['id', 'IN', [1, 2]],
                    ['maxParameters' => 1],
                ));
                return [db_count($db, $t, ['id', 'IN', []]), db_count($db, $t, ['id', 'NOT IN', []]),
                    db_count($db, $t, ['label', 'IS NULL']), db_count($db, $t, ['label', '!=', null]), count($invalid)];
            },
        ],
        'Identifier/operator injection rejection and literal value preservation' => [
            [10, "literal' OR 'literal", 1],
            static function (PDO $db, string $t): array {
                $bad = 'bad;INVALID';
                $checks = [
                    fn () => db_select($db, $bad),
                    fn () => db_select($db, $t, [], ['columns' => [$bad]]),
                    fn () => db_select($db, [$t, $bad]),
                    fn () => db_select($db, $t, [], ['columns' => [['id', $bad]]]),
                    fn () => db_select($db, $t, ['id', $bad, 1]),
                    fn () => db_select($db, $t, [], ['joins' => [['INNER', $bad, ['id' => 1]]]]),
                    fn () => db_select($db, $t, [], ['orderBy' => [['id', $bad]]]),
                    fn () => db_select($db, $t, [], ['groupBy' => [$bad]]),
                    fn () => db_bulkCopy($db, $bad, [['id' => 2]]),
                    fn () => db_bulkCopy($db, $t, [['id' => 2]], ['columnMapping' => [$bad => 'id']]),
                ];
                foreach ($checks as $check) {
                    qhExpectException(InvalidArgumentException::class, $check);
                }
                $marker = "literal' OR 'literal";
                db_insert($db, $t, ['id' => 1, 'label' => $marker]);
                return [count($checks), db_select_one($db, $t, ['label' => $marker])['label'], db_count($db, $t)];
            },
        ],
        'Allowlist, mixed/invalid custom binding, generated parameter uniqueness' => [
            [6, 'updated', 9],
            static function (PDO $db, string $t): array {
                qhSeed($db, $t);
                $guards = [
                    fn () => db_select($db, $t, [], ['tableWhitelist' => ['other']]),
                    fn () => db_select($db, $t, [], ['columnWhitelist' => ['id']]),
                    fn () => db_select($db, $t, ['label' => 'alpha'], ['columns' => ['id'], 'columnWhitelist' => ['id']]),
                    fn () => db_query($db, 'SELECT ?', [0 => 1, 'p' => 1]),
                    fn () => db_query($db, 'SELECT :p', ['p' => 1, ':p' => 2]),
                    fn () => db_query($db, 'SELECT ?', [2 => 1]),
                ];
                foreach ($guards as $guard) {
                    qhExpectException(InvalidArgumentException::class, $guard);
                }
                $where = ['AND', [['id', 'IN', [1, 2]], ['category', 'BETWEEN', [2, 2]], ['label' => 'beta']]];
                qhSame(1, db_update($db, $t, ['label' => 'updated', 'category' => 9], $where));
                $row = db_select_one($db, $t, ['id' => 2], [
                    'columns' => ['label', 'category'], 'tableWhitelist' => [$t], 'columnWhitelist' => ['id', 'label', 'category'],
                ]);
                return [count($guards), $row['label'], (int) $row['category']];
            },
        ],
        'Mass-mutation guard with nested constants, empty groups, explicit opt-in' => [
            [5, 0, 2, 2, 0],
            static function (PDO $db, string $t): array {
                db_insert_batch($db, $t, [['id' => 1], ['id' => 2]]);
                $guards = [
                    fn () => db_delete($db, $t),
                    fn () => db_update($db, $t, ['category' => 10]),
                    fn () => db_delete($db, $t, ['id', 'NOT IN', []]),
                    fn () => db_delete($db, $t, ['OR', [['id' => 1], ['NOT', ['id', 'IN', []]]]]),
                    fn () => db_delete($db, $t, ['NOT', []]),
                ];
                foreach ($guards as $guard) {
                    qhExpectException(InvalidArgumentException::class, $guard);
                }
                $zero = db_delete($db, $t, ['AND', [['id' => 1], ['id', 'IN', []]]]);
                $initial = db_count($db, $t);
                $removed = db_delete($db, $t, ['NOT', ['id', 'IN', []]], ['allowMass' => true]);
                return [count($guards), $zero, $initial, $removed, db_count($db, $t)];
            },
        ],
        'Unknown identifier and invalid SQL fail in exception and silent PDO modes' => [
            [2, 2, true],
            static function (PDO $db, string $t): array {
                db_insert_batch($db, $t, [['id' => 1], ['id' => 2]]);
                $failed = 0;
                foreach ([PDO::ERRMODE_EXCEPTION, PDO::ERRMODE_SILENT] as $mode) {
                    $db->setAttribute(PDO::ATTR_ERRMODE, $mode);
                    qhExpectException(DbQueryException::class, fn () => db_delete($db, $t, ['unknown_column' => 'unknown_column']));
                    qhExpectException(DbQueryException::class, fn () => db_query($db, 'INVALID SQL'));
                    ++$failed;
                }
                return [$failed, db_count($db, $t), $db->getAttribute(PDO::ATTR_ERRMODE) === PDO::ERRMODE_SILENT];
            },
        ],
        'JOIN column/value, GROUP BY, HAVING, DISTINCT, LEFT and CROSS JOIN' => [
            [[2], [2, 1], 2, 4, 16],
            static function (PDO $db, string $t): array {
                qhSeed($db, $t);
                $base = [['INNER', [$t, 'r'], ['AND', [['l.id', '=', new DbColumn('r.id')], ['r.category', '=', 2]]]]];
                $join = db_select($db, [$t, 'l'], ['l.id', '<', 4], ['joins' => $base, 'columns' => [['l.id', 'id']]]);
                $aggregate = new DbRaw('COUNT(*)');
                $group = db_select($db, $t, [], [
                    'columns' => ['category', [$aggregate, 'total']], 'groupBy' => ['category'],
                    'having' => [$aggregate, '>=', 2], 'orderBy' => [['total', 'DESC'], ['category', 'DESC']],
                ]);
                $distinct = db_count($db, $t, [], ['distinct' => true, 'columns' => ['category']]);
                $left = db_count($db, [$t, 'l'], [], ['joins' => [
                    ['LEFT', [$t, 'r'], ['l.id', '=', new DbColumn('r.id')]],
                ]]);
                $cross = db_count($db, [$t, 'l'], [], ['joins' => [['CROSS', [$t, 'r']]]]);
                return [qhIds($join), array_map('intval', array_column($group, 'category')), $distinct, $left, $cross];
            },
        ],
        'Pagination DISTINCT and GROUP/HAVING, optional COUNT, bounds, offset and empties' => [
            [2, [2], false, true, 2, null, true, [3, 4], [3, 4], 0, [], 4],
            static function (PDO $db, string $t): array {
                qhSeed($db, $t);
                $distinct = db_paginate($db, $t, [], 2, 1, ['distinct' => true, 'columns' => ['category'], 'orderBy' => ['category']]);
                $amount = new DbRaw('COUNT(*)');
                $group = db_paginate($db, $t, [], 1, 1, [
                    'columns' => ['category', [$amount, 'total']], 'groupBy' => ['category'],
                    'having' => [$amount, '>', 1], 'orderBy' => ['category'],
                ]);
                $noTotal = db_paginate($db, $t, [], 1, 2, ['withTotal' => false, 'orderBy' => ['id']]);
                $empty = db_paginate($db, $t, ['id' => 99], 1, 2, ['orderBy' => ['id']]);
                $far = db_paginate($db, $t, [], 9, 2, ['orderBy' => ['id']]);
                $offset = db_select($db, $t, [], ['offset' => 2, 'orderBy' => ['id']]);
                $limited = db_select($db, $t, [], ['offset' => 2, 'limit' => 2, 'orderBy' => ['id']]);
                $checks = [
                    fn () => db_paginate($db, $t),
                    fn () => db_paginate($db, $t, [], 0),
                    fn () => db_paginate($db, $t, [], 1, 101),
                    fn () => db_paginate($db, $t, [], PHP_INT_MAX, 25),
                ];
                foreach ($checks as $check) {
                    qhExpectException(InvalidArgumentException::class, $check);
                }
                return [$distinct['totalRecords'], array_map('intval', array_column($distinct['data'], 'category')),
                    $distinct['hasNextPage'], $distinct['hasPreviousPage'], $group['totalPages'], $noTotal['totalRecords'],
                    $noTotal['hasNextPage'], qhIds($offset), qhIds($limited), $empty['totalPages'], $far['data'], count($checks)];
            },
        ],
        'Streaming is lazy, early cursor release and full iteration' => [
            [0, 1, 'closed', 4, 4],
            static function (PDO $db, string $t): array {
                qhSeed($db, $t);
                $events = [];
                $stream = db_stream($db, "SELECT id FROM $t ORDER BY id", [], [
                    'logger' => static function ($event) use (&$events): void {
                        $events[] = $event;
                    },
                ]);
                $before = count($events);
                foreach ($stream as $row) {
                    $first = (int) $row['id'];
                    break;
                }
                unset($stream);
                return [$before, $first, end($events)['status'],
                    iterator_count(db_stream($db, "SELECT id FROM $t")), db_count($db, $t)];
            },
        ],
        'Lossless strings, Unicode, NULL/default, binary and LOB streams' => [
            ['你好 é', 'default-value', null, '', '100000000000000000000.000100', '9223372036854775808', '00ff22', '00316f', 2],
            static function (PDO $db, string $t): array {
                $stream = fopen('php://temp', 'w+b');
                fwrite($stream, "\0" . '1o');
                rewind($stream);
                db_insert($db, $t, ['id' => 1, 'label' => '你好 é', 'amount' => '100000000000000000000.000100',
                    'payload' => new DbParam("\0\xff\x22", PDO::PARAM_LOB)]);
                db_insert($db, $t, ['id' => 2, 'amount' => '9223372036854775808', 'payload' => $stream]);
                fclose($stream);
                db_insert_batch($db, $t, [['id' => 3, 'label' => null], ['id' => 4, 'label' => '']]);
                qhExpectException(InvalidArgumentException::class, fn () => db_insert($db, $t, ['id' => 5, 'label' => []]));
                qhExpectException(InvalidArgumentException::class, fn () => db_insert($db, $t, ['id' => 5, 'label' => new DbParam(1, PDO::PARAM_STR)]));
                [$a, $b, $c, $d] = db_select($db, $t, [], ['orderBy' => ['id']]);
                return [$a['label'], $b['label'], $c['label'], $d['label'], $a['amount'], $b['amount'],
                    bin2hex(qhBinary($a['payload'])), bin2hex(qhBinary($b['payload'])), (int) $b['id']];
            },
        ],
        'Signed integers, booleans, float, date and DateTimeInterface bind' => [
            [-72, 1, 1.25, '2026-03-05', '2026-03-05 14:04:03.123456'],
            static function (PDO $db, string $t): array {
                db_insert_batch($db, $t, [
                    ['id' => 1, 'category' => -72, 'label' => '2026-03-05', 'amount' => 1.25],
                    ['id' => 2, 'category' => 0, 'label' => new DateTimeImmutable('2026-03-05 14:04:03.123456+07:00'), 'amount' => '0'],
                ]);
                $bool = match (qhDriver($db)) {
                    'pgsql' => 'CASE WHEN CAST(? AS BOOLEAN) THEN 1 ELSE 0 END',
                    default => 'CASE WHEN ? = 1 THEN 1 ELSE 0 END',
                };
                [$a, $b] = db_select($db, $t, [], ['orderBy' => ['id']]);
                return [(int) $a['category'], (int) db_scalar($db, 'SELECT ' . $bool, [true]),
                    (float) $a['amount'], $a['label'], $b['label']];
            },
        ],
        'Metadata logging excludes SQL, values, scalar data and exception text; logger failure is isolated' => [
            [true, true, true, 1],
            static function (PDO $db, string $t): array {
                $events = [];
                $options = ['slowMs' => 0, 'logger' => static function ($event) use (&$events): void {
                    $events[] = $event;
                    throw new RuntimeException('fixture observer failed');
                }];
                $secret = 'sensitive_fixture_42';
                $id = 9845182916;
                db_insert($db, $t, ['id' => 1, 'label' => $secret], $options);
                db_scalar($db, "SELECT $id", options: $options);
                $failure = qhExpectException(DbQueryException::class, fn () => db_execute($db, "INVALID $secret", [], $options));
                $encoded = json_encode($events, JSON_THROW_ON_ERROR);
                return [!str_contains($encoded, $secret) && !str_contains($encoded, (string) $id),
                    !str_contains($failure->getMessage(), $secret),
                    count($events) >= 5 && array_column($events, 'slow') === array_fill(0, count($events), true),
                    db_count($db, $t)];
            },
        ],
        'Commit, callback return, Throwable rollback and invalid query rollback' => [
            ['done', true, true, [1], false],
            static function (PDO $db, string $t): array {
                $value = db_transaction($db, static function (PDO $db) use ($t): string {
                    db_insert($db, $t, ['id' => 1]);
                    return 'done';
                });
                $original = new Error('fixture-error');
                $caught = qhExpectException(Error::class, fn () => db_transaction($db, function ($db) use ($t, $original) {
                    db_insert($db, $t, ['id' => 2]);
                    throw $original;
                }));
                $bad = qhExpectException(DbQueryException::class, fn () => db_transaction($db, function ($db) use ($t) {
                    db_insert($db, $t, ['id' => 3]);
                    db_execute($db, 'INVALID SQL');
                }));
                return [$value, $original === $caught, in_array($bad->stage, ['prepare', 'execute'], true),
                    qhIds(db_select($db, $t)), $db->inTransaction()];
            },
        ],
        'Nested transaction/savepoint and caller ownership' => [
            [[1, 2, 4], true, 0],
            static function (PDO $db, string $t): array {
                $db->beginTransaction();
                db_insert($db, $t, ['id' => 1]);
                db_transaction($db, function (PDO $db) use ($t): void {
                    db_insert($db, $t, ['id' => 2]);
                    qhExpectException(DomainException::class, fn () => db_transaction($db, static function ($db) use ($t) {
                        db_insert($db, $t, ['id' => 3]);
                        throw new DomainException('fixture savepoint');
                    }));
                    db_insert($db, $t, ['id' => 4]);
                });
                $ids = qhIds(db_select($db, $t, [], ['orderBy' => ['id']]));
                $active = $db->inTransaction();
                $db->rollBack();
                return [$ids, $active, db_count($db, $t)];
            },
        ],
        'Batch validates structure, adapts to parameter caps, rolls back prior chunks' => [
            [0, 5, 3, 5, 6],
            static function (PDO $db, string $t): array {
                $events = [];
                $options = ['batchSize' => 1000, 'maxParameters' => 4, 'logger' => static function ($event) use (&$events): void {
                    if ($event['stage'] === 'execute') {
                        $events[] = $event['batchSize'];
                    }
                }];
                $rows = [];
                for ($i = 1; $i <= 5; ++$i) {
                    $rows[] = $i % 2 === 0 ? ['id' => $i, 'category' => 3] : ['category' => 3, 'id' => $i];
                }
                $zero = db_insert_batch($db, $t, []);
                $five = db_insert_batch($db, $t, $rows, $options);
                qhExpectException(InvalidArgumentException::class, fn () => db_insert_batch(
                    $db,
                    $t,
                    [['id' => 6], ['category' => 7]],
                    ['batchSize' => 1],
                ));
                $rolledBack = db_count($db, $t);
                qhExpectException(DbQueryException::class, fn () => db_insert_batch(
                    $db,
                    $t,
                    [['id' => 6], ['id' => 1]],
                    ['batchSize' => 1, 'transactionMode' => 'BATCH'],
                ));
                return [$zero, $five, count($events), $rolledBack, db_count($db, $t)];
            },
        ],
        'Bulk array/generator/iterator; automatic mapping, reverse key order, PREPARED' => [
            ['BATCH', 2, 2, 'PREPARED', 3, 6, [1, 2, 3, 4, 5, 6]],
            static function (PDO $db, string $t): array {
                $batch = db_bulkCopy($db, $t, [
                    ['id' => 1, 'label' => 'one'],
                    ['label' => 'two', 'id' => 2],
                ]);
                $prepared = db_bulkCopy($db, $t, new ArrayIterator([['id' => 3], ['id' => 4], ['id' => 5]]), [
                    'strategy' => 'PREPARED',
                ]);
                db_bulkCopy($db, $t, (static function (): Generator {
                    yield ['id' => 6];
                })());
                $empty = db_bulkCopy($db, $t, []);
                qhSame(0, $empty['rowsCommitted']);
                return [$batch['strategyUsed'], $batch['rowsRead'], $batch['rowsExecuted'], $prepared['strategyUsed'],
                    $prepared['rowsCommitted'], db_count($db, $t), qhIds(db_select($db, $t, [], ['orderBy' => ['id']]))];
            },
        ],
        'Bulk mapping validation, inconsistent records, invalid type and maxRecords' => [
            [2, 4, 0],
            static function (PDO $db, string $t): array {
                qhExpectException(InvalidArgumentException::class, fn () => db_bulkCopy($db, $t, [['x' => 1]], [
                    'columnMapping' => ['id' => 'x', 'ID' => 'x'],
                ]));
                qhExpectException(InvalidArgumentException::class, fn () => db_bulkCopy($db, $t, [], ['autoMap' => false]));
                $failures = [
                    fn () => db_bulkCopy($db, $t, [['wrong' => 1]], ['columnMapping' => ['id' => 'missing']]),
                    fn () => db_bulkCopy($db, $t, [['id' => 1], ['id' => 2, 'category' => 9]], ['batchSize' => 1]),
                    fn () => db_bulkCopy($db, $t, [['id' => new stdClass()]]),
                    fn () => db_bulkCopy($db, $t, qhSequence(5), ['maxRecords' => 2, 'batchSize' => 1]),
                ];
                foreach ($failures as $failure) {
                    $caught = qhExpectException(DbBulkCopyException::class, $failure);
                    qhSame('rolledBack', $caught->result['transactionOutcome']);
                }
                return [2, count($failures), db_count($db, $t)];
            },
        ],
        'Bulk CSV generator, renamed mapping, transform, bounded batches and progress' => [
            [5, 3, [2, 4, 5], [0, 0, 0], 5, 'N2'],
            static function (PDO $db, string $t): array {
                $csv = fopen('php://temp', 'w+b');
                fwrite($csv, "1,N1\n2,N2\n3,N3\n4,N4\n5,N5\n");
                rewind($csv);
                $source = (static function () use ($csv): Generator {
                    while (($row = fgetcsv($csv, 0, ',', '"', '')) !== false) {
                        yield ['n' => $row[1], 'external' => (int) $row[0]];
                    }
                })();
                $read = $committed = [];
                try {
                    $result = db_bulkCopy($db, $t, $source, [
                        'columnMapping' => ['id' => 'external', 'label' => 'n'],
                        'batchSize' => 1000, 'maxParameters' => 4, 'totalRows' => 5,
                        'transform' => static fn ($row) => $row + ['ignored' => true],
                        'onProgress' => static function ($info) use (&$read, &$committed): void {
                            $read[] = $info['rowsRead'];
                            $committed[] = $info['rowsCommitted'];
                        },
                    ]);
                } finally {
                    fclose($csv);
                }
                return [$result['rowsRead'], $result['batchesProcessed'], $read, $committed,
                    $result['rowsCommitted'], db_select_one($db, $t, ['id' => 2])['label']];
            },
        ],
        'Bulk progress callback failure and cancellation boundaries ALL/BATCH/NONE' => [
            ['rolledBack', 'cancelled', 0, 'cancelled', 2, 'cancelled', null, 4],
            static function (PDO $db, string $t): array {
                $failed = qhExpectException(DbBulkCopyException::class, fn () => db_bulkCopy($db, $t, qhSequence(5), [
                    'batchSize' => 2, 'onProgress' => static fn () => throw new LogicException('fixture callback'),
                ]));
                $options = ['batchSize' => 2, 'cancel' => static fn ($progress) => $progress['rowsRead'] === 2];
                $all = db_bulkCopy($db, $t, qhSequence(5), $options);
                $batch = db_bulkCopy($db, $t, qhSequence(5), $options + ['transactionMode' => 'BATCH']);
                $none = db_bulkCopy($db, $t, [['id' => 11], ['id' => 12], ['id' => 13]], $options + ['transactionMode' => 'NONE']);
                return [$failed->result['transactionOutcome'], $all['status'], $all['rowsCommitted'],
                    $batch['status'], $batch['rowsCommitted'], $none['status'], $none['rowsCommitted'], db_count($db, $t)];
            },
        ],
        'Bulk constraint failure, atomic rollback, partial completion and continue on error' => [
            ['failed', 0, 'partiallyCompleted', 1, null, 'partiallyCompleted', 2, 1, [1, 3, 4]],
            static function (PDO $db, string $t): array {
                $all = qhExpectException(DbBulkCopyException::class, fn () => db_bulkCopy($db, $t, [['id' => 1], ['id' => 1]], ['batchSize' => 1]));
                $batch = qhExpectException(DbBulkCopyException::class, fn () => db_bulkCopy($db, $t, [['id' => 1], ['id' => 1]], [
                    'batchSize' => 1, 'transactionMode' => 'BATCH',
                ]));
                $continued = db_bulkCopy($db, $t, [['id' => 3], ['id' => 1], ['id' => 4]], [
                    'batchSize' => 1, 'transactionMode' => 'BATCH', 'continueOnError' => true,
                ]);
                return [$all->result['status'], $all->result['rowsCommitted'], $batch->result['status'],
                    $batch->result['rowsCommitted'], $batch->result['rowsFailed'], $continued['status'],
                    $continued['rowsCommitted'], $continued['failedBatches'], qhIds(db_select($db, $t, [], ['orderBy' => ['id']]))];
            },
        ],
        'Bulk caller transaction, savepoint rollback, NONE pending and independent BATCH rejection' => [
            ['pendingCallerCommit', null, 'rolledBackToSavepoint', 'pendingCallerCommit', 2, 0],
            static function (PDO $db, string $t): array {
                $db->beginTransaction();
                $result = db_bulkCopy($db, $t, [['id' => 1]]);
                $failed = qhExpectException(DbBulkCopyException::class, fn () => db_bulkCopy(
                    $db,
                    $t,
                    [['id' => 2], ['id' => 1]],
                    ['batchSize' => 1],
                ));
                qhExpectException(InvalidArgumentException::class, fn () => db_bulkCopy($db, $t, [], ['transactionMode' => 'BATCH']));
                $none = db_bulkCopy($db, $t, [['id' => 3]], ['transactionMode' => 'NONE']);
                $count = db_count($db, $t);
                $db->rollBack();
                return [$result['transactionOutcome'], $result['rowsCommitted'], $failed->result['transactionOutcome'],
                    $none['transactionOutcome'], $count, db_count($db, $t)];
            },
        ],
        'Large single-pass transfer and verified count/sum' => [
            [20000, 20000, 200010000, true],
            static function (PDO $db, string $t): array {
                memory_reset_peak_usage();
                $start = memory_get_usage();
                $result = db_bulkCopy($db, $t, qhSequence(20000), ['batchSize' => 137]);
                $memoryBound = memory_get_peak_usage() - $start < 8 * 1024 * 1024;
                return [$result['rowsCommitted'], db_count($db, $t), (int) db_scalar($db, "SELECT SUM(id) FROM $t"), $memoryBound];
            },
        ],
    ];
}
