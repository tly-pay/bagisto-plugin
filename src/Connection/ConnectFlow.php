<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Connection;

use TlyPay\Bagisto\ApiClients;
use TlyPay\Bagisto\ApiError;
use TlyPay\Bagisto\PublicApiRejected;
use TlyPay\Bagisto\Release;
use TlyPay\Bagisto\Routes;
use TlyPay\Bagisto\Storage\ConnectionRepository;

/**
 * Connects one Bagisto Channel to the merchant's TLY Pay account.
 *
 * Start keeps a random state and PKCE verifier server-side for the packaged connection TTL and opens
 * `<console>/connect/bagisto` with the callback `<Channel Origin>/tly-pay/connect/return` and the
 * Webhook URL `<Channel Origin>/tly-pay/webhook`. The public callback forwards `state` and `code` into
 * the admin, where the code is exchanged at `POST /v1/plugins/bagisto/exchange` with the installed API
 * Key for lost-response recovery. Exchanged credentials stay with the pending state until the
 * connection validates, so Retry repeats only the validation; a rejected authorization or binding
 * drops the state. A newer start of the same Channel replaces an older one.
 */
final class ConnectFlow
{
    public function __construct(
        private PendingStore $pending,
        private ConnectionRepository $repository,
        private ConnectionService $service,
        private ApiClients $clients,
        private ChannelDirectory $channels,
    ) {}

