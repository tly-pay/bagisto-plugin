<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Connection;

use TlyPay\Bagisto\ApiClients;
use TlyPay\Bagisto\ApiError;
use TlyPay\Bagisto\Contract;
use TlyPay\Bagisto\PublicApiClient;
use TlyPay\Bagisto\Release;
use TlyPay\Bagisto\Routes;
use TlyPay\Bagisto\Storage\ConnectionRepository;

/**
 * Saves, validates and periodically rechecks one Channel's TLY Pay connection.
 *
 * A check reads `GET /v1/store` (status, currency, `payments_ready`, `payment_assets`), verifies the
 * saved Webhook Secrets and synchronizes rotated Secrets through the platform connection route. Only
 * a definitive rejection (credentials, Store, currency, Endpoint binding, website address) withdraws
 * the payment method; a transient failure (429, 5xx, timeout, network) keeps the stored readiness,
 * records the code for the admin page and schedules the next check after `Retry-After` or the
 * packaged recovery delay. A Store without a verified wallet stays connected but hidden at checkout
 * ("Wallet setup needed") and recovers on the next check.
 */
final class ConnectionService
{
    public const CHECK_INTERVAL_SECS = 3600;
    public const MIN_EARLY_CHECK_SECS = 30;
    public const MAX_EARLY_CHECK_SECS = 3600;

    public function __construct(
        private ConnectionRepository $repository,
        private ApiClients $clients,
        private ChannelDirectory $channels,
    ) {}

    /**
     * Validates exchanged credentials for the Webhook URL chosen when the connection started, then
     * saves them; the previous connection stays untouched on any failure.
     *
     * @param array<string, string> $credentials Exchange response.
     * @throws ConnectionError
     */
    public function save(string $channelCode, array $credentials, string $webhookUrl, int $now): void
    {
        $candidate = array_replace($this->repository->get($channelCode), [
            'api_origin' => Release::current()?->apiOrigin ?? '',
            'api_key' => (string) ($credentials['api_key'] ?? ''),
            'endpoint_ref' => (string) ($credentials['webhook_endpoint_id'] ?? ''),
            'webhook_secret' => (string) ($credentials['webhook_secret'] ?? ''),
            'pending_webhook_secret' => (string) ($credentials['pending_webhook_secret'] ?? ''),
            'webhook_url' => $webhookUrl,
        ]);
        self::validateShapes($candidate);
        if (!$this->repository->save($channelCode, $this->validate($channelCode, $candidate, $now))) {
            throw new ConnectionError('persistence_failed', true);
        }
    }

    /** Rechecks a saved connection without discarding it; see the class description. */
    public function refresh(string $channelCode, int $now): void
    {
        $current = $this->repository->get($channelCode);
        if ($current['api_key'] === '') {
            return;
        }
        try {
            self::validateShapes($current);
            $candidate = $this->validate($channelCode, $current, $now);
        } catch (ConnectionError $err) {
            $this->recordFailedCheck($channelCode, $current, $err, $now);
            return;
        }
        // The revision guard keeps a replacement connection installed while the request ran.
        if (!$this->repository->save($channelCode, $candidate)) {
            return;
        }
        try {
            $this->synchronize($channelCode);
        } catch (ConnectionError $err) {
            $this->recordFailedCheck($channelCode, $this->repository->get($channelCode), $err, $now);
        }
    }

    /** Whether the scheduled check of a saved connection is due. */
    public function due(string $channelCode, int $now): bool
    {
        $connection = $this->repository->get($channelCode);
        return $connection['api_key'] !== '' && $connection['next_check_at'] <= $now;
    }

    /**
     * Saves the Endpoint's authoritative Secrets before acknowledging them to TLY Pay.
     *
     * @throws ConnectionError
     */
    public function synchronize(string $channelCode): void
    {
        $current = $this->repository->get($channelCode);
        $proof = $current['pending_webhook_secret'] !== '' ? $current['pending_webhook_secret'] : $current['webhook_secret'];
        try {
            $api = $this->clients->create($current['api_key']);
            $result = $api->synchronizeConnection($current['endpoint_ref'], $current['webhook_url'], $proof, false);
            $candidate = array_replace($current, $result);
            self::validateShapes($candidate);
            if (!$this->repository->save($channelCode, $candidate)) {
                throw new ConnectionError('persistence_failed', true);
            }
            $proof = $candidate['pending_webhook_secret'] !== '' ? $candidate['pending_webhook_secret'] : $candidate['webhook_secret'];
            $api->synchronizeConnection($candidate['endpoint_ref'], $candidate['webhook_url'], $proof, true);
        } catch (ApiError $err) {
            throw ConnectionError::fromApi($err);
        }
    }

