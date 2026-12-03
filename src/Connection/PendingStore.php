<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Connection;

/** Server-side storage of pending authorizations with a lifetime; Laravel binds its cache store. */
interface PendingStore
{
    /** @return array<string, mixed>|null */
    public function get(string $key): ?array;

    /** @param array<string, mixed> $value */
    public function put(string $key, array $value, int $ttlSecs): bool;

    public function forget(string $key): void;
}
