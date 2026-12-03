<?php

declare(strict_types=1);

namespace TlyPay\Bagisto;

/**
 * Decides whether a verified `payment.updated` belongs to this installation.
 *
 * Core delivers every Store event to every active endpoint, so the host must classify each event
 * before storing it: foreign or unknown Payments are acknowledged without storage, and an own
 * unknown Payment is associated by replaying the matching `creating` intents. Payment business
 * fields take no part in ownership; they are validated only for a known local Payment.
 */
enum WebhookOwnership: string
{
    /** Own known Payment: store the event and synchronize authority. */
    case Process = 'process';
    /** Own known Payment with invalid Payment fields: answer a permanent 400, do not store, and log. */
    case InvalidPayment = 'invalid_payment';
    /** Own unknown Payment whose intent replay failed transiently: answer 503 so Core retries. */
    case RetryLater = 'retry_later';
    /** Another installation's Payment: answer 204 and do not store. */
    case Foreign = 'foreign';
    /** Own `client_ref` without an intent that binds this Payment: answer 204 and log. */
    case UnmatchedOwn = 'unmatched_own';
    /** No `client_ref` and unknown `payment_id`: answer 204 and do not store. */
    case Unknown = 'unknown';

    /** @param array{data: array<string, mixed>} $event verified event from SignedWebhookVerifier::verify() */
    public static function classify(array $event, ClientRefStore $clientRefs, SessionStore $sessions, PaymentRecovery $recovery): self
    {
        $data = $event['data'];
        $clientRef = $data['client_ref'] ?? null;
        if ($clientRef !== null && $clientRef !== $clientRefs->load()) {
            return self::Foreign;
        }
        if ($sessions->findByPaymentId($data['payment_id']) !== null) {
            return self::known($event);
        }
        if ($clientRef === null) {
            return self::Unknown;
        }
        $orderRef = $data['order_ref'] ?? null;
        if (!is_string($orderRef)) {
            return self::UnmatchedOwn;
        }
        $replayed = $recovery->replayForEvent($data['payment_id'], $orderRef, time());
        return $replayed === self::Process ? self::known($event) : $replayed;
    }

    /** @param array{data: array<string, mixed>} $event */
    private static function known(array $event): self
    {
        return SignedWebhookVerifier::payment($event) === null ? self::InvalidPayment : self::Process;
    }

    /** HTTP status to answer without storing, or null when the host must store and process the event. */
    public function responseStatus(): ?int
    {
        return match ($this) {
            self::Process => null,
            self::InvalidPayment => 400,
            self::RetryLater => 503,
            self::Foreign, self::UnmatchedOwn, self::Unknown => 204,
        };
    }
}
