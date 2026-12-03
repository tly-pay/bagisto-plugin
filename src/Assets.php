<?php

declare(strict_types=1);

namespace TlyPay\Bagisto;

use InvalidArgumentException;

/**
 * Bundled stylesheets, scripts and images, inlined into the Bagisto pages that use them, so the
 * package needs no published public files. Scripts read their settings from a JSON element.
 */
final class Assets
{
    private const DIR = __DIR__ . '/Resources/assets/';

    /** The contents of a bundled `.css` or `.js` file. */
    public static function text(string $name): string
    {
        if (preg_match('/\A[a-z-]+\.(?:css|js)\z/D', $name) !== 1 || !is_file(self::DIR . $name)) {
            throw new InvalidArgumentException('Unknown TLY Pay asset');
        }
        return (string) file_get_contents(self::DIR . $name);
    }

    /** A bundled image as a data URI. */
    public static function image(string $name): string
    {
        if (preg_match('/\A[a-z-]+\.svg\z/D', $name) !== 1 || !is_file(self::DIR . 'images/' . $name)) {
            throw new InvalidArgumentException('Unknown TLY Pay image');
        }
        return 'data:image/svg+xml;base64,' . base64_encode((string) file_get_contents(self::DIR . 'images/' . $name));
    }

    /** JSON for a `<script type="application/json">` element; `<` and `&` cannot end the element. @param array<string, mixed> $value */
    public static function json(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);
    }
}
