<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Laravel;

use Illuminate\Contracts\Cache\Repository;
use TlyPay\Bagisto\Connection\PendingStore;

/** Pending authorizations in the application cache store, expiring after the connection TTL. */
final class CachePendingStore implements PendingStore
{
    public function __construct(private Repository $cache) {}

    public function get(string $key): ?array
    {
        $value = $this->cache->get($key);
        return is_array($value) ? $value : null;
    }

    public function put(string $key, array $value, int $ttlSecs): bool
    {
        return $this->cache->put($key, $value, max(1, $ttlSecs));
    }

    public function forget(string $key): void
    {
        $this->cache->forget($key);
    }
}
