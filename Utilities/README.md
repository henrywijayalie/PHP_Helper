# PHP Native Utilities V1

PHP 8.2+, standalone classes, no Composer or third-party runtime dependencies. Load only the helper needed. No changes to PHP configuration, timezone, or globals on require. Developer input and rule definitions are trusted configuration. No database dependency.

```php
require_once 'DateHelper.php';
require_once 'NumberHelper.php';
require_once 'StringHelper.php';
require_once 'ValidationHelper.php';

DateHelper::toCore('20/12/2026'); // '20261220'
DateHelper::terbilang('20-12-2026'); // dua puluh desember dua ribu dua puluh enam
NumberHelper::add('9223372036854775807.99', '0.02'); // '9223372036854775808.01'
NumberHelper::round('2.345', 2, 'HALF_EVEN'); // '2.34'
StringHelper::mask('1234567890'); // '******7890'
StringHelper::similarity('Henry Wijaya', 'Henry Wijaya'); // 100.0
$errors = ValidationHelper::validate($_POST, [
    'email' => ['required', 'email'],
    'amount' => ['required', ['decimal', 2]],
    'name' => ['required', ['length', 1, 100]],
]);
```

## API

- DateHelper: parse, isValid, format, toCore, day, month, year, monthName, dayName, indonesia, terbilang, addDays, addMonths, daysBetween, startOfMonth, endOfMonth. Calendar dates only, year 0001–9999; accepts YYYY-MM-DD, YYYYMMDD, DD-MM-YYYY, DD/MM/YYYY. Strings use Asia/Jakarta by default; DateTimeInterface preserves its zone unless explicitly converted with parse. addMonths clamps day to month end. Pass quoted strings, not arithmetic expressions.
- NumberHelper: normalize, compare, add, subtract, multiply, round, format, terbilang. Exact decimal strings or PHP integers, maximum 256 digits and 128 fractional digits; results preserve scale within bounds. Floats, exponent notation and locale input separators are rejected. HALF_UP ties away from zero, HALF_EVEN ties to even, DOWN toward zero. Default format uses Indonesian grouping and decimal comma; pass empty group separator to disable thousands grouping. Terbilang supports up to 24 integer digits, reads each fractional digit. No division, percentage, currency conversion or financial policy engine in V1.
- StringHelper: length, substring, normalizeWhitespace, normalizeName, mask, slug, escapeHtml, distance, similarity. Valid UTF-8, code points rather than grapheme clusters; no Unicode normalization, full Unicode case folding, or transliteration. Name normalization lowercases ASCII only. Edit distance is limited to 2048 code points each, other validated string inputs to 1 MiB. Similarity is not identity verification. HTML escape is only for HTML text/quoted attribute contexts, not JS/CSS/URL contexts.
- ValidationHelper: required, integer, decimal, email, ip, url, date, length, oneOf, nik, validate. Validation does not mutate data. Integer checks syntax not PHP integer range; NIK checks 16 digits only; URL checks HTTP(S) syntax and rejects credentials, not SSRF or destination safety. Missing/null optional fields skipped; present empty strings validated. Unknown rules throw. Whitelist accepted request fields separately; validation is not authorization, SQL injection or XSS protection.

## Tests

Run `php UtilitiesTest.php`. It exits nonzero on failure. `TEST_REPORT.txt` contains the actual local PHP 8.4.24 CLI results. PHP 8.2/8.3 and Windows runtime tests remain NOT TESTED. No benchmark or production certification is claimed.
