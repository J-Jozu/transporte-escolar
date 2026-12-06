<?php

require_once __DIR__ . '/../config/supabase.php';

/**
 * Obtiene el token de sesión si el inicio de sesión lo guardó.
 */
function obtenerTokenConductor(): ?string
{
    return $_SESSION['access_token']
        ?? $_SESSION['supabase_access_token']
        ?? null;
}

/**
 * Consulta los conductores y los datos de sus usuarios relacionados.
 */
function listarConductores(): array
{
    $conductores = supabaseRequest(
        'conductores',
        'GET',
        null,
        '?select=id_conductor,id_usuario,numero_licencia,estado,usuario:usuarios!conductores_id_usuario_fkey(id_usuario,nombre,apellido,correo,telefono,rol)'
            . '&order=numero_licencia.asc',
        obtenerTokenConductor()
    );

    foreach ($conductores as &$conductor) {
        $usuario = $conductor['usuario'] ?? [];
        unset($conductor['usuario']);

        foreach (['id_usuario', 'nombre', 'apellido', 'correo', 'telefono', 'rol'] as $campo) {
            if (array_key_exists($campo, $usuario)) {
                $conductor[$campo] = $usuario[$campo];
            }
        }
    }
    unset($conductor);

    usort($conductores, static function (array $a, array $b): int {
        $apellido = strnatcasecmp(
            (string) ($a['apellido'] ?? ''),
            (string) ($b['apellido'] ?? '')
        );

        return $apellido !== 0
            ? $apellido
            : strnatcasecmp(
                (string) ($a['nombre'] ?? ''),
                (string) ($b['nombre'] ?? '')
            );
    });

    return $conductores;
}

/**
 * Obtiene los identificadores de conductores asignados a buses.
 */
function listarIdsConductoresAsignados(): array
{
    $buses = supabaseRequest(
        'buses',
        'GET',
        null,
        '?select=id_conductor',
        obtenerTokenConductor()
    );

    return array_values(array_filter(
        array_map(
            static fn($bus) => $bus['id_conductor'] ?? null,
            $buses
        ),
        static fn($idConductor) => $idConductor !== null
    ));
}

/**
 * Crea la cuenta en Supabase Auth y vincula su perfil y registro de conductor.
 */

function registrarConductor(array $datos): void
{
    $nombre = trim($datos['nombre'] ?? '');
    $apellido = trim($datos['apellido'] ?? '');
    $correo = strtolower(trim($datos['correo'] ?? ''));
    $password = $datos['password'] ?? '';
    $licencia = trim($datos['numero_licencia'] ?? '');
    $telefono = trim($datos['telefono'] ?? '');
    $estado = $datos['estado'] ?? 'true';

    // Validaciones
    if (!preg_match('/^[\p{L} ]{2,100}$/u', $nombre)) {
        throw new InvalidArgumentException('El nombre debe tener entre 2 y 100 letras.');
    }

    if (!preg_match('/^[\p{L} ]{2,100}$/u', $apellido)) {
        throw new InvalidArgumentException('El apellido debe tener entre 2 y 100 letras.');
    }

    if (!filter_var($correo, FILTER_VALIDATE_EMAIL) || mb_strlen($correo, 'UTF-8') > 100) {
        throw new InvalidArgumentException('Ingresa un correo válido de máximo 100 caracteres.');
    }

    if (!is_string($password) || mb_strlen($password, 'UTF-8') < 8) {
        throw new InvalidArgumentException('La contraseña debe tener al menos 8 caracteres.');
    }

    if (!preg_match('/^[a-zA-Z0-9-]{12,13}$/', $licencia)) {
        throw new InvalidArgumentException('La licencia debe tener entre 12 y 13 caracteres.');
    }

    if (!preg_match('/^[0-9]{8}$/', $telefono)) {
        throw new InvalidArgumentException('El teléfono debe contener exactamente 8 dígitos.');
    }

    if (!in_array($estado, ['true', 'false'], true)) {
        throw new InvalidArgumentException('Selecciona un estado válido.');
    }

    // Obtener la sesión del administrador.
    $token = obtenerTokenConductor();

    if (!$token) {
        throw new RuntimeException('Tu sesión ha expirado. Inicia sesión nuevamente.');
    }

    // Crear cuenta en Supabase Auth usando la clave publicable.
    $url = rtrim(SUPABASE_URL, '/') . '/auth/v1/signup';

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'apikey: ' . SUPABASE_KEY,
            'Content-Type: application/json',
            'Accept: application/json'
        ],
        CURLOPT_POSTFIELDS => json_encode([
            'email' => $correo,
            'password' => $password,
            'data' => [
                'nombre' => $nombre,
                'apellido' => $apellido,
                'telefono' => $telefono,
                'rol' => 'conductor'
            ]
        ]),
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30
    ]);

    $respuesta = curl_exec($ch);
    $error = curl_error($ch);
    $codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    if ($respuesta === false) {
        throw new RuntimeException('Error de conexión con Supabase Auth: ' . $error);
    }

    $resultado = json_decode($respuesta, true);

    if ($codigo < 200 || $codigo >= 300) {
        throw new RuntimeException('Error al crear la cuenta: ' . ($resultado['msg'] ?? $resultado['message'] ?? $respuesta));
    }

    $idUsuario = $resultado['id'] ?? $resultado['user']['id'] ?? null;

    if (!$idUsuario) {
        throw new RuntimeException('Supabase Auth no devolvió el ID del usuario.');
    }

    $estadoActivo = $estado === 'true';

    try {
        // El trigger create_usuario_profile() crea automáticamente
        // el registro en public.usuarios.

        // Registrar información en conductores.
        supabaseRequest(
            'conductores',
            'POST',
            [
                'id_usuario' => $idUsuario,
                'numero_licencia' => $licencia,
                'estado' => $estadoActivo
            ],
            '',
            $token
        );

    } catch (Throwable $e) {
        // Intentar limpiar el perfil si falló el registro.
        try {
            supabaseRequest(
                'usuarios',
                'DELETE',
                null,
                '?id_usuario=eq.' . rawurlencode($idUsuario),
                $token
            );
        } catch (Throwable $errorLimpieza) {
            // Se conserva el error original.
        }

        throw new RuntimeException(
            'La cuenta se creó en Auth, pero ocurrió un error al guardar sus datos: ' . $e->getMessage(),
            0,
            $e
        );
    }
}


