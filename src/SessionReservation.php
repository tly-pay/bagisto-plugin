<?php

declare(strict_types=1);

namespace TlyPay\Bagisto;

/** A new local creation intent, persisted before `POST /v1/payments` is sent. */
final readonly class SessionReservation
{
    public function __construct(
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
    ) {}
}
