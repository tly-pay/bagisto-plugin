<?php

return [
    [
        'key' => 'sales.payment_methods.tly_pay',
        'name' => 'tlypay_bg::app.admin.system.title',
        'info' => 'tlypay_bg::app.admin.system.info',
        'sort' => 9,
        'fields' => [
            [
                'name' => 'active',
                'title' => 'admin::app.configuration.index.sales.payment-methods.status',
                'type' => 'boolean',
                'channel_based' => true,
                'locale_based' => false,
            ], [
                // Bagisto's own payment method title: stored with each order and shown in its order
                // views, and the title of the method at checkout (40 characters at most).
                'name' => 'title',
                'title' => 'admin::app.configuration.index.sales.payment-methods.title',
                'type' => 'text',
                'depends' => 'active:1',
                'validation' => 'max:40',
                'channel_based' => true,
                'locale_based' => true,
            ], [
                'name' => 'sort',
                'title' => 'admin::app.configuration.index.sales.payment-methods.sort-order',
                'type' => 'number',
                'depends' => 'active:1',
                'validation' => 'required_if:active,1|integer|min:1',
                'channel_based' => true,
                'locale_based' => false,
            ],
        ],
    ],
];
