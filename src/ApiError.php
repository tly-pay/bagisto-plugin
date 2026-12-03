<?php

declare(strict_types=1);

namespace TlyPay\Bagisto;

use RuntimeException;

/**
 * A failed Public API request: a stable public code, its retry classification and `Retry-After`.
 *
 * `retryable` means the same request may succeed later without any change: a transport failure, a
 * 408, 425, 429 or 5xx answer. 401 and 403 are not retryable for connection checks, but a Payment
 * creation replay still treats them as ambiguous because only `PublicApiRejected` fails an intent.
 */
class ApiError extends RuntimeException
{
    public function __construct(
        public readonly string $publicCode,
        public readonly bool $retryable,
        public readonly ?int $httpStatus = null,
        public readonly ?int $retryAfterSecs = null,
    ) {
        parent::__construct('TLY Pay request failed: ' . $publicCode);
    }
}
