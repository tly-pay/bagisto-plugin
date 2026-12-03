<?php

/** Every package route behind the admin middleware is listed, so roles without these permissions are refused. */
return [
    [
        'key' => 'sales.tly_pay',
        'name' => 'tlypay_bg::app.acl.view',
        // The first route is the menu target; the checkout preview shows what the Settings tab shows.
        'route' => [
            'admin.tlypay_bg.index',
            'tlypay_bg.checkout.preview',
        ],
        'sort' => 9,
    ], [
        'key' => 'sales.tly_pay.reconcile',
        'name' => 'tlypay_bg::app.acl.reconcile',
        'route' => 'admin.tlypay_bg.reconcile',
        'sort' => 1,
    ], [
        'key' => 'sales.tly_pay.settings',
        'name' => 'tlypay_bg::app.acl.settings',
        'route' => [
            'admin.tlypay_bg.mode',
            'admin.tlypay_bg.icons',
            'admin.tlypay_bg.icons.sync',
            'admin.tlypay_bg.site',
            'admin.tlypay_bg.connect.start',
            'admin.tlypay_bg.connect.complete',
            'admin.tlypay_bg.connect.retry',
            'admin.tlypay_bg.disconnect',
        ],
        'sort' => 2,
    ],
];
