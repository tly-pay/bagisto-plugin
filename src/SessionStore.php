<?php

declare(strict_types=1);

namespace TlyPay\Bagisto;

/**
 * Host persistence for creation intents. Key and request body are written once and never changed.
 */
interface SessionStore
{
    /**
     * Returns the `creating` or `bound` session of the Channel cart, or commits the reservation as a
     * new `creating` session when the cart has none or only `failed` ones. A unique (channel, cart)
     * constraint over non-failed sessions keeps one live intent per cart; a changed cart request
     * then fails closed.
     */
    public function reserve(SessionReservation $reservation): PaymentSession;

    /**
     * Sets payment ID, Hosted URL and `bound` only when the stored payment ID is null or equal;
     * returns the stored session unchanged when another Payment is already bound.
     */
    public function bindPayment(string $sessionId, string $paymentId, string $hostedUrl): PaymentSession;

    /** Sets `failed` with a safe error code only while the session is still `creating`. */
    public function markFailed(string $sessionId, string $err): PaymentSession;

    /** Sets the nullable last recovery attempt time of a `creating` session before recovery replays it. */
    public function recordAttempt(string $sessionId, int $atUnixSecs): void;

    /** Records a newer authoritative status and version; an older or equal version changes nothing. @param array<string, mixed> $view */
    public function recordAuthority(string $sessionId, array $view): PaymentSession;

    public function findByPaymentId(string $paymentId): ?PaymentSession;

    /** @return list<PaymentSession> `creating` sessions of the Channel with this order reference, newest first. */
    public function findCreatingByOrderRef(string $channelCode, string $orderRef): array;

    /**
     * @return list<PaymentSession> at most `$limit` `creating` sessions of the Channel created at or
     *     before the cutoff, least recently attempted first: never attempted first, then the oldest last
     *     attempt, then the oldest creation time.
     */
    public function findCreatingCreatedBefore(string $channelCode, int $cutoffUnixSecs, int $limit): array;
}
