<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Admin;

use Closure;
use TlyPay\Bagisto\Checkout\CheckoutIcons;
use TlyPay\Bagisto\Checkout\CheckoutView;
use TlyPay\Bagisto\Connection\ChannelDirectory;
use TlyPay\Bagisto\Connection\ConnectionService;
use TlyPay\Bagisto\Connection\PopupRelay;
use TlyPay\Bagisto\Release;
use TlyPay\Bagisto\SiteMode;
use TlyPay\Bagisto\Storage\ConnectionRepository;
use TlyPay\Bagisto\Storage\PaymentRepository;
use TlyPay\Bagisto\Storage\SettingsRepository;
use TlyPay\Bagisto\Sync\HostFacts;
use TlyPay\Bagisto\Translator;

/**
 * The view model of Sales > TLY Pay: the branded header with the connection status (and Connect TLY
 * Pay until the Channel is connected, then Open TLY Pay account), the Orders tab
 * (default) and the Settings tab with the connection, checkout mode and checkout appearance panels
 * and the collapsed Advanced panel (TLY Pay site, disconnect). The Settings tab and an order detail
 * recheck the connection each time they open.
 */
final class AdminPage
{
    /** Result codes with their own message; any other code gets the generic one. */
    public const CODES = [
        'platform_store_inactive', 'platform_currency_mismatch', 'platform_webhook_mismatch', 'connection_unavailable',
        'connection_expired', 'connection_cancelled', 'saved', 'disconnected', 'checkout_mode_saved', 'checkout_mode_invalid',
        'checkout_icons_saved', 'checkout_icons_invalid', 'checkout_icons_synced', 'site_saved', 'site_invalid',
        'reconcile_done', 'reconcile_unavailable', 'reconcile_failed', 'disconnect_unconfirmed', 'api_key_required',
        'invalid_api_key', 'unauthorized', 'forbidden', 'store_inactive', 'fiat_required', 'currency_mismatch',
        'store_identity_mismatch', 'webhook_endpoint_id_required', 'invalid_webhook_endpoint_id', 'webhook_endpoint_mismatch',
        'webhook_secret_invalid', 'duplicate_webhook_secret', 'webhook_endpoint_inactive', 'invalid_webhook_binding',
        'https_required', 'webhook_route_invalid', 'channel_unavailable', 'invalid_webhook_secret', 'invalid_store_context',
        'invalid_webhook_response', 'unavailable', 'upstream_unavailable', 'invalid_response', 'persistence_failed',
    ];
    public const SUCCESS_CODES = ['saved', 'disconnected', 'checkout_mode_saved', 'checkout_icons_saved', 'checkout_icons_synced', 'site_saved',
        'reconcile_done'];
    /** Coins of the catalog drawn in the empty state of the checkout appearance panel. */
    private const EMPTY_STATE_ICONS = 5;
    /** Bagisto admin badge classes of each list bucket. */
    private const BADGES = [
        'open' => 'label-pending', 'paid' => 'label-completed', 'partially_paid' => 'label-processing',
        'overpaid' => 'label-processing', 'review_required' => 'label-processing', 'expired' => 'label-closed',
        'cancelled' => 'label-canceled', 'creating' => 'label-info', 'failed' => 'label-canceled',
    ];

    public function __construct(
        private ConnectionRepository $connections,
        private ConnectionService $service,
        private SettingsRepository $settings,
        private AdminOrders $orders,
        private ChannelDirectory $channels,
        private Translator $text,
        private CheckoutView $checkout,
        private HostFacts $host,
    ) {}

