<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/SessionHelper.php';
$root = sys_get_temp_dir() . '/session-helper-' . bin2hex(random_bytes(8));
if (!mkdir($root, 0700)) { throw new RuntimeException('Cannot create fixture.'); }
ini_set('session.save_handler', 'files');
session_save_path($root);
$pass = $fail = 0;
ob_start();
function checkSession(bool $condition, string $label): void {
    global $pass, $fail;
    if ($condition) { ++$pass; echo "PASS $label\n"; }
    else { ++$fail; echo "FAIL $label\n"; }
}
function rejects(callable $fn, string $class): bool {
    try { $fn(); } catch (Throwable $e) { return $e instanceof $class; }
    return false;
}
try {
    checkSession(!SessionHelper::isActive(), 'no automatic initialization');
    checkSession(!SessionHelper::isAuthenticated(), 'inactive is not authenticated');
    foreach (['https://evil.example/login', '//evil.example', '/\\evil.example', "/login.php\r\nX: bad", '/%2fexample', '/a/../login.php'] as $bad) {
        checkSession(rejects(fn() => SessionHelper::start(loginRedirect:$bad), InvalidArgumentException::class), 'unsafe redirect rejected');
    }
    checkSession(rejects(fn() => SessionHelper::get('x'), LogicException::class), 'inactive access rejected');
    checkSession(rejects(fn() => SessionHelper::start(0), InvalidArgumentException::class), 'invalid timeout rejected');
    checkSession(rejects(fn() => SessionHelper::start(900, 10), InvalidArgumentException::class), 'absolute below idle rejected');
    checkSession(rejects(fn() => SessionHelper::start(secure:false, sameSite:'None'), InvalidArgumentException::class), 'insecure SameSite None rejected');
    checkSession(rejects(fn() => SessionHelper::start(name:'bad name'), InvalidArgumentException::class), 'invalid name rejected');
    checkSession(rejects(fn() => SessionHelper::start(cookiePath:"/bad;path"), InvalidArgumentException::class), 'invalid cookie path rejected');
    session_id('attacker-supplied-id');
    checkSession(SessionHelper::start(), 'session starts');
    $id = session_id();
    checkSession($id !== 'attacker-supplied-id', 'strict mode rejects unknown ID');
    $cookie = session_get_cookie_params();
    checkSession($cookie['secure'] && $cookie['httponly'] && $cookie['samesite'] === 'Lax' && $cookie['domain'] === '' && $cookie['lifetime'] === 0, 'secure host-only cookie defaults');
    checkSession((bool)ini_get('session.use_only_cookies') && (bool)ini_get('session.use_strict_mode') && !ini_get('session.use_trans_sid'), 'cookie-only strict session configuration');
    checkSession(rejects(fn() => SessionHelper::start(), LogicException::class), 'duplicate start rejected');
    checkSession(SessionHelper::get('missing', 'fallback') === 'fallback' && !SessionHelper::has('missing'), 'missing key default');
    SessionHelper::set('nullable', null);
    checkSession(SessionHelper::has('nullable') && SessionHelper::get('nullable', 'fallback') === null, 'NULL distinguished from missing');
    checkSession(!SessionHelper::isAuthenticated(), 'missing identity rejected');
    foreach ([null, false, 0, '0', '', ' ', [], -1] as $bad) {
        SessionHelper::set('user_id', $bad);
        checkSession(!SessionHelper::isAuthenticated(), 'invalid identity rejected');
    }
    SessionHelper::set('user_id', 123);
    checkSession(SessionHelper::isAuthenticated(), 'positive identity accepted');
    SessionHelper::set('login_name', 'henry');
    checkSession(SessionHelper::isAuthenticated('login_name'), 'custom identity key accepted');
    SessionHelper::requireLogin();
    SessionHelper::requireLoginApi();
    checkSession(true, 'authenticated guards return normally');
    checkSession(rejects(fn() => SessionHelper::set('__php_helper_session', []), InvalidArgumentException::class), 'reserved metadata protected');
    SessionHelper::remove('nullable');
    checkSession(!SessionHelper::has('nullable'), 'remove key');
    SessionHelper::close();
    checkSession(!SessionHelper::isActive() && session_status() === PHP_SESSION_NONE, 'close releases session');
    checkSession(SessionHelper::start() && SessionHelper::get('user_id') === 123, 'persist and reopen');
    SessionHelper::regenerate();
    $newId = session_id();
    checkSession($newId !== $id && SessionHelper::get('user_id') === 123 && !is_file($root . '/sess_' . $id), 'regeneration preserves data and removes old ID');
    $meta = $_SESSION['__php_helper_session'];
    SessionHelper::clear();
    checkSession(!SessionHelper::has('user_id') && $_SESSION['__php_helper_session'] === $meta, 'clear preserves lifetime');
    SessionHelper::set('user_id', 123);
    $_SESSION['__php_helper_session']['created'] = time()-100;
    $_SESSION['__php_helper_session']['last'] = time()-60;
    SessionHelper::close();
    checkSession(SessionHelper::start(60, 300) === false && !SessionHelper::isActive() && !is_file($root . '/sess_' . $newId), 'idle expiration destroys server session');
    session_id('');
    checkSession(SessionHelper::start(60, 120), 'fresh session after expiration');
    $_SESSION['__php_helper_session']['created'] = time()-120;
    SessionHelper::set('user_id', 123);
    SessionHelper::close();
    checkSession(SessionHelper::start(60, 120) === false && !SessionHelper::isActive(), 'absolute expiration');
    session_id(''); SessionHelper::start();
    $_SESSION['__php_helper_session']['last'] = time()+100;
    SessionHelper::close();
    checkSession(SessionHelper::start() === false, 'future timestamp fails closed');
    session_id(''); SessionHelper::start();
    unset($_SESSION['__php_helper_session']); $_SESSION['user_id'] = 123;
    SessionHelper::close();
    checkSession(SessionHelper::start() === false, 'unmanaged stored data rejected');
    session_id(''); SessionHelper::start(secure:false);
    $logoutId = session_id(); SessionHelper::set('user_id', 123); SessionHelper::destroy();
    checkSession(!SessionHelper::isActive() && $_SESSION === [] && !is_file($root . '/sess_' . $logoutId), 'logout removes session data');
    session_id($logoutId); SessionHelper::start(secure:false);
    checkSession(session_id() !== $logoutId && !SessionHelper::has('user_id'), 'old logout ID cannot restore authentication');
    SessionHelper::destroy();
} catch (Throwable $e) {
    ++$fail; echo 'FAIL unexpected ' . $e::class . ': ' . $e->getMessage() . PHP_EOL;
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) { session_abort(); }
    foreach (glob($root . '/sess_*') ?: [] as $file) { unlink($file); }
    rmdir($root);
    echo "PASS $pass | FAIL $fail\n";
    ob_end_flush();
}
exit($fail ? 1 : 0);
