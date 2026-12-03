<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Sync;

use TlyPay\Bagisto\ApiClients;
use TlyPay\Bagisto\ApiError;
use TlyPay\Bagisto\Checkout\Amount;
use TlyPay\Bagisto\Storage\ConnectionRepository;
use TlyPay\Bagisto\Storage\Db;
use TlyPay\Bagisto\Storage\PaymentRepository;

/**
 * Applies the authoritative Payment to its Bagisto Order, once per status version.
 *
 * The Payment is read with the Channel's connection and must match the frozen cart identity and
 * amount. Under the row lock a newer version is applied: paid and overpaid invoice the Order (a
 * cancelled Order is only commented for review), partial payments and review keep it pending with a
 * comment, and expired or cancelled Payments cancel an unpaid Order. A row without an Order only
 * records the status; the Order catches up when checkout links it.
 */
final class PaymentSynchronizer
{
    public const APPLIED = 'applied';
    public const STALE = 'stale';
    public const NO_ORDER = 'no_order';
    public const MISMATCH = 'mismatch';
    public const UNBOUND = 'unbound';

    public function __construct(
        private Db $db,
        private PaymentRepository $payments,
        private ConnectionRepository $connections,
        private ApiClients $clients,
        private OrderGateway $orders,
    ) {}

    /**
     * Synchronizes one Payment row and returns the outcome.
     *
     * @throws ApiError when TLY Pay cannot be read; retryable errors are retried by the caller
     */
    public function sync(int $rowId): string
    {
        $row = $this->payments->row($rowId);
        if ($row === null || $row['payment_id'] === null) {
            return self::UNBOUND;
        }
        $connection = $this->connections->get((string) $row['channel_code']);
        if ($connection['api_key'] === '') {
            throw new ApiError('api_key_required', true);
        }
        $view = $this->clients->create($connection['api_key'])->getPayment((string) $row['payment_id']);
        if ($view['order_ref'] !== $row['order_ref'] || $view['source_amount']['currency'] !== $row['currency']
            || $view['source_amount']['amount_raw'] !== $row['amount_raw']
            || $view['source_amount']['decimals'] !== (int) $row['source_decimals']) {
            return self::MISMATCH;
        }
        return $this->db->transaction(function () use ($rowId, $view): string {
            $locked = $this->payments->lock($rowId);
            if ($locked === null || $view['status_version'] <= (int) $locked['applied_version']) {
                return self::STALE;
            }
            if ($locked['order_id'] === null) {
                $this->payments->recordAuthority((string) $rowId, $view);
                return self::NO_ORDER;
            }
            // Recorded first, inside the same transaction: cancelling the Order runs the package's
            // `sales.order.cancel.after` listener (OrderCancellation), which must see this Payment closed.
            $this->payments->markApplied($rowId, $view['status'], $view['status_version']);
            $this->apply((int) $locked['order_id'], $locked, $view);
            return self::APPLIED;
        });
    }

    /** @param array<string, mixed> $row @param array<string, mixed> $view */
    private function apply(int $orderId, array $row, array $view): void
    {
        $status = $view['status'];
        $amount = Amount::format((string) $row['amount_raw'], (int) $row['source_decimals'], (string) $row['currency']);
        $paymentId = (string) $row['payment_id'];
        switch ($status) {
            case 'paid':
            case 'overpaid':
                if ($this->orders->canInvoice($orderId)) {
                    $this->orders->invoice($orderId, $paymentId, $amount);
                    if ($status === 'overpaid') {
                        $this->orders->comment($orderId, 'overpaid', ['payment' => $paymentId]);
                    }
                } elseif ($this->orders->status($orderId) === 'canceled') {
                    $this->orders->comment($orderId, 'late_payment', ['payment' => $paymentId]);
                }
                return;
            case 'partially_paid':
                $this->orders->comment($orderId, 'partially_paid', ['payment' => $paymentId]);
                return;
            case 'review_required':
                $this->orders->comment($orderId, 'review_required', ['payment' => $paymentId]);
                return;
            case 'expired':
            case 'cancelled':
                if ($this->orders->canCancel($orderId) && !in_array($row['status'], ['paid', 'overpaid'], true)) {
                    $this->orders->cancel($orderId);
                    $this->orders->comment($orderId, $status, ['payment' => $paymentId]);
                }
                return;
            default:
                return;
        }
    }
}
