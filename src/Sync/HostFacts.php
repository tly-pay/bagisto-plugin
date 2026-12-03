<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Sync;

/**
 * Host facts of the connection check answer and Bagisto's own payment method title. The Laravel
 * binding reads Bagisto; tests bind a fake.
 */
interface HostFacts
{
    /** The Bagisto version, or '' when it cannot be read. */
    public function platformVersion(): string;

    /** Whether the Crypto payment method is switched on for the Channel. */
    public function gatewayEnabled(string $channelCode): bool;

    /**
     * The value of Bagisto's payment method title setting (Configure > Sales > Payment Methods) for
     * the Channel and locale, as Bagisto resolves it: the registration default until it is saved.
     */
    public function methodTitle(string $channelCode, string $localeCode): string;
}