    /**
     * Forgets the local connection after an explicit admin decision. Payment and notification rows,
     * the `client_ref` and the checkout mode are kept; Payments of the old binding resume only when
     * the same Store is connected again.
     */
    public function disconnect(string $channelCode): void
    {
        $this->repository->delete($channelCode);
    }

    /** Whether the saved connection was validated and the installation is complete. */
    public function gatewayReady(string $channelCode): bool
    {
        $connection = $this->repository->get($channelCode);
        return $connection['ready'] === true
            && Release::current() !== null
            && $connection['store_status'] === 'active'
            && Contract::storeId($connection['store_ref'])
            && $connection['api_key'] !== ''
            && $connection['endpoint_ref'] !== ''
            && $connection['webhook_secret'] !== ''
            && preg_match('/\A[A-Z]{3}\z/D', $connection['currency']) === 1;
    }

    /**
     * Whether a ready connection may also create Payments: the Store has a verified wallet with an
     * enabled network and, when given, the checkout currency is the Store currency.
     */
    public function paymentsReady(string $channelCode, ?string $currency = null): bool
    {
        $connection = $this->repository->get($channelCode);
        return $this->gatewayReady($channelCode) && $connection['payments_ready'] === true
            && ($currency === null || $connection['currency'] === $currency);
    }

    /**
     * The Webhook URL of the Channel website.
     *
     * @throws ConnectionError `https_required` when the website is not served over HTTPS
     */
    public function webhookUrl(string $channelCode): string
    {
        $origin = $this->channels->origin($channelCode) ?? throw new ConnectionError('https_required');
        return Routes::webhookUrl($origin);
    }

    /** @throws ConnectionError `channel_unavailable` for a missing Channel or currency */
    public function channelCurrency(string $channelCode): string
    {
        $currency = $this->channels->currency($channelCode);
        if (preg_match('/\A[A-Z]{3}\z/D', $currency) !== 1) {
            throw new ConnectionError('channel_unavailable');
        }
        return $currency;
    }

    /**
     * Validates the Store and the saved Endpoint Secrets of a candidate connection.
     *
     * @param array<string, mixed> $candidate
     * @return array<string, mixed>
     * @throws ConnectionError
     */
    private function validate(string $channelCode, array $candidate, int $now): array
    {
        if ($candidate['api_key'] === '') {
            throw new ConnectionError('api_key_required');
        }
        if ($candidate['endpoint_ref'] === '' || $candidate['webhook_secret'] === '') {
            throw new ConnectionError('webhook_endpoint_id_required');
        }
        if ($this->webhookUrl($channelCode) !== $candidate['webhook_url']) {
            throw new ConnectionError('webhook_route_invalid');
        }
        $currency = $this->channelCurrency($channelCode);
        try {
            $api = $this->clients->create($candidate['api_key']);
            $profile = self::store($api->getStore(), $currency);
        } catch (ApiError $err) {
            throw ConnectionError::fromApi($err);
        }
        if ($candidate['store_ref'] !== '' && $candidate['store_ref'] !== $profile['store_ref']) {
            throw new ConnectionError('store_identity_mismatch');
        }
        try {
            $this->verifySecret($api, $candidate['endpoint_ref'], $candidate['webhook_secret'], 'active');
        } catch (ConnectionError $err) {
            if ($err->publicCode !== 'webhook_secret_invalid' || $candidate['pending_webhook_secret'] === '') {
                throw $err;
            }
            // The merchant confirmed the rotation after this site saved the pending Secret.
            $this->verifySecret($api, $candidate['endpoint_ref'], $candidate['pending_webhook_secret'], 'active');
            $candidate['webhook_secret'] = $candidate['pending_webhook_secret'];
            $candidate['pending_webhook_secret'] = '';
        }
        if ($candidate['pending_webhook_secret'] !== '') {
            $this->verifySecret($api, $candidate['endpoint_ref'], $candidate['pending_webhook_secret'], 'pending');
        }
        return array_replace($candidate, $profile, [
            'ready' => true,
            'last_err' => '',
            'validated_at' => $now,
            'next_check_at' => $now + self::CHECK_INTERVAL_SECS,
        ]);
    }

