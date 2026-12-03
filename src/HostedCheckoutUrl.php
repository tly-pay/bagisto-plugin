<?php

declare(strict_types=1);

namespace TlyPay\Bagisto;

use InvalidArgumentException;

/** Builds the current Hosted Checkout v1 destination from release configuration. */
final class HostedCheckoutUrl
{
    public static function build(string $hostedOrigin, string $paymentId): string
    {
        $origin = self::origin($hostedOrigin);
        if (!Contract::paymentId($paymentId)) {
            throw new InvalidArgumentException('Invalid Payment ID');
        }
        return $origin . '/#payment_id=' . rawurlencode($paymentId);
    }

    public static function isValid(string $url, string $hostedOrigin, string $paymentId): bool
    {
        if (!Contract::paymentId($paymentId)) return false;
        try {
            $parts = parse_url($url);
            return is_array($parts) && self::build($hostedOrigin, $paymentId) === $url
                && ($parts['fragment'] ?? '') === 'payment_id=' . rawurlencode($paymentId);
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    private static function origin(string $value): string
    {
        $parts = parse_url($value);
        if (!is_array($parts) || ($parts['scheme'] ?? null) !== 'https'
            || !is_string($parts['host'] ?? null)
            || preg_match('/\A[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+\z/D', strtolower($parts['host'])) !== 1
            || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || (isset($parts['path']) && $parts['path'] !== '/')) {
            throw new InvalidArgumentException('Hosted Origin must be an HTTPS Origin');
        }
        return 'https://' . strtolower($parts['host']);
    }
}
