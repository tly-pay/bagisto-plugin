<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Sync;

use TlyPay\Bagisto\ApiClients;
use TlyPay\Bagisto\Connection\ConnectionService;
use TlyPay\Bagisto\PaymentRecovery;
use TlyPay\Bagisto\Release;
use TlyPay\Bagisto\Storage\ConnectionRepository;
use TlyPay\Bagisto\Storage\PaymentRepository;

/**
 * The scheduled run (every minute through the Laravel scheduler): due connection checks, the
 * creation recovery of each connected Channel and the retry of pending Webhook events.
 */
final class Maintenance
{
    public const RECOVERY_BATCH = 20;

    public function __construct(
        private ConnectionRepository $connections,
        private ConnectionService $service,
        private PaymentRepository $payments,
        private WebhookProcessor $webhooks,
        private ApiClients $clients,
    ) {}

    /** @return array{checked: int, recovered: int, events: int} */
    public function run(int $now): array
    {
        $release = Release::current();
        $summary = ['checked' => 0, 'recovered' => 0, 'events' => 0];
        if ($release === null) {
            return $summary;
        }
        foreach ($this->connections->channels() as $channelCode) {
            if ($this->service->due($channelCode, $now)) {
                $this->service->refresh($channelCode, $now);
                ++$summary['checked'];
            }
            if (!$this->service->gatewayReady($channelCode)) {
                continue;
            }
            $connection = $this->connections->get($channelCode);
            $recovery = new PaymentRecovery($this->clients->create($connection['api_key']), $this->payments, $channelCode,
                $connection['store_ref'], $release->widgetOrigin, $release->paymentRecoveryDelaySecs);
            $summary['recovered'] += $recovery->recoverDue($now, self::RECOVERY_BATCH)['bound'];
        }
        $summary['events'] = $this->webhooks->retryDue($now);
        return $summary;
    }
}
