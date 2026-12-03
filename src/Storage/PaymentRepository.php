<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Storage;

use Closure;
use TlyPay\Bagisto\PaymentSession;
use TlyPay\Bagisto\SessionReservation;
use TlyPay\Bagisto\SessionStore;

/**
 * Payment associations of Bagisto carts and Orders: the creation intent, the bound Payment, the
 * latest authoritative status and the version applied to the Order.
 */
final class PaymentRepository implements SessionStore
{
    /** Filter keys of the Orders tab and the list buckets they include; empty means every row. */
    public const FILTERS = [
        'all' => [],
        'open' => ['open'],
        'paid' => ['paid'],
        'attention' => ['partially_paid', 'overpaid', 'review_required'],
        'closed' => ['expired', 'cancelled'],
        'creating' => ['creating'],
    ];
    /** The list bucket of a row: `creating` before a Payment is bound, else its latest status. */
    private const BUCKET = "CASE WHEN payment_id IS NULL THEN 'creating' ELSE COALESCE(status, 'open') END";

    private Closure $clock;

    public function __construct(private Db $db, ?Closure $clock = null)
    {
        $this->clock = $clock ?? static fn(): int => time();
    }

    public function reserve(SessionReservation $reservation): PaymentSession
    {
        $live = $this->liveForCart($reservation->channelCode, $reservation->cartId);
        if ($live !== null) {
            return $live;
        }
        $now = ($this->clock)();
        try {
            $id = $this->db->insert('INSERT INTO ' . $this->table() . ' (channel_code, cart_id, live_cart, order_ref, currency,'
                . ' amount_raw, source_decimals, idempotency_key, request_hash, store_id, request_json, state, status_version,'
                . ' applied_version, created_at, updated_at) VALUES (:channel, :cart, :cart, :order_ref, :currency, :amount,'
                . ' :decimals, :key, :hash, :store, :request, :state, 0, 0, :now, :now)', [
                'channel' => $reservation->channelCode, 'cart' => $reservation->cartId, 'order_ref' => $reservation->orderRef,
                'currency' => $reservation->currency, 'amount' => $reservation->amountRaw, 'decimals' => $reservation->sourceDecimals,
                'key' => $reservation->idempotencyKey, 'hash' => $reservation->requestHash, 'store' => $reservation->storeId,
                'request' => $reservation->requestJson, 'state' => PaymentSession::CREATING, 'now' => $now,
            ]);
        } catch (\Throwable $error) {
            // A concurrent checkout of the same cart committed its intent first.
            if ($this->db->isUniqueViolation($error) && ($live = $this->liveForCart($reservation->channelCode, $reservation->cartId)) !== null) {
                return $live;
            }
            throw $error;
        }
        return $this->session($id);
    }

    public function bindPayment(string $sessionId, string $paymentId, string $hostedUrl): PaymentSession
    {
        $this->db->execute('UPDATE ' . $this->table() . ' SET payment_id = :payment, hosted_url = :url, state = :bound, err = NULL,'
            . ' updated_at = :now WHERE id = :id AND state <> :failed AND (payment_id IS NULL OR payment_id = :payment)', [
            'payment' => $paymentId, 'url' => $hostedUrl, 'bound' => PaymentSession::BOUND, 'failed' => PaymentSession::FAILED,
            'now' => ($this->clock)(), 'id' => (int) $sessionId,
        ]);
        return $this->session((int) $sessionId);
    }

    public function markFailed(string $sessionId, string $err): PaymentSession
    {
        $this->db->execute('UPDATE ' . $this->table() . ' SET state = :failed, err = :err, live_cart = NULL, updated_at = :now'
            . ' WHERE id = :id AND state = :creating', [
            'failed' => PaymentSession::FAILED, 'err' => substr($err, 0, 64), 'now' => ($this->clock)(),
            'id' => (int) $sessionId, 'creating' => PaymentSession::CREATING,
        ]);
        return $this->session((int) $sessionId);
    }

    public function recordAttempt(string $sessionId, int $atUnixSecs): void
    {
        $this->db->execute('UPDATE ' . $this->table() . ' SET attempted_at = :at WHERE id = :id AND state = :creating',
            ['at' => $atUnixSecs, 'id' => (int) $sessionId, 'creating' => PaymentSession::CREATING]);
    }

    public function recordAuthority(string $sessionId, array $view): PaymentSession
    {
        $this->db->execute('UPDATE ' . $this->table() . ' SET status = :status, status_version = :version, updated_at = :now'
            . ' WHERE id = :id AND status_version < :version', [
            'status' => (string) $view['status'], 'version' => (int) $view['status_version'], 'now' => ($this->clock)(),
            'id' => (int) $sessionId,
        ]);
        return $this->session((int) $sessionId);
    }

    public function findByPaymentId(string $paymentId): ?PaymentSession
    {
        $rows = $this->db->select('SELECT * FROM ' . $this->table() . ' WHERE payment_id = :payment', ['payment' => $paymentId]);
        return $rows === [] ? null : self::toSession($rows[0]);
    }

    public function findCreatingByOrderRef(string $channelCode, string $orderRef): array
    {
        return array_map(self::toSession(...), $this->db->select('SELECT * FROM ' . $this->table()
            . ' WHERE channel_code = :channel AND order_ref = :order_ref AND state = :creating ORDER BY id DESC',
            ['channel' => $channelCode, 'order_ref' => $orderRef, 'creating' => PaymentSession::CREATING]));
    }

