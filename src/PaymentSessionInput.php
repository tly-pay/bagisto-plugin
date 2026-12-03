<?php

declare(strict_types=1);

namespace TlyPay\Bagisto;

/**
 * The cart facts of one Payment creation and the connected Store they are sent to.
 *
 * `orderRef` is the cart identity `cart-<cart id>`: Bagisto assigns the Order `increment_id` only
 * after the Payment exists. Embedded intents also carry the Checkout Origin and return URL, hosted
 * ones the return URL alone.
 */
final readonly class PaymentSessionInput
{
    public function __construct(
        public string $channelCode,
        public string $cartId,
        public string $orderRef,
        public string $currency,
        public string $amountRaw,
        public string $storeId,
        public int $sourceDecimals,
        public ?string $checkoutOrigin = null,
        public ?string $returnUrl = null,
    ) {}
}
