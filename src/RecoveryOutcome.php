<?php

declare(strict_types=1);

namespace TlyPay\Bagisto;

enum RecoveryOutcome: string
{
    case Bound = 'bound';
    /** Ambiguous or connection failure: the intent stays `creating` and is replayed again later. */
    case Pending = 'pending';
    case Failed = 'failed';
}
