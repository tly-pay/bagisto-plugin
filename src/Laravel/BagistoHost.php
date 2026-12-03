<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Laravel;

use TlyPay\Bagisto\Checkout\CheckoutView;
use TlyPay\Bagisto\Sync\HostFacts;

/**
 * Bagisto facts: the core version and the Channel's payment method switch of the connection check
 * answer, and the payment method title of the core configuration.
 */
final class BagistoHost implements HostFacts
{
    public function platformVersion(): string
    {
        $version = core()->version();
        return is_string($version) ? $version : '';
    }

    /** The same switch the payment method reads (`active`, default on), for the given Channel. */
    public function gatewayEnabled(string $channelCode): bool
    {
        return (bool) core()->getConfigData('sales.payment_methods.' . CheckoutView::METHOD_CODE . '.active', $channelCode);
    }

    /** The same title Bagisto stores with an order and shows in its order views. */
    public function methodTitle(string $channelCode, string $localeCode): string
    {
        $title = core()->getConfigData('sales.payment_methods.' . CheckoutView::METHOD_CODE . '.title', $channelCode, $localeCode);
        return is_string($title) ? $title : '';
    }
}
