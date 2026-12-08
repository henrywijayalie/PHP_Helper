<?php

declare(strict_types=1);

/** Explicit, cookie-only PHP session lifecycle. No initialization on include. */
final class SessionHelper
{
    private const META = '__php_helper_session';
    private static ?string $managedId = null;
    private static string $loginRedirect = '/login.php';
    private static string $loginKey = 'user_id';

    /** Returns false when an expired or incompatible session was destroyed. */
    public static function start(
        int $idleTimeout = 900,
        int $absoluteTimeout = 28800,
        bool $secure = true,
        string $sameSite = 'Lax',
        string $name = 'PHPHELPERSESSID',
        string $cookiePath = '/',
        string $loginRedirect = '/login.php',
        string $loginKey = 'user_id',
    ): bool {
        if ($idleTimeout < 1 || $absoluteTimeout < $idleTimeout
            || !in_array($sameSite, ['Lax', 'Strict', 'None'], true)
            || ($sameSite === 'None' && !$secure)
            || !preg_match('/\A[A-Za-z][A-Za-z0-9]{0,63}\z/', $name)
            || !preg_match('~\A/[A-Za-z0-9/_.-]*\z~', $cookiePath)) {
            throw new InvalidArgumentException('Invalid session configuration.');
        }
        if (session_status() !== PHP_SESSION_NONE || headers_sent()) {
            throw new LogicException('Start before output, with sessions enabled and no active session.');
        }
        self::validateRedirect($loginRedirect);
        self::key($loginKey);
        self::$loginRedirect = $loginRedirect;
        self::$loginKey = $loginKey;
        self::$managedId = null;
        if (session_name($name) === false || !session_start([
            'use_cookies' => 1,
            'use_only_cookies' => 1,
            'use_strict_mode' => 1,
            'use_trans_sid' => 0,
            'cookie_lifetime' => 0,
            'cookie_secure' => $secure,
            'cookie_httponly' => true,
            'cookie_samesite' => $sameSite,
            'cookie_path' => $cookiePath,
            'cookie_domain' => '',
            'cache_limiter' => 'nocache',
        ])) {
            throw new RuntimeException('Cannot start PHP session.');
        }
        self::$managedId = session_id();
        $now = time();
        if ($_SESSION === []) {
            $_SESSION[self::META] = ['created' => $now, 'last' => $now];
            return true;
        }
        $meta = $_SESSION[self::META] ?? null;
        if (!is_array($meta) || !is_int($meta['created'] ?? null) || !is_int($meta['last'] ?? null)
            || $meta['created'] < 0 || $meta['created'] > $meta['last'] || $meta['last'] > $now
            || $now - $meta['last'] >= $idleTimeout || $now - $meta['created'] >= $absoluteTimeout) {
            self::destroy();
            return false;
        }
        $_SESSION[self::META]['last'] = $now;
        return true;
    }

    public static function isActive(): bool
    {
        return self::$managedId !== null && session_status() === PHP_SESSION_ACTIVE
            && session_id() === self::$managedId;
    }

    private static function active(): void
    {
        if (!self::isActive()) {
            throw new LogicException('No active managed session.');
        }
    }

    private static function key(string $key): void
    {
        if ($key === '' || $key === self::META) {
            throw new InvalidArgumentException('Invalid or reserved session key.');
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::active(); self::key($key);
        return array_key_exists($key, $_SESSION) ? $_SESSION[$key] : $default;
    }

    public static function set(string $key, mixed $value): void
    {
        self::active(); self::key($key);
        $_SESSION[$key] = $value;
    }

    public static function has(string $key): bool
    {
        self::active(); self::key($key);
        return array_key_exists($key, $_SESSION);
    }

    public static function remove(string $key): void
    {
        self::active(); self::key($key);
        unset($_SESSION[$key]);
    }

    /** Only root-relative local paths; no external URLs, queries, or header characters. */
    private static function validateRedirect(string $path): void
    {
        if (!preg_match('~\A/(?!/)[A-Za-z0-9_./-]*\z~', $path)
            || str_contains($path, '//') || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $path)) {
            throw new InvalidArgumentException('Login redirect must be a local absolute path.');
        }
    }

    /** A login identity must be a positive integer or a nonblank, nonzero string. */
    public static function isAuthenticated(?string $key = null): bool
    {
        $key ??= self::$loginKey;
        self::key($key);
        if (!self::isActive()) {
            return false;
        }
        $value = $_SESSION[$key] ?? null;
        return (is_int($value) && $value > 0)
            || (is_string($value) && trim($value) !== '' && trim($value) !== '0');
    }

    /** Browser guard: returns for authenticated requests, otherwise redirects and exits. */
    public static function requireLogin(?string $redirect = null, ?string $key = null): void
    {
        $redirect ??= self::$loginRedirect;
        self::validateRedirect($redirect);
        if (self::isAuthenticated($key)) {
            return;
        }
        if (headers_sent()) {
            throw new LogicException('Require login before output.');
        }
        if (self::isActive()) {
            self::close();
        }
        header('Cache-Control: no-store');
        header('Location: ' . $redirect, true, 303);
        exit;
    }

    /** API guard: returns for authenticated requests, otherwise sends JSON 401 and exits. */
    public static function requireLoginApi(?string $key = null): void
    {
        if (self::isAuthenticated($key)) {
            return;
        }
        if (headers_sent()) {
            throw new LogicException('Require login before output.');
        }
        if (self::isActive()) {
            self::close();
        }
        http_response_code(401);
        header('Cache-Control: no-store');
        header('Content-Type: application/json; charset=utf-8');
        echo '{"error":"unauthenticated"}';
        exit;
    }

    /** Remove application data without resetting the lifetime or changing the ID. */
    public static function clear(): void
    {
        self::active();
        $_SESSION = [self::META => $_SESSION[self::META]];
    }

    /** Invoke after authentication and before storing new privilege state. */
    public static function regenerate(): void
    {
        self::active();
        if (headers_sent() || !session_regenerate_id(true)) {
            throw new RuntimeException('Cannot regenerate session ID.');
        }
        self::$managedId = session_id();
    }

    /** Persist session data and release the PHP session lock. */
    public static function close(): void
    {
        self::active();
        try {
            if (!session_write_close()) {
                throw new RuntimeException('Cannot persist session.');
            }
        } finally {
            self::$managedId = null;
        }
    }

    /** Invalidate server data and expire the matching host-only cookie. */
    public static function destroy(): void
    {
        self::active();
        $name = session_name();
        $cookie = session_get_cookie_params();
        $_SESSION = [];
        try {
            if (!session_destroy()) {
                throw new RuntimeException('Cannot destroy server-side session.');
            }
        } finally {
            self::$managedId = null;
        }
        if (headers_sent() || !setcookie($name, '', [
            'expires' => time() - 3600,
            'path' => $cookie['path'],
            'domain' => $cookie['domain'],
            'secure' => $cookie['secure'],
            'httponly' => $cookie['httponly'],
            'samesite' => $cookie['samesite'],
        ])) {
            throw new RuntimeException('Server session destroyed; cannot expire browser cookie.');
        }
    }
}
