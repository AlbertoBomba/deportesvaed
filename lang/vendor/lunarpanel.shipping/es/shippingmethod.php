<?php

return [
    'form' => [
        'schedule' => [
            'label' => 'Horario de disponibilidad',
            'days' => [
                'monday' => 'Lunes',
                'tuesday' => 'Martes',
                'wednesday' => 'Miércoles',
                'thursday' => 'Jueves',
                'friday' => 'Viernes',
                'saturday' => 'Sábado',
                'sunday' => 'Domingo',
            ],
            'from' => [
                'label' => 'Desde',
            ],
            'to' => [
                'label' => 'Hasta',
                'validation' => [
                    'after' => 'La hora de fin debe ser posterior a la hora de inicio.',
                ],
            ],
        ],
        'weight_unit' => [
            'label' => 'Unidad de peso',
            'placeholder' => 'Sin restricción de peso',
        ],
        'min_weight' => [
            'label' => 'Peso mínimo',
        ],
        'max_weight' => [
            'label' => 'Peso máximo',
        ],
    ],
];
