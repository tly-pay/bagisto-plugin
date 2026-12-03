<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Storage;

use InvalidArgumentException;
use TlyPay\Bagisto\Contract;
use TlyPay\Bagisto\Release;

/**
 * One TLY Pay connection per Bagisto Channel.
 *
 * The API Key and both Webhook Secrets are stored together as one value encrypted with the
 * application key; nothing renders them back. `revision` grows with every save, so a save only
 * replaces the connection it was computed from and a reconnect is never overwritten by a check that
 * ran against the previous credentials.
 *
 * `api_origin` is the API Origin of the site the connection was saved for. A connection of the other
 * TLY Pay site (Settings > Advanced) is kept but reads as not connected, with its revision, so
 * connecting again replaces it and switching the site back restores it.
 */
final class ConnectionRepository
{
    public const DEFAULTS = [
        'channel_code' => '',
        'revision' => 0,
        'api_origin' => '',
        'api_key' => '',
        'webhook_secret' => '',
        'pending_webhook_secret' => '',
        'endpoint_ref' => '',
        'webhook_url' => '',
        'store_ref' => '',
        'display_name' => '',
        'currency' => '',
        'decimals' => 0,
        'store_status' => '',
        'payments_ready' => false,
        'payment_assets' => [],
        'ready' => false,
        'last_err' => '',
        'validated_at' => 0,
        'next_check_at' => 0,
    ];
    private const SECRETS = ['api_key', 'webhook_secret', 'pending_webhook_secret'];
    private const COLUMNS = [
        'api_origin', 'endpoint_ref', 'webhook_url', 'store_ref', 'display_name', 'currency', 'decimals', 'store_status',
        'payments_ready', 'payment_assets', 'ready', 'last_err', 'validated_at', 'next_check_at',
    ];

    public function __construct(private Db $db, private Cipher $cipher) {}

    /** @return array<string, mixed> The Channel's connection, or the defaults when none is saved. */
    public function get(string $channelCode): array
    {
        self::requireChannel($channelCode);
        $rows = $this->db->select('SELECT * FROM ' . $this->table() . ' WHERE channel_code = :channel', ['channel' => $channelCode]);
        if ($rows === []) {
            return ['channel_code' => $channelCode] + self::DEFAULTS;
        }
        $row = $rows[0];
        if ((string) $row['api_origin'] !== Release::current()?->apiOrigin) {
            return ['channel_code' => $channelCode, 'revision' => (int) $row['revision']] + self::DEFAULTS;
        }
        $secrets = [];
        if (is_string($row['credentials'] ?? null) && $row['credentials'] !== '') {
            try {
                $decoded = json_decode($this->cipher->decrypt($row['credentials']), true, 4);
                $secrets = is_array($decoded) ? $decoded : [];
            } catch (\RuntimeException) {
                // A changed application key loses the credentials; the merchant reconnects.
                $secrets = [];
            }
        }
        $connection = ['channel_code' => $channelCode] + self::DEFAULTS;
        foreach (self::SECRETS as $name) {
            $connection[$name] = is_string($secrets[$name] ?? null) ? $secrets[$name] : '';
        }
        $assets = is_string($row['payment_assets'] ?? null) ? json_decode($row['payment_assets'], true, 8) : null;
        return array_replace($connection, [
            'revision' => (int) $row['revision'],
            'api_origin' => (string) $row['api_origin'],
            'endpoint_ref' => (string) $row['endpoint_ref'],
            'webhook_url' => (string) ($row['webhook_url'] ?? ''),
            'store_ref' => (string) $row['store_ref'],
            'display_name' => (string) $row['display_name'],
            'currency' => (string) $row['currency'],
            'decimals' => (int) $row['decimals'],
            'store_status' => (string) $row['store_status'],
            'payments_ready' => (bool) $row['payments_ready'],
            'payment_assets' => Contract::paymentAssets($assets) ?? [],
            'ready' => (bool) $row['ready'],
            'last_err' => (string) $row['last_err'],
            'validated_at' => (int) $row['validated_at'],
            'next_check_at' => (int) $row['next_check_at'],
        ]);
    }

    /**
     * Saves the connection only when the stored revision is still the candidate's revision.
     *
     * @param array<string, mixed> $connection
     */
    public function save(string $channelCode, array $connection): bool
    {
        self::requireChannel($channelCode);
        $expected = (int) ($connection['revision'] ?? 0);
        $bind = ['channel' => $channelCode, 'expected' => $expected, 'next' => $expected + 1,
            'credentials' => $this->cipher->encrypt(json_encode(array_intersect_key(
                array_replace(self::DEFAULTS, $connection), array_flip(self::SECRETS)), JSON_THROW_ON_ERROR))];
        foreach (self::COLUMNS as $column) {
            $value = $connection[$column] ?? self::DEFAULTS[$column];
            $bind[$column] = match (true) {
                is_bool(self::DEFAULTS[$column]) => $value === true,
                is_int(self::DEFAULTS[$column]) => (int) $value,
                is_array(self::DEFAULTS[$column]) => json_encode(Contract::paymentAssets($value) ?? [], JSON_THROW_ON_ERROR),
                default => (string) $value,
            };
        }
        $set = implode(', ', array_map(static fn(string $c): string => "$c = :$c", self::COLUMNS));
        $updated = $this->db->execute('UPDATE ' . $this->table() . ' SET revision = :next, credentials = :credentials, ' . $set
            . ' WHERE channel_code = :channel AND revision = :expected', $bind);
        if ($updated === 1) {
            return true;
        }
        if ($expected !== 0) {
            return false;
        }
        unset($bind['expected']);
        try {
            $this->db->insert('INSERT INTO ' . $this->table() . ' (channel_code, revision, credentials, ' . implode(', ', self::COLUMNS)
                . ') VALUES (:channel, :next, :credentials, :' . implode(', :', self::COLUMNS) . ')', $bind);
        } catch (\Throwable $error) {
            if ($this->db->isUniqueViolation($error)) {
                return false;
            }
            throw $error;
        }
        return true;
    }

    public function delete(string $channelCode): void
    {
        self::requireChannel($channelCode);
        $this->db->execute('DELETE FROM ' . $this->table() . ' WHERE channel_code = :channel', ['channel' => $channelCode]);
    }

    /** @return list<string> Channels with saved credentials. */
    public function channels(): array
    {
        return array_map(static fn(array $row): string => (string) $row['channel_code'],
            $this->db->select('SELECT channel_code FROM ' . $this->table() . ' ORDER BY channel_code'));
    }

    private static function requireChannel(string $channelCode): void
    {
        if (preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $channelCode) !== 1) {
            throw new InvalidArgumentException('Invalid Bagisto Channel code');
        }
    }

    private function table(): string
    {
        return $this->db->table('tlypay_bg_connections');
    }
}
