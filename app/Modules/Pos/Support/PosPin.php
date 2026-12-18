<?php

declare(strict_types=1);

namespace App\Modules\Pos\Support;

use App\Models\User;

/**
 * Staff PINs for the till. PBKDF2-SHA256 (100,000 rounds, 32 bytes), so the till checks a PIN
 * offline with the browser's own crypto (crypto.subtle.deriveBits). A PIN only works on a registered till.
 */
final class PosPin
{
    public const ROUNDS = 100000;

    public static function set(User $user, string $pin): void
    {
        if (! preg_match('/^\d{4,6}$/', $pin)) {
            throw new \InvalidArgumentException('A PIN is 4 to 6 digits.');
        }
        $salt = bin2hex(random_bytes(16));
        $user->forceFill(['pos_pin_salt' => $salt, 'pos_pin_hash' => self::hash($pin, $salt)])->save();
    }

    public static function hash(string $pin, string $salt): string
    {
        return base64_encode(hash_pbkdf2('sha256', $pin, $salt, self::ROUNDS, 32, true));
    }

    public static function check(User $user, string $pin): bool
    {
        return $user->pos_pin_hash !== null && hash_equals((string) $user->pos_pin_hash, self::hash($pin, (string) $user->pos_pin_salt));
    }
}
