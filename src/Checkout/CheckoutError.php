<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Checkout;

use RuntimeException;

/** A checkout that cannot start a Payment; the code selects the customer message. */
final class CheckoutError extends RuntimeException
{
    public function __construct(public readonly string $publicCode)
    {
        parent::__construct('TLY Pay checkout failed: ' . $publicCode);
    }
}
