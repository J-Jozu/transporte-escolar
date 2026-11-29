<?php

require_once __DIR__ . '/../config/supabase.php';

function cargarDatosRutas(): array
{
    $token = $_SESSION['access_token'] ?? null;

    $buses = supabaseRequest(
        'buses',
        'GET',
        null,
        '?select=id_bus,placa,capacidad,estado'
        . '&estado=eq.true&order=placa.asc',
        $token
    );

    $rutas = supabaseRequest(
        'rutas',
        'GET',
        null,
        '?select=id_ruta,nombre,id_bus,estado'
        . '&estado=eq.true&order=nombre.asc',
        $token
    );

    $paradas = supabaseRequest(
        'paradas',
        'GET',
        null,
        '?select=id_parada,nombre,direccion,latitud,longitud,orden,estado,id_ruta'
        . '&estado=eq.true&order=nombre.asc',
        $token
    );

    $zonas = supabaseRequest(
        'estudiantes_zonas',
        'GET',
        null,
        '?select=id_ruta,id_parada,id_estudiante,estado,'
        . 'estudiante:estudiantes(id_estudiante,estado)'
        . '&estado=eq.true',
        $token
    );

    $conteos = [];
    foreach ($zonas as $zona) {
        $idParada = (string) ($zona['id_parada'] ?? '');
        $estudiante = $zona['estudiante'] ?? null;

        if (
            $idParada !== '' &&
            is_array($estudiante) &&
            !empty($estudiante['id_estudiante']) &&
            !empty($estudiante['estado'])
        ) {
            $conteos[$idParada][(string) $estudiante['id_estudiante']] = true;
        }
    }

    foreach ($paradas as &$parada) {
        $idParada = (string) $parada['id_parada'];
        $parada['ids_estudiantes'] = array_keys($conteos[$idParada] ?? []);
        $parada['cantidad_estudiantes'] = count($parada['ids_estudiantes']);
        $parada['id_ruta'] = $parada['id_ruta'] ?? null;
    }
    unset($parada);

    $busesPorId = [];
    foreach ($buses as $bus) {
        $busesPorId[(string) $bus['id_bus']] = $bus;
    }

    foreach ($rutas as &$ruta) {
        $ruta['bus'] = $busesPorId[(string) ($ruta['id_bus'] ?? '')] ?? null;
        $ruta['paradas'] = [];
    }
    unset($ruta);

    $rutasPorId = [];
    foreach ($rutas as $indice => $ruta) {
        $rutasPorId[(string) $ruta['id_ruta']] = $indice;
    }

    foreach ($paradas as $parada) {
        $idRuta = (string) ($parada['id_ruta'] ?? '');
        if ($idRuta !== '' && isset($rutasPorId[$idRuta])) {
            $rutas[$rutasPorId[$idRuta]]['paradas'][] = $parada;
        }
    }

    foreach ($rutas as &$ruta) {
        usort(
            $ruta['paradas'],
            fn($a, $b) => (int) ($a['orden'] ?? 0) <=> (int) ($b['orden'] ?? 0)
        );
    }
    unset($ruta);

    return [
        'buses' => $buses,
        'rutas' => $rutas,
        'paradas' => $paradas
    ];
}

function guardarRuta(
    string $idRuta,
    string $nombre,
    string $idBus,
    array $idsParadas
): void {
    $idRuta = trim($idRuta);
    $nombre = trim($nombre);
    $idBus = trim($idBus);

    if ($nombre === '' || strlen($nombre) > 100) {
        throw new InvalidArgumentException(
            'El nombre de la ruta es obligatorio y no puede superar 100 caracteres.'
        );
    }

    $formatoUuid = '/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/i';

    if (!preg_match($formatoUuid, $idBus)) {
        throw new InvalidArgumentException('Selecciona un bus activo válido.');
    }

    if ($idRuta !== '' && !preg_match($formatoUuid, $idRuta)) {
        throw new InvalidArgumentException('La ruta seleccionada no es válida.');
    }

    $idsParadas = array_values(array_unique(array_map('strval', $idsParadas)));
    foreach ($idsParadas as $idParada) {
        if (!preg_match($formatoUuid, $idParada)) {
            throw new InvalidArgumentException(
                'Una de las ubicaciones seleccionadas no es válida.'
            );
        }
    }

    if (empty($idsParadas)) {
        throw new InvalidArgumentException(
            'Añade al menos una ubicación antes de guardar la ruta.'
        );
    }

    $token = $_SESSION['access_token'] ?? null;
    $queryParadas = implode(',', $idsParadas);
    $paradas = supabaseRequest(
        'paradas',
        'GET',
        null,
        '?select=id_parada,estado&id_parada=in.(' . $queryParadas . ')',
        $token
    );

    if (
        count($paradas) !== count($idsParadas) ||
        count(array_filter($paradas, fn($parada) => !empty($parada['estado'])))
            !== count($idsParadas)
    ) {
        throw new InvalidArgumentException(
            'Una o más ubicaciones ya no están disponibles o están inactivas.'
        );
    }

    $buses = supabaseRequest(
        'buses',
        'GET',
        null,
        '?select=id_bus,capacidad,estado&id_bus=eq.'
        . rawurlencode($idBus),
        $token
    );

    if (empty($buses) || empty($buses[0]['estado'])) {
        throw new InvalidArgumentException(
            'El bus seleccionado no existe o está inactivo.'
        );
    }

    $asignaciones = supabaseRequest(
        'estudiantes_zonas',
        'GET',
        null,
        '?select=id_estudiante,id_parada,estado,'
        . 'estudiante:estudiantes(id_estudiante,estado)'
        . '&id_parada=in.(' . $queryParadas . ')&estado=eq.true',
        $token
    );

    $estudiantes = [];
    foreach ($asignaciones as $asignacion) {
        $estudiante = $asignacion['estudiante'] ?? null;
        if (
            is_array($estudiante) &&
            !empty($estudiante['estado']) &&
            !empty($estudiante['id_estudiante'])
        ) {
            $estudiantes[(string) $estudiante['id_estudiante']] = true;
        }
    }

    if (count($estudiantes) > (int) $buses[0]['capacidad']) {
        throw new InvalidArgumentException(
            'La cantidad de estudiantes supera la capacidad del bus seleccionado.'
        );
    }

    supabaseRequest(
        'rpc/guardar_ruta',
        'POST',
        [
            'p_id_ruta' => $idRuta !== '' ? $idRuta : null,
            'p_nombre' => $nombre,
            'p_id_bus' => $idBus,
            'p_paradas' => $idsParadas
        ],
        '',
        $token
    );
}
