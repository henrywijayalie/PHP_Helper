<?php

declare(strict_types=1);

/**
 * Native, versioned authenticated encryption and cryptographic utilities.
 * No initialization, implicit key storage, network or environment access.
 */
final class EncryptionHelper
{
    private const PREFIX = 'PHE1.';
    private const CIPHER = 'aes-256-gcm';
    private const MAX_DATA = 16 * 1024 * 1024;
    private const MAX_AAD = 65536;
    private const PASSWORD_OPTIONS = ['memory_cost'=>65536, 'time_cost'=>3];

    private function __construct() {}

    /** A 256-bit random key, represented by exactly 64 hexadecimal characters. */
    public static function generateKey(): string
    {
        return bin2hex(random_bytes(32));
    }

    private static function key(#[\SensitiveParameter] string $key): string
    {
        if (!preg_match('/\A[0-9a-fA-F]{64}\z/', $key)) {
            throw new InvalidArgumentException('Expected a 256-bit hexadecimal key.');
        }
        return hex2bin($key);
    }

    private static function requireCipher(): void
    {
        if (!function_exists('openssl_encrypt') || !function_exists('openssl_decrypt')
            || !function_exists('openssl_cipher_iv_length')
            || openssl_cipher_iv_length(self::CIPHER) !== 12) {
            throw new RuntimeException('AES-256-GCM is unavailable.');
        }
    }

    private static function aad(#[\SensitiveParameter] string $aad): string
    {
        if (strlen($aad)>self::MAX_AAD) {
            throw new InvalidArgumentException('Encryption context exceeds size limit.');
        }
        // Bind the envelope version and the caller's exact context to authentication.
        return self::PREFIX . $aad;
    }

    private static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /**
     * Binary-safe string encryption. Fresh random 96-bit nonce per call;
     * full 128-bit authentication tag. Returns printable PHE1 envelope.
     */
    public static function encrypt(
        #[\SensitiveParameter] string $data,
        #[\SensitiveParameter] string $key,
        #[\SensitiveParameter] string $aad=''
    ): string {
        if (strlen($data)>self::MAX_DATA) {
            throw new InvalidArgumentException('Plaintext exceeds size limit.');
        }
        $rawKey=self::key($key);
        $context=self::aad($aad);
        self::requireCipher();
        $nonce=random_bytes(12);
        $tag='';
        $ciphertext=openssl_encrypt($data, self::CIPHER, $rawKey, OPENSSL_RAW_DATA, $nonce, $tag, $context, 16);
        if ($ciphertext===false || strlen($tag)!==16 || strlen($ciphertext)!==strlen($data)) {
            throw new RuntimeException('Encryption failed.');
        }
        return self::PREFIX . self::base64url($nonce . $tag . $ciphertext);
    }

    /** Throws UnexpectedValueException for malformed or unauthenticated envelopes; never returns partial plaintext. */
    public static function decrypt(
        #[\SensitiveParameter] string $data,
        #[\SensitiveParameter] string $key,
        #[\SensitiveParameter] string $aad=''
    ): string {
        $rawKey=self::key($key);
        $context=self::aad($aad);
        self::requireCipher();
        $prefixLength=strlen(self::PREFIX);
        $maxLength=$prefixLength+4*intdiv(self::MAX_DATA+28+2,3);
        if (strlen($data)>$maxLength || !str_starts_with($data,self::PREFIX)) {
            throw new UnexpectedValueException('Invalid encrypted data.');
        }
        $payload=substr($data,$prefixLength);
        // Reject whitespace, padding, noncanonical representations and invalid bytes.
        if ($payload==='' || strspn($payload,'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_')!==strlen($payload)) {
            throw new UnexpectedValueException('Invalid encrypted data.');
        }
        $raw=base64_decode(strtr($payload,'-_','+/'),true);
        if ($raw===false || strlen($raw)<28 || strlen($raw)>self::MAX_DATA+28
            || self::base64url($raw)!==$payload) {
            throw new UnexpectedValueException('Invalid encrypted data.');
        }
        $nonce=substr($raw,0,12);
        $tag=substr($raw,12,16);
        $ciphertext=substr($raw,28);
        $plaintext=openssl_decrypt($ciphertext,self::CIPHER,$rawKey,OPENSSL_RAW_DATA,$nonce,$tag,$context);
        if ($plaintext===false) {
            throw new UnexpectedValueException('Invalid encrypted data.');
        }
        return $plaintext;
    }

    private static function digest(string $algorithm): string
    {
        if (!in_array($algorithm,['sha256','sha512'],true)) {
            throw new InvalidArgumentException('Supported algorithms: sha256, sha512.');
        }
        return $algorithm;
    }

    /** Unkeyed checksum only, not a password hash or proof of authenticity. */
    public static function hash(#[\SensitiveParameter] string $data,string $algorithm='sha256'): string
    {
        return hash(self::digest($algorithm),$data);
    }

    /** Use an independent random HMAC key, not the encryption key. Lowercase hexadecimal result. */
    public static function hmac(
        #[\SensitiveParameter] string $data,
        #[\SensitiveParameter] string $key,
        string $algorithm='sha256'
    ): string {
        return hash_hmac(self::digest($algorithm),$data,self::key($key));
    }

    public static function verifyHmac(
        #[\SensitiveParameter] string $data,
        #[\SensitiveParameter] string $key,
        string $signature,
        string $algorithm='sha256'
    ): bool {
        return hash_equals(self::hmac($data,$key,$algorithm),$signature);
    }

    private static function passwordInput(#[\SensitiveParameter] string $password): bool
    {
        return strlen($password)<=1024 && !str_contains($password,"\0");
    }

    private static function requireArgon2id(): void
    {
        if (!in_array('argon2id',password_algos(),true)) {
            throw new RuntimeException('Argon2id password hashing is unavailable.');
        }
    }

    /** Explicit Argon2id policy; no silent fallback to weaker algorithms. */
    public static function hashPassword(#[\SensitiveParameter] string $password): string
    {
        if ($password==='' || !self::passwordInput($password)) {
            throw new InvalidArgumentException('Invalid password input.');
        }
        self::requireArgon2id();
        return password_hash($password,PASSWORD_ARGON2ID,self::PASSWORD_OPTIONS);
    }

    /** Hash must come from trusted application storage, never from a client. */
    public static function verifyPassword(
        #[\SensitiveParameter] string $password,
        #[\SensitiveParameter] string $hash
    ): bool {
        if (!self::passwordInput($password) || strlen($hash)>1024) {
            return false;
        }
        $info=password_get_info($hash);
        if (!in_array($info['algoName'],['argon2id','argon2i','bcrypt'],true)) {
            return false;
        }
        // Bcrypt silently truncates after 72 bytes. Refuse ambiguous legacy input.
        if ($info['algoName']==='bcrypt' && strlen($password)>72) {
            return false;
        }
        return password_verify($password,$hash);
    }

    public static function needsRehash(#[\SensitiveParameter] string $hash): bool
    {
        self::requireArgon2id();
        return password_needs_rehash($hash,PASSWORD_ARGON2ID,self::PASSWORD_OPTIONS);
    }

    /** 16-64 random bytes, encoded as 32-128 lowercase hexadecimal characters. */
    public static function generateToken(int $bytes=32): string
    {
        if ($bytes<16 || $bytes>64) {
            throw new InvalidArgumentException('Token length must be 16-64 bytes.');
        }
        return bin2hex(random_bytes($bytes));
    }

    /** Random decimal OTP, including leading zeros. Application owns TTL, attempts and single-use enforcement. */
    public static function generateOTP(int $digits=6): string
    {
        if ($digits<6 || $digits>10) {
            throw new InvalidArgumentException('OTP length must be 6-10 digits.');
        }
        $otp='';
        for ($i=0;$i<$digits;$i++) {
            $otp.=(string)random_int(0,9);
        }
        return $otp;
    }
}
