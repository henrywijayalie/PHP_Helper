<?php

declare(strict_types=1);
foreach (['Date','Number','String','Validation'] as $name) { require_once __DIR__ . '/' . $name . 'Helper.php'; }
$pass = $fail = 0;
function check(string $label, mixed $expected, callable $action): void {
    global $pass, $fail;
    try { $actual = $action(); if ($expected !== $actual) { throw new LogicException('Mismatch: ' . var_export($actual, true)); } ++$pass; echo "PASS $label\n"; }
    catch (Throwable $e) { ++$fail; echo "FAIL $label: {$e->getMessage()}\n"; }
}
function rejects(callable $action): bool { try { $action(); return false; } catch (InvalidArgumentException|OverflowException) { return true; } }
check('date format 1', '20261220', fn()=>DateHelper::toCore('20-12-2026'));
check('date format 2', '20261220', fn()=>DateHelper::toCore('20/12/2026'));
check('date format 3', '2026-12-20', fn()=>DateHelper::format('20261220'));
check('date invalid', false, fn()=>DateHelper::isValid('2026-02-29'));
check('leap day', true, fn()=>DateHelper::isValid('2024-02-29'));
check('year zero', false, fn()=>DateHelper::isValid('0000-01-01'));
check('date trailing', false, fn()=>DateHelper::isValid('2026-12-20 '));
check('month clamp', '2024-02-29', fn()=>DateHelper::addMonths('2024-01-31',1)->format('Y-m-d'));
check('negative month clamp', '2025-02-28', fn()=>DateHelper::addMonths('2025-03-31',-1)->format('Y-m-d'));
check('year overflow', true, fn()=>rejects(fn()=>DateHelper::addMonths('9999-12-01',1)));
check('day rollover', '2027-01-01', fn()=>DateHelper::addDays('2026-12-31',1)->format('Y-m-d'));
check('signed days', -2, fn()=>DateHelper::daysBetween('2026-12-22','2026-12-20'));
check('date words', 'dua puluh desember dua ribu dua puluh enam', fn()=>DateHelper::terbilang('20/12/2026'));
check('day name', 'Minggu, 20 Desember 2026', fn()=>DateHelper::indonesia('2026-12-20',true));
check('end month', '2024-02-29', fn()=>DateHelper::endOfMonth('2024-02-01')->format('Y-m-d'));
check('decimal large add', '9223372036854775808.0100', fn()=>NumberHelper::add('9223372036854775807.9900','0.0200'));
check('decimal signed add', '-0.01', fn()=>NumberHelper::add('-1.01','1.00'));
check('decimal subtract', '-4.25', fn()=>NumberHelper::subtract('1.25','5.50'));
check('decimal multiply', '121932631112635269.00', fn()=>NumberHelper::multiply('123456789','987654321.00'));
check('decimal compare', 0, fn()=>NumberHelper::compare('1.00','1'));
check('negative compare', -1, fn()=>NumberHelper::compare('-10','-2'));
check('negative zero', '0.00', fn()=>NumberHelper::normalize('-000.00'));
check('round half up', '-1.24', fn()=>NumberHelper::round('-1.235',2));
check('round half even down', '2.34', fn()=>NumberHelper::round('2.345',2,'HALF_EVEN'));
check('round half even up', '2.36', fn()=>NumberHelper::round('2.355',2,'HALF_EVEN'));
check('round carry', '1000.00', fn()=>NumberHelper::round('999.999',2));
check('round down', '-1.23', fn()=>NumberHelper::round('-1.239',2,'DOWN'));
check('formatted group', '1.234.567,89', fn()=>NumberHelper::format('1234567.89'));
check('formatted no group', '1234567,89', fn()=>NumberHelper::format('1234567.89',null,',',''));
check('number words', 'seribu seratus sebelas koma nol lima', fn()=>NumberHelper::terbilang('1111.05'));
check('reject float', true, fn()=>rejects(fn()=>NumberHelper::add(0.1,'0.2')));
check('reject scientific', true, fn()=>rejects(fn()=>NumberHelper::normalize('1e6')));
check('overflow', true, fn()=>rejects(fn()=>NumberHelper::add(str_repeat('9',256),'1')));
check('UTF8 length', 3, fn()=>StringHelper::length('王é🙂'));
check('UTF8 substring', 'é🙂', fn()=>StringHelper::substring('王é🙂',1));
check('normalize name', 'henry wijaya', fn()=>StringHelper::normalizeName(" Henry\t Wijaya "));
check('mask', '******7890', fn()=>StringHelper::mask('1234567890'));
check('short mask', '***', fn()=>StringHelper::mask('123'));
check('slug', 'hello-world', fn()=>StringHelper::slug(' Hello, World! '));
check('HTML escape', '&lt;x&gt;', fn()=>StringHelper::escapeHtml('<x>'));
check('edit distance', 3, fn()=>StringHelper::distance('kitten','sitting'));
check('UTF8 distance', 1, fn()=>StringHelper::distance('王小明','王大明'));
check('empty similarity', 100.0, fn()=>StringHelper::similarity('',''));
check('reject invalid UTF8', true, fn()=>rejects(fn()=>StringHelper::length("\xFF")));
check('required zero', true, fn()=>ValidationHelper::required(0));
check('required false', true, fn()=>ValidationHelper::required(false));
check('required whitespace', false, fn()=>ValidationHelper::required('  '));
check('integer reject float', false, fn()=>ValidationHelper::integer(1.0));
check('decimal scale', false, fn()=>ValidationHelper::decimal('1.001',2));
check('email', true, fn()=>ValidationHelper::email('user@example.com'));
check('invalid email', false, fn()=>ValidationHelper::email('user@'));
check('IPv6', true, fn()=>ValidationHelper::ip('::1'));
check('URL scheme', false, fn()=>ValidationHelper::url('ftp://example.com'));
check('URL credentials', false, fn()=>ValidationHelper::url('https://user:pass@example.com'));
check('valid URL', true, fn()=>ValidationHelper::url('https://example.com/path'));
check('invalid date', false, fn()=>ValidationHelper::date('31/02/2026'));
check('mixed date delimiter', false, fn()=>ValidationHelper::date('20/12-2026'));
check('NIK syntax', true, fn()=>ValidationHelper::nik('0123456789012345'));
check('strict enum', false, fn()=>ValidationHelper::oneOf('1',[1]));
check('UTF8 field length', true, fn()=>ValidationHelper::length('王小明',3,3));
check('schema errors', ['email'=>['email'],'name'=>['required','length']], fn()=>ValidationHelper::validate(['email'=>'bad','name'=>''],['email'=>['required','email'],'name'=>['required',['length',1,30]],'optional'=>['integer']]));
check('unknown rule', true, fn()=>rejects(fn()=>ValidationHelper::validate([],['field'=>['unknown']])));
echo "Summary: PASS $pass FAIL $fail\n";
exit($fail ? 1 : 0);
