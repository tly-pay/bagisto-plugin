<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Storage;

use InvalidArgumentException;
use TlyPay\Bagisto\Checkout\CheckoutIcons;
use TlyPay\Bagisto\ClientRefStore;
use TlyPay\Bagisto\SiteMode;

/**
 * Installation settings outside the Channel connections: the `client_ref`, each Channel's checkout
 * mode, checkout icons and coin names switch and the TLY Pay site of Settings > Advanced. Disconnect
 * keeps them; only dropping the package tables removes them.
 */
final class SettingsRepository implements ClientRefStore
{
    public const MODE_EMBEDDED = 'embedded';
    public const MODE_HOSTED = 'hosted';
    public const MODES = [self::MODE_EMBEDDED, self::MODE_HOSTED];

    public function __construct(private Db $db) {}

    public function load(): ?string
    {
        return $this->get('client_ref');
    }

    public function saveIfAbsent(string $clientRef): string
    {
        try {
            $this->db->insert('INSERT INTO ' . $this->table() . ' (name, value) VALUES (:name, :value)',
                ['name' => 'client_ref', 'value' => $clientRef]);
        } catch (\Throwable $error) {
            if (!$this->db->isUniqueViolation($error)) {
                throw $error;
            }
        }
        return (string) $this->get('client_ref');
    }

    /** The Channel's checkout mode; embedded until the merchant chooses the hosted page. */
    public function checkoutMode(string $channelCode): string
    {
        $mode = $this->get('checkout_mode:' . $channelCode);
        return in_array($mode, self::MODES, true) ? $mode : self::MODE_EMBEDDED;
    }

    public function saveCheckoutMode(string $channelCode, string $mode): void
    {
        if (!in_array($mode, self::MODES, true)) {
            throw new InvalidArgumentException('Invalid checkout mode');
        }
        $this->put('checkout_mode:' . $channelCode, $mode);
    }

    /**
     * The Channel's saved checkout icon marks, comma separated: null while the setting was never
     * saved (checkout then shows every coin the Store accepts), none when it was saved empty.
     *
     * @return list<string>|null
     */
    public function checkoutIcons(string $channelCode): ?array
    {
        $value = $this->get('checkout_icons:' . $channelCode);
        if ($value === null) {
            return null;
        }
        return $value === '' ? [] : (CheckoutIcons::sanitize(explode(',', $value)) ?? []);
    }

    /** @param list<string> $marks */
    public function saveCheckoutIcons(string $channelCode, array $marks): void
    {
        $clean = CheckoutIcons::sanitize($marks);
        if ($clean === null) {
            throw new InvalidArgumentException('Invalid checkout icons');
        }
        $this->put('checkout_icons:' . $channelCode, implode(',', $clean));
    }

    /** Whether the Channel shows the coin names under the checkout title; off until saved on. */
    public function checkoutCoinNames(string $channelCode): bool
    {
        return $this->get('checkout_coin_names:' . $channelCode) === '1';
    }

    public function saveCheckoutCoinNames(string $channelCode, bool $shown): void
    {
        $this->put('checkout_coin_names:' . $channelCode, $shown ? '1' : '0');
    }

    /** The installation's TLY Pay site; standard when missing or unknown. */
    public function siteMode(): string
    {
        return SiteMode::resolve($this->get('site_mode'));
    }

    public function saveSiteMode(string $mode): void
    {
        if (!in_array($mode, SiteMode::MODES, true)) {
            throw new InvalidArgumentException('Invalid site mode');
        }
        $this->put('site_mode', $mode);
    }

    private function put(string $name, string $value): void
    {
        $this->db->transaction(function () use ($name, $value): void {
            if ($this->db->execute('UPDATE ' . $this->table() . ' SET value = :value WHERE name = :name',
                ['name' => $name, 'value' => $value]) === 0 && $this->get($name) === null) {
                $this->db->insert('INSERT INTO ' . $this->table() . ' (name, value) VALUES (:name, :value)',
                    ['name' => $name, 'value' => $value]);
            }
        });
    }

    private function get(string $name): ?string
    {
        $rows = $this->db->select('SELECT value FROM ' . $this->table() . ' WHERE name = :name', ['name' => $name]);
        return isset($rows[0]['value']) ? (string) $rows[0]['value'] : null;
    }

    private function table(): string
    {
        return $this->db->table('tlypay_bg_settings');
    }
}
