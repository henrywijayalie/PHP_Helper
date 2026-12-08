<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/helper.php';

// Explicit demo configuration; never expose PHP errors to the browser.
ini_set('display_errors', '0');
$logRoot = getenv('APP_LOG_ROOT');
$logger = $logRoot !== false && $logRoot !== ''
    ? LogHelper::register(__DIR__, $logRoot, redact: static fn (string $message): string => 'Runtime message omitted.')
    : null;
set_exception_handler(static function (Throwable $e) use ($logger): void {
    if ($logger === null || !$logger->exception($e)) {
        error_log('Login CRUD sample: ' . $e::class);
    }
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Operation failed. Check configuration and server logs.\n");
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo 'An internal error occurred.';
});

function envRequired(string $name): string {
    $value = getenv($name);
    if ($value === false || $value === '') {
        throw new RuntimeException('Missing required configuration: ' . $name);
    }
    return $value;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $port = getenv('DB_PORT') ?: '3306';
        $name = envRequired('DB_NAME');
        if (!preg_match('/\A[A-Za-z0-9_.-]+\z/', $host) || !ctype_digit($port)
            || (int)$port < 1 || (int)$port > 65535 || !preg_match('/\A[A-Za-z0-9_]+\z/', $name)) {
            throw new InvalidArgumentException('Invalid database configuration.');
        }
        $pdo = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4",
            envRequired('DB_USER'), envRequired('DB_PASSWORD'), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
    }
    return $pdo;
}

function startWeb(): bool {
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    $mode = getenv('APP_LOCAL_HTTP');
    return SessionHelper::start(secure: $mode !== '1', name: 'PHHELPERDEMO', loginRedirect: '/login.php');
}

function redirect(string $path): never {
    header('Location: ' . $path, true, 303);
    exit;
}
function failRequest(int $status, string $message): never {
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    echo $message;
    exit;
}
function h(mixed $value): string {
    return StringHelper::escapeHtml((string)$value);
}
function post(string $key): string {
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : '';
}
function csrf(): string {
    if (!SessionHelper::has('csrf')) {
        SessionHelper::set('csrf', bin2hex(random_bytes(32)));
    }
    return SessionHelper::get('csrf');
}
function verifyCsrf(): void {
    $token = post('csrf');
    $stored = SessionHelper::get('csrf');
    if (!is_string($stored) || !hash_equals($stored, $token)) {
        failRequest(403, 'Invalid CSRF token.');
    }
}
function currentUser(): array {
    SessionHelper::requireLogin();
    $id = SessionHelper::get('user_id');
    $version = SessionHelper::get('auth_version');
    $row = is_int($id) && $id > 0 ? db_select_one(db(), 'users', ['id' => $id], [
        'columns'=>['id','username','full_name','role','active','auth_version'],
    ]) : null;
    if ($row === null || (int)$row['active'] !== 1 || (int)$row['auth_version'] !== $version) {
        SessionHelper::destroy();
        redirect('/login.php');
    }
    return $row;
}
function requireAdmin(array $user): void {
    if ($user['role'] !== 'ADMIN') {
        failRequest(403, 'Admin access required.');
    }
}
function idValue(mixed $value): int {
    if (!is_string($value) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $value)
        || (float)$value > min(PHP_INT_MAX, 4294967295)) {
        failRequest(400, 'Invalid user ID.');
    }
    return (int)$value;
}
function validateUser(string $username, string $fullName, string $role, string $active, string $password, bool $creating): array {
    $errors = [];
    if (!preg_match('/\A[a-z0-9_.-]{3,50}\z/', $username)) {
        $errors[] = 'Username: 3-50 ASCII characters (a-z, 0-9, _, ., -).';
    }
    if (!ValidationHelper::required($fullName) || !ValidationHelper::length($fullName, 1, 100)) {
        $errors[] = 'Name: 1-100 characters.';
    }
    if (!ValidationHelper::oneOf($role, ['ADMIN','USER']) || !ValidationHelper::oneOf($active, ['0','1'])) {
        $errors[] = 'Invalid role or status.';
    }
    if (($creating || $password !== '') && (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0"))) {
        $errors[] = 'Password: 12-72 bytes, without NUL.';
    }
    return $errors;
}
function pageStart(string $title, ?array $user = null): void {
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'
        . h($title) . '</title><link rel="stylesheet" href="/style.css"></head><body>';
    if ($user !== null) {
        echo '<header><strong>PHP Helper Demo</strong><nav><a href="/index.php">Dashboard</a>';
        if ($user['role'] === 'ADMIN') {
            echo '<a href="/index.php?menu=users">Master User</a>';
        }
        echo '</nav><span>' . h($user['full_name']) . '</span><form method="post" action="/index.php"><input type="hidden" name="action" value="logout"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><button>Logout</button></form></header>';
    }
    echo '<main><h1>' . h($title) . '</h1>';
}
function pageEnd(): void { echo '</main></body></html>'; }
