<?php

declare(strict_types=1);

namespace TlyPay\Bagisto;

/**
 * The TLY Pay site of this installation, chosen under Settings > Advanced: the packaged site
 * (`standard`, default) or the packaged shared test site (`test`). Changing it keeps the saved
 * connections; a Channel connected for the other site connects again.
 */
final class SiteMode
{
    public const STANDARD = 'standard';
    public const TEST = 'test';
    public const MODES = [self::STANDARD, self::TEST];

    /** A stored value; missing or unknown reads as standard. */
    public static function resolve(mixed $value): string
    {
        return $value === self::TEST ? self::TEST : self::STANDARD;
    }
}
