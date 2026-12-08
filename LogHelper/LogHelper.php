<?php

declare(strict_types=1);

/** Request-level PHP error logging, routed by the actual source directory. */
final class LogHelper
{
    private const LEVELS = [
        E_ERROR => 'Fatal error', E_WARNING => 'Warning', E_PARSE => 'Parse error',
        E_NOTICE => 'Notice', E_CORE_ERROR => 'Core error', E_CORE_WARNING => 'Core warning',
        E_COMPILE_ERROR => 'Compile error', E_COMPILE_WARNING => 'Compile warning',
        E_USER_ERROR => 'Fatal error', E_USER_WARNING => 'Warning', E_USER_NOTICE => 'Notice',
        2048 => 'Strict Standards' /* legacy E_STRICT; deprecated in PHP 8.4 */, E_RECOVERABLE_ERROR => 'Recoverable fatal error',
        E_DEPRECATED => 'Deprecated', E_USER_DEPRECATED => 'Deprecated',
    ];
    private const FATAL = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR];
    private static ?self $instance = null;
    private bool $writing = false;
    private mixed $previous = null;
    private ?array $lastForwardedFatal = null;

    private function __construct(
        private readonly string $projectRoot,
        private readonly ?string $logRoot,
        private readonly DateTimeZone $timezone,
        private readonly bool $respectErrorReporting,
        private readonly ?Closure $redact,
    ) {
    }

    /**
     * Call once in bootstrap, before executing application code.
     * logRoot=null writes error.log beside the source file. Otherwise mirror its
     * project-relative directory below logRoot. All directories must be trusted.
     */
    public static function register(
        string $projectRoot,
        ?string $logRoot = null,
        string $timezone = 'Asia/Jakarta',
        bool $respectErrorReporting = true,
        ?callable $redact = null,
    ): self {
        if (self::$instance !== null) {
            throw new LogicException('LogHelper is already registered in this request.');
        }
        $project = realpath($projectRoot);
        if ($project === false || !is_dir($project)) {
            throw new InvalidArgumentException('projectRoot must be an existing directory.');
        }
        $tz = new DateTimeZone($timezone);
        $target = null;
        if ($logRoot !== null) {
            if (!is_dir($logRoot) && !@mkdir($logRoot, 0750, true) && !is_dir($logRoot)) {
                throw new RuntimeException('Cannot create logRoot.');
            }
            $target = realpath($logRoot);
            if ($target === false || !is_dir($target)) {
                throw new InvalidArgumentException('Invalid logRoot.');
            }
            if (self::samePath($project, $target)) {
                throw new InvalidArgumentException('Use null for direct logging or a separate logRoot.');
            }
        }
        $logger = new self($project, $target, $tz, $respectErrorReporting,
            $redact === null ? null : Closure::fromCallable($redact));
        $logger->previous = set_error_handler($logger->onError(...), E_ALL);
        register_shutdown_function($logger->onShutdown(...));
        self::$instance = $logger;
        return $logger;
    }

    /** @internal Registered PHP error handler. Preserve a pre-existing handler. */
    public function onError(int $level, string $message, string $file, int $line): bool
    {
        if ($this->writing) {
            return false;
        }
        $enabled = !$this->respectErrorReporting || (error_reporting() & $level) !== 0;
        $written = $enabled && $this->write($level, $message, $file, $line);
        $fatal = in_array($level, self::FATAL, true);
        if ($this->previous !== null) {
            // A previous handler may convert warnings into exceptions. Do not
            // change that behavior or claim its error is handled on its behalf.
            $handled = ($this->previous)($level, $message, $file, $line) !== false;
        } else {
            $handled = !$fatal && $written;
        }
        if ($fatal && $written && !$handled) {
            $this->lastForwardedFatal = [$level, $message, $file, $line];
        }
        return $handled;
    }

    /** @internal Only terminal errors are read here, not stale warnings. */
    public function onShutdown(): void
    {
        $error = error_get_last();
        if ($error === null || !in_array($error['type'], self::FATAL, true)) {
            return;
        }
        if ($this->respectErrorReporting && (error_reporting() & $error['type']) === 0) {
            return;
        }
        $key = [$error['type'], $error['message'], $error['file'], $error['line']];
        if ($key !== $this->lastForwardedFatal) {
            $this->write(...$key);
        }
    }

    /** Explicitly log a caught exception/error without throwing or changing it. */
    public function exception(Throwable $error): bool
    {
        return $this->writeLine('PHP Exception', $error::class . ': ' . $error->getMessage(),
            $error->getFile(), $error->getLine());
    }

    /** Explicit log for application errors that PHP itself does not report. */
    public function error(string $message, string $file, int $line): bool
    {
        return $this->writeLine('PHP Error', $message, $file, $line);
    }

    private function write(int $level, string $message, string $file, int $line): bool
    {
        // The native uncaught-Throwable message may contain a stack trace and
        // arguments. Keep the diagnostic first portion, not the trace.
        if (in_array($level, self::FATAL, true)) {
            $message = preg_split('/\r?\nStack trace:/', $message, 2)[0];
            $location = ' in ' . $file . ':' . $line;
            if (str_ends_with($message, $location)) {
                $message = substr($message, 0, -strlen($location));
            }
        }
        return $this->writeLine('PHP ' . (self::LEVELS[$level] ?? 'Error'), $message, $file, $line);
    }

    private function writeLine(string $label, string $message, string $file, int $line): bool
    {
        if ($this->writing) {
            return false;
        }
        $this->writing = true;
        $handle = null;
        try {
            if ($this->redact !== null) {
                $message = ($this->redact)($message);
                if (!is_string($message)) {
                    return false;
                }
            }
            $path = $this->destination($file);
            if ($path === null || is_link($path) || (file_exists($path) && !is_file($path))) {
                return false;
            }
            $stamp = (new DateTimeImmutable('now', $this->timezone))->format('d-M-Y H:i:s');
            $entry = '[' . $stamp . '] ' . $label . ':  ' . self::oneLine($message)
                . ' in ' . self::oneLine($file) . ' on line ' . $line . PHP_EOL;
            $handle = @fopen($path, 'ab');
            if ($handle === false || !@flock($handle, LOCK_EX)) {
                return false;
            }
            $length = strlen($entry);
            for ($offset = 0; $offset < $length;) {
                $count = @fwrite($handle, substr($entry, $offset));
                if ($count === false || $count === 0) {
                    return false;
                }
                $offset += $count;
            }
            return @fflush($handle);
        } catch (Throwable) {
            // Native PHP handling remains the fallback for automatic errors.
            return false;
        } finally {
            if (is_resource($handle)) {
                @flock($handle, LOCK_UN);
                @fclose($handle);
            }
            $this->writing = false;
        }
    }

    private function destination(string $file): ?string
    {
        // Canonical directory prevents paths outside the project from deciding
        // where logs will be written. Preserve original file path in the entry.
        $source = realpath(dirname($file));
        $relative = $source !== false ? self::relative($this->projectRoot, $source) : null;
        if ($this->logRoot === null && $relative !== null) {
            return $source . DIRECTORY_SEPARATOR . 'error.log';
        }
        $base = $this->logRoot ?? $this->projectRoot;
        $relative ??= '_external';
        $dir = $base . ($relative === '' ? '' : DIRECTORY_SEPARATOR . $relative);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            return null;
        }
        $resolved = realpath($dir);
        // Refuse mirror directory redirection (including symlinks/junctions).
        if ($resolved === false || self::relative($base, $resolved) === null
            || !self::samePath($dir, $resolved)) {
            return null;
        }
        return $resolved . DIRECTORY_SEPARATOR . 'error.log';
    }

    private static function normalized(string $path): string
    {
        return rtrim(DIRECTORY_SEPARATOR === '\\' ? str_replace('\\', '/', $path) : $path, '/');
    }

    private static function samePath(string $a, string $b): bool
    {
        $a = self::normalized($a);
        $b = self::normalized($b);
        return DIRECTORY_SEPARATOR === '\\' ? strcasecmp($a, $b) === 0 : $a === $b;
    }

    private static function relative(string $root, string $path): ?string
    {
        $root = self::normalized($root);
        $path = self::normalized($path);
        if (self::samePath($root, $path)) {
            return '';
        }
        $prefix = $root . '/';
        $match = DIRECTORY_SEPARATOR === '\\'
            ? strncasecmp($path, $prefix, strlen($prefix)) === 0
            : str_starts_with($path, $prefix);
        return $match ? substr($path, strlen($prefix)) : null;
    }

    private static function oneLine(string $value): string
    {
        $value = preg_replace_callback('/[\x00-\x1f\x7f]/', static fn (array $m): string =>
            sprintf('\\x%02X', ord($m[0])), $value) ?? '';
        return strlen($value) > 16384 ? substr($value, 0, 16384) . ' [truncated]' : $value;
    }
}