<?php

declare(strict_types=1);

$source = dirname(__DIR__);
foreach (['QueryHelper.php', 'Utilities/DateHelper.php', 'Utilities/NumberHelper.php', 'Utilities/StringHelper.php',
    'Utilities/ValidationHelper.php', 'EnvHelper/EnvHelper.php', 'SessionHelper/SessionHelper.php',
    'ComponentHelper/ComponentHelper.php', 'CsvHelper/CsvHelper.php', 'PdfHelper/PdfHelper.php', 'LogHelper/LogHelper.php'] as $file) {
    require_once $source . '/' . $file;
}

function auditReject(callable $action, string $class = InvalidArgumentException::class): bool
{
    try {
        $action();
    } catch (Throwable $error) {
        return $error instanceof $class;
    }
    return false;
}

final class AuditShortWriter
{
    public mixed $context;
    public static string $written = '';

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        self::$written = '';
        return true;
    }

    public function stream_write(string $data): int
    {
        $amount = min(strlen($data), 4 - strlen(self::$written));
        self::$written .= substr($data, 0, $amount);
        return $amount;
    }
}

$scratch = sys_get_temp_dir() . '/issue1-' . bin2hex(random_bytes(8));
if (!mkdir($scratch, 0700)) {
    throw new RuntimeException('Cannot create temporary test directory.');
}
$results = [];
$test = static function (string $id, string $helper, string $scenario, mixed $expected, ?callable $action) use (&$results): void {
    try {
        $actual = $action === null ? null : $action();
        $status = $action === null ? 'NOT TESTED' : ($actual === $expected ? 'PASS' : 'FAIL');
    } catch (Throwable $error) {
        $actual = $error::class . ': ' . $error->getMessage();
        $status = 'FAIL';
    }
    $results[] = compact('id', 'helper', 'scenario', 'status', 'expected', 'actual');
};

