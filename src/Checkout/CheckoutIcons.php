<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Checkout;

/**
 * Checkout icons: each coin has a mark (its lowercase symbol; USDT0 shares the Tether mark `usdt`)
 * and the merchant selects marks per Channel. The options are the catalog of coins TLY Pay
 * supports, then the other marks the connected Store accepts, then other selected marks. Until a
 * selection is saved it is every mark the Store accepts; a saved empty selection shows no icons.
 * Checkout shows every selected mark in option order, whether or not the Store accepts it.
 */
final class CheckoutIcons
{
    /** Coins TLY Pay supports, in the order checkout shows their icons. `usdt` also covers USDT0. */
    public const CATALOG = ['usdt', 'usdc', 'dai', 'eth', 'btc', 'bnb', 'pol', 'trx'];
    // Symbols that use another asset's mark: USDT0 (Arbitrum One) is Tether USD.
    private const MARKS = ['USDT0' => 'usdt'];

    public static function mark(string $symbol): string
    {
        return self::MARKS[strtoupper($symbol)] ?? strtolower($symbol);
    }

    /**
     * The options in the order checkout shows them, each with its uppercase label and whether the
     * Store accepts it now. Every selected mark stays listed, so it can be unselected.
     *
     * @param list<array{symbol: string, name: string, networks: list<string>}> $assets
     * @param list<string> $selection
     * @return list<array{mark: string, label: string, accepted: bool}>
     */
    public static function options(array $assets, array $selection = []): array
    {
        $accepted = self::storeMarks($assets);
        $options = [];
        foreach (array_unique(array_merge(self::CATALOG, $accepted, self::sanitize($selection) ?? [])) as $mark) {
            $options[] = ['mark' => $mark, 'label' => strtoupper($mark), 'accepted' => in_array($mark, $accepted, true)];
        }
        return $options;
    }

    /**
     * The icons to show: every selected mark, in option order.
     *
     * @param list<array{symbol: string, name: string, networks: list<string>}> $assets
     * @param list<string> $selection
     * @return list<array{mark: string, label: string, accepted: bool}>
     */
    public static function shown(array $assets, array $selection): array
    {
        return array_values(array_filter(self::options($assets, $selection),
            static fn(array $option): bool => in_array($option['mark'], $selection, true)));
    }

    /**
     * The marks the Store accepts now, in option order: the selection while none was saved, and the
     * one "Sync with TLY Pay store" saves.
     *
     * @param list<array{symbol: string, name: string, networks: list<string>}> $assets
     * @return list<string>
     */
    public static function acceptedMarks(array $assets): array
    {
        $accepted = self::storeMarks($assets);
        return array_values(array_intersect(array_unique(array_merge(self::CATALOG, $accepted)), $accepted));
    }

    /**
     * The marks without duplicates, in order, or null when an entry is not a mark (1 to 32
     * `[a-z0-9_]` characters). A mark also names a file of the bundled coin artwork.
     *
     * @param array<mixed> $marks
     * @return list<string>|null
     */
    public static function sanitize(array $marks): ?array
    {
        $clean = [];
        foreach ($marks as $mark) {
            if (!is_string($mark) || preg_match('/\A[a-z0-9_]{1,32}\z/D', $mark) !== 1) {
                return null;
            }
            if (!in_array($mark, $clean, true)) {
                $clean[] = $mark;
            }
        }
        return $clean;
    }

    /**
     * The marks of the Store's assets, without duplicates, in Store order; a symbol that is not a
     * mark is skipped.
     *
     * @param list<array{symbol: string, name: string, networks: list<string>}> $assets
     * @return list<string>
     */
    private static function storeMarks(array $assets): array
    {
        $marks = [];
        foreach ($assets as $asset) {
            $mark = self::mark($asset['symbol']);
            if (self::sanitize([$mark]) !== null && !in_array($mark, $marks, true)) {
                $marks[] = $mark;
            }
        }
        return $marks;
    }
}
