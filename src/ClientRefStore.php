<?php

declare(strict_types=1);

namespace TlyPay\Bagisto;

/**
 * Host-persisted installation setting for `client_ref`.
 *
 * The value is independent of Channel connections and Secrets: Disconnect and reconnect keep it,
 * and only an uninstall that deletes plugin data removes it.
 */
interface ClientRefStore
{
    public function load(): ?string;

    /** Persists the value only when none exists yet and returns the value that is stored afterwards. */
    public function saveIfAbsent(string $clientRef): string;
}
