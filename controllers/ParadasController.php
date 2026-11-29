<?php

require_once __DIR__ . '/../config/supabase.php';

/**
 * Obtiene una parada local para pruebas sin acceder a la base de datos.
 */
function listarParadasMock(): array
{
    $paradas = require __DIR__ . '/../Test/data/mock_paradas.php';

    foreach ($paradas as &$parada) {
        $idAcudiente = trim((string) ($parada['id_acudiente'] ?? ''));

        $parada['ruta'] = null;
        $parada['cantidad_estudiantes'] = $idAcudiente !== '' ? 1 : 0;
        $parada['acudientes'] = $idAcudiente !== ''
            ? ['ID: ' . $idAcudiente]
            : [];
        $parada['buses'] = [];
    }
    unset($parada);

    return $paradas;
}

/**
 * Obtiene las paradas y las asignaciones de estudiantes relacionadas.
 *
 * Los buses se leen desde los estudiantes asignados a cada parada porque el
 * esquema actual no mantiene una relación directa entre rutas y buses.
 */
function listarParadas(): array
{
    $token = $_SESSION['access_token'] ?? null;

    $paradas = supabaseRequest(
        'paradas',
        'GET',
        null,
        '?select=id_parada,nombre,direccion,latitud,longitud,orden,estado,'
        . 'ruta:rutas(id_ruta,nombre)'
        . '&order=orden.asc,nombre.asc',
        $token
    );

    $asignaciones = supabaseRequest(
        'estudiantes_zonas',
        'GET',
        null,
        '?select=id_parada,id_ruta,id_estudiante,estado,'
        . 'estudiante:estudiantes('
        . 'id_estudiante,id_acudiente,id_bus,'
        . 'acudiente:usuarios(nombre,apellido),'
        . 'bus:buses(id_bus,placa)'
        . ')'
        . '&order=fecha_asignacion.desc',
        $token
    );

    $datosPorParada = [];

    foreach ($asignaciones as $asignacion) {
        $idParada = (string) ($asignacion['id_parada'] ?? '');
        $estudiante = $asignacion['estudiante'] ?? null;

        if (
            $idParada === '' ||
            !is_array($estudiante) ||
            empty($estudiante['id_estudiante']) ||
            empty($asignacion['estado'])
        ) {
            continue;
        }

        if (!isset($datosPorParada[$idParada])) {
            $datosPorParada[$idParada] = [
                'estudiantes' => [],
                'acudientes' => [],
                'buses' => []
            ];
        }

        $idEstudiante = (string) $estudiante['id_estudiante'];
        $datosPorParada[$idParada]['estudiantes'][$idEstudiante] = true;

        $acudiente = $estudiante['acudiente'] ?? null;
        if (is_array($acudiente)) {
            $nombre = trim(
                ($acudiente['nombre'] ?? '') . ' ' .
                ($acudiente['apellido'] ?? '')
            );

            if ($nombre !== '') {
                $datosPorParada[$idParada]['acudientes'][$nombre] = true;
            }
        }

        $bus = $estudiante['bus'] ?? null;
        if (is_array($bus) && !empty($bus['id_bus'])) {
            $datosPorParada[$idParada]['buses'][
                (string) $bus['id_bus']
            ] = $bus['placa'] ?? 'Sin placa';
        }
    }

    foreach ($paradas as &$parada) {
        $idParada = (string) ($parada['id_parada'] ?? '');
        $datos = $datosPorParada[$idParada] ?? [
            'estudiantes' => [],
            'acudientes' => [],
            'buses' => []
        ];

        $parada['cantidad_estudiantes'] = count($datos['estudiantes']);
        $parada['acudientes'] = array_keys($datos['acudientes']);
        $parada['buses'] = array_values($datos['buses']);
    }
    unset($parada);

    return $paradas;
}
