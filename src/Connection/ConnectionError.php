<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Connection;

use RuntimeException;
use TlyPay\Bagisto\ApiError;

/**
 * A connection check or authorization failure with a stable code for the admin feedback.
 *
 * `retryable` means the same check may succeed later without any change (an outage, a lost
 * response, 429); only a non-retryable failure withdraws the payment method.
 */
final class ConnectionError extends RuntimeException
{
    public function __construct(
        public readonly string $publicCode,
        public readonly bool $retryable = false,
        public readonly ?int $retryAfterSecs = null,
    ) {
        parent::__construct('TLY Pay connection failed: ' . $publicCode);
    }

    public static function fromApi(ApiError $err, ?string $code = null): self
    {
        return new self($code ?? $err->publicCode, $err->retryable, $err->retryAfterSecs);
    }
}
