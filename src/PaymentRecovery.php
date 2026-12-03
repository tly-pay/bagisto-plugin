<?php

declare(strict_types=1);

namespace TlyPay\Bagisto;

use InvalidArgumentException;
use RuntimeException;

/**
 * Sends and replays Payment creation intents for one Channel connection.
 *
 * Core keeps the Idempotency-Key per Store forever, so resending the stored key and request body
 * returns the Payment created by the original call. Replays never target another Store.
 */
final class PaymentRecovery
{
    /**
     * @param string $storeId TLY Store ID saved for the Channel's current connection
     * @param int $paymentRecoveryDelaySecs host setting, 30 to 86400: age of a `creating` intent before
     *     scheduled recovery replays it
     */
    public function __construct(
        private PublicApiClient $api,
        private SessionStore $sessions,
        private string $channelCode,
        private string $storeId,
        private string $hostedOrigin,
        private int $paymentRecoveryDelaySecs,
    ) {
        if (preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $channelCode) !== 1 || !Contract::storeId($storeId)) {
            throw new InvalidArgumentException('Invalid Bagisto recovery connection');
        }
        if ($paymentRecoveryDelaySecs < 30 || $paymentRecoveryDelaySecs > 86400) {
            throw new InvalidArgumentException('Invalid Bagisto Payment recovery delay');
        }
        HostedCheckoutUrl::build($hostedOrigin, 'c00000000000000000000o');
    }

    /**
     * Sends the stored key and body once and binds a returned Payment. A definitive rejection marks the
     * intent failed; every other failure leaves it `creating` and is rethrown.
     */
    public function send(PaymentSession $session): PaymentSession
    {
        try {
            $paymentId = $this->api->createPayment($session->requestJson, $session->idempotencyKey);
        } catch (PublicApiRejected $rejected) {
            // 409 means the stored body no longer matches its key, which is a local storage defect.
            $this->sessions->markFailed($session->id, $rejected->status === 409 ? 'idempotency_conflict' : 'rejected_' . $rejected->status);
            throw $rejected;
        }
        $bound = $this->sessions->bindPayment($session->id, $paymentId, HostedCheckoutUrl::build($this->hostedOrigin, $paymentId));
        if ($bound->paymentId !== $paymentId || $bound->state !== PaymentSession::BOUND) {
            throw new RuntimeException('Bagisto Payment association conflict');
        }
        return $bound;
    }

    /**
     * Replays one intent of this Channel; an intent of another Store is failed without a request.
     * The attempt time is recorded before the replay so scheduled batches rotate.
     */
    public function recover(PaymentSession $session, int $nowUnixSecs): RecoveryOutcome
    {
        if ($session->channelCode !== $this->channelCode) {
            throw new InvalidArgumentException('Bagisto intent belongs to another Channel');
        }
        if ($session->state !== PaymentSession::CREATING) {
            return $session->state === PaymentSession::BOUND ? RecoveryOutcome::Bound : RecoveryOutcome::Failed;
        }
        if ($session->storeId !== $this->storeId) {
            $this->sessions->markFailed($session->id, 'store_changed');
            return RecoveryOutcome::Failed;
        }
        $this->sessions->recordAttempt($session->id, $nowUnixSecs);
        try {
            $this->send($session);
            return RecoveryOutcome::Bound;
        } catch (PublicApiRejected) {
            return RecoveryOutcome::Failed;
        } catch (RuntimeException) {
            return RecoveryOutcome::Pending;
        }
    }

    /**
     * Webhook trigger for an own `client_ref` with an unknown `payment_id`: replays matching intents
     * newest first until one binds the event's Payment.
     */
    public function replayForEvent(string $paymentId, string $orderRef, int $nowUnixSecs): WebhookOwnership
    {
        $pending = false;
        foreach ($this->sessions->findCreatingByOrderRef($this->channelCode, $orderRef) as $session) {
            $outcome = $this->recover($session, $nowUnixSecs);
            if ($outcome === RecoveryOutcome::Bound && $this->sessions->findByPaymentId($paymentId) !== null) {
                return WebhookOwnership::Process;
            }
            $pending = $pending || $outcome === RecoveryOutcome::Pending;
        }
        return $pending ? WebhookOwnership::RetryLater : WebhookOwnership::UnmatchedOwn;
    }

    /**
     * Scheduled trigger: replays one batch of `creating` intents older than the host-provided Payment
     * recovery delay, least recently attempted first, so intents that keep failing (for example on
     * 403 or 429) rotate behind the others. The host scheduler calls this per connected Channel.
     *
     * @return array<string, int> outcome counts keyed by RecoveryOutcome value
     */
    public function recoverDue(int $nowUnixSecs, int $limit): array
    {
        if ($limit < 1) throw new InvalidArgumentException('Invalid Bagisto recovery batch size');
        $counts = array_fill_keys(array_map(static fn(RecoveryOutcome $o): string => $o->value, RecoveryOutcome::cases()), 0);
        $cutoff = $nowUnixSecs - $this->paymentRecoveryDelaySecs;
        foreach ($this->sessions->findCreatingCreatedBefore($this->channelCode, $cutoff, $limit) as $session) {
            ++$counts[$this->recover($session, $nowUnixSecs)->value];
        }
        return $counts;
    }
}
