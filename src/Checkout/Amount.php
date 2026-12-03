<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Checkout;

use InvalidArgumentException;

/** Exact conversions between Bagisto decimal totals and Public API raw fiat amounts. */
final class Amount
{
    private const MAX_RAW_DIGITS = 78;

    /**
     * Converts a decimal total such as `12.5000` with 2 Store decimals to `1250`. Digits beyond the
     * Store decimals must be zero: the Payment never rounds a cart total.
     */
    public static function toRaw(string $total, int $decimals): string
    {
        if ($decimals < 0 || $decimals > 18 || preg_match('/\A([0-9]+)(?:\.([0-9]+))?\z/D', $total, $parts) !== 1) {
            throw new InvalidArgumentException('Invalid Bagisto amount');
        }
        $fraction = $parts[2] ?? '';
        if (rtrim(substr($fraction, $decimals), '0') !== '') {
            throw new InvalidArgumentException('Bagisto amount has more decimals than the Store');
        }
        $raw = ltrim($parts[1] . str_pad(substr($fraction, 0, $decimals), $decimals, '0'), '0');
        if ($raw === '' || strlen($raw) > self::MAX_RAW_DIGITS) {
            throw new InvalidArgumentException('Invalid Bagisto amount');
        }
        return $raw;
    }

    /** Formats a raw fiat amount, such as `1250` with 2 decimals, as `12.50 USD`. */
    public static function format(string $raw, int $decimals, string $currency): string
    {
        if (preg_match('/\A[0-9]+\z/D', $raw) !== 1 || $decimals < 0) {
            return trim($raw . ' ' . $currency);
        }
        $padded = str_pad($raw, $decimals + 1, '0', STR_PAD_LEFT);
        $value = $decimals === 0 ? $padded : substr($padded, 0, -$decimals) . '.' . substr($padded, -$decimals);
        return trim($value . ' ' . $currency);
    }
}
