<?php

declare(strict_types=1);

namespace TlyPay\Bagisto;

use Closure;

/** Resolves package message keys (`app.<group>.<key>`); Laravel binds its translator. */
final class Translator
{
    /** @param Closure(string, array<string, string|int>): string $translate */
    public function __construct(private Closure $translate) {}

    /** @param array<string, string|int> $params */
    public function get(string $key, array $params = []): string
    {
        return ($this->translate)($key, $params);
    }
}
