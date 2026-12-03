<?php

declare(strict_types=1);

namespace TlyPay\Bagisto;

use InvalidArgumentException;

/** Validates the bounded public facts shared by the Bagisto adapter. */
final class Contract
{
    private const STATUSES = [
        'open', 'partially_paid', 'paid', 'overpaid', 'expired', 'cancelled', 'review_required',
    ];

    public static function paymentId(mixed $value): bool
    {
        return is_string($value) && preg_match('/\Ac[a-z0-9]{20}o\z/D', $value) === 1;
    }

    public static function storeId(mixed $value): bool
    {
        return is_string($value) && preg_match('/\As[a-z0-9]{16}t\z/D', $value) === 1;
    }

    public static function eventId(mixed $value): bool
    {
        return is_string($value) && preg_match('/\Ae[a-z0-9]{20}v\z/D', $value) === 1;
    }

    public static function webhookSecret(mixed $value): bool
    {
        return is_string($value) && preg_match('/\Awhsec_[A-Za-z0-9_-]{26,250}\z/D', $value) === 1;
    }

    public static function endpointId(mixed $value): bool
    {
        return is_string($value) && preg_match('/\Aw[a-z0-9]{16}e\z/D', $value) === 1;
    }

    /** The live API Key shape the platform connection exchange returns. */
    public static function apiKey(mixed $value): bool
    {
        return is_string($value) && strlen($value) === 41 && str_starts_with($value, 'tly_live_')
            && preg_match('/\A[\x21-\x7e]+\z/D', $value) === 1;
    }

    /**
     * Normalizes the Store's `payment_assets` list to symbol, name and networks; null when invalid.
     *
     * @return list<array{symbol: string, name: string, networks: list<string>}>|null
     */
    public static function paymentAssets(mixed $value): ?array
    {
        if (!is_array($value) || !array_is_list($value)) {
            return null;
        }
        $assets = [];
        foreach ($value as $asset) {
            if (!is_array($asset) || !is_string($asset['symbol'] ?? null) || $asset['symbol'] === ''
                || !is_string($asset['name'] ?? null)
                || !is_array($asset['networks'] ?? null) || !array_is_list($asset['networks'])
                || array_filter($asset['networks'], 'is_string') !== $asset['networks']) {
                return null;
            }
            $assets[] = ['symbol' => $asset['symbol'], 'name' => $asset['name'], 'networks' => $asset['networks']];
        }
        return $assets;
    }

    public static function amountRaw(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[1-9][0-9]{0,77}\z/D', $value) === 1;
    }

    /** Accepts null or the Core `client_ref` shape; the platform code itself stays opaque here. */
    public static function nullableClientRef(mixed $value): bool
    {
        return $value === null || (is_string($value) && preg_match('/\A[a-z]{2}_[0-9a-z]{20}\z/D', $value) === 1);
    }

    /** Requires the listed keys and ignores unknown additional fields for forward compatibility. @param array<mixed> $value @param list<string> $fields */
    public static function requiredFields(array $value, array $fields): bool
    {
        if ($fields !== [] && array_is_list($value)) return false;
        foreach ($fields as $field) {
            if (!array_key_exists($field, $value)) return false;
        }
        return true;
    }

    /** @param array<string, mixed> $value @param list<string> $fields @return array<string, mixed> */
    public static function only(array $value, array $fields): array
    {
        return array_intersect_key($value, array_flip($fields));
    }

    /** @return array{payment_id: string, order_ref: ?string, client_ref: ?string, status: string, status_version: int, source_amount: array{kind: string, currency: string, amount_raw: string, decimals: int}, created_at: string, activated_at: ?string, payment_expires_at: string, updated_at: string} */
    public static function paymentView(mixed $value, string $expectedPaymentId): array
    {
        $fields = [
            'payment_id', 'order_ref', 'status', 'status_version', 'source_amount',
            'created_at', 'activated_at', 'payment_expires_at', 'updated_at',
        ];
        if (!is_array($value) || !self::requiredFields($value, $fields)
            || !self::nullableClientRef($value['client_ref'] ?? null)
            || !self::paymentId($expectedPaymentId) || $value['payment_id'] !== $expectedPaymentId
            || ($value['order_ref'] !== null && !is_string($value['order_ref']))
            || !is_string($value['status']) || !in_array($value['status'], self::STATUSES, true)
            || !is_int($value['status_version']) || $value['status_version'] < 1
            || !is_array($value['source_amount']) || !self::requiredFields($value['source_amount'], ['kind', 'currency', 'amount_raw', 'decimals'])
            || $value['source_amount']['kind'] !== 'fiat'
            || !is_string($value['source_amount']['currency']) || preg_match('/\A[A-Z]{3}\z/D', $value['source_amount']['currency']) !== 1
            || !self::amountRaw($value['source_amount']['amount_raw'])
            || !is_int($value['source_amount']['decimals']) || $value['source_amount']['decimals'] < 0 || $value['source_amount']['decimals'] > 18
            || !self::timestamp($value['created_at'])
            || ($value['activated_at'] !== null && !self::timestamp($value['activated_at']))
            || !self::timestamp($value['payment_expires_at']) || !self::timestamp($value['updated_at'])) {
            throw new InvalidArgumentException('Invalid authoritative Payment view');
        }
        $view = self::only($value, $fields);
        $view['source_amount'] = self::only($value['source_amount'], ['kind', 'currency', 'amount_raw', 'decimals']);
        $view['client_ref'] = $value['client_ref'] ?? null;
        return $view;
    }

    public static function timestamp(mixed $value): bool
    {
        if (!is_string($value) || preg_match('/\A(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:\.\d+)?(?:Z|[+-](\d{2}):(\d{2}))\z/D', $value, $parts) !== 1) {
            return false;
        }
        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            && (int) $parts[4] <= 23 && (int) $parts[5] <= 59 && (int) $parts[6] <= 59
            && (!isset($parts[7]) || ((int) $parts[7] <= 23 && (int) $parts[8] <= 59));
    }
}
