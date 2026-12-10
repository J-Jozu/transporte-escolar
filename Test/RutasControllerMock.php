<?php

/**
 * Devuelve rutas, buses y paradas de prueba usando únicamente archivos locales
 * y la sesión actual.
 */
function cargarDatosRutasMock(): array
{
    $datosMock = require __DIR__ . '/data/mock_rutas.php';
    $buses = $datosMock['buses'];
    $rutas = $_SESSION['rutas_mock'] ?? [];
    $paradas = require __DIR__ . '/data/mock_paradas.php';

    foreach ($paradas as &$parada) {
        $idParada = (string) $parada['id_parada'];
        $idAcudiente = (string) ($parada['id_acudiente'] ?? '');
        $parada['ids_estudiantes'] = $idAcudiente !== ''
            ? ['mock-student-' . $idParada]
            : [];
        $parada['cantidad_estudiantes'] = count($parada['ids_estudiantes']);
        $parada['id_ruta'] = null;
    }
    unset($parada);

    $paradasPorId = [];
    foreach ($paradas as $parada) {
        $paradasPorId[(string) $parada['id_parada']] = $parada;
    }

    foreach ($rutas as &$ruta) {
        $idsParadas = $ruta['ids_paradas'] ?? array_map(
            fn($parada) => is_array($parada)
                ? ($parada['id_parada'] ?? '')
                : $parada,
            $ruta['paradas'] ?? []
        );
        $ruta['ids_paradas'] = array_values(array_filter(
            array_map('strval', $idsParadas),
            fn($idParada) => $idParada !== ''
        ));

        $bus = null;
        foreach ($buses as $busDisponible) {
            if ((string) $busDisponible['id_bus'] === (string) ($ruta['id_bus'] ?? '')) {
                $bus = $busDisponible;
                break;
            }
        }

        $ruta['bus'] = $bus;
        $ruta['paradas'] = [];
        foreach ($ruta['ids_paradas'] as $idParada) {
            $idParada = (string) $idParada;
            if (!isset($paradasPorId[$idParada])) {
                continue;
            }

            $paradaRuta = $paradasPorId[$idParada];
            $paradaRuta['id_ruta'] = $ruta['id_ruta'];
            $ruta['paradas'][] = $paradaRuta;
        }
    }
    unset($ruta);

    foreach ($rutas as $ruta) {
        foreach ($ruta['paradas'] as $paradaRuta) {
            $idParada = (string) $paradaRuta['id_parada'];
            if (isset($paradasPorId[$idParada])) {
                $paradasPorId[$idParada]['id_ruta'] = $ruta['id_ruta'];
            }
        }
    }

    return [
        'buses' => $buses,
        'rutas' => $rutas,
        'paradas' => array_values($paradasPorId)
    ];
}

/**
 * Guarda cambios únicamente en la sesión; no realiza solicitudes externas.
 */
