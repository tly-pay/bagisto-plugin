<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Laravel\Http;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use TlyPay\Bagisto\Checkout\CheckoutView;
use TlyPay\Bagisto\Connection\ChannelDirectory;
use TlyPay\Bagisto\Laravel\Http\Admin\PageController;
use TlyPay\Bagisto\Sync\HostFacts;

/**
 * The preview of the checkout appearance panel: the payment method card of the shop checkout with the
 * title, the checkout icons and the coin names, in the shop layout of the selected Channel's theme,
 * so the merchant sees the unsaved choices in the store's own styling. The panel posts `channel`,
 * `marks` (comma separated, empty for no icons) and `names` (`1` or `0`) into its frame; a missing
 * value shows the saved setting.
 *
 * The route is a shop route (Bagisto picks the shop themes from the request path) that only a
 * signed-in admin with access to Sales > TLY Pay may use, and a POST, so Laravel verifies the CSRF
 * token. Only saved settings and the stored connection are read: there is no cart, no order and no
 * TLY Pay request, and nothing is saved.
 */
final class PreviewController extends Controller
{
    /** Sent with every preview answer, refusals included. */
    public const HEADERS = ['X-Robots-Tag' => 'noindex, nofollow', 'X-Frame-Options' => 'SAMEORIGIN'];

    public function __invoke(Request $request, CheckoutView $checkout, ChannelDirectory $channels, HostFacts $host): Response
    {
        // The route also runs Bagisto's admin middleware; this keeps the rule next to what it protects.
        if (!auth()->guard('admin')->check() || !bouncer()->hasPermission('sales.tly_pay')) {
            return response('', 403, self::HEADERS);
        }
        $channel = PageController::channel($request, $channels);
        $locale = $channels->locale($channel);
        if ($locale !== '') {
            // Shoppers of the Channel read its default language first.
            app()->setLocale($locale);
        }
        // Laravel turns an empty field into null: a submitted empty selection is still a selection.
        $marks = $request->has('marks') ? ($request->input('marks') ?? '') : null;
        $row = $channel === '' ? null
            : $checkout->previewRow($channel, $host->methodTitle($channel, $locale), $marks, $request->input('names'));
        if ($row === null) {
            return response('', 400, self::HEADERS);
        }
        // The selected Channel's theme, chosen as Bagisto's shop Theme middleware chooses it.
        $theme = $channels->theme($channel);
        themes()->set($theme !== '' && themes()->exists($theme) ? $theme : (string) config('themes.shop-default'));
        return response()->view('tlypay_bg::shop.preview', ['row' => $row])->withHeaders(self::HEADERS);
    }
}
