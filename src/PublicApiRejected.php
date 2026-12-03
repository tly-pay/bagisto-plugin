<?php

declare(strict_types=1);

namespace TlyPay\Bagisto;

/** A definitive 4xx rejection; 401, 403, 408, 425 and 429 stay retryable and never raise this. */
final class PublicApiRejected extends ApiError
{
    public const RETRYABLE = [401, 403, 408, 425, 429];

    public function __construct(public readonly int $status, string $publicCode = 'request_rejected')
    {
        parent::__construct($publicCode, false, $status);
    }
}
