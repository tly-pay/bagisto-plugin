<?php

declare(strict_types=1);

namespace TlyPay\Bagisto;

use Closure;

/** Creates Public API clients for the packaged API Origin; tests pass a fake transport. */
final class ApiClients
{
    public function __construct(private ?Closure $transport = null) {}

    /** @throws ApiError `connection_unavailable` for an incomplete installation */
    public function create(string $apiKey): PublicApiClient
    {
        $release = Release::current() ?? throw new ApiError('connection_unavailable', false);
        return new PublicApiClient($release->apiOrigin, $apiKey, PublicApiClient::TIMEOUT_SECS,
            PublicApiClient::MAX_RESPONSE_BYTES, $this->transport);
    }
}