    /**
     * @param array<string, mixed> $query tab, channel, status, page, payment, result, retry
     * @param Closure(string, array<string, mixed>): string $url named admin URLs
     * @return array<string, mixed>
     */
    public function build(array $query, Closure $url, int $now): array
    {
        $channels = $this->channels->all();
        $channel = is_string($query['channel'] ?? null) && array_key_exists($query['channel'], $channels)
            ? $query['channel'] : (string) array_key_first($channels);
        $tab = ($query['tab'] ?? '') === 'settings' ? 'settings' : 'orders';
        $detailId = (int) ($query['payment'] ?? 0);
        if ($channel !== '' && ($tab === 'settings' || $detailId > 0)) {
            $this->service->refresh($channel, $now);
        }
        $connection = $channel === '' ? ConnectionRepository::DEFAULTS : $this->connections->get($channel);
        $ready = $channel !== '' && $this->service->gatewayReady($channel);
        $wallet = $ready && !$this->service->paymentsReady($channel);
        $configured = $connection['api_key'] !== '';
        $attention = !$ready && $configured;
        $release = Release::current();
        $result = is_string($query['result'] ?? null) ? $query['result'] : '';
        $retry = is_string($query['retry'] ?? null) && preg_match('/\A[A-Za-z0-9_-]{43}\z/D', $query['retry']) === 1 ? $query['retry'] : '';
        $base = ['channel' => $channel];
        $page = [
            'channel' => $channel,
            'channels' => $channels,
            'tab' => $tab,
            'status' => match (true) {
                $wallet => ['pending', $this->text->get('app.admin.status.wallet')],
                $ready => ['ok', $this->text->get('app.admin.status.connected')],
                $attention => ['warn', $this->text->get('app.admin.status.attention')],
                default => ['off', $this->text->get('app.admin.status.off')],
            },
            'ready' => $ready,
            'wallet' => $wallet,
            'attention' => $attention,
            'configured' => $configured,
            'display_name' => $connection['display_name'],
            'console_url' => $release?->consoleOrigin ?? '',
            'feedback' => $this->feedback($result),
            'retry' => $retry,
            'script' => PopupRelay::scriptConfig(),
            'mark' => \TlyPay\Bagisto\Assets::image('tly-pay-mark.svg'),
            'urls' => [
                'orders' => $url('page', $base),
                'settings' => $url('page', $base + ['tab' => 'settings']),
                'page' => $url('page', []),
                'connect' => $url('connect', []),
                'retry' => $url('retry', []),
                'disconnect' => $url('disconnect', []),
                'mode' => $url('mode', []),
                'icons' => $url('icons', []),
                'icons_sync' => $url('icons_sync', []),
                'preview' => $url('preview', []),
                'site' => $url('site', []),
                'reconcile' => $url('reconcile', []),
            ],
        ];
        if ($tab === 'settings') {
            $lastErr = $connection['last_err'];
            $page['unverified'] = $ready && $lastErr !== '';
            $page['last_feedback'] = $ready || $lastErr === $result ? null : $this->feedback($lastErr);
            $page['checkout_mode'] = $channel === '' ? SettingsRepository::MODE_EMBEDDED : $this->settings->checkoutMode($channel);
            $page['modes'] = [
                SettingsRepository::MODE_EMBEDDED => [$this->text->get('app.admin.settings.mode-embedded'),
                    $this->text->get('app.admin.settings.mode-embedded-text')],
                SettingsRepository::MODE_HOSTED => [$this->text->get('app.admin.settings.mode-hosted'),
                    $this->text->get('app.admin.settings.mode-hosted-text')],
            ];
            $page['appearance'] = $this->appearance($channel, $connection, $configured, $ready, $url);
            $page['site_mode'] = $this->settings->siteMode();
            $page['sites'] = [
                SiteMode::STANDARD => [$this->text->get('app.admin.settings.site-standard'),
                    $this->text->get('app.admin.settings.site-standard-text')],
                SiteMode::TEST => [$this->text->get('app.admin.settings.site-test'),
                    $this->text->get('app.admin.settings.site-test-text')],
            ];
            return $page;
        }
        if ($detailId > 0) {
            $detail = $this->orders->detail($channel, $detailId);
            if ($detail !== null) {
                $detail['row']['badge'] = $this->badge($detail['row']['bucket']);
                $detail['row']['order_url'] = $detail['row']['order_id'] === null ? '' : $url('order', ['id' => $detail['row']['order_id']]);
                $detail['console_url'] = $release !== null && $detail['row']['payment_id'] !== null
                    ? $release->consolePaymentUrl((string) $detail['row']['payment_id']) : '';
                $detail['live_badge'] = $detail['live'] === null ? null : $this->badge((string) $detail['live']['status']);
                $detail['history'] = array_map(fn(array $event): array => $event + ['badge' => $this->badge((string) $event['signed_status'])],
                    $detail['history']);
            }
            $page['detail_id'] = $detailId;
            $page['detail'] = $detail;
            return $page;
        }
        $list = $this->orders->page($channel, (string) ($query['status'] ?? 'all'), (int) ($query['page'] ?? 1));
        foreach ($list['rows'] as $index => $row) {
            $list['rows'][$index]['badge'] = $this->badge($row['bucket']);
            $list['rows'][$index]['detail_url'] = $url('page', $base + ['payment' => $row['id']]);
            $list['rows'][$index]['order_url'] = $row['order_id'] === null ? '' : $url('order', ['id' => $row['order_id']]);
            $list['rows'][$index]['console_url'] = $release !== null && $row['payment_id'] !== null
                ? $release->consolePaymentUrl((string) $row['payment_id']) : '';
        }
        $filters = [];
        foreach (array_keys(PaymentRepository::FILTERS) as $key) {
            $filters[$key] = [
                'label' => $this->text->get('app.admin.filters.' . $key),
                'count' => PaymentRepository::filterTotal($list['counts'], $key),
                'url' => $url('page', $base + ['status' => $key]),
            ];
        }
        $list['filters'] = $filters;
        $list['previous_url'] = $list['page'] > 1 ? $url('page', $base + ['status' => $list['filter'], 'page' => $list['page'] - 1]) : '';
        $list['next_url'] = $list['page'] < $list['pages'] ? $url('page', $base + ['status' => $list['filter'], 'page' => $list['page'] + 1]) : '';
        $page['list'] = $list;
        $page['pending_notifications'] = $channel === '' ? 0 : $this->orders->pendingNotifications($channel);
        return $page;
    }

