<?php

/**
 * Buses locales para probar el editor sin conexión a Supabase.
 *
 * Las rutas se crean y mantienen en la sesión usando las paradas mock.
 */
return [
    'buses' => [
        [
            'id_bus' => 'mock-bus-001',
            'placa' => 'MOCK-101',
            'capacidad' => 3,
            'estado' => true
        ],
        [
            'id_bus' => 'mock-bus-002',
            'placa' => 'MOCK-202',
            'capacidad' => 6,
            'estado' => true
        ],
        [
            'id_bus' => 'mock-bus-003',
            'placa' => 'MOCK-303',
            'capacidad' => 10,
            'estado' => true
        ]
    ]
];
