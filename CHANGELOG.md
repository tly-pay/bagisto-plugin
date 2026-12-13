# Changelog

## 1.0.3

- The order button stops showing progress when the payment window opens, and customers can resume payment after closing it.

## 1.0.2

- The Orders table no longer widens the admin page on narrow screens; long Payment IDs wrap.

## 1.0.1

First release on Packagist. The package works exactly as 1.0.0.

## 1.0.0

First public release, for Bagisto 2.4 and 2.5.

- Crypto payment at checkout: USDT, USDC, DAI, BTC, LTC, ETH, BNB, TRX and POL on nine networks, paid
  straight to your own wallet.
- The TLY Pay payment window on your checkout page or the hosted TLY Pay payment page, both returning
  to your order confirmation. Closing the window keeps the order, and the customer can continue
  paying. Works with Buy Now in Bagisto 2.5.
- Orders update on their own: paid invoice with the TLY Pay payment ID, unpaid orders cancelled with
  their stock returned when the payment expires, and comments for partial payments and overpayments.
  Cancelling an order cancels its open payment.
- Connect from **Sales > TLY Pay** by signing in to TLY Pay and approving; no API keys to copy.
- A TLY Pay order list with status filters, the live status of each payment and **Reconcile**.
- Choose the coin icons shown at checkout, with a preview in your shop theme.
