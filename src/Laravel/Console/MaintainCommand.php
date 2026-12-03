<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Laravel\Console;

use Illuminate\Console\Command;
use TlyPay\Bagisto\Sync\Maintenance;

/** Scheduled every minute: connection checks, creation recovery and Webhook retries. */
final class MaintainCommand extends Command
{
    protected $signature = 'tlypay-bg:maintain';

    protected $description = 'Check TLY Pay connections, recover Payment creations and retry Payment notifications';

    public function handle(Maintenance $maintenance): int
    {
        $summary = $maintenance->run(time());
        $this->line(sprintf('checked=%d recovered=%d events=%d', $summary['checked'], $summary['recovered'], $summary['events']));
        return self::SUCCESS;
    }
}
