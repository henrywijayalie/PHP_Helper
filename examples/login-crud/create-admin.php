<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/bootstrap.php';
$username = strtolower(trim($argv[1] ?? ''));
$fullName = trim($argv[2] ?? '');
fwrite(STDERR, "Admin password (stdin; direct terminal input may be visible): ");
$input = fgets(STDIN, 1024);
if ($input === false) { fwrite(STDERR, "\nPassword required.\n"); exit(2); }
$password = rtrim($input, "\r\n");
$errors = validateUser($username, $fullName, 'ADMIN', '1', $password, true);
if ($errors !== []) { fwrite(STDERR, implode("\n", $errors) . "\n"); exit(2); }
db_insert(db(), 'users', [
    'username'=>$username,'full_name'=>$fullName,'role'=>'ADMIN','active'=>1,
    'password_hash'=>password_hash($password, PASSWORD_DEFAULT),
], ['atomicWarnings'=>true]);
echo "Admin created.\n";
