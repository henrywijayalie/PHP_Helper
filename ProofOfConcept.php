<?php

declare(strict_types=1);

require_once __DIR__ . '/QueryHelper.php';

function pocVerify(bool $condition, string $check): void
{
    if (!$condition) {
        throw new LogicException('Verification failed: ' . $check);
    }
}

function pocTransfer(PDO $db, int $from, int $to, int $amount, int $transferId): void
{
    if ($amount <= 0 || $from === $to) {
        throw new InvalidArgumentException('A transfer requires different accounts and a positive amount.');
    }
    db_transaction($db, static function (PDO $db) use ($from, $to, $amount, $transferId): void {
        $debited = db_execute($db, '
            UPDATE Accounts SET balance_minor = balance_minor - :debit
            WHERE id = :account AND balance_minor >= :minimum
        ', ['debit' => $amount, 'account' => $from, 'minimum' => $amount]);
        if ($debited !== 1) {
            throw new DomainException('Debit account unavailable or has insufficient balance.');
        }
        $credited = db_execute($db, '
            UPDATE Accounts SET balance_minor = balance_minor + :credit
            WHERE id = :account AND balance_minor <= :ceiling
        ', ['credit' => $amount, 'account' => $to, 'ceiling' => PHP_INT_MAX - $amount]);
        if ($credited !== 1) {
            throw new DomainException('Credit account unavailable or balance limit exceeded.');
        }
        db_insert($db, 'TransferReferences', ['id' => $transferId]);
        db_insert_batch($db, 'Transactions', [
            ['transfer_id' => $transferId, 'account_id' => $from, 'amount_minor' => -$amount],
            ['transfer_id' => $transferId, 'account_id' => $to, 'amount_minor' => $amount],
        ]);
    });
}

function pocArchive(PDO $source, PDO $destination): array
{
    $statement = db_query($source, 'SELECT id, transfer_id, account_id, amount_minor FROM Transactions ORDER BY id');
    return db_bulkCopy($destination, 'TransactionArchive', $statement, [
        'columnMapping' => ['entry_id' => 'id', 'transfer_ref' => 'transfer_id', 'account_ref' => 'account_id', 'value_minor' => 'amount_minor'],
        'batchSize' => 2,
    ]);
}

function pocContendedDebit(): bool
{
    $path = tempnam(sys_get_temp_dir(), 'qh_poc_');
    if ($path === false) {
        throw new RuntimeException('Could not create the isolated concurrency fixture.');
    }
    $writer = $contender = null;
    try {
        $writer = new PDO('sqlite:' . $path);
        $contender = new PDO('sqlite:' . $path);
        $contender->exec('PRAGMA busy_timeout = 0');
        db_execute($writer, 'CREATE TABLE wallet (id INTEGER PRIMARY KEY, balance_minor INTEGER NOT NULL)');
        db_insert($writer, 'wallet', ['id' => 1, 'balance_minor' => 100]);
        $busy = false;
        db_transaction($writer, static function (PDO $writer) use ($contender, &$busy): void {
            pocVerify(db_execute($writer, 'UPDATE wallet SET balance_minor = balance_minor - ? WHERE id = ?', [80, 1]) === 1, 'first debit');
            try {
                db_transaction($contender, static fn (PDO $second) => db_execute(
                    $second,
                    'UPDATE wallet SET balance_minor = balance_minor - ? WHERE id = ? AND balance_minor >= ?',
                    [80, 1, 80],
                ));
            } catch (DbQueryException $error) {
                $driverError = $error->getPrevious();
                $busy = $driverError instanceof PDOException && (int) ($driverError->errorInfo[1] ?? 0) === 5;
            }
            pocVerify($busy && !$contender->inTransaction(), 'contended writer cleanup');
        });
        $after = db_transaction($contender, static fn (PDO $second) => db_execute(
            $second,
            'UPDATE wallet SET balance_minor = balance_minor - ? WHERE id = ? AND balance_minor >= ?',
            [80, 1, 80],
        ));
        return $busy && $after === 0 && (int) db_scalar($writer, 'SELECT balance_minor FROM wallet') === 20;
    } finally {
        $contender = $writer = null;
        unlink($path);
    }
}

$settings = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
$db = new PDO('sqlite::memory:', options: $settings);
$archive = new PDO('sqlite::memory:', options: $settings);
$db->exec('PRAGMA foreign_keys = ON');
db_execute($db, 'CREATE TABLE Customers (id INTEGER PRIMARY KEY, name TEXT NOT NULL UNIQUE)');
db_execute($db, 'CREATE TABLE Accounts (
    id INTEGER PRIMARY KEY,
    customer_id INTEGER NOT NULL REFERENCES Customers(id),
    balance_minor INTEGER NOT NULL CHECK (balance_minor >= 0 AND typeof(balance_minor) = \'integer\')
)');
db_execute($db, 'CREATE TABLE TransferReferences (id INTEGER PRIMARY KEY)');
db_execute($db, 'CREATE TABLE Transactions (
    id INTEGER PRIMARY KEY,
    transfer_id INTEGER NOT NULL REFERENCES TransferReferences(id),
    account_id INTEGER NOT NULL REFERENCES Accounts(id),
    amount_minor INTEGER NOT NULL CHECK (amount_minor <> 0),
    UNIQUE (transfer_id, account_id)
)');
$archiveDdl = 'CREATE TABLE TransactionArchive (
    entry_id INTEGER PRIMARY KEY, transfer_ref INTEGER NOT NULL, account_ref INTEGER NOT NULL, value_minor BIGINT NOT NULL
)';
db_execute($db, $archiveDdl);
db_execute($archive, $archiveDdl);

$name = 'Henry';
db_insert($db, 'Customers', ['id' => 1, 'name' => $name]);
db_insert($db, 'Customers', ['id' => 2, 'name' => 'Nadia']);
db_insert_batch($db, 'Accounts', [
    ['id' => 1, 'customer_id' => 1, 'balance_minor' => 50000],
    ['id' => 2, 'customer_id' => 2, 'balance_minor' => 10000],
]);
$account = db_select_one($db, 'Accounts', ['customer_id' => 1]);
pocVerify((int) $account['balance_minor'] === 50000, 'account lookup by customer');
pocTransfer($db, 1, 2, 12550, 1001);
$balanceBeforeFailure = db_select($db, 'Accounts', [], ['orderBy' => ['id']]);
$failed = false;
db_transaction($db, static function (PDO $db) use (&$failed): void {
    try {
        pocTransfer($db, 1, 99, 200, 1002);
    } catch (DomainException) {
        $failed = true;
    }
    pocVerify($db->inTransaction(), 'caller scope remains active after nested rollback');
});
pocVerify($failed && db_select($db, 'Accounts', [], ['orderBy' => ['id']]) === $balanceBeforeFailure, 'rollback after debit');
pocVerify(db_count($db, 'Transactions') === 2 && !$db->inTransaction(), 'rollback left no history or active transaction');

$insufficient = false;
try {
    pocTransfer($db, 1, 2, 100000, 1003);
} catch (DomainException) {
    $insufficient = true;
}
$duplicate = false;
try {
    pocTransfer($db, 1, 2, 200, 1001);
} catch (DbQueryException $error) {
    $duplicate = str_starts_with($error->sqlState ?? '', '23');
}
pocVerify($insufficient && $duplicate && db_count($db, 'Transactions') === 2, 'insufficient balance and duplicate reference');
pocVerify(db_select($db, 'Accounts', [], ['orderBy' => ['id']]) === $balanceBeforeFailure, 'rejected debit reconciliation');
pocVerify((int) db_scalar($db, 'SELECT SUM(balance_minor) FROM Accounts') === 60000, 'ledger conservation');

$decimal = '9007199254740993123456789.000100';
db_execute($db, 'CREATE TABLE PrecisionFixture (amount_text TEXT NOT NULL)');
db_insert($db, 'PrecisionFixture', ['amount_text' => new DbParam($decimal, PDO::PARAM_STR)]);
pocVerify(db_scalar($db, 'SELECT amount_text FROM PrecisionFixture') === $decimal, 'exact decimal text');

// Import an already settled pair of historical entries without posting account balances a second time.
db_transaction($db, static function (PDO $db): void {
    db_insert($db, 'TransferReferences', ['id' => 901]);
    db_insert_batch($db, 'Transactions', [
        ['transfer_id' => 901, 'account_id' => 1, 'amount_minor' => -100],
        ['transfer_id' => 901, 'account_id' => 2, 'amount_minor' => 100],
    ]);
});
$history = db_paginate($db, 'Transactions', ['account_id' => 1], 1, 1, ['orderBy' => [['id', 'DESC']]]);
$streamed = 0;
foreach (db_stream($db, 'SELECT id FROM Transactions ORDER BY id') as $entry) {
    ++$streamed;
}
pocVerify($history['totalRecords'] === 2 && $history['hasNextPage'] && $streamed === 4, 'pagination and streaming');

$ledger = db_select($db, 'Transactions', [], [
    'columns' => [['id', 'entry_id'], ['transfer_id', 'transfer_ref'], ['account_id', 'account_ref'], ['amount_minor', 'value_minor']],
    'orderBy' => ['id'],
]);
$local = db_bulkCopy($db, 'TransactionArchive', $ledger);
$external = pocArchive($db, $archive);
$debitTotal = (int) db_scalar($archive, 'SELECT SUM(value_minor) FROM TransactionArchive WHERE value_minor < 0');
$creditTotal = (int) db_scalar($archive, 'SELECT SUM(value_minor) FROM TransactionArchive WHERE value_minor > 0');
pocVerify($external['rowsCommitted'] === 4 && $local['rowsCommitted'] === 4 && db_count($archive, 'TransactionArchive') === 4, 'archive counts');
pocVerify($ledger === db_select($archive, 'TransactionArchive', [], ['orderBy' => ['entry_id']]), 'mapped records in second database');
pocVerify($ledger === db_select($db, 'TransactionArchive', [], ['orderBy' => ['entry_id']]), 'mapped records in first database');
pocVerify($debitTotal === -12650 && $creditTotal === 12650, 'exact debit and credit totals');
pocVerify(array_map('intval', array_column($balanceBeforeFailure, 'balance_minor')) === [37450, 22550], 'exact balances');

$marker = "Henry' OR 'fixture";
pocVerify(db_select($db, 'Customers', ['name' => $marker]) === [], 'SQL-looking input stayed a name');
$identifierRejected = false;
try {
    db_select($db, 'Customers;INVALID');
} catch (InvalidArgumentException) {
    $identifierRejected = true;
}
pocVerify($identifierRejected && db_count($db, 'Customers') === 2, 'identifier rejection in isolated fixture');
$contended = pocContendedDebit();
pocVerify($contended, 'two-connection concurrent debit boundary');

echo json_encode([
    'status' => 'PASS',
    'balancesMinorUnits' => [37450, 22550],
    'transactionCount' => $streamed,
    'archiveCounts' => [$local['rowsCommitted'], $external['rowsCommitted']],
    'debitTotalMinorUnits' => $debitTotal,
    'creditTotalMinorUnits' => $creditTotal,
    'rollbackVerified' => $failed,
    'identifierRejected' => $identifierRejected,
    'insufficientBalanceRejected' => $insufficient,
    'duplicateReferenceRejected' => $duplicate,
    'decimalTextPreserved' => true,
    'concurrentDebitVerified' => $contended,
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
