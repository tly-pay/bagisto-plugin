<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Laravel;

use TlyPay\Bagisto\Admin\AdminPage;
use TlyPay\Bagisto\Assets;
use TlyPay\Bagisto\Checkout\CheckoutView;
use Webkul\Checkout\Facades\Cart;

/**
 * Data of the templates rendered on Bagisto view render events: the checkout icons in the payment
 * method list, whether the description under the title is left out, the embedded checkout script
 * settings and the admin onboarding banner. Each is null when it must not render.
 */
final class ViewData
{
    public function __construct(private CheckoutView $checkout, private AdminPage $admin) {}

    /** @return list<array{src: string, alt: string}>|null */
    public function icons(): ?array
    {
        $channel = $this->availableChannel();
        return $channel === null ? null : $this->checkout->icons($channel);
    }

    /** Whether the method has no text under its title, so its empty description paragraph is hidden. */
    public function descriptionHidden(): bool
    {
        $channel = $this->availableChannel();
        return $channel !== null && !$this->checkout->showsCoinNames($channel);
    }

    /**
     * The embedded checkout settings; null for the hosted mode (icon styles only), false when crypto
     * payment is not offered on this page.
     *
     * @return array<string, mixed>|false|null
     */
    public function checkoutConfig(): array|false|null
    {
        if (!request()->routeIs('shop.checkout.onepage.index') || ($channel = $this->availableChannel()) === null) {
            return false;
        }
        return $this->checkout->widgetConfig($channel, route('tlypay_bg.checkout.start'), route('shop.checkout.onepage.orders.store'));
    }

    /** @return array{mark: string, settings_url: string}|null */
    public function banner(): ?array
    {
        if (!bouncer()->hasPermission('sales.tly_pay') || !$this->admin->bannerVisible()) {
            return null;
        }
        return ['mark' => Assets::image('tly-pay-mark.svg'), 'settings_url' => route('admin.tlypay_bg.index', ['tab' => 'settings'])];
    }

    private function availableChannel(): ?string
    {
        $cart = Cart::getCart();
        $channel = (string) core()->getCurrentChannelCode();
        if ($cart === null || !core()->getConfigData('sales.payment_methods.' . CheckoutView::METHOD_CODE . '.active')
            || !$this->checkout->available($channel, (string) $cart->cart_currency_code)) {
            return null;
        }
        return $channel;
    }
}
