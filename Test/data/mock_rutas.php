<?php

/**
 * Rutas y buses locales para probar el editor sin conexión a Supabase.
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
    ],
    'rutas' => [
        [
            'id_ruta' => 'mock-route-001',
            'nombre' => 'Ruta Centro',
            'id_bus' => 'mock-bus-001',
            'estado' => true,
            'paradas' => ['00001', '00002']
        ],
        [
            'id_ruta' => 'mock-route-002',
            'nombre' => 'Ruta Barrios',
            'id_bus' => 'mock-bus-002',
            'estado' => true,
            'paradas' => ['00003', '00004']
        ]
    ]
];
