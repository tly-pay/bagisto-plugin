<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Storage;

use Closure;

/**
 * Stored `payment.updated` events of own Payments, keyed by Event ID so a redelivery is stored once.
 * An event is `pending` until its Payment was synchronized, then `done` with an outcome.
 */
final class WebhookInbox
{
    public const PENDING = 'pending';
    public const DONE = 'done';

    private Closure $clock;

    public function __construct(private Db $db, ?Closure $clock = null)
    {
        $this->clock = $clock ?? static fn(): int => time();
    }

    /** Stores the event once; returns its row, also for an event that was already stored. @return array<string, mixed> */
    public function store(string $eventId, int $paymentRowId, string $paymentId, string $status, int $version, string $body): array
    {
        $now = ($this->clock)();
        try {
            $this->db->insert('INSERT INTO ' . $this->table() . ' (event_id, payment_row_id, payment_id, signed_status, signed_version,'
                . ' body_sha256, state, attempts, next_attempt_at, created_at, updated_at) VALUES (:event, :row, :payment, :status,'
                . ' :version, :digest, :state, 0, :now, :now, :now)', [
                'event' => $eventId, 'row' => $paymentRowId, 'payment' => $paymentId, 'status' => $status, 'version' => $version,
                'digest' => hash('sha256', $body), 'state' => self::PENDING, 'now' => $now,
            ]);
        } catch (\Throwable $error) {
            if (!$this->db->isUniqueViolation($error)) {
                throw $error;
            }
        }
        $rows = $this->db->select('SELECT * FROM ' . $this->table() . ' WHERE event_id = :event', ['event' => $eventId]);
        if ($rows === []) {
            throw new \RuntimeException('Bagisto Webhook event was not stored');
        }
        return $rows[0];
    }

    public function finish(int $id, string $outcome): void
    {
        $this->db->execute('UPDATE ' . $this->table() . ' SET state = :done, outcome = :outcome, err = NULL, attempts = attempts + 1,'
            . ' updated_at = :now WHERE id = :id', ['done' => self::DONE, 'outcome' => $outcome, 'now' => ($this->clock)(), 'id' => $id]);
    }

    public function retryLater(int $id, string $err, int $nextAttemptAt): void
    {
        $this->db->execute('UPDATE ' . $this->table() . ' SET err = :err, attempts = attempts + 1, next_attempt_at = :next,'
            . ' updated_at = :now WHERE id = :id AND state = :pending',
            ['err' => substr($err, 0, 64), 'next' => $nextAttemptAt, 'now' => ($this->clock)(), 'id' => $id, 'pending' => self::PENDING]);
    }

    /** @return list<array<string, mixed>> Pending events due for another attempt, oldest first. */
    public function due(int $now, int $limit): array
    {
        return $this->db->select('SELECT * FROM ' . $this->table() . ' WHERE state = :pending AND next_attempt_at <= :now'
            . ' ORDER BY next_attempt_at, id LIMIT ' . max(1, $limit), ['pending' => self::PENDING, 'now' => $now]);
    }

    /** @return list<array<string, mixed>> The notifications of one Payment row, newest first. */
    public function history(int $paymentRowId): array
    {
        return $this->db->select('SELECT * FROM ' . $this->table() . ' WHERE payment_row_id = :row ORDER BY id DESC',
            ['row' => $paymentRowId]);
    }

    /** Pending events of a Channel's Payments. */
    public function pendingCount(string $channelCode): int
    {
        $rows = $this->db->select('SELECT COUNT(*) AS total FROM ' . $this->table() . ' e JOIN ' . $this->db->table('tlypay_bg_payments')
            . ' p ON p.id = e.payment_row_id WHERE e.state = :pending AND p.channel_code = :channel',
            ['pending' => self::PENDING, 'channel' => $channelCode]);
        return (int) ($rows[0]['total'] ?? 0);
    }

    private function table(): string
    {
        return $this->db->table('tlypay_bg_webhook_events');
    }
}
