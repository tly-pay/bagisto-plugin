<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Sync;

use InvalidArgumentException;
use TlyPay\Bagisto\ApiClients;
use TlyPay\Bagisto\ApiError;
use TlyPay\Bagisto\Connection\ConnectionService;
use TlyPay\Bagisto\ConnectionCheck;
use TlyPay\Bagisto\Contract;
use TlyPay\Bagisto\PaymentRecovery;
use TlyPay\Bagisto\PublicApiRejected;
use TlyPay\Bagisto\Release;
use TlyPay\Bagisto\SignedWebhookVerifier;
use TlyPay\Bagisto\Storage\ConnectionRepository;
use TlyPay\Bagisto\Storage\PaymentRepository;
use TlyPay\Bagisto\Storage\SettingsRepository;
use TlyPay\Bagisto\Storage\WebhookInbox;
use TlyPay\Bagisto\WebhookOwnership;

/**
 * Handles `POST /tly-pay/webhook` and the scheduled retries of stored events.
 *
 * The raw body is verified against the Secrets of each connected Channel (a Bagisto installation
 * serves every Channel's Webhook on the same path); no verifying connection answers 401, which TLY
 * Pay retries, for example while a reconnect saves a rotated Secret. Ownership is classified before
 * anything is stored; an own event is stored once by Event ID and its Payment synchronized at once.
 * Done events answer 204; a transient failure keeps the event pending with a retry time and answers
 * 503; a definitive rejection finishes it for manual review. A signed `endpoint.ping` naming the
 * verifying Channel's Endpoint is answered with the connection check facts and stores nothing; any
 * other signed event type is acknowledged and ignored; a malformed signed Payment event answers 400.
 */
final class WebhookProcessor
{
    public const RETRY_BATCH = 20;

    public function __construct(
        private ConnectionRepository $connections,
        private SettingsRepository $settings,
        private PaymentRepository $payments,
        private WebhookInbox $inbox,
        private PaymentSynchronizer $synchronizer,
        private ApiClients $clients,
        private HostFacts $host,
    ) {}

    /** @param array<string, string> $headers lower-case header names */
    public function handle(string $body, array $headers, int $now): WebhookAnswer
    {
        $release = Release::current();
        if ($release === null) {
            return new WebhookAnswer(503);
        }
        [$connection, $secret] = $this->authenticate($body, $headers, $now);
        if ($connection === null) {
            return new WebhookAnswer(401);
        }
        $type = SignedWebhookVerifier::type($body);
        if ($type === ConnectionCheck::EVENT_TYPE) {
            return $this->connectionCheck($body, $headers, $secret, $connection);
        }
        if ($type !== null && $type !== SignedWebhookVerifier::PAYMENT_UPDATED) {
            // A signed event type this version does not know: acknowledged and ignored, so a newer
            // sender never counts against this site.
            return new WebhookAnswer(204);
        }
        try {
            $event = SignedWebhookVerifier::event($body, $headers);
        } catch (InvalidArgumentException) {
            return new WebhookAnswer(400);
        }
        try {
            $recovery = new PaymentRecovery($this->clients->create($connection['api_key']), $this->payments,
                $connection['channel_code'], $connection['store_ref'], $release->widgetOrigin, $release->paymentRecoveryDelaySecs);
        } catch (InvalidArgumentException|ApiError) {
            return new WebhookAnswer(503);
        }
        $ownership = WebhookOwnership::classify($event, $this->settings, $this->payments, $recovery);
        if ($ownership->responseStatus() !== null) {
            return new WebhookAnswer($ownership->responseStatus());
        }
        $session = $this->payments->findByPaymentId($event['data']['payment_id']);
        if ($session === null) {
            return new WebhookAnswer(503);
        }
        $stored = $this->inbox->store($event['event_id'], (int) $session->id, $event['data']['payment_id'],
            (string) $event['data']['status'], $event['data']['status_version'], $body);
        if ($stored['state'] === WebhookInbox::DONE) {
            return new WebhookAnswer(204);
        }
        return new WebhookAnswer($this->process($stored, $now) ? 204 : 503);
    }

    /** Retries pending events whose retry time has come; returns how many finished. */
    public function retryDue(int $now): int
    {
        $finished = 0;
        foreach ($this->inbox->due($now, self::RETRY_BATCH) as $event) {
            $finished += $this->process($event, $now) ? 1 : 0;
        }
        return $finished;
    }

    /** Synchronizes the event's Payment; true when the event is done. @param array<string, mixed> $event */
    private function process(array $event, int $now): bool
    {
        try {
            $this->inbox->finish((int) $event['id'], $this->synchronizer->sync((int) $event['payment_row_id']));
            return true;
        } catch (PublicApiRejected $err) {
            $this->inbox->finish((int) $event['id'], 'rejected_' . $err->status);
            return true;
        } catch (ApiError $err) {
            $this->inbox->retryLater((int) $event['id'], $err->publicCode, $now + ConnectionService::earlyCheckDelay($err->retryAfterSecs));
        } catch (\Throwable) {
            // A Bagisto Order update failed; the Order stays untouched until the next attempt.
            $this->inbox->retryLater((int) $event['id'], 'order_update_failed', $now + ConnectionService::earlyCheckDelay(null));
        }
        return false;
    }

    /**
     * Answers a verified connection check naming the Endpoint of the verifying Channel; the Event Inbox
     * is not touched.
     *
     * @param array<string, string> $headers
     * @param array<string, mixed> $connection
     */
    private function connectionCheck(string $body, array $headers, string $secret, array $connection): WebhookAnswer
    {
        $eventId = $headers['x-tly-webhook-id'];
        try {
            $endpoint = ConnectionCheck::endpoint($body, $eventId);
        } catch (InvalidArgumentException) {
            return new WebhookAnswer(400);
        }
        if (!Contract::endpointId($connection['endpoint_ref']) || !hash_equals($connection['endpoint_ref'], $endpoint)) {
            return new WebhookAnswer(400);
        }
        try {
            $answer = ConnectionCheck::body($eventId, ConnectionCheck::pluginVersion(), $this->host->platformVersion(),
                $this->host->gatewayEnabled((string) $connection['channel_code']));
        } catch (\Throwable) {
            return new WebhookAnswer(503);
        }
        return new WebhookAnswer(200, $answer, [
            'Content-Type' => 'application/json',
            ConnectionCheck::ACK_HEADER => ConnectionCheck::ack($secret, $headers['x-tly-webhook-timestamp'], $eventId, $answer),
        ]);
    }

    /**
     * Finds the connected Channel whose current or pending Secret verifies the request.
     *
     * @param array<string, string> $headers
     * @return array{0: array<string, mixed>|null, 1: string}
     */
    private function authenticate(string $body, array $headers, int $now): array
    {
        foreach ($this->connections->channels() as $channelCode) {
            $connection = $this->connections->get($channelCode);
            if (!Contract::webhookSecret($connection['webhook_secret']) || !Contract::storeId($connection['store_ref'])) {
                continue;
            }
            $secrets = array_values(array_filter([$connection['webhook_secret'], $connection['pending_webhook_secret']],
                static fn(string $secret): bool => $secret !== ''));
            try {
                return [$connection, SignedWebhookVerifier::authenticate($body, $headers, $secrets, $now)];
            } catch (InvalidArgumentException) {
                continue;
            }
        }
        return [null, ''];
    }
}
