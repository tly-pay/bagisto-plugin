<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Checkout;

/** The facts of the session cart a checkout starts from. */
final readonly class CheckoutCart
{
    public function __construct(
        public string $channelCode,
        public int $cartId,
        public string $currency,
        /** Bagisto `grand_total` in the cart currency, such as `12.5000`. */
        public string $grandTotal,
        public string $paymentMethod,
    ) {}
}
