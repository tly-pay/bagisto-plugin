<?php

declare(strict_types=1);

namespace TlyPay\Bagisto;

use InvalidArgumentException;
use RuntimeException;

/**
 * Creates or recovers the one Payment of a Bagisto cart.
 *
 * The intent (fresh random Idempotency-Key and the exact request body) is committed before
 * `POST /v1/payments`; a checkout retry with an unchanged request reuses it, a changed request fails
 * closed, and the authoritative Payment must match the cart before the buyer is sent to pay.
 */
final class PaymentSessionService
{
    public function __construct(
        private PublicApiClient $api,
        private SessionStore $sessions,
        private ClientRefStore $clientRefs,
        private PaymentRecovery $recovery,
    ) {}

    /** @return array{session: PaymentSession, view: array<string, mixed>} */
    public function createOrRecover(PaymentSessionInput $input): array
    {
        $this->validateInput($input);
        $clientRef = ClientRef::resolve($this->clientRefs);
        $requestJson = PublicApiClient::paymentRequestJson($input->orderRef, $input->currency, $input->amountRaw,
            $clientRef, $input->checkoutOrigin, $input->returnUrl);
        $requestHash = hash('sha256', json_encode([
            $input->storeId, $input->channelCode, $input->cartId, $requestJson,
        ], JSON_THROW_ON_ERROR));
        $session = $this->sessions->reserve(new SessionReservation(
            $input->channelCode, $input->cartId, $input->orderRef, $input->currency,
            $input->amountRaw, $input->sourceDecimals, 'bagisto_' . bin2hex(random_bytes(24)),
            $requestHash, $input->storeId, $requestJson,
        ));
        if ($session->requestHash !== $requestHash || $session->requestJson !== $requestJson
            || $session->storeId !== $input->storeId || $session->state === PaymentSession::FAILED) {
            throw new RuntimeException('Bagisto Payment session changed');
        }
        if ($session->paymentId === null) {
            $session = $this->recovery->send($session);
        }
        $view = $this->api->getPayment((string) $session->paymentId);
        if ($view['order_ref'] !== $input->orderRef
            || $view['source_amount']['currency'] !== $input->currency
            || $view['source_amount']['amount_raw'] !== $input->amountRaw
            || $view['source_amount']['decimals'] !== $input->sourceDecimals) {
            throw new RuntimeException('TLY Payment differs from Bagisto cart');
        }
        return ['session' => $this->sessions->recordAuthority($session->id, $view), 'view' => $view];
    }

    private function validateInput(PaymentSessionInput $input): void
    {
        if (preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $input->channelCode) !== 1
            || preg_match('/\A[^\s]{1,128}\z/D', $input->cartId) !== 1
            || preg_match('/\A\S{1,255}\z/D', $input->orderRef) !== 1
            || preg_match('/\A[A-Z]{3}\z/D', $input->currency) !== 1
            || !Contract::amountRaw($input->amountRaw) || !Contract::storeId($input->storeId)
            || $input->sourceDecimals < 0 || $input->sourceDecimals > 18) {
            throw new InvalidArgumentException('Invalid Bagisto Payment session input');
        }
    }
}
