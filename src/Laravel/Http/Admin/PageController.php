<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Laravel\Http\Admin;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use TlyPay\Bagisto\Admin\AdminOrders;
use TlyPay\Bagisto\Admin\AdminPage;
use TlyPay\Bagisto\Connection\ChannelDirectory;
use TlyPay\Bagisto\SiteMode;
use TlyPay\Bagisto\Storage\SettingsRepository;
use TlyPay\Bagisto\Sync\PaymentSynchronizer;

/** Sales > TLY Pay: Orders and Settings tabs, checkout mode, checkout appearance, TLY Pay site and Reconcile. */
final class PageController extends Controller
{
    public function index(Request $request, AdminPage $page): View
    {
        $data = $page->build($request->query(), self::urls(...), time());
        $data['can_manage'] = bouncer()->hasPermission('sales.tly_pay.settings');
        $data['can_reconcile'] = bouncer()->hasPermission('sales.tly_pay.reconcile');
        return view('tlypay_bg::admin.page', ['page' => $data]);
    }

    public function mode(Request $request, SettingsRepository $settings, ChannelDirectory $channels): RedirectResponse
    {
        $channel = self::channel($request, $channels);
        $mode = $request->input('checkout_mode');
        if (!is_string($mode) || !in_array($mode, SettingsRepository::MODES, true)) {
            return self::back($channel, 'checkout_mode_invalid', ['tab' => 'settings']);
        }
        $settings->saveCheckoutMode($channel, $mode);
        return self::back($channel, 'checkout_mode_saved', ['tab' => 'settings']);
    }

    public function icons(Request $request, AdminPage $page, ChannelDirectory $channels): RedirectResponse
    {
        $channel = self::channel($request, $channels);
        return self::back($channel, $page->saveCheckoutAppearance($channel, $request->input('checkout_icons', []),
            $request->input('checkout_coin_names')), ['tab' => 'settings']);
    }

    /** Sync with TLY Pay store: rechecks the connection and selects the coins the Store accepts now. */
    public function iconsSync(Request $request, AdminPage $page, ChannelDirectory $channels): RedirectResponse
    {
        $channel = self::channel($request, $channels);
        return self::back($channel, $page->syncCheckoutIcons($channel, time()), ['tab' => 'settings']);
    }

    /** Saves the TLY Pay site; the saved connections are kept and the Channels connect again. */
    public function site(Request $request, SettingsRepository $settings, ChannelDirectory $channels): RedirectResponse
    {
        $channel = self::channel($request, $channels);
        $mode = $request->input('site_mode');
        if (!is_string($mode) || !in_array($mode, SiteMode::MODES, true)) {
            return self::back($channel, 'site_invalid', ['tab' => 'settings']);
        }
        $settings->saveSiteMode($mode);
        return self::back($channel, 'site_saved', ['tab' => 'settings']);
    }

    public function reconcile(Request $request, AdminOrders $orders, PaymentSynchronizer $synchronizer, ChannelDirectory $channels): RedirectResponse
    {
        $channel = self::channel($request, $channels);
        $rowId = (int) $request->input('payment');
        $detail = $orders->detail($channel, $rowId);
        if ($detail === null || $detail['row']['payment_id'] === null) {
            return self::back($channel, 'reconcile_unavailable', ['payment' => $rowId]);
        }
        try {
            $synchronizer->sync($rowId);
        } catch (\Throwable) {
            return self::back($channel, 'reconcile_failed', ['payment' => $rowId]);
        }
        return self::back($channel, 'reconcile_done', ['payment' => $rowId]);
    }

    /** Named admin URLs for the view model. @param array<string, mixed> $params */
    public static function urls(string $name, array $params): string
    {
        return match ($name) {
            'page' => route('admin.tlypay_bg.index', $params),
            'connect' => route('admin.tlypay_bg.connect.start'),
            'retry' => route('admin.tlypay_bg.connect.retry'),
            'disconnect' => route('admin.tlypay_bg.disconnect'),
            'mode' => route('admin.tlypay_bg.mode'),
            'icons' => route('admin.tlypay_bg.icons'),
            'icons_sync' => route('admin.tlypay_bg.icons.sync'),
            'preview' => route('tlypay_bg.checkout.preview'),
            // Configure > Sales > Payment Methods, where Bagisto edits the payment method title.
            'title' => route('admin.configuration.index', ['slug' => 'sales', 'slug2' => 'payment_methods'] + $params),
            'site' => route('admin.tlypay_bg.site'),
            'reconcile' => route('admin.tlypay_bg.reconcile'),
            'order' => route('admin.sales.orders.view', $params['id']),
        };
    }

    /** @param array<string, mixed> $params */
    public static function back(string $channel, string $result, array $params = []): RedirectResponse
    {
        return redirect()->route('admin.tlypay_bg.index', ['channel' => $channel] + $params + ['result' => $result]);
    }

    public static function channel(Request $request, ChannelDirectory $channels): string
    {
        $channel = $request->input('channel');
        return is_string($channel) && array_key_exists($channel, $channels->all()) ? $channel : (string) array_key_first($channels->all());
    }
}
