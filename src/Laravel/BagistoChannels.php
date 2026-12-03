<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Laravel;

use TlyPay\Bagisto\Connection\ChannelDirectory;
use TlyPay\Bagisto\Connection\ChannelOrigin;
use Webkul\Core\Repositories\ChannelRepository;

/** Bagisto Channels with their base currency, website Origin, default locale and shop theme. */
final class BagistoChannels implements ChannelDirectory
{
    public function __construct(private ChannelRepository $channels) {}

    public function all(): array
    {
        $default = core()->getDefaultChannel()?->code;
        $names = [];
        foreach ($this->channels->all() as $channel) {
            $names[(string) $channel->code] = (string) ($channel->name ?: $channel->code);
        }
        if (is_string($default) && isset($names[$default])) {
            $names = [$default => $names[$default]] + $names;
        }
        return $names;
    }

    public function currency(string $channelCode): string
    {
        return (string) ($this->channels->findOneByField('code', $channelCode)?->base_currency?->code ?? '');
    }

    public function origin(string $channelCode): ?string
    {
        $channel = $this->channels->findOneByField('code', $channelCode);
        return $channel === null ? null : ChannelOrigin::from($channel->hostname, (string) config('app.url'));
    }

    public function locale(string $channelCode): string
    {
        return (string) ($this->channels->findOneByField('code', $channelCode)?->default_locale?->code ?? '');
    }

    public function theme(string $channelCode): string
    {
        return (string) ($this->channels->findOneByField('code', $channelCode)?->theme ?? '');
    }
}
