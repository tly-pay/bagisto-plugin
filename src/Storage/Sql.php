<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Storage;

use InvalidArgumentException;

/**
 * Rewrites named placeholders as positional ones. Native prepared statements (Laravel's default on
 * MySQL) reject a name used twice, so every Db adapter sends positional bindings.
 */
final class Sql
{
    /**
     * @param array<string, mixed> $bind
     * @return array{0: string, 1: list<mixed>}
     */
    public static function positional(string $sql, array $bind): array
    {
        $values = [];
        $rewritten = preg_replace_callback('/(?<![:\w]):([a-z_][a-z0-9_]*)/i', static function (array $match) use ($bind, &$values): string {
            if (!array_key_exists($match[1], $bind)) {
                throw new InvalidArgumentException('Missing SQL binding ' . $match[1]);
            }
            $values[] = $bind[$match[1]];
            return '?';
        }, $sql);
        if (!is_string($rewritten)) {
            throw new InvalidArgumentException('Invalid SQL statement');
        }
        return [$rewritten, $values];
    }
}