    public function findCreatingCreatedBefore(string $channelCode, int $cutoffUnixSecs, int $limit): array
    {
        return array_map(self::toSession(...), $this->db->select('SELECT * FROM ' . $this->table()
            . ' WHERE channel_code = :channel AND state = :creating AND created_at <= :cutoff'
            . ' ORDER BY CASE WHEN attempted_at IS NULL THEN 0 ELSE 1 END, attempted_at, created_at, id LIMIT ' . max(1, $limit),
            ['channel' => $channelCode, 'creating' => PaymentSession::CREATING, 'cutoff' => $cutoffUnixSecs]));
    }

    /** The live (`creating` or `bound`) intent of a Channel cart. */
    public function liveForCart(string $channelCode, string $cartId): ?PaymentSession
    {
        $rows = $this->db->select('SELECT * FROM ' . $this->table() . ' WHERE channel_code = :channel AND live_cart = :cart',
            ['channel' => $channelCode, 'cart' => $cartId]);
        return $rows === [] ? null : self::toSession($rows[0]);
    }

    /** Links the Bagisto Order placed for a bound Payment; a row keeps its first Order. */
    public function linkOrder(string $sessionId, int $orderId, string $incrementId): bool
    {
        return $this->db->execute('UPDATE ' . $this->table() . ' SET order_id = :order, order_increment_id = :increment,'
            . ' updated_at = :now WHERE id = :id AND order_id IS NULL', [
            'order' => $orderId, 'increment' => substr($incrementId, 0, 64), 'now' => ($this->clock)(), 'id' => (int) $sessionId,
        ]) === 1;
    }

    /** @return array<string, mixed>|null The row, locked until the surrounding transaction ends. */
    public function lock(int $id): ?array
    {
        $rows = $this->db->select('SELECT * FROM ' . $this->table() . ' WHERE id = :id' . $this->db->forUpdate(), ['id' => $id]);
        return $rows[0] ?? null;
    }

    /** @return array<string, mixed>|null */
    public function row(int $id): ?array
    {
        $rows = $this->db->select('SELECT * FROM ' . $this->table() . ' WHERE id = :id', ['id' => $id]);
        return $rows[0] ?? null;
    }

    /**
     * The rows of a Bagisto Order whose Payment was `open` when last read (a bound Payment without a
     * read status yet counts as open), oldest first.
     *
     * @return list<array<string, mixed>>
     */
    public function openForOrder(int $orderId): array
    {
        return $this->db->select('SELECT * FROM ' . $this->table() . ' WHERE order_id = :order AND payment_id IS NOT NULL'
            . ' AND (status IS NULL OR status = :open) ORDER BY id', ['order' => $orderId, 'open' => 'open']);
    }

    /** Records the authoritative status applied to the Order. */
    public function markApplied(int $id, string $status, int $version): void
    {
        $this->db->execute('UPDATE ' . $this->table() . ' SET status = :status, status_version = :version,'
            . ' applied_version = :version, updated_at = :now WHERE id = :id AND applied_version < :version',
            ['status' => $status, 'version' => $version, 'now' => ($this->clock)(), 'id' => $id]);
    }

    /** @return array<string, int> Rows of the Channel per list bucket. */
    public function counts(string $channelCode): array
    {
        $counts = [];
        foreach ($this->db->select('SELECT ' . self::BUCKET . ' AS bucket, COUNT(*) AS total FROM ' . $this->table()
            . ' WHERE channel_code = :channel GROUP BY ' . self::BUCKET, ['channel' => $channelCode]) as $row) {
            $counts[(string) $row['bucket']] = (int) $row['total'];
        }
        return $counts;
    }

    /** @param array<string, int> $counts */
    public static function filterTotal(array $counts, string $filter): int
    {
        $buckets = self::FILTERS[$filter] ?? [];
        return array_sum($buckets === [] ? $counts : array_intersect_key($counts, array_flip($buckets)));
    }

    /** @return list<array<string, mixed>> One page of the filtered rows, newest first. */
    public function page(string $channelCode, string $filter, int $offset, int $limit): array
    {
        $bind = ['channel' => $channelCode];
        $where = 'channel_code = :channel';
        $buckets = self::FILTERS[$filter] ?? [];
        if ($buckets !== []) {
            $names = [];
            foreach ($buckets as $index => $bucket) {
                $names[] = ':bucket' . $index;
                $bind['bucket' . $index] = $bucket;
            }
            $where .= ' AND ' . self::BUCKET . ' IN (' . implode(', ', $names) . ')';
        }
        return $this->db->select('SELECT * FROM ' . $this->table() . ' WHERE ' . $where . ' ORDER BY id DESC LIMIT '
            . max(1, $limit) . ' OFFSET ' . max(0, $offset), $bind);
    }

    private function session(int $id): PaymentSession
    {
        $row = $this->row($id);
        if ($row === null) {
            throw new \RuntimeException('Bagisto Payment session disappeared');
        }
        return self::toSession($row);
    }

    /** @param array<string, mixed> $row */
    public static function toSession(array $row): PaymentSession
    {
        return new PaymentSession(
            (string) $row['id'], (string) $row['channel_code'], (string) $row['cart_id'], (string) $row['order_ref'],
            (string) $row['currency'], (string) $row['amount_raw'], (int) $row['source_decimals'],
            (string) $row['idempotency_key'], (string) $row['request_hash'], (string) $row['store_id'],
            (string) $row['request_json'], (string) $row['state'],
            $row['payment_id'] === null ? null : (string) $row['payment_id'],
            $row['hosted_url'] === null ? null : (string) $row['hosted_url'],
            $row['status'] === null ? null : (string) $row['status'], (int) $row['status_version'],
            $row['order_id'] === null ? null : (int) $row['order_id'],
        );
    }

    private function table(): string
    {
        return $this->db->table('tlypay_bg_payments');
    }
}
