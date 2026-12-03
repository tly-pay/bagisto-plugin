<?php

use TlyPay\Bagisto\Checkout\CheckoutView;
use TlyPay\Bagisto\Laravel\Payment\TlyPay;

return [
    'tly_pay' => [
        'class' => TlyPay::class,
        'code' => 'tly_pay',
        // The default of Bagisto's payment method title setting (Configure > Sales > Payment Methods).
        'title' => CheckoutView::DEFAULT_TITLE,
        'description' => 'Crypto payment',
        'active' => true,
        'sort' => 9,
    ],
];
