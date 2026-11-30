<?php

return [

    'default' => env('PAYMENTS_TYPE', 'cash-in-hand'),

    'types' => [
        'cash-in-hand' => [
            'driver' => 'offline',
            'authorized' => 'payment-offline',
        ],
        'bank-transfer' => [
            'driver' => 'offline',
            'authorized' => 'payment-offline',
            'account_holder' => env('BANK_TRANSFER_ACCOUNT_HOLDER'),
            'iban' => env('BANK_TRANSFER_IBAN'),
        ],
    ],

];