function guardarRutaMock(
    string $idRuta,
    string $nombre,
    string $idBus,
    array $idsParadas
): void {
    $nombre = trim($nombre);
    if ($nombre === '' || strlen($nombre) > 100) {
        throw new InvalidArgumentException(
            'El nombre de la ruta es obligatorio y no puede superar 100 caracteres.'
        );
    }

    $datosMock = require __DIR__ . '/data/mock_rutas.php';
    $rutas = $_SESSION['rutas_mock'] ?? [];
    $paradas = require __DIR__ . '/data/mock_paradas.php';
    $paradasPorId = [];

    foreach ($paradas as $parada) {
        $paradasPorId[(string) $parada['id_parada']] = $parada;
    }

    $busesPorId = [];
    foreach ($datosMock['buses'] as $bus) {
        if (!empty($bus['estado'])) {
            $busesPorId[(string) $bus['id_bus']] = $bus;
        }
    }

    if (!isset($busesPorId[$idBus])) {
        throw new InvalidArgumentException('Selecciona un bus activo válido.');
    }

    $idsParadas = array_values(array_unique(array_map('strval', $idsParadas)));
    if (empty($idsParadas)) {
        throw new InvalidArgumentException(
            'Añade al menos una ubicación antes de guardar la ruta.'
        );
    }

    foreach ($idsParadas as $idParada) {
        if (!isset($paradasPorId[$idParada]) || empty($paradasPorId[$idParada]['estado'])) {
            throw new InvalidArgumentException(
                'Una o más ubicaciones no existen o están inactivas.'
            );
        }
    }

    foreach ($rutas as $ruta) {
        if (
            (string) $ruta['id_ruta'] !== $idRuta &&
            (string) ($ruta['id_bus'] ?? '') === $idBus
        ) {
            throw new InvalidArgumentException(
                'El bus seleccionado ya está asignado a otra ruta.'
            );
        }
    }

    $estudiantes = [];
    foreach ($idsParadas as $idParada) {
        $idAcudiente = (string) ($paradasPorId[$idParada]['id_acudiente'] ?? '');
        if ($idAcudiente !== '') {
            $estudiantes['mock-student-' . $idParada] = true;
        }
    }

    if (count($estudiantes) > (int) $busesPorId[$idBus]['capacidad']) {
        throw new InvalidArgumentException(
            'La cantidad de estudiantes supera la capacidad del bus seleccionado.'
        );
    }

    $idRuta = trim($idRuta);
    if ($idRuta !== '') {
        $rutaExiste = false;
        foreach ($rutas as $ruta) {
            if ((string) ($ruta['id_ruta'] ?? '') === $idRuta) {
                $rutaExiste = true;
                break;
            }
        }

        if (!$rutaExiste) {
            throw new InvalidArgumentException('La ruta seleccionada ya no existe.');
        }
    }

    if ($idRuta === '') {
        $idRuta = 'mock-route-' . bin2hex(random_bytes(5));
    }

    $rutasActualizadas = [];
    $rutaEncontrada = false;
    foreach ($rutas as $ruta) {
        $idExistente = (string) $ruta['id_ruta'];
        if ($idExistente === $idRuta) {
            $ruta['nombre'] = $nombre;
            $ruta['id_bus'] = $idBus;
            $ruta['ids_paradas'] = $idsParadas;
            unset($ruta['paradas'], $ruta['bus']);
            $rutaEncontrada = true;
        } else {
            $idsParadasExistentes = $ruta['ids_paradas'] ?? array_map(
                fn($parada) => is_array($parada)
                    ? ($parada['id_parada'] ?? '')
                    : $parada,
                $ruta['paradas'] ?? []
            );
            $ruta['ids_paradas'] = array_values(array_filter(
                $idsParadasExistentes,
                fn($id) => !in_array((string) $id, $idsParadas, true)
            ));
            unset($ruta['paradas'], $ruta['bus']);
        }
        $rutasActualizadas[] = $ruta;
    }

    if (!$rutaEncontrada) {
        $rutasActualizadas[] = [
            'id_ruta' => $idRuta,
            'nombre' => $nombre,
            'id_bus' => $idBus,
            'estado' => true,
            'ids_paradas' => $idsParadas
        ];
    }

    $_SESSION['rutas_mock'] = $rutasActualizadas;
}

/**
 * Elimina una ruta mock y deja sus paradas disponibles para otros recorridos.
 */
function eliminarRutaMock(string $idRuta): void
{
    $idRuta = trim($idRuta);
    if ($idRuta === '') {
        throw new InvalidArgumentException('Selecciona una ruta válida para eliminar.');
    }

    $rutas = $_SESSION['rutas_mock'] ?? [];
    $rutasActualizadas = array_values(array_filter(
        $rutas,
        fn($ruta) => (string) ($ruta['id_ruta'] ?? '') !== $idRuta
    ));

    if (count($rutasActualizadas) === count($rutas)) {
        throw new InvalidArgumentException('La ruta seleccionada ya no existe.');
    }

    $_SESSION['rutas_mock'] = $rutasActualizadas;
}
