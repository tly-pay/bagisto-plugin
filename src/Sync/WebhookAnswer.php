<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Sync;

/** HTTP answer of the Webhook route: a status, and for a connection check its exact body and headers. */
final class WebhookAnswer
{
    /** @param array<string, string> $headers */
    public function __construct(
        public readonly int $status,
        public readonly string $body = '',
        public readonly array $headers = [],
    ) {}
}
