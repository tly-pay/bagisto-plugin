<?php

declare(strict_types=1);

namespace TlyPay\Bagisto;

use InvalidArgumentException;
use JsonException;
use RuntimeException;

/**
 * Bounded Public API transport for one Bagisto connection.
 *
 * Every failure is an `ApiError`: a transport failure is `upstream_unavailable`, a 408, 425, 429 or
 * 5xx answer is retryable and carries its `Retry-After`, 401 and 403 are `unauthorized` and
 * `forbidden`, and any other 4xx is a `PublicApiRejected` that a replay cannot change.
 */
final class PublicApiClient
{
    public const TIMEOUT_SECS = 20;
    public const MAX_RESPONSE_BYTES = 262144;
    private const MAX_RETRY_AFTER_SECS = 86400;

    /** @var callable(string, string, array<string, string>, ?string): array{status: int, body: string, headers?: array<string, string>} */
    private $send;
    private string $origin;

    /** @param callable(string, string, array<string, string>, ?string): array{status: int, body: string, headers?: array<string, string>}|null $send */
    public function __construct(
        string $apiOrigin,
        private string $apiKey,
        private int $timeoutSecs = self::TIMEOUT_SECS,
        private int $maxResponseBytes = self::MAX_RESPONSE_BYTES,
        ?callable $send = null,
    ) {
        $this->origin = self::origin($apiOrigin);
        if (($apiKey !== '' && preg_match('/\A[\x21-\x7e]+\z/D', $apiKey) !== 1)
            || $timeoutSecs < 1 || $timeoutSecs > 120 || $maxResponseBytes < 1024 || $maxResponseBytes > 2000000) {
            throw new InvalidArgumentException('Invalid Bagisto Public API configuration');
        }
        $this->send = $send ?? self::curlTransport($timeoutSecs, $maxResponseBytes);
    }

    /** @return array<string, mixed> The Store of the API Key; the connection check validates the fields. */
    public function getStore(): array
    {
        return $this->request('GET', '/v1/store');
    }

