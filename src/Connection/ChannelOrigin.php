<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Connection;

/**
 * The HTTPS Origin of a Bagisto Channel website.
 *
 * Bagisto stores a Channel host name with or without a scheme, or none for the application URL. A
 * host name without a scheme takes the scheme of the application URL. Only `https` on the default
 * port qualifies: TLY Pay delivers Webhooks and the connection callback there.
 */
final class ChannelOrigin
{
    public static function from(?string $hostname, string $appUrl): ?string
    {
        $hostname = trim((string) $hostname);
        $app = parse_url($appUrl);
        $value = $hostname === '' ? $appUrl
            : (preg_match('#\A[a-z][a-z0-9+.-]*://#i', $hostname) === 1 ? $hostname : ($app['scheme'] ?? 'https') . '://' . $hostname);
        $parts = parse_url($value);
        if (!is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || !is_string($parts['host'] ?? null)
            || (isset($parts['port']) && $parts['port'] !== 443) || isset($parts['user']) || isset($parts['pass'])
            || preg_match('/\A[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+\z/D', strtolower($parts['host'])) !== 1) {
            return null;
        }
        return 'https://' . strtolower($parts['host']);
    }
}
