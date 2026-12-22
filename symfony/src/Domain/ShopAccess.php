<?php

namespace App\Domain;

/**
 * The storefront's phone / PIN rules, verbatim from `application/helpers/shop_helper.php`.
 *
 * Kept in one class because three places need the same answer: the customer
 * sign-in, the access request and the PIN change. Changing any of this would
 * lock customers out of an account the legacy app activated.
 */
final class ShopAccess
{
    /**
     * `normalize_phone()`: strip everything but digits, turn the 13-digit
     * 234XXXXXXXXXX form into 0XXXXXXXXXX, then keep the LAST 10 digits so a
     * customer typing "+234 803 …" matches the "0803 …" on file.
     */
    public static function normalizePhone(string $mobile): string
    {
        $digits = (string) preg_replace('/\D+/', '', $mobile);

        if (\strlen($digits) === 13 && str_starts_with($digits, '234')) {
            $digits = '0' . substr($digits, 3);
        }

        if (\strlen($digits) > 10) {
            $digits = substr($digits, -10);
        }

        return $digits;
    }

    /**
     * `shop_pin_hash()`: bcrypt when PHP can (every hash created today), sha256
     * only as the fallback the legacy app used on very old PHP builds.
     */
    public static function hashPin(string $pin): string
    {
        if (\function_exists('password_hash')) {
            $hash = @password_hash($pin, PASSWORD_DEFAULT);

            if (\is_string($hash) && $hash !== '') {
                return $hash;
            }
        }

        return hash('sha256', $pin);
    }

    /**
     * `shop_pin_verify()`: `$…` is a bcrypt hash, 64 hex chars is a legacy
     * sha256 — both must keep working.
     */
    public static function verifyPin(string $pin, string $hash): bool
    {
        if ($hash === '') {
            return false;
        }

        if ($hash[0] === '$' && \function_exists('password_verify')) {
            return @password_verify($pin, $hash);
        }

        return hash('sha256', $pin) === $hash;
    }

    /**
     * `shop_notify()` / notification messages. Returned by the repository, kept
     * here so the identifier never drifts from the legacy `stage` values the
     * shop-admin screens filter on.
     */
    public const STAGE_ORDER_PLACED = 'order_placed';
}