    /**
     * Builds the exact `POST /v1/payments` body that the local intent stores and every replay resends.
     * Embedded intents carry the Checkout Origin and the return URL on it; hosted ones may carry the
     * return URL alone (HTTPS, no credentials), which the paid Hosted page links back to.
     */
    public static function paymentRequestJson(string $orderRef, string $currency, string $amountRaw, string $clientRef,
        ?string $checkoutOrigin = null, ?string $returnUrl = null): string
    {
        if ($orderRef === '' || strlen($orderRef) > 255 || preg_match('/\A[A-Z]{3}\z/D', $currency) !== 1
            || !Contract::amountRaw($amountRaw) || !ClientRef::isOwnShape($clientRef)
            || ($checkoutOrigin !== null && $returnUrl === null)
            || ($returnUrl !== null && (strlen($returnUrl) > 2048 || preg_match('#\Ahttps://[^/?\#\s@]+/#', $returnUrl) !== 1))
            || ($checkoutOrigin !== null && (preg_match('#\Ahttps://[^/?\#\s]+\z#D', $checkoutOrigin) !== 1
                || !str_starts_with((string) $returnUrl, $checkoutOrigin . '/')))) {
            throw new InvalidArgumentException('Invalid Bagisto Payment creation request');
        }
        $body = [
            'order_ref' => $orderRef,
            'source_amount' => ['kind' => 'fiat', 'currency' => $currency, 'amount_raw' => $amountRaw],
            'client_ref' => $clientRef,
        ];
        if ($checkoutOrigin !== null) {
            $body['checkout_origin'] = $checkoutOrigin;
        }
        if ($returnUrl !== null) {
            $body['return_url'] = $returnUrl;
        }
        return json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Sends the stored request body with the intent's Idempotency-Key and returns the Payment ID.
     *
     * Throws PublicApiRejected for a definitive rejection; any other failure is ambiguous.
     */
    public function createPayment(string $requestJson, string $idempotencyKey): string
    {
        if ($requestJson === '' || preg_match('/\A[\x21-\x7e]{1,255}\z/D', $idempotencyKey) !== 1) {
            throw new InvalidArgumentException('Invalid Bagisto Payment creation request');
        }
        $value = $this->request('POST', '/v1/payments', $requestJson, $idempotencyKey);
        if (!Contract::paymentId($value['payment_id'] ?? null)) {
            throw new ApiError('invalid_response', true);
        }
        return $value['payment_id'];
    }

    /** @return array<string, mixed> */
    public function getPayment(string $paymentId): array
    {
        if (!Contract::paymentId($paymentId)) throw new InvalidArgumentException('Invalid Payment ID');
        try {
            return Contract::paymentView($this->request('GET', '/v1/payments/' . $paymentId), $paymentId);
        } catch (InvalidArgumentException) {
            throw new ApiError('invalid_response', false);
        }
    }

    /**
     * `POST /v1/payments/{id}/cancel`. TLY Pay cancels an `open` Payment and reads a cancelled one
     * again; any other answers 409 (`PublicApiRejected`), so the caller needs no read first.
     *
     * @return array<string, mixed>
     */
    public function cancelPayment(string $paymentId): array
    {
        if (!Contract::paymentId($paymentId)) throw new InvalidArgumentException('Invalid Payment ID');
        $cancelled = Contract::paymentView($this->request('POST', '/v1/payments/' . $paymentId . '/cancel'), $paymentId);
        if (!in_array($cancelled['status'], ['cancelled', 'expired'], true)) throw new RuntimeException('Payment cancellation was not confirmed');
        return $cancelled;
    }

    /**
     * Returns the Endpoint status and the TLY Pay role (`active` or `pending`) of a Secret that belongs
     * to it.
     *
     * @return array{status: string, secret_kind: string}
     */
    public function verifyEndpointBinding(string $endpointId, string $secret): array
    {
        if (!Contract::endpointId($endpointId) || !Contract::webhookSecret($secret)) {
            throw new InvalidArgumentException('Invalid Webhook Endpoint binding');
        }
        $value = $this->request('POST', '/v1/webhook-endpoints/' . $endpointId . '/verify',
            json_encode(['secret' => $secret], JSON_THROW_ON_ERROR));
        if (!Contract::requiredFields($value, ['resource_id', 'status', 'secret_kind'])
            || $value['resource_id'] !== $endpointId || !is_string($value['status']) || !is_string($value['secret_kind'])) {
            throw new ApiError('invalid_webhook_binding', false);
        }
        return ['status' => $value['status'], 'secret_kind' => $value['secret_kind']];
    }

    /**
     * Exchanges a proof-bound authorization code for the connection credentials. The installed API Key
     * lets TLY Pay return the same credentials after a lost response.
     *
     * @return array{api_key: string, webhook_endpoint_id: string, webhook_secret: string, pending_webhook_secret: string}
     */
    public function exchangeConnection(string $code, string $verifier, string $redirectUri, string $existingApiKey): array
    {
        $value = $this->request('POST', '/v1/plugins/' . Release::PLATFORM . '/exchange', json_encode([
            'code' => $code,
            'code_verifier' => $verifier,
            'redirect_uri' => $redirectUri,
            'existing_api_key' => $existingApiKey,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), null, false);
        $fields = ['api_key', 'webhook_endpoint_id', 'webhook_secret', 'pending_webhook_secret'];
        foreach ($fields as $field) {
            if (!is_string($value[$field] ?? null) || ($field !== 'pending_webhook_secret' && $value[$field] === '')) {
                throw new ApiError('invalid_response', false);
            }
        }
        return Contract::only($value, $fields);
    }

    /**
     * Reads the Endpoint's current Secrets with a proof of one of them; `acknowledge` confirms that this
     * site saved a rotated Secret.
     *
     * @return array{webhook_secret: string, pending_webhook_secret: string}
     */
    public function synchronizeConnection(string $endpointId, string $webhookUrl, string $secret, bool $acknowledge): array
    {
        $value = $this->request('POST', '/v1/plugins/' . Release::PLATFORM . '/connection', json_encode([
            'webhook_endpoint_id' => $endpointId,
            'webhook_url' => $webhookUrl,
            'secret' => $secret,
            'acknowledge' => $acknowledge,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        if (!is_string($value['webhook_secret'] ?? null) || $value['webhook_secret'] === ''
            || !is_string($value['pending_webhook_secret'] ?? null)) {
            throw new ApiError('invalid_webhook_response', false);
        }
        return ['webhook_secret' => $value['webhook_secret'], 'pending_webhook_secret' => $value['pending_webhook_secret']];
    }

    /** Reads a `Retry-After` header as a nonnegative delay; unparseable values are ignored. */
    public static function retryAfterSecs(mixed $header, int $nowSecs): ?int
    {
        if (!is_string($header) || trim($header) === '') {
            return null;
        }
        $value = trim($header);
        if (preg_match('/\A[0-9]{1,10}\z/D', $value) === 1) {
            return min((int) $value, self::MAX_RETRY_AFTER_SECS);
        }
        $at = strtotime($value);
        return $at === false ? null : min(max(0, $at - $nowSecs), self::MAX_RETRY_AFTER_SECS);
    }

    /** @return array<string, mixed> */
    private function request(string $method, string $path, ?string $body = null, ?string $idempotencyKey = null,
        bool $authorized = true): array
    {
        if ($authorized && $this->apiKey === '') {
            throw new ApiError('api_key_required', false);
        }
        $headers = ['Accept' => 'application/json'];
        if ($authorized) $headers['Authorization'] = 'Bearer ' . $this->apiKey;
        if ($body !== null) $headers['Content-Type'] = 'application/json';
        if ($idempotencyKey !== null) $headers['Idempotency-Key'] = $idempotencyKey;
        try {
            $result = ($this->send)($method, $this->origin . $path, $headers, $body);
        } catch (RuntimeException) {
            throw new ApiError('upstream_unavailable', true);
        }
        $status = is_array($result) && is_int($result['status'] ?? null) ? $result['status'] : 0;
        $raw = is_array($result) && is_string($result['body'] ?? null) ? $result['body'] : '';
        if (strlen($raw) > $this->maxResponseBytes) {
            throw new ApiError('upstream_unavailable', true);
        }
        if ($status !== 200) {
            $error = json_decode($raw, true, 4);
            $code = is_array($error) && is_string($error['err'] ?? null)
                && preg_match('/\A[a-z0-9_]{1,64}\z/D', $error['err']) === 1 ? $error['err'] : null;
            if ($status >= 400 && $status < 500 && !in_array($status, PublicApiRejected::RETRYABLE, true)) {
                throw new PublicApiRejected($status, $code ?? 'request_rejected');
            }
            if ($status === 401 || $status === 403) {
                throw new ApiError($code ?? ($status === 401 ? 'unauthorized' : 'forbidden'), false, $status);
            }
            // Other answers leave the outcome unknown: a replay with the same key may still succeed.
            $headersIn = is_array($result['headers'] ?? null) ? array_change_key_case($result['headers']) : [];
            throw new ApiError($code ?? 'unavailable', true, $status === 0 ? null : $status,
                self::retryAfterSecs($headersIn['retry-after'] ?? null, time()));
        }
        try {
            $value = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ApiError('invalid_response', false, $status);
        }
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new ApiError('invalid_response', false, $status);
        }
        return $value;
    }

    /** @return callable(string, string, array<string, string>, ?string): array{status: int, body: string, headers: array<string, string>} */
    private static function curlTransport(int $timeoutSecs, int $maxResponseBytes): callable
    {
        return static function (string $method, string $url, array $headers, ?string $body) use ($timeoutSecs, $maxResponseBytes): array {
            $ch = curl_init($url);
            if ($ch === false) {
                throw new RuntimeException('Public API transport is unavailable');
            }
            $responseBody = '';
            $responseHeaders = [];
            $options = [
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => $timeoutSecs, CURLOPT_CONNECTTIMEOUT => $timeoutSecs,
                CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER => array_map(static fn(string $key, string $value): string => "$key: $value", array_keys($headers), $headers),
                CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$responseHeaders): int {
                    $parts = explode(':', $line, 2);
                    if (count($parts) === 2 && strtolower(trim($parts[0])) === 'retry-after') {
                        $responseHeaders['retry-after'] = trim($parts[1]);
                    }
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$responseBody, $maxResponseBytes): int {
                    if (strlen($responseBody) + strlen($chunk) > $maxResponseBytes) return 0;
                    $responseBody .= $chunk;
                    return strlen($chunk);
                },
            ];
            if ($body !== null) $options[CURLOPT_POSTFIELDS] = $body;
            $configured = curl_setopt_array($ch, $options);
            $response = $configured ? curl_exec($ch) : false;
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $error = curl_error($ch);
            curl_close($ch);
            if ($response === false || $error !== '') {
                throw new RuntimeException('Public API transport failed');
            }
            return ['status' => $status, 'body' => $responseBody, 'headers' => $responseHeaders];
        };
    }

    private static function origin(string $value): string
    {
        $parts = parse_url($value);
        if (!is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || !is_string($parts['host'] ?? null)
            || preg_match('/\A[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+\z/D', strtolower($parts['host'])) !== 1
            || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
            || (isset($parts['path']) && $parts['path'] !== '/')) {
            throw new InvalidArgumentException('API Origin must be an HTTPS Origin');
        }
        return 'https://' . strtolower($parts['host']);
    }
}
