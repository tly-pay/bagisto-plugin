<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Sync;

/**
 * The Bagisto Order operations the package uses, through Bagisto's own repositories. The Laravel
 * binding places the Order from the session cart; tests bind a fake.
 */
interface OrderGateway
{
    /**
     * Places one Bagisto Order from the current session cart, sets it to pending payment and
     * deactivates the cart.
     *
     * @return array{id: int, increment_id: string}
     */
    public function placeFromCart(): array;

    /** The Order status (`pending_payment`, `processing`, `canceled` and so on), or null when it is gone. */
    public function status(int $orderId): ?string;

    public function canInvoice(int $orderId): bool;

    /** Creates the paid Invoice of every item and an Order transaction with the Payment ID. */
    public function invoice(int $orderId, string $paymentId, string $amount): void;

    public function canCancel(int $orderId): bool;

    /** Cancels an unpaid Order and returns its inventory. */
    public function cancel(int $orderId): void;

    /** Adds an Order comment from a package message key with its parameters. @param array<string, string|int> $params */
    public function comment(int $orderId, string $key, array $params = []): void;
}
