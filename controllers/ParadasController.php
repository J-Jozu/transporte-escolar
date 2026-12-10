<?php

require_once __DIR__ . '/../config/supabase.php';

/**
 * Obtiene las paradas locales usadas por las pruebas sin conexión.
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

    $datosRutas = require __DIR__ . '/../Test/data/mock_rutas.php';
    $busesPorId = [];
    foreach ($datosRutas['buses'] as $bus) {
        $busesPorId[(string) $bus['id_bus']] = $bus;
    }

    $rutas = $_SESSION['rutas_mock'] ?? [];
    foreach ($rutas as $ruta) {
        $idsParadas = $ruta['ids_paradas'] ?? array_map(
            fn($parada) => is_array($parada)
                ? ($parada['id_parada'] ?? '')
                : $parada,
            $ruta['paradas'] ?? []
        );

        foreach ($idsParadas as $idParada) {
            foreach ($paradas as &$parada) {
                if ((string) $parada['id_parada'] !== (string) $idParada) {
                    continue;
                }

                $parada['ruta'] = [
                    'id_ruta' => $ruta['id_ruta'],
                    'nombre' => $ruta['nombre']
                ];

                $bus = $busesPorId[(string) ($ruta['id_bus'] ?? '')] ?? null;
                if (is_array($bus) && !empty($bus['placa'])) {
                    $parada['buses'] = [$bus['placa']];
                }
            }
            unset($parada);
        }
    }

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
