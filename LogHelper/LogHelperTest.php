<?php

declare(strict_types=1);

// Run from CLI: php LogHelperTest.php. No database or dependencies required.
$root = sys_get_temp_dir() . '/loghelper-test-' . bin2hex(random_bytes(8));
$project = $root . '/project';
$mirror = $root . '/logs';
foreach (['UI', 'API', 'backend', 'blocked'] as $dir) {
    mkdir($project . '/' . $dir, 0700, true);
}
$helper = var_export(__DIR__ . '/LogHelper.php', true);
$bootstrap = "<?php\nrequire $helper;\n";
$direct = '$logger = LogHelper::register(' . var_export($project, true) . ');' . "\n";
$mirrored = '$logger = LogHelper::register(' . var_export($project, true) . ', ' . var_export($mirror, true) . ');' . "\n";
file_put_contents($project . '/backend/service.php', '<?php trigger_error("backend marker", E_USER_WARNING); file_get_contents(__DIR__."/missing");');
file_put_contents($project . '/API/action.php', '<?php trigger_error("api marker", E_USER_NOTICE);');
file_put_contents($project . '/UI/direct.php', $bootstrap . $direct . <<<'CODE'
trigger_error('ui marker', E_USER_WARNING);
require __DIR__ . '/../backend/service.php';
require __DIR__ . '/../API/action.php';
@trigger_error('suppressed marker', E_USER_WARNING);
trigger_error("line1\nforged line", E_USER_WARNING);
try { throw new RuntimeException('caught marker'); } catch (Throwable $e) { $logger->exception($e); }
CODE);
file_put_contents($project . '/UI/fatal.php', $bootstrap . $mirrored . 'require __DIR__ . "/../backend/fatal.php";');
file_put_contents($project . '/backend/fatal.php', '<?php intdiv(1,0);');
file_put_contents($project . '/UI/mirror.php', $bootstrap . $mirrored . 'require __DIR__ . "/../API/action.php";');
file_put_contents($project . '/UI/previous.php', $bootstrap . 'set_error_handler(static function($n,$m,$f,$l) { throw new ErrorException($m,0,$n,$f,$l); });' . $direct . 'try {trigger_error("previous marker", E_USER_WARNING);} catch (ErrorException $e) {echo "preserved";}');
file_put_contents($project . '/blocked/failure.php', $bootstrap . $direct . 'trigger_error("fallback marker", E_USER_WARNING);');
mkdir($project . '/blocked/error.log');
file_put_contents($project . '/UI/parse.php', $bootstrap . $mirrored . 'require __DIR__ . "/../API/bad.php";');
file_put_contents($project . '/API/bad.php', '<?php function {');
file_put_contents($project . '/UI/redact.php', $bootstrap . '$logger = LogHelper::register(' . var_export($project, true) . ', redact: static fn($s) => str_replace("secret123", "[redacted]", $s)); trigger_error("secret123", E_USER_WARNING);');
file_put_contents($root . '/external.php', '<?php trigger_error("external marker", E_USER_WARNING);');
file_put_contents($project . '/UI/external.php', $bootstrap . $mirrored . 'require ' . var_export($root . '/external.php', true) . ';');
file_put_contents($project . '/UI/suppressed.php', $bootstrap . '$logger = LogHelper::register(' . var_export($project, true) . ', respectErrorReporting: false); @trigger_error("forced suppressed marker", E_USER_WARNING);');
file_put_contents($project . '/UI/parallel.php', $bootstrap . $mirrored . 'for($i=0;$i<40;$i++){trigger_error("parallel marker", E_USER_WARNING);}');
file_put_contents($project . '/UI/userfatal.php', $bootstrap . $mirrored . 'trigger_error("user fatal marker", E_USER_ERROR);');

