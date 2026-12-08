<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/helper.php';

// Explicit demo configuration; never expose PHP errors to the browser.
ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
$logger = null;
set_exception_handler(static function (Throwable $e) use (&$logger): void {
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

function config(): EnvHelper {
    static $config = null;
    return $config ??= EnvHelper::load(__DIR__ . '/.env');
}

$config = config();
$appEnv = $config->get('APP_ENV', 'production');
if (!in_array($appEnv, ['development', 'production'], true)) {
    throw new InvalidArgumentException('Invalid APP_ENV.');
}
$logRoot = $config->get('APP_LOG_ROOT', '');
if ($logRoot !== '') {
    $realLog = realpath($logRoot);
    $public = realpath(defined('DEMO_PUBLIC_ROOT') ? DEMO_PUBLIC_ROOT : __DIR__ . '/public');
    $documentRoot = isset($_SERVER['DOCUMENT_ROOT']) && $_SERVER['DOCUMENT_ROOT'] !== '' ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
    if ($realLog === false || $public === false || !is_dir($realLog) || !is_writable($realLog)) {
        throw new InvalidArgumentException('APP_LOG_ROOT must be an existing writable directory.');
    }
    $logPath = str_replace('\\', '/', $realLog);
    $publicPath = str_replace('\\', '/', $public);
    $documentPath = $documentRoot !== false ? rtrim(str_replace('\\', '/', $documentRoot), '/') : null;
    if (PHP_OS_FAMILY === 'Windows') {
        $logPath = strtolower($logPath);
        $publicPath = strtolower($publicPath);
        $documentPath = $documentPath === null ? null : strtolower($documentPath);
    }
    if ($logPath === $publicPath || str_starts_with($logPath, $publicPath . '/')
        || ($documentPath !== null && ($logPath === $documentPath || str_starts_with($logPath, $documentPath . '/')))) {
        throw new InvalidArgumentException('APP_LOG_ROOT must be outside public.');
    }
    $logger = LogHelper::register(__DIR__, $realLog, redact: static fn (string $message): string => 'Runtime message omitted.');
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $cfg = config();
        $host = $cfg->get('DB_HOST', '127.0.0.1');
        $port = $cfg->getInt('DB_PORT', 3306);
        $name = $cfg->required('DB_NAME');
        if (!preg_match('/\A[A-Za-z0-9_.-]+\z/', $host)
            || $port < 1 || $port > 65535 || !preg_match('/\A[A-Za-z0-9_]+\z/', $name)) {
            throw new InvalidArgumentException('Invalid database configuration.');
        }
        $pdo = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4",
            $cfg->required('DB_USER'), $cfg->required('DB_PASSWORD', $cfg->get('APP_ENV', 'production') === 'development'), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
    }
    return $pdo;
}

function appUrl(string $path): string {
    $base = config()->get('APP_BASE_PATH', '');
    if ($base !== '' && (!preg_match('~\A(?:/[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*)+\z~', $base))) {
        throw new InvalidArgumentException('Invalid APP_BASE_PATH.');
    }
    if (!str_starts_with($path, '/') || str_starts_with($path, '//')) {
        throw new InvalidArgumentException('Invalid application route.');
    }
    return $base . $path;
}

function installationOpen(PDO $pdo, bool $lock = false): bool {
    $stmt = db_query($pdo, 'SELECT installed_at FROM app_installation WHERE id = 1' . ($lock ? ' FOR UPDATE' : ''));
    try { $row = $stmt->fetch(PDO::FETCH_ASSOC); } finally { $stmt->closeCursor(); }
    return $row !== false && $row['installed_at'] === null && db_count($pdo, 'users') === 0;
}

/** Both web and optional CLI installer use the same transactional one-time lock. */
function createFirstAdmin(string $username, string $fullName, #[SensitiveParameter] string $password): void {
    db_transaction(db(), static function (PDO $pdo) use ($username, $fullName, $password): void {
        if (!installationOpen($pdo, true)) {
            throw new DomainException('Installation is closed.');
        }
        db_insert($pdo, 'users', [
            'username'=>$username, 'full_name'=>$fullName, 'role'=>'ADMIN', 'active'=>1,
            'password_hash'=>password_hash($password, PASSWORD_DEFAULT),
        ]);
        if (db_execute($pdo, 'UPDATE app_installation SET installed_at = CURRENT_TIMESTAMP WHERE id = 1 AND installed_at IS NULL', [], ['warningPolicy'=>'ERROR']) !== 1) {
            throw new RuntimeException('Cannot complete installation.');
        }
    });
}

function startWeb(): bool {
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    $cfg = config();
    $secure = $cfg->getBool('SESSION_SECURE', true);
    if (!$secure && ($cfg->get('APP_ENV', 'production') !== 'development'
        || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true))) {
        throw new LogicException('Insecure cookies require loopback development.');
    }
    return SessionHelper::start(
        idleTimeout: $cfg->getInt('SESSION_IDLE_TIMEOUT', 900),
        absoluteTimeout: $cfg->getInt('SESSION_ABSOLUTE_TIMEOUT', 28800),
        secure: $secure,
        sameSite: $cfg->get('SESSION_SAMESITE', 'Lax'),
        name: $cfg->get('SESSION_NAME', 'PHHELPERDEMO'),
        cookiePath: appUrl('/'),
        loginRedirect: appUrl('/login.php')
    );
}

