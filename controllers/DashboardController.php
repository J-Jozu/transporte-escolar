<?php

require_once __DIR__ . '/../config/supabase.php';

/**
 * Consulta Supabase usando el token del usuario autenticado.
 * Para los conteos solicita únicamente una fila y lee
 * el total real desde Content-Range.
 */
function consultarDashboard(
    string $tabla,
    string $consulta,
    string &$token,
    bool $soloConteo = false
): array {
    $url = rtrim(SUPABASE_URL, '/') .
        '/rest/v1/' . $tabla . $consulta;

    $encabezados = [
        'apikey: ' . SUPABASE_KEY,
        'Authorization: Bearer ' . $token,
        'Accept: application/json',
        'Prefer: count=exact'
    ];

    if ($soloConteo) {
        $encabezados[] = 'Range: 0-0';
    }

    for ($intento = 0; $intento < 2; $intento++) {
        $ch = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_HTTPGET => true,
            CURLOPT_HTTPHEADER => $encabezados,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30
        ]);

        $respuesta = curl_exec($ch);
        $error = curl_error($ch);
        $codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $tamanoEncabezados = curl_getinfo($ch, CURLINFO_HEADER_SIZE);

        curl_close($ch);

        if ($respuesta === false) {
            throw new RuntimeException(
                'Error de conexión: ' . $error
            );
        }

        $encabezadosRespuesta = substr(
            $respuesta,
            0,
            $tamanoEncabezados
        );

        $cuerpo = substr($respuesta, $tamanoEncabezados);
        $respuestaJson = json_decode($cuerpo, true);
        $jwtExpirado = $codigo === 401
            && is_array($respuestaJson)
            && ($respuestaJson['message'] ?? '') === 'JWT expired';

        if (
            $jwtExpirado &&
            $intento === 0 &&
            !empty($_SESSION['refresh_token'])
        ) {
            $token = renovarSesionSupabase();
            $encabezados[1] = 'Authorization: Bearer ' . $token;
            continue;
        }

        if ($codigo < 200 || $codigo >= 300) {
            throw new RuntimeException(
                'Supabase respondió HTTP ' . $codigo . ': ' . $cuerpo
            );
        }

        $datos = json_decode($cuerpo, true);

        if (!is_array($datos)) {
            $datos = [];
        }

        $total = null;

        if (preg_match(
            '/^Content-Range:\s*[^\/]+\/(\d+|\*)/im',
            $encabezadosRespuesta,
            $coincidencia
        )) {
            if ($coincidencia[1] !== '*') {
                $total = (int) $coincidencia[1];
            }
        }

        if ($soloConteo && $total === null) {
            throw new RuntimeException(
                'Supabase no devolvió el total del conteo (Content-Range).'
            );
        }

        return [
            'datos' => $datos,
            'total' => $total
        ];
    }

    throw new RuntimeException(
        'No fue posible completar la consulta del dashboard.'
    );
}

function cargarDashboard(): array
{
    $dashboard = [
        'totalEstudiantes' => 0,
        'totalConductores' => 0,
        'totalBuses' => 0,
        'totalRutas' => 0,
        'actividades' => [],
        'ultimasLlegadas' => [],
        'error' => false
    ];

    $token = $_SESSION['access_token'] ?? '';
    if ($token === '') {
        error_log('Error al cargar el dashboard: no hay token de acceso.');
        $dashboard['error'] = true;
        return $dashboard;
    }

    $consultar = static function (
        string $tabla,
        string $consulta,
        bool $soloConteo = false
    ) use (&$token, &$dashboard): ?array {
        try {
            return consultarDashboard(
                $tabla,
                $consulta,
                $token,
                $soloConteo
            );
        } catch (Throwable $e) {
            error_log(
                'Error al cargar dashboard desde ' . $tabla . ': ' .
                $e->getMessage()
            );
            $dashboard['error'] = true;
            return null;
        }
    };

    $consultasConteo = [
        'totalEstudiantes' => ['estudiantes', '?select=id_estudiante'],
        'totalConductores' => ['conductores', '?select=id_conductor'],
        'totalBuses' => ['buses', '?select=id_bus'],
        'totalRutas' => ['rutas', '?select=id_ruta']
    ];

    foreach ($consultasConteo as $campo => [$tabla, $consulta]) {
        $resultado = $consultar($tabla, $consulta, true);
        if ($resultado !== null) {
            $dashboard[$campo] = $resultado['total'] ?? 0;
        }
    }

    $actividades = $consultar(
        'asistencias',
        '?select=id_asistencia,tipo_evento,fecha_hora,' .
        'estudiantes(nombre,apellido),paradas(nombre)' .
        '&order=fecha_hora.desc&limit=8'
    );
    if ($actividades !== null) {
        $dashboard['actividades'] = $actividades['datos'];
    }

    $llegadas = $consultar(
        'asistencias',
        '?select=id_asistencia,fecha_hora,' .
        'estudiantes(nombre,apellido),paradas(nombre)' .
        '&tipo_evento=eq.llego_a_la_escuela' .
        '&order=fecha_hora.desc&limit=5'
    );
    if ($llegadas !== null) {
        $dashboard['ultimasLlegadas'] = $llegadas['datos'];
    }

    return $dashboard;
}
