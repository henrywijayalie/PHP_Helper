<?php

declare(strict_types=1);

function hubCheck(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    echo 'PASS: ' . $label . PHP_EOL;
}

try {
    $timezone = date_default_timezone_get();
    $reporting = error_reporting();
    $handler = static fn (): bool => false;
    set_error_handler($handler);
    try {
        ob_start();
        try {
            require __DIR__ . '/helper.php';
            require __DIR__ . '/helper.php';
        } finally {
            $output = ob_get_clean();
        }
        $currentHandler = set_error_handler($handler);
        restore_error_handler();
        hubCheck($currentHandler === $handler, 'load leaves PHP error handler unchanged');
    } finally {
        restore_error_handler();
    }
    hubCheck(session_status() !== PHP_SESSION_ACTIVE && !SessionHelper::isActive(), 'load does not start sessions');
    hubCheck($output === '', 'load produces no output and permits repeat inclusion');
    hubCheck(date_default_timezone_get() === $timezone && error_reporting() === $reporting, 'load preserves timezone and error reporting');
    foreach ([LogHelper::class, SessionHelper::class, EnvHelper::class, LicenseHelper::class, ComponentHelper::class, CsvHelper::class, PdfHelper::class, EncryptionHelper::class, DateHelper::class, NumberHelper::class, StringHelper::class, ValidationHelper::class] as $class) {
        hubCheck(class_exists($class, false), $class . ' loaded');
    }
    foreach (['db_query','db_select','db_select_one','db_scalar','db_execute','db_insert','db_insert_batch','db_bulkCopy','db_update','db_delete','db_exists','db_count','db_paginate','db_stream','db_transaction','db_last_insert_id'] as $function) {
        hubCheck(function_exists($function), $function . ' loaded');
    }
    hubCheck(DateHelper::toCore('20/12/2026') === '20261220', 'date conversion');
    hubCheck(NumberHelper::add('0.1', '0.2') === '0.3', 'exact decimal');
    hubCheck(StringHelper::mask('1234567890') === '******7890', 'string masking');
    hubCheck(ValidationHelper::validate(['amount'=>'12.34'], ['amount'=>['required',['decimal',2]]]) === [], 'input validation');
    if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        $db = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        db_execute($db, 'CREATE TABLE hub_test (id INT PRIMARY KEY, name TEXT NOT NULL)');
        db_insert($db, 'hub_test', ['id'=>1, 'name'=>'Test']);
        hubCheck(db_select_one($db, 'hub_test', ['id'=>1])['name'] === 'Test', 'SQLite CRUD through hub');
    } else {
        echo 'NOT TESTED: SQLite CRUD (pdo_sqlite unavailable)' . PHP_EOL;
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
