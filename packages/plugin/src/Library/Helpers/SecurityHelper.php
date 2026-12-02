<?php

namespace Solspace\Freeform\Library\Helpers;

use CraftCms\Cms\Cms;
use CraftCms\Cms\Support\Env;
use CraftCms\Cms\Support\Html;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Encrypts and decrypts sensitive values using Craft's platform keys.
 *
 * Wire format matches Yii 2 / Craft `encryptByKey` (AES-128-CBC + HKDF + HMAC)
 * so payloads encrypted under CRAFT_SECURITY_KEY remain readable without the Yii
 * Security component. When no securityKey is configured, Craft 6 APP_KEY via
 * Laravel Crypt is used instead.
 */
class SecurityHelper
{
    private const CIPHER = 'AES-128-CBC';
    private const BLOCK_SIZE = 16;
    private const KEY_SIZE = 16;
    private const KDF_HASH = 'sha256';
    private const MAC_HASH = 'sha256';
    private const AUTH_KEY_INFO = 'AuthorizationKey';

    /**
     * Returns Craft's legacy security key when one is configured.
     */
    public static function getSecurityKey(): ?string
    {
        $key = Cms::config()->securityKey;
        if (\is_string($key) && '' !== $key) {
            return $key;
        }

        $legacyKey = Env::get('CRAFT_SECURITY_KEY');
        if (\is_string($legacyKey) && '' !== $legacyKey) {
            return $legacyKey;
        }

        $appKey = \function_exists('config') ? config('app.key') : null;

        return \is_string($appKey) && '' !== $appKey ? $appKey : null;
    }

    /**
     * Craft 6 implementation mirroring Yii/Craft `hashData()` used by `redirectInput()` / `|hash`.
     * Craft 6 encrypts redirects with Laravel Crypt (see {@see Html::redirectInput()}).
     */
    public static function hashData(string $data): string
    {
        return Crypt::encrypt($data);
    }

    /**
     * Craft 6 implementation mirroring Yii/Craft `validateData()` — decrypt a `|hash` / `redirectInput()` payload.
     *
     * @return false|string the original string, or false when tampered / undecryptable
     */
    public static function validateData(string $data): false|string
    {
        try {
            $plain = Crypt::decrypt($data);

            return \is_string($plain) ? $plain : false;
        } catch (DecryptException) {
            return false;
        }
    }

    public static function encrypt(string $value, ?string $key = null): string
    {
        if (null !== $key && '' !== $key) {
            return base64_encode(self::encryptByKey($value, $key));
        }

        $securityKey = self::getSecurityKey();
        if (null !== $securityKey) {
            return base64_encode(self::encryptByKey($value, $securityKey));
        }

        return base64_encode(Crypt::encryptString($value));
    }

    public static function decrypt(string $value, ?string $key = null): false|string
    {
        $decoded = base64_decode($value, true);
        if (false === $decoded) {
            return false;
        }

        if (null !== $key && '' !== $key) {
            $decrypted = self::decryptByKey($decoded, $key);
            if (false !== $decrypted) {
                return $decrypted;
            }
        }

        $securityKey = self::getSecurityKey();
        if (null !== $securityKey) {
            $decrypted = self::decryptByKey($decoded, $securityKey);
            if (false !== $decrypted) {
                return $decrypted;
            }
        }

        try {
            return Crypt::decryptString($decoded);
        } catch (DecryptException) {
            return false;
        }
    }

    /** Yii2-compatible encryptByKey (raw binary). */
    public static function encryptByKey(string $data, string $inputKey, ?string $info = null): string
    {
        $keySalt = random_bytes(self::KEY_SIZE);
        $key = hash_hkdf(self::KDF_HASH, $inputKey, self::KEY_SIZE, (string) $info, $keySalt);
        $iv = random_bytes(self::BLOCK_SIZE);
        $encrypted = openssl_encrypt($data, self::CIPHER, $key, \OPENSSL_RAW_DATA, $iv);
        if (false === $encrypted) {
            throw new \RuntimeException('OpenSSL failure on encryption: '.openssl_error_string());
        }

        $authKey = hash_hkdf(self::KDF_HASH, $key, self::KEY_SIZE, self::AUTH_KEY_INFO, '');
        $mac = hash_hmac(self::MAC_HASH, $iv.$encrypted, $authKey, false);

        return $keySalt.$mac.$iv.$encrypted;
    }

    /** Yii2-compatible decryptByKey (raw binary). */
    public static function decryptByKey(string $data, string $inputKey, ?string $info = null): false|string
    {
        if (\strlen($data) < self::KEY_SIZE) {
            return false;
        }

        $keySalt = substr($data, 0, self::KEY_SIZE);
        $key = hash_hkdf(self::KDF_HASH, $inputKey, self::KEY_SIZE, (string) $info, $keySalt);
        $authKey = hash_hkdf(self::KDF_HASH, $key, self::KEY_SIZE, self::AUTH_KEY_INFO, '');

        $payload = self::validateMac(substr($data, self::KEY_SIZE), $authKey);
        if (false === $payload) {
            return false;
        }

        $iv = substr($payload, 0, self::BLOCK_SIZE);
        $encrypted = substr($payload, self::BLOCK_SIZE);
        $decrypted = openssl_decrypt($encrypted, self::CIPHER, $key, \OPENSSL_RAW_DATA, $iv);

        return false === $decrypted ? false : $decrypted;
    }

    private static function validateMac(string $data, string $key): false|string
    {
        $hashLength = \strlen(hash_hmac(self::MAC_HASH, '', '', false));
        if (\strlen($data) < $hashLength) {
            return false;
        }

        $hash = substr($data, 0, $hashLength);
        $pure = substr($data, $hashLength);
        $calculated = hash_hmac(self::MAC_HASH, $pure, $key, false);

        return hash_equals($hash, $calculated) ? $pure : false;
    }
}