    /**
     * The checkout appearance panel of a Channel: the payment method row for the preview, one tile
     * per option in two groups (accepted by the Store or not), the note for the selection, the text
     * settings and the copy the panel script needs; or the empty state while the Channel is not
     * connected or its Store accepts no coin.
     *
     * @param array<string, mixed> $connection
     * @param Closure(string, array<string, mixed>): string $url
     * @return array<string, mixed>
     */
    private function appearance(string $channel, array $connection, bool $configured, bool $ready, Closure $url): array
    {
        $assets = $configured ? $connection['payment_assets'] : [];
        if (CheckoutIcons::acceptedMarks($assets) === []) {
            return [
                'available' => false,
                'empty_text' => $this->text->get($ready ? 'app.admin.appearance.empty-wallet' : 'app.admin.settings.icons-unavailable'),
                'empty_icons' => array_map(CheckoutView::iconUri(...), array_slice(CheckoutIcons::CATALOG, 0, self::EMPTY_STATE_ICONS)),
            ];
        }
        $selection = $this->checkout->selection($channel);
        $groups = ['accepted' => [], 'other' => []];
        foreach (CheckoutIcons::options($assets, $selection) as $order => $option) {
            $groups[$option['accepted'] ? 'accepted' : 'other'][] = $option + [
                'order' => $order,
                'src' => CheckoutView::iconUri($option['mark']),
                'checked' => in_array($option['mark'], $selection, true),
                'hint' => $option['mark'] === 'usdt' ? $this->text->get('app.admin.appearance.usdt-hint') : '',
            ];
        }
        // Selected coins the Store does not accept, named by the note.
        $unaccepted = array_column(array_filter($groups['other'], static fn(array $option): bool => $option['checked']), 'label');
        $noteOne = $this->text->get('app.admin.appearance.note-one');
        $noteMany = $this->text->get('app.admin.appearance.note-many');
        $names = $this->checkout->showsCoinNames($channel);
        $locale = $this->channels->locale($channel);
        $row = $this->checkout->row($channel, $this->host->methodTitle($channel, $locale));
        return [
            'available' => true,
            // A Store that accepts every listed coin has no second group.
            'groups' => array_filter([
                'accepted' => ['title' => $this->text->get('app.admin.appearance.group-accepted'), 'options' => $groups['accepted']],
                'other' => ['title' => $this->text->get('app.admin.appearance.group-other'), 'options' => $groups['other']],
            ], static fn(array $group): bool => $group['options'] !== []),
            'note' => $unaccepted === [] ? null : explode(':coins', count($unaccepted) === 1 ? $noteOne : $noteMany, 2)
                + [1 => '', 'coins' => $this->checkout->listText($unaccepted)],
            'none' => $selection === [],
            'row' => $row,
            'names' => $names,
            'names_text' => $this->checkout->coinNamesText($channel),
            'names_summary' => $this->text->get($names ? 'app.admin.appearance.names-shown' : 'app.admin.appearance.names-hidden'),
            'names_example' => $this->text->get('app.admin.appearance.adds', ['text' => $this->checkout->coinNamesText($channel)]),
            'title_url' => $url('title', ['channel' => $channel] + ($locale === '' ? [] : ['locale' => $locale])),
            'script' => [
                'text' => $this->checkout->listJoiners() + [
                    'unsaved' => $this->text->get('app.admin.appearance.unsaved'),
                    'syncing' => $this->text->get('app.admin.appearance.syncing'),
                    'noteOne' => $noteOne,
                    'noteMany' => $noteMany,
                    'coinNames' => $this->text->get('app.checkout.coin-names'),
                    'adds' => $this->text->get('app.admin.appearance.adds'),
                    'namesShown' => $this->text->get('app.admin.appearance.names-shown'),
                    'namesHidden' => $this->text->get('app.admin.appearance.names-hidden'),
                ],
            ],
        ];
    }

