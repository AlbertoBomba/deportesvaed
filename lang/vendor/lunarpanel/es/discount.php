<?php

return [
    'form' => [
        'stop' => [
            'helper_text' => 'Cuando se aplique este descuento, se omitirán los descuentos de menor prioridad. Asigna prioridades distintas para controlar el orden.',
        ],
    ],
    'table' => [
        'created_at' => ['label' => 'Fecha de creación'],
        'coupon' => ['label' => 'Cupón'],
    ],
    'relationmanagers' => [
        'customers' => [
            'title' => 'Clientes',
            'description' => 'Selecciona los clientes a los que se limitará este descuento.',
            'actions' => ['attach' => ['label' => 'Añadir cliente']],
            'table' => ['name' => ['label' => 'Nombre']],
        ],
        'collection_conditions' => [
            'title' => 'Condiciones de colección',
            'description' => 'Selecciona las condiciones de colección necesarias para aplicar el descuento.',
            'actions' => ['attach' => ['label' => 'Añadir condición']],
            'table' => ['name' => ['label' => 'Nombre']],
        ],
    ],
];
