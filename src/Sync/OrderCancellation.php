<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Sync;

use TlyPay\Bagisto\ApiClients;
use TlyPay\Bagisto\ApiError;
use TlyPay\Bagisto\PublicApiRejected;
use TlyPay\Bagisto\Storage\ConnectionRepository;
use TlyPay\Bagisto\Storage\PaymentRepository;

/**
 * After Bagisto cancels an Order (`sales.order.cancel.after`, from the admin or the customer), cancels
 * each of its TLY Pay Payments that is still open with `POST /v1/payments/{id}/cancel`, so a cancelled
 * Order cannot be paid. A Payment that received funds or is closed by its last known status, or that
 * belongs to another TLY Pay Store than the Channel's connection, is left as it is; a 409 (the Payment
 * left `open` meanwhile) is not an error. Each cancelled Payment is then synchronized as a Webhook
 * would. When PaymentSynchronizer itself cancels the Order, it has already recorded the Payment
 * closed, so nothing is sent.
 */
final class OrderCancellation
{
    public function __construct(
        private PaymentRepository $payments,
        private ConnectionRepository $connections,
        private ApiClients $clients,
        private PaymentSynchronizer $synchronizer,
    ) {}

    /**
     * @return array<string, string> Payment ID => `cancelled` (the status TLY Pay answered), `conflict`
     *     (409) or `failed: <code>`; a failed synchronization afterwards adds `; sync failed: <code>`
     */
    public function cancelForOrder(int $orderId): array
    {
        $outcomes = [];
        foreach ($this->payments->openForOrder($orderId) as $row) {
            $paymentId = (string) $row['payment_id'];
            try {
                $connection = $this->connections->get((string) $row['channel_code']);
                if ($connection['api_key'] !== '' && $connection['store_ref'] !== $row['store_id']) {
                    continue;
                }
                $outcome = $this->cancel($connection['api_key'], $paymentId);
            } catch (\Throwable $err) {
                $outcomes[$paymentId] = 'failed: ' . self::code($err);
                continue;
            }
            try {
                $this->synchronizer->sync((int) $row['id']);
            } catch (\Throwable $err) {
                // The Webhook of the cancellation or its scheduled retry applies the status later.
                $outcome .= '; sync failed: ' . self::code($err);
            }
            $outcomes[$paymentId] = $outcome;
        }
        return $outcomes;
    }

    private function cancel(string $apiKey, string $paymentId): string
    {
        try {
            return (string) $this->clients->create($apiKey)->cancelPayment($paymentId)['status'];
        } catch (PublicApiRejected $err) {
            if ($err->status !== 409) {
                throw $err;
            }
            return 'conflict';
        }
    }

    private static function code(\Throwable $err): string
    {
        return $err instanceof ApiError ? $err->publicCode : $err->getMessage();
    }
}
