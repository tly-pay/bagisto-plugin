<?php

declare(strict_types=1);

namespace TlyPay\Bagisto\Laravel;

use RuntimeException;
use TlyPay\Bagisto\Checkout\CheckoutView;
use TlyPay\Bagisto\Sync\OrderGateway;
use Webkul\Checkout\Facades\Cart;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Repositories\InvoiceRepository;
use Webkul\Sales\Repositories\OrderCommentRepository;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Sales\Repositories\OrderTransactionRepository;
use Webkul\Sales\Transformers\OrderResource;

/** Bagisto Order operations through Bagisto's own repositories; core tables are never written directly. */
final class BagistoOrders implements OrderGateway
{
    public function __construct(
        private OrderRepository $orders,
        private InvoiceRepository $invoices,
        private OrderTransactionRepository $transactions,
        private OrderCommentRepository $comments,
    ) {}

    public function placeFromCart(): array
    {
        $cart = Cart::getCart();
        if ($cart === null) {
            throw new RuntimeException('Bagisto cart is not available');
        }
        $order = $this->orders->create((new OrderResource($cart))->jsonSerialize());
        $this->orders->update(['status' => Order::STATUS_PENDING_PAYMENT], $order->id);
        Cart::deActivateCart();
        return ['id' => (int) $order->id, 'increment_id' => (string) $order->increment_id];
    }

    public function status(int $orderId): ?string
    {
        $status = $this->orders->find($orderId)?->status;
        return $status === null ? null : (string) $status;
    }

    public function canInvoice(int $orderId): bool
    {
        return (bool) $this->orders->find($orderId)?->canInvoice();
    }

    public function invoice(int $orderId, string $paymentId, string $amount): void
    {
        $order = $this->orders->findOrFail($orderId);
        $items = [];
        foreach ($order->items as $item) {
            $items[$item->id] = $item->qty_to_invoice;
        }
        $invoice = $this->invoices->create(['order_id' => $orderId, 'invoice' => ['items' => $items]], 'paid');
        $this->transactions->create([
            'transaction_id' => $paymentId,
            'status' => 'paid',
            'type' => CheckoutView::METHOD_CODE,
            'payment_method' => CheckoutView::METHOD_CODE,
            'amount' => $order->grand_total,
            'data' => json_encode(['payment_id' => $paymentId, 'amount' => $amount], JSON_THROW_ON_ERROR),
            'invoice_id' => $invoice->id,
            'order_id' => $orderId,
        ]);
    }

    public function canCancel(int $orderId): bool
    {
        return (bool) $this->orders->find($orderId)?->canCancel(true);
    }

    public function cancel(int $orderId): void
    {
        $this->orders->cancel($orderId, true);
    }

    public function comment(int $orderId, string $key, array $params = []): void
    {
        $this->comments->create([
            'order_id' => $orderId,
            'comment' => trans('tlypay_bg::app.order-comments.' . $key, $params),
            'customer_notified' => 0,
        ]);
    }
}
