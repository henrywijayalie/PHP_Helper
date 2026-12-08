<?php

declare(strict_types=1);

/** Pure input validation. No coercion, sanitization or authorization. */
final class ValidationHelper
{
    public static function required(mixed $value): bool
    {
        return $value !== null && (!is_string($value) || trim($value) !== '') && (!is_array($value) || $value !== []);
    }
    public static function integer(mixed $value): bool
    {
        return is_int($value) || (is_string($value) && strlen($value) <= 256 && preg_match('/\A[+-]?[0-9]+\z/', $value) === 1);
    }
    /** Syntax validation only; no float coercion and no locale separators. */
    public static function decimal(mixed $value, ?int $maxScale = null): bool
    {
        if ($maxScale !== null && ($maxScale < 0 || $maxScale > 128)) { throw new InvalidArgumentException('Invalid scale.'); }
        if (!is_int($value) && !is_string($value)) { return false; }
        $value = (string)$value;
        if (strlen($value) > 258 || preg_match('/\A[+-]?([0-9]+)(?:\.([0-9]+))?\z/', $value, $m) !== 1) { return false; }
        return strlen($m[1] . ($m[2] ?? '')) <= 256 && strlen($m[2] ?? '') <= ($maxScale ?? 128);
    }
    public static function email(mixed $value): bool
    {
        return is_string($value) && strlen($value) <= 254 && filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }
    public static function ip(mixed $value): bool
    {
        return is_string($value) && strlen($value) <= 45 && filter_var($value, FILTER_VALIDATE_IP) !== false;
    }
    /** Syntax only. Does not establish safe outbound destination or prevent SSRF. */
    public static function url(mixed $value): bool
    {
        if (!is_string($value) || strlen($value) > 2048 || filter_var($value, FILTER_VALIDATE_URL) === false) { return false; }
        $parts = parse_url($value);
        return is_array($parts) && in_array(strtolower($parts['scheme'] ?? ''), ['http','https'], true)
            && isset($parts['host']) && !isset($parts['user']) && !isset($parts['pass']);
    }
    public static function date(mixed $value): bool
    {
        if (!is_string($value)) { return false; }
        if (preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $value, $m) || preg_match('/\A([0-9]{4})([0-9]{2})([0-9]{2})\z/', $value, $m)) {
            return checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
        }
        if (preg_match('~\A([0-9]{2})([-/])([0-9]{2})\2([0-9]{4})\z~', $value, $m)) {
            return checkdate((int)$m[3], (int)$m[1], (int)$m[4]);
        }
        return false;
    }
    public static function length(mixed $value, int $min = 0, int $max = 1048576): bool
    {
        if ($min < 0 || $max < $min || $max > 1048576) { throw new InvalidArgumentException('Invalid length limits.'); }
        if (!is_string($value) || strlen($value) > 1048576 || preg_match('//u', $value) !== 1) { return false; }
        $n = preg_match_all('/./us', $value);
        return $n >= $min && $n <= $max;
    }
    public static function oneOf(mixed $value, array $allowed): bool { return in_array($value, $allowed, true); }
    /** NIK syntax only, not government registry verification. */
    public static function nik(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[0-9]{16}\z/', $value) === 1;
    }
    /** Field rules: ['field' => ['required', 'email']] or ['field' => [['length', 1, 50]]].
     * Missing/null optional values are skipped; empty string is validated if present.
     * Returns field => list of rule names that failed. Unknown rules are programmer errors.
     */
    public static function validate(array $data, array $schema): array
    {
        $errors = [];
        $methods = ['required','integer','decimal','email','ip','url','date','length','oneOf','nik'];
        foreach ($schema as $field => $rules) {
            if (!is_string($field) || !is_array($rules) || !array_is_list($rules)) { throw new InvalidArgumentException('Invalid field rules.'); }
            $value = $data[$field] ?? null;
            foreach ($rules as $rule) {
                $parts = is_string($rule) ? [$rule] : $rule;
                if (!is_array($parts) || !array_is_list($parts) || !in_array($parts[0] ?? null, $methods, true)) { throw new InvalidArgumentException('Unknown validation rule.'); }
                $method = array_shift($parts);
                if ($value === null && $method !== 'required') { continue; }
                if (!self::$method($value, ...$parts)) { $errors[$field][] = $method; }
            }
        }
        return $errors;
    }
}
