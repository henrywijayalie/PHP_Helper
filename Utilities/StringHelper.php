<?php

declare(strict_types=1);

/** UTF-8 code-point operations; no implicit transliteration or Unicode normalization. */
final class StringHelper
{
    private const MAX_BYTES = 1048576;
    private static function check(string $value): void
    {
        if (strlen($value) > self::MAX_BYTES || preg_match('//u', $value) !== 1) {
            throw new InvalidArgumentException('Invalid UTF-8 or string too large.');
        }
    }
    private static function chars(string $value): array
    {
        self::check($value);
        return preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);
    }
    public static function length(string $value): int
    {
        self::check($value);
        return preg_match_all('/./us', $value);
    }
    public static function substring(string $value, int $offset, ?int $length = null): string
    {
        return implode('', array_slice(self::chars($value), $offset, $length));
    }
    public static function normalizeWhitespace(string $value): string
    {
        self::check($value);
        return trim(preg_replace('/[\p{Z}\s]+/u', ' ', $value), ' ');
    }
    /** Lowercase ASCII only, explicitly preserving non-ASCII letters. */
    public static function normalizeName(string $value): string
    {
        return strtolower(self::normalizeWhitespace($value));
    }
    public static function mask(string $value, int $visibleStart = 0, int $visibleEnd = 4): string
    {
        if ($visibleStart < 0 || $visibleEnd < 0) { throw new InvalidArgumentException('Invalid mask lengths.'); }
        $chars = self::chars($value); $n = count($chars);
        if ($n === 0) { return ''; }
        // Always hide at least one character, even for short values.
        if ($visibleStart >= $n || $visibleEnd >= $n - $visibleStart) { return str_repeat('*', $n); }
        return implode('', array_slice($chars, 0, $visibleStart)) . str_repeat('*', $n - $visibleStart - $visibleEnd)
            . ($visibleEnd ? implode('', array_slice($chars, -$visibleEnd)) : '');
    }
    /** ASCII slug only; non-ASCII letters are removed, not transliterated. */
    public static function slug(string $value): string
    {
        self::check($value);
        return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($value)), '-');
    }
    public static function escapeHtml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
    /** Exact edit distance, O(m*n) time, O(min(m,n)) working space. Bounded to 2048 code points each. */
    public static function distance(string $a, string $b): int
    {
        if (self::length($a) > 2048 || self::length($b) > 2048) { throw new InvalidArgumentException('Similarity input too long.'); }
        $a = self::chars($a); $b = self::chars($b);
        if (count($a) < count($b)) { [$a, $b] = [$b, $a]; }
        $n = count($b); $prev = range(0, $n);
        foreach ($a as $i => $char) {
            $curr = [$i + 1];
            for ($j = 1; $j <= $n; ++$j) {
                $curr[$j] = min($prev[$j] + 1, $curr[$j-1] + 1, $prev[$j-1] + ($char === $b[$j-1] ? 0 : 1));
            }
            $prev = $curr;
        }
        return $prev[$n];
    }
    /** Percentage 0..100; exact matches = 100. Not an identity or biometric decision. */
    public static function similarity(string $a, string $b): float
    {
        $max = max(self::length($a), self::length($b));
        return $max === 0 ? 100.0 : 100.0 * (1 - self::distance($a, $b) / $max);
    }
}
