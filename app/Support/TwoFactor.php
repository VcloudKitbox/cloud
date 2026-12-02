<?php

namespace App\Support;

use App\Models\User;

/**
 * Time-based one-time passwords (RFC 6238, as used by Google Authenticator, Microsoft Authenticator, Authy…):
 * a shared secret, 6 digits, a new code every 30 seconds. Plus one-time recovery codes for a lost phone.
 */
class TwoFactor
{
    public const PERIOD = 30;

    public const DIGITS = 6;

    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** A new random secret, base32 (32 characters = 160 bits). */
    public static function newSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    /** The code for a time step (default: now). */
    public static function code(string $secret, ?int $step = null): string
    {
        $step ??= intdiv(self::now(), self::PERIOD);
        $hash = hash_hmac('sha1', pack('N2', ($step >> 32) & 0xFFFFFFFF, $step & 0xFFFFFFFF), self::base32Decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);

        return str_pad((string) ($value % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * The time step a code belongs to (one step either side allowed for clock drift), or null.
     * A step at or before $lastStep is refused, so a code cannot be used twice.
     */
    public static function verify(string $secret, string $code, ?int $lastStep = null): ?int
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== self::DIGITS) {
            return null;
        }
        $now = intdiv(self::now(), self::PERIOD);
        foreach ([0, -1, 1] as $drift) {
            $step = $now + $drift;
            if ($lastStep !== null && $step <= $lastStep) {
                continue;
            }
            if (hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    /** The current time (the app's clock, so tests can move it). */
    private static function now(): int
    {
        return function_exists('now') ? now()->getTimestamp() : time();
    }

    /** otpauth:// link the authenticator app reads from the QR code. */
    public static function otpauthUrl(string $email, string $secret): string
    {
        $issuer = (string) config('security.two_factor.issuer', 'Vcloud-Kitbox Contracts');

        return 'otpauth://totp/'.rawurlencode($issuer).':'.rawurlencode($email).'?'.http_build_query([
            'secret' => $secret, 'issuer' => $issuer, 'algorithm' => 'SHA1', 'digits' => self::DIGITS, 'period' => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** The secret in groups of four, for typing into the app by hand. */
    public static function grouped(string $secret): string
    {
        return trim(chunk_split($secret, 4, ' '));
    }

    /** @return array{0: list<string>, 1: list<string>} [plain codes to show once, their hashes to store] */
    public static function newRecoveryCodes(int $count = 8): array
    {
        $plain = [];
        for ($i = 0; $i < $count; $i++) {
            $raw = '';
            for ($j = 0; $j < 10; $j++) {
                $raw .= 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'[random_int(0, 31)];
            }
            $plain[] = substr($raw, 0, 5).'-'.substr($raw, 5);
        }

        return [$plain, array_map([self::class, 'hashRecovery'], $plain)];
    }

    public static function hashRecovery(string $code): string
    {
        return hash('sha256', strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code)));
    }

    /** Use up a recovery code if it is one of the user's. */
    public static function useRecoveryCode(User $user, string $code): bool
    {
        $hashes = (array) json_decode((string) $user->two_factor_recovery_codes, true);
        $hash = self::hashRecovery($code);
        foreach ($hashes as $i => $h) {
            if (is_string($h) && hash_equals($h, $hash)) {
                unset($hashes[$i]);
                $user->forceFill(['two_factor_recovery_codes' => json_encode(array_values($hashes))])->save();

                return true;
            }
        }

        return false;
    }

    public static function recoveryCodesLeft(User $user): int
    {
        return count((array) json_decode((string) $user->two_factor_recovery_codes, true));
    }

    // ---- "trust this device for 30 days" ----

    public const TRUST_COOKIE = 'gtl_2fa_device';

    /** Cookie value tying this browser to this user's current authenticator (resetting it ends all trust). */
    public static function trustToken(User $user, int $expires): string
    {
        return $user->id.'.'.$expires.'.'.hash_hmac('sha256', $user->id.'|'.$expires.'|'.$user->two_factor_secret.'|'.$user->two_factor_confirmed_at, (string) config('app.key'));
    }

    public static function trusts(?string $cookie, User $user): bool
    {
        if (! $cookie || substr_count($cookie, '.') !== 2) {
            return false;
        }
        [$id, $expires] = explode('.', $cookie);
        if ((int) $id !== (int) $user->id || (int) $expires < time()) {
            return false;
        }

        return hash_equals(self::trustToken($user, (int) $expires), $cookie);
    }

    // ---- base32 ----

    public static function base32Encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    public static function base32Decode(string $text): string
    {
        $text = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $text));
        $bits = '';
        foreach (str_split($text) as $c) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $c)), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }
}