    /**
     * Validates an exact Store response for the Channel currency.
     *
     * @param array<string, mixed> $store
     * @return array<string, mixed> The saved Store profile.
     * @throws ConnectionError
     */
    private static function store(array $store, string $currency): array
    {
        $source = is_array($store['primary_source'] ?? null) ? $store['primary_source'] : [];
        $assets = Contract::paymentAssets($store['payment_assets'] ?? null);
        if (!Contract::storeId($store['store_id'] ?? null)
            || !is_string($store['display_name'] ?? null) || !is_string($store['status'] ?? null)
            || !is_bool($store['payments_ready'] ?? null) || $assets === null
            || !is_string($source['kind'] ?? null) || !is_string($source['ref'] ?? null)
            || !is_int($source['decimals'] ?? null) || $source['decimals'] < 0 || $source['decimals'] > 18) {
            throw new ConnectionError('invalid_store_context');
        }
        if ($store['status'] !== 'active') {
            throw new ConnectionError('store_inactive');
        }
        if ($source['kind'] !== 'fiat') {
            throw new ConnectionError('fiat_required');
        }
        if (strtoupper($source['ref']) !== $currency) {
            throw new ConnectionError('currency_mismatch');
        }
        return [
            'store_ref' => $store['store_id'],
            'display_name' => $store['display_name'],
            'currency' => $currency,
            'decimals' => $source['decimals'],
            'store_status' => $store['status'],
            'payments_ready' => $store['payments_ready'],
            'payment_assets' => $assets,
        ];
    }

    /** @throws ConnectionError On ownership, Secret, status or response mismatch. */
    private function verifySecret(PublicApiClient $api, string $endpointRef, string $secret, string $expectedKind): void
    {
        try {
            $result = $api->verifyEndpointBinding($endpointRef, $secret);
        } catch (ApiError $err) {
            throw ConnectionError::fromApi($err, $err->publicCode === 'not_found' ? 'webhook_endpoint_mismatch' : null);
        }
        if ($result['secret_kind'] !== $expectedKind) {
            throw new ConnectionError('invalid_webhook_binding');
        }
        if ($result['status'] !== 'active') {
            throw new ConnectionError('webhook_endpoint_inactive');
        }
    }

    /** @param array<string, mixed> $candidate @throws ConnectionError */
    private static function validateShapes(array $candidate): void
    {
        if ($candidate['api_key'] !== '' && !Contract::apiKey($candidate['api_key'])) {
            throw new ConnectionError('invalid_api_key');
        }
        if ($candidate['endpoint_ref'] !== '' && !Contract::endpointId($candidate['endpoint_ref'])) {
            throw new ConnectionError('invalid_webhook_endpoint_id');
        }
        foreach (['webhook_secret', 'pending_webhook_secret'] as $field) {
            if ($candidate[$field] !== '' && !Contract::webhookSecret($candidate[$field])) {
                throw new ConnectionError('invalid_webhook_secret');
            }
        }
        if ($candidate['pending_webhook_secret'] !== ''
            && hash_equals($candidate['webhook_secret'], $candidate['pending_webhook_secret'])) {
            throw new ConnectionError('duplicate_webhook_secret');
        }
    }

    /**
     * A definitive rejection withdraws the payment method; a transient failure keeps it and moves the
     * next check earlier, honoring `Retry-After` within a sane range.
     *
     * @param array<string, mixed> $connection
     */
    private function recordFailedCheck(string $channelCode, array $connection, ConnectionError $err, int $now): void
    {
        $connection['last_err'] = $err->publicCode;
        if (!$err->retryable) {
            $connection['ready'] = false;
            $connection['next_check_at'] = $now + self::CHECK_INTERVAL_SECS;
        } else {
            $connection['next_check_at'] = $now + self::earlyCheckDelay($err->retryAfterSecs);
        }
        $this->repository->save($channelCode, $connection);
    }

    /** The wait before the next attempt after a transient failure. */
    public static function earlyCheckDelay(?int $retryAfterSecs): int
    {
        return $retryAfterSecs === null
            ? (Release::current()?->paymentRecoveryDelaySecs ?? self::MIN_EARLY_CHECK_SECS)
            : min(max($retryAfterSecs, self::MIN_EARLY_CHECK_SECS), self::MAX_EARLY_CHECK_SECS);
    }
}
