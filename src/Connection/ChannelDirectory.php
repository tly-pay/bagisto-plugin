<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Connection;

/** The Bagisto Channels the admin page and the connection use; Laravel reads Bagisto's Channels. */
interface ChannelDirectory
{
    /** @return array<string, string> Channel names keyed by code, default Channel first. */
    public function all(): array;

    /** The Channel's base currency code, or '' when the Channel does not exist. */
    public function currency(string $channelCode): string;

    /**
     * The HTTPS Origin of the Channel website (its host name, or the application URL for a Channel
     * without one), or null when that site is not served over HTTPS on the default port.
     */
    public function origin(string $channelCode): ?string;

    /** The code of the Channel's default locale, or '' when the Channel does not exist. */
    public function locale(string $channelCode): string;

    /** The code of the Channel's shop theme, or '' when it has none or the Channel does not exist. */
    public function theme(string $channelCode): string;
}
