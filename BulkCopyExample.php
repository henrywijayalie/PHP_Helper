<?php

declare(strict_types=1);

require_once __DIR__ . '/QueryHelper.php';

$settings = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
$source = new PDO('sqlite::memory:', options: $settings);
$pgDsn = getenv('QH_TEST_PGSQL_DSN');
$destination = $pgDsn && str_starts_with($pgDsn, 'pgsql:')
    ? new PDO($pgDsn, getenv('QH_TEST_PGSQL_USER') ?: null, getenv('QH_TEST_PGSQL_PASSWORD') ?: null, $settings)
    : new PDO('sqlite::memory:', options: $settings);

db_execute($source, 'CREATE TABLE input_customers (id INT PRIMARY KEY, display_name VARCHAR(80), balance_text VARCHAR(40))');
db_execute($destination, 'CREATE TEMPORARY TABLE customers_archive
    (customer_id INT PRIMARY KEY, customer_name VARCHAR(80), customer_balance VARCHAR(40))');

$csv = fopen('php://temp', 'w+b');
fwrite($csv, "1,Henry,1000000000000.0100\n2,王小明,0.0000\n");
rewind($csv);
$records = (static function () use ($csv): Generator {
    while (($values = fgetcsv($csv, 0, ',', '"', '')) !== false) {
        yield ['id' => (int) $values[0], 'display_name' => $values[1], 'balance_text' => $values[2]];
    }
})();
try {
    $ingested = db_bulkCopy($source, 'input_customers', $records);
} finally {
    fclose($csv);
}

$statement = db_query($source, 'SELECT id, display_name, balance_text FROM input_customers ORDER BY id');
$events = [];
$result = db_bulkCopy($destination, 'customers_archive', $statement, [
    'columnMapping' => ['customer_id' => 'id', 'customer_name' => 'display_name', 'customer_balance' => 'balance_text'],
    'batchSize' => 1,
    'totalRows' => $ingested['rowsRead'],
    'transactionMode' => 'ALL',
    'onProgress' => static function (array $progress) use (&$events): void {
        $events[] = [$progress['rowsRead'], $progress['rowsExecuted'], $progress['rowsCommitted']];
    },
    'cancel' => static fn (array $progress): bool => $progress['rowsRead'] > 10000,
]);

$copied = db_select($destination, 'customers_archive', [], ['orderBy' => ['customer_id']]);
if (count($copied) !== 2 || $copied[0]['customer_balance'] !== '1000000000000.0100'
    || $copied[1]['customer_name'] !== '王小明'
) {
    throw new LogicException('Bulk copy fixture verification failed.');
}
$cancelled = db_bulkCopy($destination, 'customers_archive', (static function (): Generator {
    yield ['customer_id' => 9, 'customer_name' => 'Unused', 'customer_balance' => '0.00'];
})(), ['cancel' => static fn (array $progress): bool => $progress['rowsRead'] === 0]);
if ($cancelled['status'] !== 'cancelled' || $cancelled['rowsAttempted'] !== 0) {
    throw new LogicException('Pre-read cancellation verification failed.');
}
echo json_encode([
    'drivers' => [$source->getAttribute(PDO::ATTR_DRIVER_NAME), $destination->getAttribute(PDO::ATTR_DRIVER_NAME)],
    'result' => $result,
    'progressReadExecutedCommitted' => $events,
    'verifiedRows' => $copied,
    'preReadCancellation' => $cancelled['status'],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
