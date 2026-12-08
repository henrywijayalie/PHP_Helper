<?php

declare(strict_types=1);

/** Offline, expiry-only license verification. Loading this file has no side effects. */
final class LicenseHelper
{
    private const MAX_LICENSE = 8192;
    private const MAX_KEY = 16384;

    /** @internal Shared signing format, independent of JSON field order. */
    public static function signingPayload(string $expiresOn): string
    {
        if (!preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $expiresOn, $m)
            || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            throw new InvalidArgumentException('Invalid license expiry date.');
        }
        return "PHP_HELPER_LICENSE_V1\n" . $expiresOn;
    }

    /** @return array{valid:bool,status:string,expiresOn:?string} */
    private static function result(string $status, ?string $expiresOn = null): array
    {
        return ['valid' => $status === 'VALID', 'status' => $status, 'expiresOn' => $expiresOn];
    }

    /** Verify signed JSON. The last valid day is inclusive in the specified timezone. */
    public static function verify(
        string $license,
        string $publicKeyPem,
        string $timezone = 'Asia/Jakarta',
        ?DateTimeImmutable $now = null,
    ): array {
        if (!extension_loaded('openssl') || strlen($publicKeyPem) > self::MAX_KEY) {
            return self::result('CONFIG_ERROR');
        }
        try {
            $zone = new DateTimeZone($timezone);
            $key = openssl_pkey_get_public($publicKeyPem);
            $details = $key === false ? false : openssl_pkey_get_details($key);
            if ($details === false || $details['type'] !== OPENSSL_KEYTYPE_RSA || $details['bits'] < 2048 || $details['bits'] > 8192) {
                return self::result('CONFIG_ERROR');
            }
        } catch (Throwable) {
            return self::result('CONFIG_ERROR');
        }
        if (strlen($license) > self::MAX_LICENSE) {
            return self::result('INVALID');
        }
        try {
            $data = json_decode($license, true, 4, JSON_THROW_ON_ERROR);
            if (!is_array($data) || count($data) !== 3 || ($data['version'] ?? null) !== 1
                || !is_string($data['expires_on'] ?? null) || !is_string($data['signature'] ?? null)) {
                return self::result('INVALID');
            }
            $payload = self::signingPayload($data['expires_on']);
            $signature = base64_decode($data['signature'], true);
            if ($signature === false || base64_encode($signature) !== $data['signature']
                || strlen($signature) !== intdiv($details['bits'] + 7, 8)) {
                return self::result('INVALID');
            }
            $verified = openssl_verify($payload, $signature, $key, OPENSSL_ALGO_SHA256);
            if ($verified !== 1) {
                return self::result($verified === 0 ? 'INVALID' : 'CONFIG_ERROR');
            }
            $today = ($now ?? new DateTimeImmutable('now', $zone))->setTimezone($zone)->format('Y-m-d');
            return self::result(strcmp($today, $data['expires_on']) <= 0 ? 'VALID' : 'EXPIRED', $data['expires_on']);
        } catch (Throwable) {
            return self::result('INVALID');
        }
    }

    /** Paths are trusted local configuration, never request parameters. */
    public static function verifyFile(
        string $licensePath,
        string $publicKeyPath,
        string $timezone = 'Asia/Jakarta',
        ?DateTimeImmutable $now = null,
    ): array {
        $key = self::readLocal($publicKeyPath, self::MAX_KEY);
        if ($key === null) {
            return self::result('CONFIG_ERROR');
        }
        if (!self::localPath($licensePath)) {
            return self::result('INVALID');
        }
        if (!is_file($licensePath)) {
            return self::result('MISSING');
        }
        $license = self::readLocal($licensePath, self::MAX_LICENSE);
        return $license === null ? self::result('INVALID') : self::verify($license, $key, $timezone, $now);
    }

    private static function localPath(string $path): bool
    {
        return $path !== '' && !str_contains($path, "\0") && !str_contains($path, '://');
    }

    private static function readLocal(string $path, int $limit): ?string
    {
        if (!self::localPath($path) || !is_file($path) || !is_readable($path)) {
            return null;
        }
        $content = @file_get_contents($path, false, null, 0, $limit + 1);
        return is_string($content) && strlen($content) <= $limit ? $content : null;
    }

    /** Optional guard: caller handles exception and selects its UI/API response. */
    public static function requireValidFile(string $licensePath, string $publicKeyPath, string $timezone = 'Asia/Jakarta'): array
    {
        $result = self::verifyFile($licensePath, $publicKeyPath, $timezone);
        if (!$result['valid']) {
            throw new RuntimeException('Application license: ' . $result['status']);
        }
        return $result;
    }
}
