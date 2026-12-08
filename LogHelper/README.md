# LogHelper V1

PHP native 8.2+, standalone, without Composer. Loading the file does not install a handler or change PHP settings. Register once at the earliest common bootstrap of each request or CLI script.

## Usage

```php
require_once __DIR__ . '/LogHelper.php';
$logger = LogHelper::register('D:/mis-core');
```

By default `D:/mis-core/modul/Kepatuhan/InhernKredit.php` logs to `D:/mis-core/modul/Kepatuhan/error.log`. The actual error source directory determines routing, even if the file was included from another module. All files in a single directory share `error.log`.

For production use a separate, writable log directory outside the document root:

```php
$logger = LogHelper::register(
    projectRoot: 'D:/mis-core',
    logRoot: 'D:/mis-core-logs',
    timezone: 'Asia/Jakarta',
);
```

The same source is routed to `D:/mis-core-logs/modul/Kepatuhan/error.log`. External or unresolved source directories are routed to `_external/error.log` under the log root (or project root in direct mode); reserve that name. This is a source-directory logger, not a request-type classifier. A shared backend directory remains a shared log even if multiple endpoints invoke it.

Example record:

```text
[20-Nov-2026 10:32:03] PHP Warning:  Division by zero in D:\mis-core\modul\Kepatuhan\InhernKredit.php on line 89
```

PHP 8 may instead report an uncaught `DivisionByZeroError` as a fatal error. Severity is not rewritten to match an example.

## Explicit logging of handled exceptions

```php
try {
    // Business operation.
} catch (Throwable $e) {
    $logged = $logger->exception($e);
    // Handle the error or rethrow as appropriate. Check $logged if needed.
}
```

For an application error: `$logger->error('Operation failed', __FILE__, __LINE__);`. Both methods return a boolean indicating write success. They do not throw or modify application behavior on log-write failure.

## Behavior and limitations

- Captures PHP warnings, notices, deprecations, user errors, and fatal errors observable by shutdown after registration. Uncaught exceptions reaching normal PHP fatal handling are logged at shutdown; handled exceptions must be logged explicitly. A previously installed error handler is chained; a later replacement or custom exception handler can alter coverage. Register after any existing handler that must be preserved and do not replace it later without coordination.
- Nonfatal automatic errors written successfully are handled by the helper when no previous handler exists (no duplicate native warning). Failed writes fall back to normal PHP handling. Fatal behavior and native exit status are preserved; the PHP/SAPI default log can still contain fatal messages. No automatic changes to `error_reporting`, `display_errors`, `log_errors`, timezone settings, or global umask.
- By default respects `error_reporting()` and `@`. Set `respectErrorReporting: false` to capture suppressed errors that reach the handler. PHP 8 suppression rules still apply to native fatal handling.
- Main script parse errors, startup errors before registration, abrupt process kill, hard crashes, some out-of-memory conditions, and fatal errors in later shutdown callbacks are not guaranteed to be captured. Keep native PHP logging available for these. `auto_prepend_file` may improve coverage but cannot guarantee all startup errors.
- Log messages can contain sensitive information. Optional `redact: callable` transforms message text, but does not sanitize path names or native PHP fallback logs. No stack trace is written by the automatic fatal formatter; paths and error messages may still contain sensitive information. Control characters are escaped; long individual fields are capped at 16 KiB. Avoid secrets in error messages.
- Files are appended under exclusive `flock`; this was tested on local Linux storage. Network filesystems and Windows require their own verification. Ensure directories are writable by the PHP service account and not modifiable by untrusted users. File permissions follow the host umask/ACL; directory creation requests mode 0750. Use restrictive OS permissions and a separate non-public log root, especially for banking applications. Symlink destinations are rejected on a best-effort basis, not as a defense against hostile concurrent filesystem modification.
- If direct logging is used under a web root, explicitly deny HTTP access to `.log` files at the web server. Prefer the separate log root. Add `*.log` to `.gitignore`. Do not commit logs or secrets.
- Log rotation, retention, disk quotas, and alerts are not implemented in V1. Configure external rotation/retention and monitor disk usage. An individual log file remains append-only until rotated externally. No async/background work or external packages.

## Tests

```sh
php -l LogHelper.php
php -l LogHelperTest.php
php LogHelperTest.php
```

Executed in PHP 8.4.24 CLI on Linux: 18 PASS, 0 FAIL, including source routing, true PHP warning, notice, suppression, exception, fatal division by zero, included parse error, previous handler, failed write fallback, redaction, external directory, concurrency (4 processes x 40 entries), and duplicate fatal prevention. The test suite creates and removes isolated temporary fixtures and requires `proc_open` for subprocess testing. PHP 8.2/8.3, Windows, IIS/Apache/PHP-FPM, and network storage were not independently tested.