function startChild(string $path): array {
    $process = proc_open([PHP_BINARY, '-d', 'error_reporting=-1', '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=', $path], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) { throw new RuntimeException('Could not launch PHP CLI'); }
    return [$process, $pipes];
}
function finishChild(array $child): array {
    [$process, $pipes] = $child;
    $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $err = stream_get_contents($pipes[2]); fclose($pipes[2]);
    return [proc_close($process), $out, $err];
}
function child(string $path): array { return finishChild(startChild($path)); }
function readLog(string $path): string { return is_file($path) ? file_get_contents($path) : ''; }
function removeTree(string $path): void {
    if (is_link($path) || !is_dir($path)) { unlink($path); return; }
    foreach (scandir($path) as $name) { if ($name !== '.' && $name !== '..') { removeTree($path . '/' . $name); } }
    rmdir($path);
}
$passed = $failed = 0;
function check(bool $result, string $name): void {
    global $passed, $failed;
    if ($result) { ++$passed; } else { ++$failed; }
    echo ($result ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
}
try {
    [$code, $out, $err] = child($project . '/UI/direct.php');
    $ui = readLog($project . '/UI/error.log');
    $api = readLog($project . '/API/error.log');
    $backend = readLog($project . '/backend/error.log');
    check($code === 0 && $err === '', 'no native warning duplication or helper deprecation');
    check(str_contains($ui, 'ui marker') && !str_contains($ui, 'backend marker') && !str_contains($ui, 'api marker'), 'UI source isolation');
    check(str_contains($backend, 'backend marker') && str_contains($backend, 'Failed to open stream'), 'backend native and user warning');
    check(str_contains($api, 'PHP Notice:  api marker'), 'API notice');
    check(!str_contains($ui, 'suppressed marker'), 'respects error_reporting and @');
    check(str_contains($ui, 'line1\\x0Aforged line'), 'newline escaped');
    check(str_contains($ui, 'PHP Exception:  RuntimeException: caught marker'), 'caught exception explicit log');
    check(preg_match('/^\[\d{2}-[A-Z][a-z]{2}-\d{4} \d{2}:\d{2}:\d{2}\] PHP Warning:  ui marker in .+ on line \d+$/m', $ui) === 1, 'native format');
    [$code] = child($project . '/UI/fatal.php');
    $fatal = readLog($mirror . '/backend/error.log');
    check($code !== 0 && str_contains($fatal, 'PHP Fatal error:  Uncaught DivisionByZeroError: Division by zero') && !str_contains($fatal, 'Stack trace:'), 'fatal shutdown routing and exit preserved');
    [$code] = child($project . '/UI/mirror.php');
    check($code === 0 && str_contains(readLog($mirror . '/API/error.log'), 'api marker'), 'mirrored directory');
    [$code, $out] = child($project . '/UI/previous.php');
    check($code === 0 && $out === 'preserved' && str_contains(readLog($project . '/UI/error.log'), 'previous marker'), 'previous error handler preserved');
    [$code, $out, $err] = child($project . '/blocked/failure.php');
    check($code === 0 && str_contains($err, 'fallback marker'), 'write failure falls back to native PHP');
    [$code] = child($project . '/UI/parse.php');
    check($code !== 0 && str_contains(readLog($mirror . '/API/error.log'), 'Parse error'), 'included parse error routed');
    [$code] = child($project . '/UI/redact.php');
    $ui = readLog($project . '/UI/error.log');
    check($code === 0 && str_contains($ui, '[redacted]') && !str_contains($ui, 'secret123'), 'optional redaction');
    [$code] = child($project . '/UI/external.php');
    check($code === 0 && str_contains(readLog($mirror . '/_external/error.log'), 'external marker'), 'external file routed to fallback');
    [$code] = child($project . '/UI/suppressed.php');
    check($code === 0 && str_contains(readLog($project . '/UI/error.log'), 'forced suppressed marker'), 'optional capture suppressed warnings');
    $workers = [];
    for ($i=0;$i<4;$i++) { $workers[] = startChild($project . '/UI/parallel.php'); }
    $ok = true;
    foreach ($workers as $worker) { [$code] = finishChild($worker); $ok = $ok && $code === 0; }
    $parallel = readLog($mirror . '/UI/error.log');
    check($ok && substr_count($parallel, 'parallel marker') === 160 && count(explode("\n", trim($parallel))) === 160, 'concurrent append 4 x 40 entries');
    [$code] = child($project . '/UI/userfatal.php');
    check($code !== 0 && substr_count(readLog($mirror . '/UI/error.log'), 'user fatal marker') === 1, 'user fatal logged once');
} finally { removeTree($root); }
echo "PASS $passed | FAIL $failed" . PHP_EOL;
exit($failed === 0 ? 0 : 1);