<?php

declare(strict_types=1);

/** File-only, immutable configuration. Does not read or modify process environment. */
final class EnvHelper
{
    private const MAX_BYTES = 65536;
    private const MAX_KEYS = 1024;

    private function __construct(private readonly array $values) {}

    public static function load(string $path): self
    {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '://')) {
            throw new InvalidArgumentException('Invalid configuration path.');
        }
        $real = realpath($path);
        if ($real === false || !is_file($real) || !is_readable($real)) {
            throw new RuntimeException('Configuration file is missing or unreadable.');
        }
        $raw = file_get_contents($real, false, null, 0, self::MAX_BYTES + 1);
        if ($raw === false || strlen($raw) > self::MAX_BYTES) {
            throw new RuntimeException('Cannot read configuration or file exceeds size limit.');
        }
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }
        $raw = str_replace("\r\n", "\n", $raw);
        if (preg_match('//u', $raw) !== 1 || preg_match('/[\x00-\x08\x0B-\x1F\x7F]/', $raw)) {
            throw new InvalidArgumentException('Invalid UTF-8 or control character in configuration.');
        }
        $values = [];
        foreach (explode("\n", $raw) as $i => $line) {
            $line = trim($line, " \t");
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            $number = $i + 1;
            if (!preg_match('/\A([A-Z_][A-Z0-9_]*)[ \t]*=[ \t]*(.*)\z/', $line, $match)) {
                throw new InvalidArgumentException('Invalid configuration assignment at line ' . $number . '.');
            }
            $key = $match[1];
            if (array_key_exists($key, $values) || count($values) >= self::MAX_KEYS) {
                throw new InvalidArgumentException('Duplicate key or key limit at line ' . $number . '.');
            }
            $values[$key] = self::parseValue($match[2], $number);
        }
        return new self($values);
    }

    private static function parseValue(string $value, int $line): string
    {
        if ($value === '') {
            return '';
        }
        $quote = $value[0];
        if ($quote !== "'" && $quote !== '"') {
            $value = preg_replace('/(?:\A|[ \t]+)#.*\z/', '', $value);
            if (str_contains($value, "'") || str_contains($value, '"')) {
                throw new InvalidArgumentException('Unexpected quote at line ' . $line . '.');
            }
            return rtrim($value, " \t");
        }
        $result = '';
        $length = strlen($value);
        for ($i = 1; $i < $length; ++$i) {
            $char = $value[$i];
            if ($quote === '"' && $char === '\\') {
                if (++$i >= $length || !in_array($value[$i], ['\\', '"'], true)) {
                    throw new InvalidArgumentException('Unsupported escape at line ' . $line . '.');
                }
                $result .= $value[$i];
            } elseif ($char === $quote) {
                if (!preg_match('/\A(?:[ \t]*|[ \t]+#.*)\z/', substr($value, $i + 1))) {
                    throw new InvalidArgumentException('Unexpected content at line ' . $line . '.');
                }
                return $result;
            } else {
                $result .= $char;
            }
        }
        throw new InvalidArgumentException('Unclosed quote at line ' . $line . '.');
    }

    private static function checkKey(string $key): void
    {
        if (!preg_match('/\A[A-Z_][A-Z0-9_]*\z/', $key)) {
            throw new InvalidArgumentException('Invalid configuration key.');
        }
    }

    public function has(string $key): bool
    {
        self::checkKey($key);
        return array_key_exists($key, $this->values);
    }

    public function get(string $key, ?string $default = null): ?string
    {
        return $this->has($key) ? $this->values[$key] : $default;
    }

    public function required(string $key, bool $allowEmpty = false): string
    {
        $value = $this->get($key);
        if ($value === null || (!$allowEmpty && trim($value) === '')) {
            throw new RuntimeException('Required configuration missing or empty: ' . $key);
        }
        return $value;
    }

    public function getInt(string $key, ?int $default = null): int
    {
        $value = $this->get($key);
        if ($value === null && $default !== null) {
            return $default;
        }
        if ($value === null || !preg_match('/\A-?(?:0|[1-9][0-9]*)\z/', $value)
            || ($number = filter_var($value, FILTER_VALIDATE_INT)) === false) {
            throw new InvalidArgumentException('Expected integer configuration: ' . $key);
        }
        return $number;
    }

    public function getBool(string $key, ?bool $default = null): bool
    {
        $value = $this->get($key);
        if ($value === null && $default !== null) {
            return $default;
        }
        return match (strtolower($value ?? '')) {
            'true', '1', 'yes', 'on' => true,
            'false', '0', 'no', 'off' => false,
            default => throw new InvalidArgumentException('Expected boolean configuration: ' . $key),
        };
    }

    /** Avoid accidental value disclosure via var_dump. Do not serialize configuration objects. */
    public function __debugInfo(): array
    {
        return ['keys' => array_keys($this->values)];
    }

    public function __serialize(): array
    {
        throw new LogicException('Configuration objects cannot be serialized.');
    }

    public function __unserialize(array $data): void
    {
        throw new LogicException('Configuration objects cannot be unserialized.');
    }
}
