<?php

declare(strict_types=1);

namespace TlyPay\Bagisto;

use InvalidArgumentException;

/**
 * Verifies raw signed Webhooks before JSON processing.
 *
 * Every Payment event of the Store arrives, also those of other installations with other sources,
 * so `verify()` checks only the signature and the fields that decide ownership; `payment()` checks
 * the Payment business fields once the event belongs to a known local Payment.
 */
final class SignedWebhookVerifier
{
    public const PAYMENT_UPDATED = 'payment.updated';
    private const EVENT_FIELDS = ['schema_version', 'event_id', 'event_type', 'occurred_at', 'data'];
    private const DATA_FIELDS = [
        'payment_id', 'order_ref', 'status', 'status_version', 'source_amount',
        'created_at', 'payment_expires_at', 'updated_at',
    ];
    private const AMOUNT_FIELDS = ['kind', 'currency', 'amount_raw', 'decimals'];

    /**
     * Checks the signature, envelope, `payment_id`, `status_version` and `data.client_ref` (null
     * when absent in historic events). The other known fields are returned unchecked for
     * `payment()`; unknown additional fields are dropped.
     *
     * @return array{schema_version: string, event_id: string, event_type: string, data: array<string, mixed>}
     */
    public static function verify(
        string $body,
        array $headers,
        array $secrets,
        int $nowSecs,
        int $toleranceSecs = 300,
    ): array {
        self::authenticate($body, $headers, $secrets, $nowSecs, $toleranceSecs);
        return self::event($body, $headers);
    }

    /**
     * Checks size, headers, timestamp and signature before any decoding and returns the one Secret
     * that verified the request, which also keys the answer to a connection check.
     *
     * @param list<string> $secrets current and pending Secret of one connection
     */
    public static function authenticate(
        string $body,
        array $headers,
        array $secrets,
        int $nowSecs,
        int $toleranceSecs = 300,
    ): string {
        if ($body === '' || strlen($body) > 65536
            || ($headers['content-type'] ?? null) !== 'application/json'
            || !is_string($headers['x-tly-webhook-id'] ?? null)
            || !Contract::eventId($headers['x-tly-webhook-id'])
            || !is_string($headers['x-tly-webhook-timestamp'] ?? null)
            || preg_match('/\A(?:0|[1-9][0-9]{0,18})\z/D', $headers['x-tly-webhook-timestamp']) !== 1
            || !is_string($headers['x-tly-webhook-signature'] ?? null)
            || preg_match('/\Av1=[0-9a-f]{64}\z/D', $headers['x-tly-webhook-signature']) !== 1
            || $toleranceSecs < 1 || $toleranceSecs > 3600
            || count($secrets) < 1 || count($secrets) > 2 || count(array_unique($secrets)) !== count($secrets)) {
            throw new InvalidArgumentException('Invalid signed Webhook');
        }
        foreach ($secrets as $secret) {
            if (!Contract::webhookSecret($secret)) throw new InvalidArgumentException('Invalid signed Webhook');
        }
        $timestamp = (int) $headers['x-tly-webhook-timestamp'];
        if (abs($nowSecs - $timestamp) > $toleranceSecs) {
            throw new InvalidArgumentException('Invalid Webhook timestamp');
        }
        $provided = substr($headers['x-tly-webhook-signature'], 3);
        $matched = [];
        foreach ($secrets as $secret) {
            if (hash_equals(hash_hmac('sha256', $timestamp . '.' . $body, $secret), $provided)) $matched[] = $secret;
        }
        if (count($matched) !== 1) throw new InvalidArgumentException('Invalid Webhook signature');
        return $matched[0];
    }

    /** Event type of an authenticated body, or null when it has none. */
    public static function type(string $body): ?string
    {
        try {
            $event = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        return is_array($event) && is_string($event['event_type'] ?? null) ? $event['event_type'] : null;
    }

    /**
     * Validates the ownership fields of an authenticated `payment.updated` body (see `verify()`).
     *
     * @return array{schema_version: string, event_id: string, event_type: string, data: array<string, mixed>}
     */
    public static function event(string $body, array $headers): array
    {
        try {
            $event = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new InvalidArgumentException('Invalid Webhook JSON', 0, $error);
        }
        if (!is_array($event) || !Contract::requiredFields($event, ['schema_version', 'event_id', 'event_type', 'data'])
            || $event['schema_version'] !== '1' || $event['event_type'] !== self::PAYMENT_UPDATED
            || $event['event_id'] !== ($headers['x-tly-webhook-id'] ?? null)
            || !is_array($event['data']) || !Contract::requiredFields($event['data'], ['payment_id', 'status_version'])
            || !Contract::paymentId($event['data']['payment_id'])
            || !is_int($event['data']['status_version']) || $event['data']['status_version'] < 1
            || !Contract::nullableClientRef($event['data']['client_ref'] ?? null)) {
            throw new InvalidArgumentException('Invalid signed Payment Event');
        }
        $verified = Contract::only($event, self::EVENT_FIELDS);
        $verified['data'] = Contract::only($event['data'], self::DATA_FIELDS);
        $verified['data']['client_ref'] = $event['data']['client_ref'] ?? null;
        return $verified;
    }

    /**
     * Validates the Payment business fields of a verified event of a known local Payment and returns
     * the event with only the required fields, or null when a field is invalid; retrying cannot fix it.
     *
     * @param array{data: array<string, mixed>} $event verified event from verify()
     * @return array{occurred_at: string, data: array<string, mixed>}|null
     */
    public static function payment(array $event): ?array
    {
        $data = $event['data'];
        if (!Contract::timestamp($event['occurred_at'] ?? null)
            || !Contract::requiredFields($data, self::DATA_FIELDS)
            || ($data['order_ref'] !== null && !is_string($data['order_ref']))
            || !is_string($data['status']) || !in_array($data['status'], [
                'open', 'partially_paid', 'paid', 'overpaid', 'expired', 'cancelled', 'review_required',
            ], true)
            || !is_array($data['source_amount']) || !Contract::requiredFields($data['source_amount'], self::AMOUNT_FIELDS)
            || $data['source_amount']['kind'] !== 'fiat'
            || !is_string($data['source_amount']['currency']) || preg_match('/\A[A-Z]{3}\z/D', $data['source_amount']['currency']) !== 1
            || !Contract::amountRaw($data['source_amount']['amount_raw'])
            || !is_int($data['source_amount']['decimals']) || $data['source_amount']['decimals'] < 0 || $data['source_amount']['decimals'] > 18
            || !Contract::timestamp($data['created_at']) || !Contract::timestamp($data['payment_expires_at'])
            || !Contract::timestamp($data['updated_at'])) {
            return null;
        }
        $event['data']['source_amount'] = Contract::only($data['source_amount'], self::AMOUNT_FIELDS);
        return $event;
    }
}