try {
    $test('Q-01', 'QueryHelper', 'Value marker round trip, identifier rejection, page boundary and cursor close', [true, true, [3], 3],
        in_array('sqlite', PDO::getAvailableDrivers(), true) ? static function (): array {
            $db = new PDO('sqlite::memory:');
            $db->exec('CREATE TABLE a (id INTEGER PRIMARY KEY, marker TEXT)');
            $value = "fixture'quote";
            db_insert_batch($db, 'a', [['id'=>1,'marker'=>$value],['id'=>2,'marker'=>'X'],['id'=>3,'marker'=>'Y']]);
            $page = db_paginate($db, 'a', [], 2, 2, ['orderBy'=>['id']]);
            $stream = db_stream($db, 'SELECT id FROM a ORDER BY id');
            $stream->current();
            unset($stream);
            return [db_select_one($db, 'a', ['marker'=>$value])['marker'] === $value,
                auditReject(fn () => db_select($db, "a\x00")), array_column($page['data'], 'id'), db_count($db, 'a')];
        } : null);
    $test('Q-02', 'QueryHelper', 'Replacement scope left owned by callback and bulk rollback reconciles', [true, 'rolledBack', 1, 0, 1],
        in_array('sqlite', PDO::getAvailableDrivers(), true) ? static function (): array {
            $db = new PDO('sqlite::memory:');
            $db->exec('CREATE TABLE a (id INTEGER PRIMARY KEY)');
            $replaced = auditReject(static function () use ($db): void {
                db_transaction($db, static function (PDO $connection): void {
                    $connection->commit();
                    $connection->beginTransaction();
                    db_insert($connection, 'a', ['id'=>7]);
                });
            }, DbTransactionException::class) && $db->inTransaction();
            $db->rollBack();
            db_insert($db, 'a', ['id'=>1]);
            try {
                db_bulkCopy($db, 'a', [['id'=>2],['id'=>1]], ['batchSize'=>1]);
            } catch (DbBulkCopyException $error) {
                $result = $error->result;
                return [$replaced, $result['transactionOutcome'], $result['rowsRolledBack'],
                    $result['rowsCommitted'], db_count($db, 'a')];
            }
            return [$replaced];
        } : null);
    $test('Q-03', 'QueryHelper', 'MySQL non-strict warning rolls back when explicitly atomic', [true, 0, false],
        getenv('QH_TEST_MYSQL_DSN') && in_array('mysql', PDO::getAvailableDrivers(), true) ? static function (): array {
            $db = new PDO(getenv('QH_TEST_MYSQL_DSN'), getenv('QH_TEST_MYSQL_USER'), getenv('QH_TEST_MYSQL_PASSWORD'),
                [PDO::ATTR_EMULATE_PREPARES=>false]);
            $db->exec("SET SESSION sql_mode = ''");
            $db->exec('CREATE TEMPORARY TABLE a (name VARCHAR(2)) ENGINE=InnoDB');
            return [auditReject(fn () => db_insert($db, 'a', ['name'=>'fixture'], ['atomicWarnings'=>true]), DbWarningException::class),
                db_count($db, 'a'), $db->inTransaction()];
        } : null);

    $test('D-01', 'DateHelper', 'Gregorian century and year rollover', [false, true, '2027-01-01', '2024-02-29'],
        static fn () => [DateHelper::isValid('1900-02-29'), DateHelper::isValid('2000-02-29'),
            DateHelper::addDays('2026-12-31', 1)->format('Y-m-d'), DateHelper::addMonths('2024-03-31', -1)->format('Y-m-d')]);
    $test('D-02', 'DateHelper', 'Offset conversion and DST calendar difference', ['2026-12-09', 'Asia/Jakarta', 1],
        static function (): array {
            $date = DateHelper::parse(new DateTimeImmutable('2026-12-08T18:00:00+00:00'), new DateTimeZone('Asia/Jakarta'));
            return [$date->format('Y-m-d'), $date->getTimezone()->getName(), DateHelper::daysBetween(
                new DateTimeImmutable('2026-03-08 00:00 America/New_York'), new DateTimeImmutable('2026-03-09 00:00 America/New_York'),
            )];
        });
    $test('N-01', 'NumberHelper', 'Exact large decimal, negative half and float rejection', ['1000000000000000000.0000', '-1.01', true],
        static fn () => [NumberHelper::add('999999999999999999.9999', '0.0001'), NumberHelper::round('-1.005', 2),
            auditReject(fn () => NumberHelper::add(0.1, '0.2'))]);
    $test('N-02', 'NumberHelper', 'large carry, grouping and oversized operand', [true, '-12.345.678,01', true],
        static fn () => [NumberHelper::add(str_repeat('9', 200), '1') === '1' . str_repeat('0', 200),
            NumberHelper::format('-12345678.010', 2), auditReject(fn () => NumberHelper::normalize(str_repeat('9', 257)))]);
    $test('S-01', 'StringHelper', 'UTF-8 codepoints, masking, escaping and invalid encoding', [3, 'A**', '&lt;b&gt;&amp;', true],
        static fn () => [StringHelper::length('Aé中'), StringHelper::mask('Aé中', 1, 0),
            StringHelper::escapeHtml('<b>&'), auditReject(fn () => StringHelper::length("\xff"))]);
    $test('S-02', 'StringHelper', 'Unicode distance and similarity symmetry', [1, true, 100.0],
        static fn () => [StringHelper::distance('café', 'cafe'),
            StringHelper::similarity('café', 'cafe') === StringHelper::similarity('cafe', 'café'),
            StringHelper::similarity('中文', '中文')]);
    $test('V-01', 'ValidationHelper', 'Strict int type, decimal scale and field errors', [false, true, false, ['age'=>['integer'], 'name'=>['required']]],
        static fn () => [ValidationHelper::integer(true), ValidationHelper::decimal('001.20', 2), ValidationHelper::decimal('001.201', 2),
            ValidationHelper::validate(['age'=>1.2], ['age'=>['integer'],'name'=>['required']])]);
    $test('V-02', 'ValidationHelper', 'Unknown rule and invalid UTF-8 and mixed date separator', [true, false, false],
        static fn () => [auditReject(fn () => ValidationHelper::validate([], ['x'=>['unknown']])),
            ValidationHelper::length("\xc3("), ValidationHelper::date('31/12-2024')]);

    $test('E-01', 'EnvHelper', 'Explicit CRLF and BOM, parser excludes process env and debug values', [true,true,true,true],
        static function () use ($scratch): array {
            $file = $scratch . '/synthetic.env';
            $before = getenv('ISSUE1_SYNTHETIC');
            putenv('ISSUE1_SYNTHETIC=outer-fixture');
            try {
                file_put_contents($file, "\xef\xbb\xbf" . implode("\r\n", ['ISSUE1_SYNTHETIC=inner-fixture', 'TEXT="日本語"', 'EMPTY=']));
                $cfg = EnvHelper::load($file);
                ob_start();
                var_dump($cfg);
                $debug = ob_get_clean();
                return [$cfg->required('ISSUE1_SYNTHETIC') === 'inner-fixture', getenv('ISSUE1_SYNTHETIC') === 'outer-fixture',
                    !str_contains($debug, 'inner-fixture'), $cfg->required('TEXT') === '日本語'];
            } finally {
                putenv($before === false ? 'ISSUE1_SYNTHETIC' : 'ISSUE1_SYNTHETIC=' . $before);
            }
        });
    $test('E-02', 'EnvHelper', 'Duplicate key, malformed CRLF, oversized file and wrapper rejection', [true,true,true,true],
        static function () use ($scratch): array {
            $file = $scratch . '/invalid.env';
            file_put_contents($file, "X=fixture\nX=duplicate\n");
            $dup = auditReject(fn () => EnvHelper::load($file));
            file_put_contents($file, "X=fixture\r\r\n");
            $cr = auditReject(fn () => EnvHelper::load($file));
            file_put_contents($file, str_repeat('x', 65537));
            return [$dup, $cr, auditReject(fn () => EnvHelper::load($file), RuntimeException::class),
                auditReject(fn () => EnvHelper::load('php://memory'))];
        });
    $test('SE-01', 'SessionHelper', 'Absolute expiry with recent activity and stale identity removed', [true,false],
        static function () use ($scratch): array {
            ini_set('session.save_path', $scratch);
            SessionHelper::start(idleTimeout:60, absoluteTimeout:120, secure:false, name:'ISSUE1SESSION');
            SessionHelper::set('user_id', 7);
            $before = SessionHelper::isAuthenticated();
            $_SESSION['__php_helper_session']['last'] = time();
            $_SESSION['__php_helper_session']['created'] = time() - 121;
            SessionHelper::close();
            $started = SessionHelper::start(idleTimeout:60, absoluteTimeout:120, secure:false, name:'ISSUE1SESSION');
            $after = $started || SessionHelper::isActive();
            if (SessionHelper::isActive()) {
                SessionHelper::destroy();
            }
            return [$before, $after];
        });
    $test('SE-02', 'SessionHelper', 'Invalid session cookie arguments rejected', [true, true],
        static fn () => [auditReject(fn () => SessionHelper::start(sameSite:'invalid')),
            auditReject(fn () => SessionHelper::start(secure:false, sameSite:'None'))]);
    $test('CO-01', 'ComponentHelper', 'Escaped markup and leading zero render correctly', [true,true,true],
        static function (): array {
            $html = ComponentHelper::dropdown('audit', '<audit-note>', [['value'=>'001','label'=>'<audit-note>']], '001');
            return [str_contains($html, '&lt;audit-note&gt;'), !str_contains($html, '<audit-note>'), str_contains($html, 'value="001"')];
        });
    $test('CO-02', 'ComponentHelper', 'Duplicate choices and invalid leap date are rejected', [true,true],
        static fn () => [auditReject(fn () => ComponentHelper::dropdown('audit', 'Audit', [
            ['value'=>'001','label'=>'One'],['value'=>'001','label'=>'Two'],
        ])), auditReject(fn () => ComponentHelper::datePicker('date','Date','2025-02-29'))]);

    $test('C-01', 'CsvHelper', 'BOM and exact CSV strings including quotes and embedded newline', [true,true],
        static function () use ($scratch): array {
            $file = $scratch . '/round.csv';
            $row = ['id'=>'001','amount'=>'9999999999999999.0100','note'=>"Line 1\n\"Line 2\""];
            CsvHelper::save($file, [$row], ['id'=>'id','amount'=>'amount','note'=>'note'], bom:true);
            return [str_starts_with(file_get_contents($file), "\xef\xbb\xbf"), CsvHelper::read($file) === [$row]];
        });
    $test('C-02', 'CsvHelper', 'Width/header checks, formula prefix and failed save leaves no file', [true,true,true,true],
        static function () use ($scratch): array {
            $file = $scratch . '/bad.csv';
            file_put_contents($file, "first,first\r\nvalue,another\r\n");
            $header = !CsvHelper::validate($file)['valid'];
            file_put_contents($file, "first,second\r\nvalue\r\n");
            $width = !CsvHelper::validate($file)['valid'];
            $formula = str_contains(CsvHelper::generate([['a'=>'+1']], ['a'=>'value']), "'+1");
            $invalid = $scratch . '/partial.csv';
            $failed = auditReject(fn () => CsvHelper::save($invalid, [['a'=>1], []], ['a'=>'value']));
            return [$header,$width,$formula,$failed && !file_exists($invalid)];
        });
    $test('C-03', 'CsvHelper', 'A caller stream short write must fail without reporting the row complete', [true, 4],
        static function (): array {
            stream_wrapper_register('auditshort', AuditShortWriter::class);
            $stream = fopen('auditshort://fixture', 'wb');
            try {
                $rejected = auditReject(fn () => CsvHelper::export($stream, [['x'=>'longer than four bytes']], ['x'=>'x'], header:false), RuntimeException::class);
                return [$rejected, strlen(AuditShortWriter::$written)];
            } finally {
                fclose($stream);
                stream_wrapper_unregister('auditshort');
            }
        });
    $test('C-04', 'CsvHelper', 'Unclosed quote in the last row under structural validation', false,
        static function () use ($scratch): bool {
            $file = $scratch . '/quotes.csv';
            file_put_contents($file, "name,amount\r\nalice,\"fixture");
            return CsvHelper::validate($file)['valid'];
        });
    $test('P-01', 'PdfHelper', 'Finalization, exact byte save, non-overwrite, image and encoding validation', [true,true,true,true,true],
        static function () use ($scratch): array {
            $file = $scratch . '/report.pdf';
            $pdf = PdfHelper::create()->addHeader('Audit')->addFooter('Fixture')->addTable(['ID','Value'], [[1,'café']]);
            $invalidImage = auditReject(fn () => $pdf->addImage($scratch . '/missing.png'));
            $invalidEncoding = auditReject(fn () => $pdf->addText('日本語'));
            $contents = $pdf->generate();
            return [$invalidImage, $invalidEncoding, $pdf->save($file) === strlen($contents),
                auditReject(fn () => $pdf->save($file), RuntimeException::class), auditReject(fn () => $pdf->addText('late'), LogicException::class)];
        });
    $test('L-01', 'LogHelper', 'OS newline, input redaction, line isolation and non-file destination', [true,true,true,true],
        static function () use ($scratch): array {
            $file = $scratch . '/synthetic.php';
            file_put_contents($file, '<?php');
            $logger = LogHelper::register($scratch, redact: static fn (string $value) => str_replace('fixture-sensitive', '[redacted]', $value));
            $log = $scratch . '/error.log';
            $written = $logger->error("fixture-sensitive\nsecond", $file, 1);
            $contents = file_get_contents($log);
            unlink($log);
            mkdir($log);
            try {
                $blocked = !$logger->error('blocked fixture', $file, 1);
            } finally {
                rmdir($log);
                restore_error_handler();
            }
            return [$written, str_ends_with($contents, PHP_EOL),
                str_contains($contents, '[redacted]\\x0Asecond') && !str_contains($contents, 'fixture-sensitive'), $blocked];
        });
} finally {
    foreach (glob($scratch . '/*') ?: [] as $file) {
        unlink($file);
    }
    rmdir($scratch);
}

foreach ($results as $record) {
    echo json_encode($record + ['php'=>PHP_VERSION], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), PHP_EOL;
}
exit(in_array('FAIL', array_column($results, 'status'), true) ? 1 : 0);
