<?php

declare(strict_types=1);

namespace TlyPay\Bagisto;

use RuntimeException;

/** Generates and resolves this installation's `client_ref` (`bg_` plus 20 CSPRNG characters). */
final class ClientRef
{
    public const PLATFORM_CODE = 'bg';
    private const ALPHABET = '0123456789abcdefghijklmnopqrstuvwxyz';

    public static function isOwnShape(mixed $value): bool
    {
        return is_string($value) && preg_match('/\Abg_[0-9a-z]{20}\z/D', $value) === 1;
    }

    public static function generate(): string
    {
        $suffix = '';
        for ($i = 0; $i < 20; $i++) {
            $suffix .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }
        return self::PLATFORM_CODE . '_' . $suffix;
    }

    /** Loads the persisted value, generating it once when first needed. */
    public static function resolve(ClientRefStore $store): string
    {
        $current = $store->load();
        if ($current === null) {
            $current = $store->saveIfAbsent(self::generate());
        }
        if (!self::isOwnShape($current)) {
            throw new RuntimeException('Persisted Bagisto client_ref is invalid');
        }
        return $current;
    }
}
