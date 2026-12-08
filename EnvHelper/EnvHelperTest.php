<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/EnvHelper.php';
$file = tempnam(sys_get_temp_dir(), 'env-test-');
if ($file === false) { throw new RuntimeException('Cannot create fixture.'); }
$pass = $fail = 0;
function envCheck(bool $condition, string $label): void {
    global $pass, $fail;
    if ($condition) { ++$pass; echo "PASS $label\n"; }
    else { ++$fail; echo "FAIL $label\n"; }
}
function envReject(callable $operation, string $class): bool {
    try { $operation(); } catch (Throwable $error) { return $error instanceof $class; }
    return false;
}
try {
    $envBefore = $_ENV; $serverBefore = $_SERVER;
    $fixture = <<<'ENV'
# comment
DB_HOST = 127.0.0.1
DB_PORT=3306
DB_PASSWORD="a# b=\"c\\d$HOME"
WINDOWS_PATH='D:\logs\app'
EMPTY=
EMPTY_QUOTED=""
VALUE=hello world # inline comment
HASH=abc#123
LITERAL='${DB_HOST}'
DOUBLE="${DB_HOST}"
BOOL_TRUE=YES
BOOL_FALSE=off
INVALID_BOOL=maybe
INVALID_INT=3.14
BIG_INT=999999999999999999999999
NEGATIVE=-42
LEADING_ZERO=012
UTF8=你好 Indonesia
SPACES='  keep  '
ZERO=0
ENV;
    file_put_contents($file, "\xEF\xBB\xBF" . str_replace("\n", "\r\n", $fixture));
    $config = EnvHelper::load($file);
    envCheck($config->required('DB_HOST') === '127.0.0.1', 'BOM, CRLF and assignment spacing');
    envCheck($config->getInt('DB_PORT') === 3306, 'integer');
    envCheck($config->required('DB_PASSWORD') === 'a# b="c\d$HOME', 'quoted password escapes and literal dollar');
    envCheck($config->required('WINDOWS_PATH') === 'D:\logs\app', 'single-quoted Windows path');
    envCheck($config->has('EMPTY') && $config->get('EMPTY') === '', 'empty is present');
    envCheck($config->required('EMPTY_QUOTED', true) === '', 'explicit empty required value');
    envCheck($config->get('VALUE') === 'hello world', 'unquoted inline comment');
    envCheck($config->get('HASH') === 'abc#123', 'literal hash');
    envCheck($config->get('LITERAL') === '${DB_HOST}' && $config->get('DOUBLE') === '${DB_HOST}', 'no variable interpolation');
    envCheck($config->getBool('BOOL_TRUE') && !$config->getBool('BOOL_FALSE'), 'boolean tokens');
    envCheck($config->getInt('NEGATIVE') === -42 && $config->getInt('ZERO') === 0, 'signed integer and zero');
    envCheck($config->get('UTF8') === '你好 Indonesia' && $config->get('SPACES') === '  keep  ', 'UTF-8 and quoted whitespace');
    envCheck(!$config->has('MISSING') && $config->get('MISSING') === null && $config->get('MISSING', 'x') === 'x', 'missing string default');
    envCheck($config->getInt('MISSING', 12) === 12 && !$config->getBool('MISSING', false), 'typed defaults');
    envCheck(envReject(fn() => $config->required('MISSING'), RuntimeException::class), 'missing required');
    envCheck(envReject(fn() => $config->required('EMPTY'), RuntimeException::class), 'empty required');
    foreach (['INVALID_INT', 'BIG_INT', 'LEADING_ZERO', 'MISSING', 'EMPTY'] as $key) {
        envCheck(envReject(fn() => $config->getInt($key), InvalidArgumentException::class), 'invalid integer rejected: ' . $key);
    }
    envCheck(envReject(fn() => $config->getBool('INVALID_BOOL'), InvalidArgumentException::class), 'invalid boolean rejected');
    envCheck(envReject(fn() => $config->get('bad-key'), InvalidArgumentException::class), 'invalid lookup key');
    envCheck($_ENV === $envBefore && $_SERVER === $serverBefore, 'no superglobal mutation');
    ob_start(); var_dump($config); $debug = ob_get_clean();
    envCheck(!str_contains($debug, 'a# b='), 'debug output hides values');
    envCheck(envReject(fn() => serialize($config), LogicException::class), 'serialization blocked');
    file_put_contents($file, 'DB_HOST=another');
    $other = EnvHelper::load($file);
    envCheck($other->get('DB_HOST') === 'another' && $config->get('DB_HOST') === '127.0.0.1', 'independent immutable config objects');
    foreach (["X=one\nX=two", 'export X=one', 'lower=x', 'X="unclosed', 'X="a"trailing', 'X="bad\q"', "X=bad\0value", "X=bad\rvalue", "X=\xFF"] as $bad) {
        file_put_contents($file, $bad);
        envCheck(envReject(fn() => EnvHelper::load($file), InvalidArgumentException::class), 'malformed input rejected');
    }
    file_put_contents($file, str_repeat('x', 65537));
    envCheck(envReject(fn() => EnvHelper::load($file), RuntimeException::class), 'file size limit');
    $keys = ''; for ($i=0; $i<1025; ++$i) { $keys .= "K$i=x\n"; }
    file_put_contents($file, $keys);
    envCheck(envReject(fn() => EnvHelper::load($file), InvalidArgumentException::class), 'key count limit');
    envCheck(envReject(fn() => EnvHelper::load('php://memory'), InvalidArgumentException::class), 'stream wrapper rejected');
    envCheck(envReject(fn() => EnvHelper::load($file . '.missing'), RuntimeException::class), 'missing file rejected');
} catch (Throwable $error) {
    ++$fail; echo 'FAIL unexpected ' . $error::class . PHP_EOL;
} finally {
    unlink($file);
}
echo "PASS $pass | FAIL $fail\n";
exit($fail ? 1 : 0);