function redirect(string $path): never {
    header('Location: ' . appUrl($path), true, 303);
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
/** Read license from the same private directory as .env on each request. */
function checkLicenseAtLogin(): array {
    $cfg = config();
    $license = $cfg->get('LICENSE_PATH', 'license.lic');
    if (!preg_match('/\A[A-Za-z0-9_-][A-Za-z0-9_.-]{0,127}\.lic\z/', $license)) {
        return LicenseHelper::sessionStatus(['valid'=>false,'status'=>'CONFIG_ERROR']);
    }
    return LicenseHelper::validateAtLogin(__DIR__ . '/' . $license, $cfg->get('LICENSE_SERVER_URL', ''));
}

/** Server-side session decision only. Never contact the license server here. */
function appLicenseStatus(): array {
    return LicenseHelper::sessionStatus(SessionHelper::get('app_license'));
}

/**
 * Business access gate. Call AFTER authenticating the caller and BEFORE any
 * business read, write, dispatch, or menu rendering. Login/logout are exempt.
 * For a business API, pass true AFTER its own authentication/authorization.
 */
function requireAppLicense(bool $api = false): void {
    $license = appLicenseStatus();
    if ($license['valid']) {
        return;
    }
    http_response_code(403);
    header('Cache-Control: no-store');
    if ($api) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error'=>'license_required', 'status'=>$license['status']], JSON_THROW_ON_ERROR);
        exit;
    }
    // Deliberately do not pass the current user to pageStart: no menu/header.
    $message = match ($license['status']) {
        'MISSING' => 'File lisensi belum tersedia.',
        'EXPIRED' => 'Masa berlaku lisensi telah habis.',
        'INVALID' => 'File lisensi tidak valid.',
        'NOT_YET_VALID' => 'Masa berlaku lisensi belum dimulai.',
        'UNREGISTERED' => 'Lisensi tidak terdaftar.',
        'REVOKED' => 'Lisensi telah dicabut.',
        'SERVER_UNAVAILABLE' => 'Server lisensi tidak dapat dihubungi. Silakan logout dan login kembali.',
        'INVALID_SESSION' => 'Silakan logout dan login kembali untuk memvalidasi lisensi.',
        default => 'Konfigurasi lisensi belum tersedia atau tidak valid.',
    };
    pageStart('Akses aplikasi dibatasi');
    echo '<section class="panel"><h2>' . h($message) . '</h2>';
    if ($license['expiresOn'] !== null) {
        echo '<p>Berlaku sampai: ' . h(DateHelper::indonesia($license['expiresOn'])) . '</p>';
    }
    echo '<p>Hubungi administrator atau penyedia aplikasi untuk memperbarui lisensi.</p>';
    echo '<form method="post" action="' . h(appUrl('/index.php')) . '">'
        . '<input type="hidden" name="action" value="logout">'
        . '<input type="hidden" name="csrf" value="' . h(csrf()) . '">'
        . '<button>Logout</button></form></section>';
    pageEnd();
    exit;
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
        . h($title) . '</title><link rel="stylesheet" href="' . h(appUrl('/style.css')) . '"></head><body>';
    if ($user !== null) {
        echo '<header><strong>PHP Helper Demo</strong><nav><a href="' . h(appUrl('/index.php')) . '">Dashboard</a>';
        if ($user['role'] === 'ADMIN') {
            echo '<a href="' . h(appUrl('/index.php?menu=users')) . '">Master User</a>';
        }
        echo '</nav><span>' . h($user['full_name']) . '</span><form method="post" action="' . h(appUrl('/index.php')) . '"><input type="hidden" name="action" value="logout"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><button>Logout</button></form></header>';
    }
    echo '<main><h1>' . h($title) . '</h1>';
}
function pageEnd(): void { echo '</main></body></html>'; }
