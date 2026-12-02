<?php

namespace App\Support\Files;

use RuntimeException;

/**
 * Encryption of stored files (AES-256-GCM). A stored file starts with a 4-byte marker naming the key it was sealed with:
 *   GSF1  the FILES_KEY in .env (a key for files only, kept out of the database)
 *   GSF0  a key derived from APP_KEY, used only if FILES_KEY is not set
 * followed by the 12-byte nonce, the 16-byte tag and the ciphertext. A file without a marker is an older, unencrypted
 * file and is read as it is (php artisan books:encrypt-files seals those).
 */
class FileCipher
{
    private const NONCE = 12;

    private const TAG = 16;

    public static function seal(string $plain): string
    {
        [$marker, $key] = self::current();
        $nonce = random_bytes(self::NONCE);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $marker, self::TAG);
        if ($cipher === false) {
            throw new RuntimeException('The file could not be encrypted.');
        }

        return $marker.$nonce.$tag.$cipher;
    }

    public static function open(string $stored): string
    {
        $marker = substr($stored, 0, 4);
        if (! self::isSealed($stored)) {
            return $stored;   // an older file, not yet encrypted
        }
        $key = self::key($marker);
        $nonce = substr($stored, 4, self::NONCE);
        $tag = substr($stored, 4 + self::NONCE, self::TAG);
        $plain = openssl_decrypt(substr($stored, 4 + self::NONCE + self::TAG), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $marker);
        if ($plain === false) {
            throw new RuntimeException('The file could not be decrypted: the key does not match, or the file has been changed.');
        }

        return $plain;
    }

    public static function isSealed(string $stored): bool
    {
        return strlen($stored) >= 4 + self::NONCE + self::TAG && in_array(substr($stored, 0, 4), ['GSF1', 'GSF0'], true);
    }

    /** @return array{0: string, 1: string} marker and key for new files */
    private static function current(): array
    {
        return self::filesKey() !== null ? ['GSF1', self::filesKey()] : ['GSF0', self::appDerived()];
    }

    private static function key(string $marker): string
    {
        if ($marker === 'GSF1') {
            return self::filesKey() ?? throw new RuntimeException('This file was encrypted with FILES_KEY, which is not set in .env.');
        }

        return self::appDerived();
    }

    private static function filesKey(): ?string
    {
        $k = (string) config('files.key', '');
        if ($k === '') {
            return null;
        }
        $raw = str_starts_with($k, 'base64:') ? base64_decode(substr($k, 7), true) : $k;
        if ($raw === false || strlen($raw) !== 32) {
            throw new RuntimeException('FILES_KEY must be 32 bytes (base64:… as made by the update script).');
        }

        return $raw;
    }

    private static function appDerived(): string
    {
        $app = (string) config('app.key');
        $raw = str_starts_with($app, 'base64:') ? (string) base64_decode(substr($app, 7)) : $app;

        return hash_hkdf('sha256', $raw, 32, 'vcloud-stored-files');
    }
}
