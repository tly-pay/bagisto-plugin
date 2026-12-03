<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Checkout;

use InvalidArgumentException;
use TlyPay\Bagisto\ApiClients;
use TlyPay\Bagisto\Connection\ConnectionService;
use TlyPay\Bagisto\PaymentRecovery;
use TlyPay\Bagisto\PaymentSessionInput;
use TlyPay\Bagisto\PaymentSessionService;
use TlyPay\Bagisto\Release;
use TlyPay\Bagisto\Storage\ConnectionRepository;
use TlyPay\Bagisto\Storage\Db;
use TlyPay\Bagisto\Storage\PaymentRepository;
use TlyPay\Bagisto\Storage\SettingsRepository;
use TlyPay\Bagisto\Sync\OrderGateway;
use TlyPay\Bagisto\Sync\PaymentSynchronizer;

/**
 * Starts the Payment of the session cart and places its Bagisto Order.
 *
 * Bagisto asks the payment method for a redirect URL before it creates an Order, so the Payment is
 * created first with the cart identity `cart-<cart id>` as `order_ref`; the Order and its
 * customer-visible `increment_id` exist only afterwards and are linked to the Payment row (the admin
 * shows both). The Order is placed once per Payment under the row lock and the cart is deactivated.
 * Embedded intents carry the site Origin and the return URL; hosted ones only the return URL, which
 * the paid Hosted page links back to.
 */
final class CheckoutService
{
    public const ORDER_REF_PREFIX = 'cart-';

    public function __construct(
        private Db $db,
        private ConnectionRepository $connections,
        private ConnectionService $service,
        private SettingsRepository $settings,
        private PaymentRepository $payments,
        private ApiClients $clients,
        private OrderGateway $orders,
        private PaymentSynchronizer $synchronizer,
    ) {}

    public static function orderRef(int $cartId): string
    {
        return self::ORDER_REF_PREFIX . $cartId;
    }

    /**
     * @return array{payment_id: string, hosted_url: string, embedded: bool, order_id: int, increment_id: string}
     * @throws CheckoutError
     */
    public function start(CheckoutCart $cart, string $siteOrigin, string $returnUrl): array
    {
        $release = Release::current();
        if ($release === null || $cart->cartId < 1 || $cart->paymentMethod !== CheckoutView::METHOD_CODE
            || !$this->service->paymentsReady($cart->channelCode, $cart->currency)) {
            throw new CheckoutError('unavailable');
        }
        $connection = $this->connections->get($cart->channelCode);
        $embedded = $this->settings->checkoutMode($cart->channelCode) === SettingsRepository::MODE_EMBEDDED;
        try {
            $amountRaw = Amount::toRaw($cart->grandTotal, $connection['decimals']);
            $api = $this->clients->create($connection['api_key']);
            $recovery = new PaymentRecovery($api, $this->payments, $cart->channelCode, $connection['store_ref'],
                $release->widgetOrigin, $release->paymentRecoveryDelaySecs);
            $result = (new PaymentSessionService($api, $this->payments, $this->settings, $recovery))->createOrRecover(
                new PaymentSessionInput($cart->channelCode, (string) $cart->cartId, self::orderRef($cart->cartId),
                    $cart->currency, $amountRaw, $connection['store_ref'], $connection['decimals'],
                    // A Channel without an HTTPS Origin has no absolute return URL; its hosted Payment carries none.
                    $embedded ? $siteOrigin : null, $embedded || $siteOrigin !== '' ? $returnUrl : null));
        } catch (InvalidArgumentException) {
            throw new CheckoutError('invalid_cart');
        } catch (\RuntimeException) {
            throw new CheckoutError('creation_failed');
        }
        $session = $result['session'];
        $order = $this->db->transaction(function () use ($session): array {
            $row = $this->payments->lock((int) $session->id);
            if ($row !== null && $row['order_id'] !== null) {
                return ['id' => (int) $row['order_id'], 'increment_id' => (string) $row['order_increment_id']];
            }
            $placed = $this->orders->placeFromCart();
            $this->payments->linkOrder($session->id, $placed['id'], $placed['increment_id']);
            return $placed;
        });
        if ($session->status !== null && $session->status !== 'open') {
            try {
                $this->synchronizer->sync((int) $session->id);
            } catch (\RuntimeException) {
                // The next Webhook or the scheduled retry applies the status.
            }
        }
        return [
            'payment_id' => (string) $session->paymentId,
            'hosted_url' => (string) $session->hostedUrl,
            'embedded' => $session->embedded(),
            'order_id' => $order['id'],
            'increment_id' => $order['increment_id'],
        ];
    }
}
