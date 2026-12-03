<?php

declare(strict_types=1);

namespace TlyPay\Bagisto;

/**
 * The public routes of the platform connection registry entry `bagisto`: the Webhook and the
 * connection callback are Laravel web routes on the Channel website with these exact paths and no
 * query, so both URLs share the Channel's HTTPS Origin.
 */
final class Routes
{
    public const WEBHOOK_PATH = '/tly-pay/webhook';
    public const CALLBACK_PATH = '/tly-pay/connect/return';
    /** Shop routes of the checkout: Payment start (Bagisto redirect URL) and the return page after payment. */
    public const CHECKOUT_START_PATH = '/tly-pay/checkout/start';
    public const CHECKOUT_RETURN_PATH = '/tly-pay/checkout/return';
    /**
     * Shop route of the checkout appearance preview. It is outside the admin path, so Bagisto renders
     * it with the shop theme; the route itself requires a signed-in admin.
     */
    public const CHECKOUT_PREVIEW_PATH = '/tly-pay/checkout/preview';

    public static function webhookUrl(string $origin): string
    {
        return $origin . self::WEBHOOK_PATH;
    }

    public static function callbackUrl(string $origin): string
    {
        return $origin . self::CALLBACK_PATH;
    }
}