    /**
     * Returns the TLY Pay consent URL for a new authorization of the Channel.
     *
     * @throws ConnectionError
     */
    public function start(string $channelCode, int $userId, bool $popup, int $now): string
    {
        $release = Release::current() ?? throw new ConnectionError('connection_unavailable');
        if ($userId < 1 || !array_key_exists($channelCode, $this->channels->all())) {
            throw new ConnectionError('channel_unavailable');
        }
        $currency = $this->service->channelCurrency($channelCode);
        $origin = $this->channels->origin($channelCode) ?? throw new ConnectionError('https_required');
        $state = self::randomToken();
        $verifier = self::randomToken();
        $record = [
            'channel_code' => $channelCode,
            'user_id' => $userId,
            'verifier' => $verifier,
            'expires_at' => $now + $release->connectionTtlSecs,
            'popup' => $popup,
            'webhook_url' => Routes::webhookUrl($origin),
            'redirect_uri' => Routes::callbackUrl($origin),
        ];
        $previous = $this->pending->get(self::activeKey($channelCode));
        if (!$this->pending->put(self::stateKey($state), $record, $release->connectionTtlSecs)
            || !$this->pending->put(self::activeKey($channelCode), ['state' => $state], $release->connectionTtlSecs)) {
            $this->pending->forget(self::stateKey($state));
            throw new ConnectionError('persistence_failed', true);
        }
        if (is_string($previous['state'] ?? null) && $previous['state'] !== $state) {
            $this->pending->forget(self::stateKey($previous['state']));
        }
        return $release->connectUrl() . '?' . http_build_query([
            'state' => $state,
            'code_challenge' => self::base64Url(hash('sha256', $verifier, true)),
            'redirect_uri' => $record['redirect_uri'],
            'webhook_url' => $record['webhook_url'],
            'currency' => $currency,
            'bound_store_id' => $this->repository->get($channelCode)['store_ref'],
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Exchanges a returned code and saves the validated connection. Without a pending authorization
     * (expired, used, replaced or another administrator's) the window it ran in is unknown (popup
     * null): the result page lets the browser decide.
     *
     * @return array{result: string, retry: string, popup: bool|null, channel: string}
     */
    public function complete(string $state, string $code, int $userId, int $now): array
    {
        $pending = $this->pendingFor($state, $userId, $now);
        if ($pending === null) {
            return ['result' => 'connection_expired', 'retry' => '', 'popup' => null, 'channel' => ''];
        }
        if ($code === '') {
            $this->clear($state, $pending['channel_code']);
            return self::outcome('connection_cancelled', $pending);
        }
        if (preg_match('/\Apca1\.[A-Za-z0-9._-]{1,512}\z/D', $code) !== 1
            || (isset($pending['code']) && !hash_equals($pending['code'], $code))) {
            return self::outcome('connection_expired', $pending);
        }
        if (!isset($pending['code'])) {
            $release = Release::current() ?? throw new ConnectionError('connection_unavailable');
            $pending['code'] = $code;
            $pending['expires_at'] = min($pending['expires_at'], $now + $release->connectionTtlSecs);
            if (!$this->pending->put(self::stateKey($state), $pending, max(1, $pending['expires_at'] - $now))) {
                return self::outcome('persistence_failed', $pending);
            }
        }
        return $this->finish($state, $pending, $now);
    }

    /**
     * Repeats exchange or validation with the same proof-bound authorization.
     *
     * @return array{result: string, retry: string, popup: bool, channel: string}
     */
    public function retry(string $state, int $userId, int $now): array
    {
        $pending = $this->pendingFor($state, $userId, $now);
        if ($pending === null || !isset($pending['code'])) {
            return self::outcome('connection_expired', $pending === null ? null : ['popup' => false] + $pending);
        }
        $pending['popup'] = false;
        return $this->finish($state, $pending, $now);
    }

    /** Forgets the Channel's connection and any authorization in progress. */
    public function disconnect(string $channelCode): void
    {
        $active = $this->pending->get(self::activeKey($channelCode));
        if (is_string($active['state'] ?? null)) {
            $this->clear($active['state'], $channelCode);
        }
        $this->service->disconnect($channelCode);
    }

    /**
     * Classifies a failure as worth another attempt with the same proof: an outage, a lost response
     * or a check the merchant can correct in TLY Pay keeps the retry; a rejected authorization or
     * binding is final and needs a new connection.
     */
    public static function retryable(ApiError|ConnectionError $err): bool
    {
        if (str_starts_with($err->publicCode, 'platform_')
            || in_array($err->publicCode, ['unauthorized', 'forbidden', 'not_found'], true)) {
            return false;
        }
        return !($err instanceof PublicApiRejected);
    }

    /** @param array<string, mixed> $pending @return array{result: string, retry: string, popup: bool, channel: string} */
    private function finish(string $state, array $pending, int $now): array
    {
        $channelCode = $pending['channel_code'];
        try {
            if (!isset($pending['credentials'])) {
                $pending['credentials'] = $this->clients->create('')->exchangeConnection($pending['code'],
                    $pending['verifier'], $pending['redirect_uri'], $this->repository->get($channelCode)['api_key']);
                if (!$this->pending->put(self::stateKey($state), $pending, max(1, $pending['expires_at'] - $now))) {
                    throw new ConnectionError('persistence_failed', true);
                }
            }
            if (!$this->isActive($state, $channelCode)) {
                return self::outcome('connection_expired', $pending);
            }
            $this->service->save($channelCode, $pending['credentials'], $pending['webhook_url'], $now);
            $this->service->synchronize($channelCode);
        } catch (ApiError|ConnectionError $err) {
            if (!self::retryable($err)) {
                $this->clear($state, $channelCode);
                return self::outcome($err->publicCode, $pending);
            }
            return self::outcome($err->publicCode, $pending, $state);
        }
        $this->clear($state, $channelCode);
        return self::outcome('saved', $pending);
    }

    /** @return array<string, mixed>|null */
    private function pendingFor(string $state, int $userId, int $now): ?array
    {
        if (preg_match('/\A[A-Za-z0-9_-]{43}\z/D', $state) !== 1) {
            return null;
        }
        $pending = $this->pending->get(self::stateKey($state));
        if ($pending === null || !is_string($pending['channel_code'] ?? null)
            || ($pending['user_id'] ?? null) !== $userId
            || !is_int($pending['expires_at'] ?? null) || $pending['expires_at'] <= $now
            || !$this->isActive($state, $pending['channel_code'])) {
            return null;
        }
        return $pending;
    }

    private function isActive(string $state, string $channelCode): bool
    {
        return ($this->pending->get(self::activeKey($channelCode))['state'] ?? null) === $state;
    }

    /** Clears a finished authorization without cancelling a newer one of the same Channel. */
    private function clear(string $state, string $channelCode): void
    {
        $this->pending->forget(self::stateKey($state));
        if ($this->isActive($state, $channelCode)) {
            $this->pending->forget(self::activeKey($channelCode));
        }
    }

    /** @param array<string, mixed>|null $pending @return array{result: string, retry: string, popup: bool, channel: string} */
    private static function outcome(string $result, ?array $pending = null, string $retry = ''): array
    {
        return [
            'result' => $result,
            'retry' => $retry,
            'popup' => ($pending['popup'] ?? false) === true,
            'channel' => (string) ($pending['channel_code'] ?? ''),
        ];
    }

    private static function stateKey(string $state): string
    {
        return 'tlypay_bg:connect:' . hash('sha256', $state);
    }

    private static function activeKey(string $channelCode): string
    {
        return 'tlypay_bg:connect_active:' . $channelCode;
    }

    private static function randomToken(): string
    {
        return self::base64Url(random_bytes(32));
    }

    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
