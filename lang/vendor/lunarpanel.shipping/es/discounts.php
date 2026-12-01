<?php

return [
    'shipping_discount' => [
        'name' => 'Precio del envío',
        'form' => [
            'methods' => [
                'label' => 'Métodos de envío',
                'add_label' => 'Añadir regla',
            ],
            'shipping_method_id' => [
                'label' => 'Método de envío',
                'placeholder' => 'Cualquier método de envío',
            ],
            'type' => [
                'label' => 'Tipo de descuento',
                'options' => [
                    'fixed' => 'Precio fijo',
                    'percentage' => 'Porcentaje de descuento',
                ],
            ],
            'percentage' => ['label' => 'Porcentaje de descuento (%)'],
        ],
    ],
];
