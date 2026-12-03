<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Laravel\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use TlyPay\Bagisto\Checkout\CheckoutCart;
use TlyPay\Bagisto\Checkout\CheckoutError;
use TlyPay\Bagisto\Checkout\CheckoutService;
use TlyPay\Bagisto\Connection\ChannelDirectory;
use TlyPay\Bagisto\Routes;
use TlyPay\Bagisto\Storage\PaymentRepository;
use Webkul\Checkout\Facades\Cart;

/**
 * Shop routes of the payment method. `start` is the Bagisto redirect URL: a navigation (hosted mode,
 * or a theme without the page script) goes to Hosted Checkout, the embedded page script posts it and
 * opens the Widget with the returned Payment. `return` is the return URL of the Widget and of the
 * paid Hosted page's button back to the shop; it finds the Order in the shop session. Both run in the
 * `shop` group, which in Bagisto 2.5 resolves a Buy Now cart from the `buy_now` query that Bagisto
 * adds to the redirect URL.
 */
final class CheckoutController extends Controller
{
    private const SESSION_PAYMENT = 'tlypay_bg.payment_id';
    private const SESSION_ORDER = 'tlypay_bg.order_id';

    public function start(Request $request, CheckoutService $checkout, ChannelDirectory $channels, PaymentRepository $payments): JsonResponse|RedirectResponse
    {
        $channel = (string) core()->getCurrentChannelCode();
        $origin = $channels->origin($channel) ?? '';
        $returnUrl = $origin . Routes::CHECKOUT_RETURN_PATH;
        $cart = Cart::getCart();
        if ($cart !== null && self::requiresSignIn()) {
            // Bagisto 2.5 states its sign-in rule once and its bundled gateways check it on the leg that
            // sends the shopper to pay; the checkout page then asks for the sign-in.
            return $request->expectsJson() ? $this->fail($request, 'unavailable')
                : redirect()->route('shop.checkout.onepage.index', $request->only('buy_now'));
        }
        if ($cart === null) {
            // The Order of this session was placed already: continue with the same Payment.
            $paymentId = session(self::SESSION_PAYMENT);
            $session = is_string($paymentId) ? $payments->findByPaymentId($paymentId) : null;
            if ($session === null || $session->hostedUrl === null) {
                return $this->fail($request, 'unavailable');
            }
            return $this->started($request, $session->paymentId, $session->hostedUrl, $session->embedded(), $returnUrl);
        }
        Cart::collectTotals();
        $cart = Cart::getCart();
        if ($cart === null || Cart::hasError()) {
            return $this->fail($request, 'unavailable');
        }
        try {
            $started = $checkout->start(new CheckoutCart($channel, (int) $cart->id, (string) $cart->cart_currency_code,
                (string) $cart->grand_total, (string) $cart->payment?->method), $origin, $returnUrl);
        } catch (CheckoutError $err) {
            return $this->fail($request, $err->publicCode);
        }
        session()->put(self::SESSION_PAYMENT, $started['payment_id']);
        session()->put(self::SESSION_ORDER, $started['order_id']);
        return $this->started($request, $started['payment_id'], $started['hosted_url'], $started['embedded'], $returnUrl);
    }

    public function return(): RedirectResponse
    {
        $orderId = session(self::SESSION_ORDER);
        if (!is_int($orderId)) {
            return redirect()->route('shop.home.index');
        }
        session()->forget([self::SESSION_PAYMENT, self::SESSION_ORDER]);
        session()->flash('order_id', $orderId);
        return redirect()->route('shop.checkout.onepage.success');
    }

    /** Bagisto 2.5 `Cart::requiresSignInToCheckout()`; Bagisto 2.4 has no such rule. */
    private static function requiresSignIn(): bool
    {
        $cart = Cart::getFacadeRoot();
        return is_object($cart) && method_exists($cart, 'requiresSignInToCheckout') && (bool) $cart->requiresSignInToCheckout();
    }

    private function started(Request $request, string $paymentId, string $hostedUrl, bool $embedded, string $returnUrl): JsonResponse|RedirectResponse
    {
        if (!$request->expectsJson()) {
            return redirect()->away($hostedUrl);
        }
        return response()->json([
            'payment_id' => $paymentId,
            'hosted_url' => $hostedUrl,
            'return_url' => $returnUrl,
            'embedded' => $embedded,
        ]);
    }

    private function fail(Request $request, string $code): JsonResponse|RedirectResponse
    {
        $message = trans('tlypay_bg::app.checkout.errors.' . (in_array($code, ['invalid_cart', 'creation_failed'], true) ? $code : 'unavailable'));
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 422);
        }
        session()->flash('error', $message);
        return redirect()->route('shop.checkout.cart.index');
    }
}
