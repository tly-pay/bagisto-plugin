<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Admin;

use TlyPay\Bagisto\ApiClients;
use TlyPay\Bagisto\Checkout\Amount;
use TlyPay\Bagisto\Storage\ConnectionRepository;
use TlyPay\Bagisto\Storage\PaymentRepository;
use TlyPay\Bagisto\Storage\WebhookInbox;

/**
 * The data of the Orders tab: the Channel's Payment rows with status filters and pagination, and one
 * row's detail with the live status from TLY Pay and the notification history. Each row shows the
 * customer-visible Bagisto order number beside the cart identity sent as `order_ref`.
 */
final class AdminOrders
{
    public const PER_PAGE = 20;

    public function __construct(
        private PaymentRepository $payments,
        private WebhookInbox $inbox,
        private ConnectionRepository $connections,
        private ApiClients $clients,
    ) {}

    /**
     * One page of the filtered list, newest first.
     *
     * @return array{rows: list<array<string, mixed>>, total: int, pages: int, page: int, filter: string, counts: array<string, int>}
     */
    public function page(string $channelCode, string $filter, int $page): array
    {
        $filter = array_key_exists($filter, PaymentRepository::FILTERS) ? $filter : 'all';
        $counts = $this->payments->counts($channelCode);
        $total = PaymentRepository::filterTotal($counts, $filter);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $pages);
        $rows = array_map(self::present(...), $this->payments->page($channelCode, $filter, ($page - 1) * self::PER_PAGE, self::PER_PAGE));
        return ['rows' => $rows, 'total' => $total, 'pages' => $pages, 'page' => $page, 'filter' => $filter, 'counts' => $counts];
    }

    /**
     * One row of the Channel with its live status and notifications.
     *
     * @return array{row: array<string, mixed>, live: array<string, mixed>|null, live_state: string, history: list<array<string, mixed>>}|null
     */
    public function detail(string $channelCode, int $rowId): ?array
    {
        $row = $this->payments->row($rowId);
        if ($row === null || $row['channel_code'] !== $channelCode) {
            return null;
        }
        $live = null;
        $liveState = '';
        if ($row['payment_id'] !== null) {
            $connection = $this->connections->get($channelCode);
            if ($connection['api_key'] === '') {
                $liveState = 'disconnected';
            } else {
                try {
                    $live = $this->clients->create($connection['api_key'])->getPayment((string) $row['payment_id']);
                } catch (\RuntimeException) {
                    $liveState = 'unavailable';
                }
            }
        }
        return ['row' => self::present($row), 'live' => $live, 'live_state' => $liveState, 'history' => $this->inbox->history($rowId)];
    }

    public function pendingNotifications(string $channelCode): int
    {
        return $this->inbox->pendingCount($channelCode);
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private static function present(array $row): array
    {
        $request = json_decode((string) $row['request_json'], true, 8);
        $row['embedded'] = is_array($request) && is_string($request['checkout_origin'] ?? null);
        $row['checkout_origin'] = $row['embedded'] ? $request['checkout_origin'] : null;
        $row['bucket'] = $row['payment_id'] === null ? (string) $row['state'] : (string) ($row['status'] ?? 'open');
        $row['amount'] = Amount::format((string) $row['amount_raw'], (int) $row['source_decimals'], (string) $row['currency']);
        $row['id'] = (int) $row['id'];
        $row['order_id'] = $row['order_id'] === null ? null : (int) $row['order_id'];
        $row['status_version'] = (int) $row['status_version'];
        $row['applied_version'] = (int) $row['applied_version'];
        return $row;
    }
}