    /**
     * Saves the checkout appearance submitted for a Channel and returns the result code. The form
     * lists every selected mark, so the checked ones replace the selection exactly; unchecking every
     * icon submits no field, which is an empty selection. The coin names switch is on only when its
     * field is `1`.
     */
    public function saveCheckoutAppearance(string $channelCode, mixed $marks, mixed $coinNames): string
    {
        $selection = is_array($marks) ? CheckoutIcons::sanitize($marks) : null;
        if ($selection === null) {
            return 'checkout_icons_invalid';
        }
        $this->settings->saveCheckoutIcons($channelCode, $selection);
        $this->settings->saveCheckoutCoinNames($channelCode, $coinNames === '1');
        return 'checkout_icons_saved';
    }

    /**
     * Re-reads the Store through the connection check, then saves the coins it accepts now as the
     * checkout icons, and returns the result code. A failed check reports its code and keeps the
     * previous selection. The coin names switch and the title are not changed.
     */
    public function syncCheckoutIcons(string $channelCode, int $now): string
    {
        // Without credentials the check cannot run; it would report the same code.
        if ($this->connections->get($channelCode)['api_key'] === '') {
            return 'api_key_required';
        }
        $this->service->refresh($channelCode, $now);
        $connection = $this->connections->get($channelCode);
        if ($connection['last_err'] !== '') {
            return (string) $connection['last_err'];
        }
        $this->settings->saveCheckoutIcons($channelCode, CheckoutIcons::acceptedMarks($connection['payment_assets']));
        return 'checkout_icons_synced';
    }

    /** @return array{kind: string, text: string}|null */
    public function feedback(string $code): ?array
    {
        if ($code === '' || preg_match('/\A[a-z0-9_]{1,64}\z/D', $code) !== 1) {
            return null;
        }
        $key = in_array($code, self::CODES, true) ? $code : 'default';
        $host = (string) parse_url(Release::current()?->apiOrigin ?? '', PHP_URL_HOST);
        return [
            'kind' => in_array($code, self::SUCCESS_CODES, true) ? 'success' : 'error',
            'text' => $this->text->get('app.feedback.' . $key, $key === 'upstream_unavailable' ? ['host' => $host] : []),
        ];
    }

    /** @return array{class: string, text: string} */
    public function badge(string $bucket): array
    {
        $known = array_key_exists($bucket, self::BADGES);
        return ['class' => self::BADGES[$known ? $bucket : 'open'], 'text' => $this->text->get('app.admin.statuses.' . ($known ? $bucket : 'open'))];
    }

    /** Whether the onboarding banner shows: no Channel has saved credentials yet. */
    public function bannerVisible(): bool
    {
        return $this->connections->channels() === [];
    }
}
