<?php

declare(strict_types=1);

namespace TlyPay\Bagisto;

/** One creation intent and, once bound, its Payment association with the Bagisto Order. */
final readonly class PaymentSession
{
    public const CREATING = 'creating';
    public const BOUND = 'bound';
    public const FAILED = 'failed';

    /** @param string|null $status latest authoritative Payment status known locally */
    public function __construct(
        public string $id,
        public string $channelCode,
        public string $cartId,
        public string $orderRef,
        public string $currency,
        public string $amountRaw,
        public int $sourceDecimals,
        public string $idempotencyKey,
        public string $requestHash,
        public string $storeId,
        public string $requestJson,
        public string $state,
        public ?string $paymentId,
        public ?string $hostedUrl,
        public ?string $status,
        public int $statusVersion,
        public ?int $orderId = null,
    ) {}

    /** Whether the stored request opens the Widget: embedded intents carry the Checkout Origin. */
    public function embedded(): bool
    {
        $request = json_decode($this->requestJson, true, 8);
        return is_array($request) && is_string($request['checkout_origin'] ?? null);
    }
}
