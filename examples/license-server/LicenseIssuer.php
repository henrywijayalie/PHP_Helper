<?php
declare(strict_types=1);

/** Vendor-only. AES-GCM payload; registry membership is the authorization proof. */
final class LicenseIssuer
{
    public static function issue(string $userId,string $start,string $end,#[SensitiveParameter] string $keyHex): string
    {
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9_.-]{0,127}\z/',$userId) || !self::date($start) || !self::date($end) || $start>$end)
            throw new InvalidArgumentException('Invalid customer ID or date range.');
        if (!extension_loaded('openssl') || !preg_match('/\A[0-9a-fA-F]{64}\z/',$keyHex))
            throw new InvalidArgumentException('A 32-byte hexadecimal encryption key is required.');
        $nonce=random_bytes(12);
        $cipher=openssl_encrypt($userId.'|'.$start.'|'.$end,'aes-256-gcm',hex2bin($keyHex),OPENSSL_RAW_DATA,$nonce,$tag,'PHL3',16);
        if ($cipher===false || strlen($tag)!==16) throw new RuntimeException('License encryption failed.');
        return base64_encode('PHL3'.$nonce.$tag.$cipher);
    }
    private static function date(string $s): bool
    {
        return preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/',$s,$m)===1 && (int)$m[1]>=2000 && (int)$m[1]<=9998 && checkdate((int)$m[2],(int)$m[3],(int)$m[1]);
    }
}
