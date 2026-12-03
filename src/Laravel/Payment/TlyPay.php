<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Laravel\Payment;

use TlyPay\Bagisto\Checkout\CheckoutView;
use Webkul\Payment\Payment\Payment;

/**
 * The `tly_pay` Bagisto payment method. It is offered only while the merchant enabled it and the
 * Channel connection is ready for Payments in the cart currency; its redirect URL starts the Payment.
 * The title is Bagisto's payment method title setting; the text under it is the optional coin names.
 */
class TlyPay extends Payment
{
    protected $code = CheckoutView::METHOD_CODE;

    public function isAvailable()
    {
        if (!$this->getConfigData('active')) {
            return false;
        }
        $cart = $this->getCart();
        return $cart !== null && app(CheckoutView::class)->available((string) core()->getCurrentChannelCode(),
            (string) $cart->cart_currency_code);
    }

    public function getTitle()
    {
        // Bagisto's own title setting of this method, for the current Channel and locale.
        $title = $this->getConfigData('title');
        return app(CheckoutView::class)->title(is_string($title) ? $title : null);
    }

    public function getDescription()
    {
        return app(CheckoutView::class)->description((string) core()->getCurrentChannelCode());
    }

    public function getImage()
    {
        return CheckoutView::methodImageUri();
    }

    public function getRedirectUrl()
    {
        return route('tlypay_bg.checkout.start');
    }
}
