<?php

declare(strict_types=1);

// Vendor-only tool. Do not distribute to customers or expose as a public endpoint.
require_once __DIR__ . '/LicenseHelper.php';

final class LicenseIssuer
{
    /** @return array{privateKey:string,publicKey:string} */
    public static function generateKeyPair(#[SensitiveParameter] string $passphrase): array
    {
        if (!extension_loaded('openssl') || strlen($passphrase) < 12) {
            throw new InvalidArgumentException('OpenSSL and a passphrase of at least 12 bytes are required.');
        }
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 3072]);
        if ($key === false || !openssl_pkey_export($key, $privateKey, $passphrase)) {
            throw new RuntimeException('Cannot generate license key pair.');
        }
        $details = openssl_pkey_get_details($key);
        if ($details === false) {
            throw new RuntimeException('Cannot export license public key.');
        }
        return ['privateKey' => $privateKey, 'publicKey' => $details['key']];
    }

    /** Issue or renew a license by signing its inclusive expiry date. */
    public static function issue(string $expiresOn, #[SensitiveParameter] string $privateKeyPem, #[SensitiveParameter] string $passphrase = ''): string
    {
        $payload = LicenseHelper::signingPayload($expiresOn);
        if (!extension_loaded('openssl') || strlen($privateKeyPem) > 16384) {
            throw new RuntimeException('Invalid license signing configuration.');
        }
        $key = openssl_pkey_get_private($privateKeyPem, $passphrase);
        $details = $key === false ? false : openssl_pkey_get_details($key);
        if ($details === false || $details['type'] !== OPENSSL_KEYTYPE_RSA || $details['bits'] < 2048 || $details['bits'] > 8192
            || !openssl_sign($payload, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Cannot sign license.');
        }
        return json_encode(['version' => 1, 'expires_on' => $expiresOn, 'signature' => base64_encode($signature)], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    }
}
