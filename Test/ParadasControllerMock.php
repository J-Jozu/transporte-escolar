<?php

/**
 * Obtiene paradas locales para pruebas sin acceder a la base de datos.
 */
function listarParadasMock(): array
{
    $paradas = require __DIR__ . '/../data/mock_paradas.php';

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
