# EncryptionHelper V1

Standalone PHP 8.2+ cryptographic helper. Native OpenSSL AES-256-GCM, hash, HMAC, Argon2id and cryptographically secure random generators. No Composer, Sodium, OS environment variables or automatic key generation at include time. OpenSSL required for encrypt/decrypt; Argon2id-capable PHP for password hash/rehash. Other methods work without OpenSSL. No network or storage side effects.

## Usage

Generate a key once in a trusted private admin environment with EncryptionHelper::generateKey(), then store it in a secret manager or private .env with restrictive permissions. Never generate a replacement on every request; losing the key loses access to data.

```php
require_once __DIR__.'/PHP_Helper/helper.php';
$env = EnvHelper::load(__DIR__.'/../private/.env');
$key = $env->required('APP_ENCRYPTION_KEY');
$encrypted = EncryptionHelper::encrypt('3273011234567890', $key, aad:'nasabah:NIK');
$decrypted = EncryptionHelper::decrypt($encrypted, $key, aad:'nasabah:NIK');
```

## API

| Method | Contract |
|---|---|
| generateKey(): string | 32 random bytes as 64 hex characters |
| encrypt(data, key, aad=''): string | AES-256-GCM; printable PHE1 envelope |
| decrypt(data, key, aad=''): string | exact plaintext; throws on failure, never partial plaintext |
| hash(data, algorithm='sha256'): string | unkeyed SHA-256/SHA-512 hexadecimal checksum |
| hmac(data, key, algorithm='sha256'): string | HMAC with separate random 256-bit hex key |
| verifyHmac(data, key, signature, algorithm='sha256'): bool | constant-time digest comparison |
| hashPassword(password): string | Argon2id; 64 MiB, 3 iterations; throws if unsupported |
| verifyPassword(password, hash): bool | Argon2id, Argon2i and legacy bcrypt; stored hashes only |
| needsRehash(hash): bool | compare with current Argon2id policy |
| generateToken(bytes=32): string | 16–64 random bytes, hex encoded |
| generateOTP(digits=6): string | 6–10 random decimal digits, including leading zero |

Strings are binary safe for encryption. Limit 16 MiB plaintext and 64 KiB AAD. For data larger than that, do not split into independent encrypted blocks without a protocol that authenticates ordering, finality and length. Authenticated streaming file encryption/decryption is deferred to FileHelper integration. Password input max 1024 bytes, NUL rejected; empty new passwords rejected. Application owns length/complexity policy, rate limiting, resource limits, authentication and OTP expiry, attempt counts and one-time use. Verify only trusted stored hashes; hostile Argon2 parameters can exhaust resources. Bcrypt migration rejects passwords exceeding 72 bytes to avoid silent truncation.

## Wire format

PHE1. + canonical unpadded base64url(nonce[12] || tag[16] || ciphertext). Key exactly 64 hexadecimal characters (32 bytes decoded, no padding/truncation or passphrase derivation). Authenticated data is the ASCII prefix PHE1. followed by exact caller AAD bytes. Random nonce each encryption; enforce per-key usage limits and rotate keys according to application policy. Never reuse a nonce deliberately. Key/AAD mismatch, corruption, invalid tag, malformed envelope or unknown version fail with UnexpectedValueException (invalid key/context configuration uses InvalidArgumentException). AAD is not secret or automatically serialized. Supply same AAD on decrypt; use record/application identity where appropriate to prevent ciphertext swapping. Store application-managed key ID alongside ciphertext and retain old keys until re-encryption succeeds. No automatic key rotation or key storage in V1.

## Future license integration

Existing LicenseHelper V3 and vendor LicenseIssuer use PHL3. PHE1 is deliberately different and does not decrypt PHL3 licenses. No existing license file, protocol, registry or enforcement is changed. A future vendor-side migration can use EncryptionHelper for encrypted license payloads, with explicit version routing and migration tests. Never distribute a symmetric vendor signing/issuance/decryption key with a customer app: anyone holding it can generate authentic ciphertext. For offline authenticity, use a separate asymmetric signature design (vendor private signing key, customer public verification key). Encryption is not license authorization. Continue validating registration, validity dates, revocation and session state through LicenseHelper V3.

## Verification

Run php EncryptionHelper/EncryptionHelperTest.php from developer checkout. CI verifies PHP 8.2–8.5, hub loading and extracted runtime archive. No test-runner dependency in customer runtime. This implementation needs independent security review before production banking deployment. PHP manual: https://www.php.net/manual/en/function.openssl-encrypt.php and https://www.php.net/manual/en/function.openssl-decrypt.php .