function actualizarConductor(string $idConductor, array $datos): void
{
    if ($idConductor === '') {
        throw new InvalidArgumentException(
            'No se indicó el conductor que se desea actualizar.'
        );
    }

    $nombre = trim($datos['nombre'] ?? '');
    $apellido = trim($datos['apellido'] ?? '');
    $licencia = trim($datos['numero_licencia'] ?? '');
    $telefono = trim($datos['telefono'] ?? '');
    $estado = $datos['estado'] ?? '';

    if (!preg_match('/^[\p{L} ]{2,100}$/u', $nombre)) {
        throw new InvalidArgumentException(
            'El nombre debe tener entre 2 y 100 letras y espacios.'
        );
    }

    if (!preg_match('/^[\p{L} ]{2,100}$/u', $apellido)) {
        throw new InvalidArgumentException(
            'El apellido debe tener entre 2 y 100 letras y espacios.'
        );
    }

    if (!preg_match('/^[a-zA-Z0-9-]{12,13}$/', $licencia)) {
        throw new InvalidArgumentException(
            'La licencia debe tener entre 12 y 13 letras, números o guiones.'
        );
    }

    if (!preg_match('/^[0-9]{8}$/', $telefono)) {
        throw new InvalidArgumentException(
            'El teléfono debe contener exactamente 8 dígitos.'
        );
    }

    if (!in_array($estado, ['true', 'false'], true)) {
        throw new InvalidArgumentException(
            'Selecciona un estado válido.'
        );
    }

    $token = obtenerTokenConductor();
    $idUsuario = supabaseRequest(
        'conductores',
        'GET',
        null,
        '?id_conductor=eq.' . rawurlencode($idConductor) . '&select=id_usuario',
        $token
    );

    if (empty($idUsuario)) {
        throw new InvalidArgumentException(
            'No se encontró el conductor que se desea actualizar.'
        );
    }

    supabaseRequest(
        'conductores',
        'PATCH',
        [
            'numero_licencia' => $licencia,
            'estado' => $estado === 'true'
        ],
        '?id_conductor=eq.' . rawurlencode($idConductor),
        $token
    );

    $idUsuarioConductor = $idUsuario[0]['id_usuario'] ?? null;
    if (is_string($idUsuarioConductor) && $idUsuarioConductor !== '') {
        supabaseRequest(
            'usuarios',
            'PATCH',
            [
                'nombre' => $nombre,
                'apellido' => $apellido,
                'telefono' => $telefono,
                'estado' => $estado === 'true'
            ],
            '?id_usuario=eq.' . rawurlencode($idUsuarioConductor),
            $token
        );
    }
}

function eliminarConductor(string $idConductor): void
{
    if ($idConductor === '') {
        throw new InvalidArgumentException(
            'No se indicó el conductor que se desea eliminar.'
        );
    }

    $token = obtenerTokenConductor();

    supabaseRequest(
        'buses',
        'PATCH',
        [
            'id_conductor' => null,
            'estado' => false
        ],
        '?id_conductor=eq.' . rawurlencode($idConductor),
        $token
    );

    supabaseRequest(
        'conductores',
        'DELETE',
        null,
        '?id_conductor=eq.' . rawurlencode($idConductor),
        $token
    );
}
