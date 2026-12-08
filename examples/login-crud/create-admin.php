<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/bootstrap.php';
$username = strtolower(trim($argv[1] ?? ''));
$fullName = trim($argv[2] ?? '');
$password = getenv('APP_ADMIN_PASSWORD');
if (!is_string($password)) { fwrite(STDERR, "Set APP_ADMIN_PASSWORD in your environment.\n"); exit(2); }
$errors = validateUser($username, $fullName, 'ADMIN', '1', $password, true);
if ($errors !== []) { fwrite(STDERR, implode("\n", $errors) . "\n"); exit(2); }
db_insert(db(), 'users', [
    'username'=>$username,'full_name'=>$fullName,'role'=>'ADMIN','active'=>1,
    'password_hash'=>password_hash($password, PASSWORD_DEFAULT),
], ['atomicWarnings'=>true]);
echo "Admin created.\n";
