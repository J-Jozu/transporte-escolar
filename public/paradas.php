<?php

date_default_timezone_set('America/Panama');
session_start();

if (
    empty($_SESSION['usuario_id']) ||
    ($_SESSION['rol'] ?? '') !== 'administrador'
) {
    header('Location: iniciar-sesion.php');
    exit;
}

require_once __DIR__ . '/../controllers/ParadasController.php';

function escaparParada($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

function nombreRutaParada($ruta): string
{
    return is_array($ruta) && trim((string) ($ruta['nombre'] ?? '')) !== ''
        ? $ruta['nombre']
        : 'Sin ruta asignada';
}

function listaParada(array $valores, string $porDefecto = 'Sin asignar'): string
{
    return empty($valores)
        ? $porDefecto
        : implode(', ', array_map('escaparParada', $valores));
}

$paradas = [];
$rutasFiltro = [];
$errorCarga = '';

try {
    // Fuente local temporal para probar la pantalla sin conexión a Supabase.
    $paradas = listarParadasMock();

    foreach ($paradas as $parada) {
        $ruta = $parada['ruta'] ?? null;
        if (is_array($ruta) && !empty($ruta['id_ruta'])) {
            $rutasFiltro[(string) $ruta['id_ruta']] = $ruta['nombre'] ?? 'Sin nombre';
        }
    }

    natcasesort($rutasFiltro);
} catch (Throwable $e) {
    error_log('Error al cargar paradas: ' . $e->getMessage());
    $errorCarga = 'No se pudieron cargar las paradas. Inténtalo nuevamente.';
}

$nombreUsuario = trim(
    ($_SESSION['nombre'] ?? '') . ' ' . ($_SESSION['apellido'] ?? '')
);

if ($nombreUsuario === '') {
    $nombreUsuario = $_SESSION['correo'] ?? 'Administrador';
}

$paradasMapa = [];
foreach ($paradas as $parada) {
    $latitud = $parada['latitud'] ?? null;
    $longitud = $parada['longitud'] ?? null;

    if (is_numeric($latitud) && is_numeric($longitud)) {
        $paradasMapa[] = [
            'nombre' => $parada['nombre'] ?? 'Parada sin nombre',
            'direccion' => $parada['direccion'] ?? '',
            'latitud' => (float) $latitud,
            'longitud' => (float) $longitud,
            'cantidad' => (int) ($parada['cantidad_estudiantes'] ?? 0)
        ];
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de Paradas | MIRUTA</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
        rel="stylesheet"
    >
    <link
        rel="stylesheet"
        href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
        crossorigin=""
    >
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <link rel="stylesheet" href="assets/css/paradas.css">
</head>

<body>
<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <a href="dashboard.php" class="sidebar-brand">
            <img
                src="assets/img/logo-negro.png"
                alt="Logo del transporte escolar"
                class="logo-sistema"
            >
            <span>
                <strong>MIRUTA</strong>
                <small>Colegio Nova Aura</small>
            </span>
        </a>

        <div class="sidebar-label">MENÚ PRINCIPAL</div>
        <nav class="sidebar-nav">
            <a href="dashboard.php" class="nav-link">
                <i class="bi bi-grid-1x2-fill"></i><span>Dashboard</span>
            </a>
            <a href="estudiantes.php" class="nav-link">
                <i class="bi bi-people-fill"></i><span>Estudiantes</span>
            </a>
            <a href="conductores.php" class="nav-link">
                <i class="bi bi-person-badge-fill"></i><span>Conductores</span>
            </a>
            <a href="buses.php" class="nav-link">
                <i class="bi bi-bus-front"></i><span>Buses</span>
            </a>
            <a href="rutas.php" class="nav-link">
                <i class="bi bi-signpost-2-fill"></i><span>Rutas</span>
            </a>
            <a href="paradas.php" class="nav-link active" aria-current="page">
                <i class="bi bi-geo-alt-fill"></i><span>Paradas</span>
            </a>
            <a href="#" class="nav-link" onclick="alert('Aún en desarrollo'); return false;">
                <i class="bi bi-clipboard-check-fill"></i>
                <span>Control de asistencia</span>
            </a>
        </nav>

        <div class="sidebar-footer">
            <i class="bi bi-shield-check"></i><span>Sistema administrativo</span>
        </div>
    </aside>

    <div class="sidebar-overlay" id="sidebarOverlay"></div>
    <main class="main-area">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="menu-toggle" id="menuToggle" aria-label="Abrir menú">
                    <i class="bi bi-list"></i>
                </button>
                <div>
                    <h1>Sistema de Gestión y Seguimiento</h1>
                    <p>del Transporte Escolar</p>
                </div>
            </div>
            <div class="topbar-user">
                <div class="user-avatar"><i class="bi bi-person-fill"></i></div>
                <div class="user-details">
                    <strong><?= escaparParada($nombreUsuario) ?></strong>
                    <small>Administrador</small>
                </div>
                <a href="cerrar-sesion.php" class="logout-button" title="Cerrar sesión">
                    <i class="bi bi-box-arrow-right"></i><span>Salir</span>
                </a>
            </div>
        </header>

        <section class="dashboard-content paradas-content">
            <div class="page-heading">
                <div>
                    <h2>Gestión de Paradas</h2>
                    <p>Consulta dónde recoger a cada estudiante y la capacidad asignada.</p>
                </div>
            </div>

            <?php if ($errorCarga !== ''): ?>
                <div class="alert alert-danger" role="alert">
                    <?= escaparParada($errorCarga) ?>
                </div>
            <?php endif; ?>

            <section class="paradas-map-panel">
                <div class="paradas-map-heading">
                    <h5><i class="bi bi-map"></i> Mapa de estudiantes por parada</h5>
                    <p>El tamaño de cada símbolo representa la cantidad de estudiantes asignados.</p>
                </div>
                <div id="mapaParadas">
                    <?php if (empty($paradasMapa)): ?>
                        <div class="paradas-map-empty">
                            <span><i class="bi bi-geo-alt me-1"></i>
                                No hay paradas con coordenadas para mostrar en el mapa.</span>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <section class="paradas-panel">
                <div class="paradas-panel-heading">
                    <h5><i class="bi bi-list-ul"></i> Paradas registradas</h5>
                    <p>Busca y filtra las ubicaciones de recogida.</p>
                </div>

                <div class="paradas-filtros">
                    <div class="parada-busqueda">
                        <label for="buscarParada">Buscar parada</label>
                        <div class="parada-input-icon">
                            <i class="bi bi-search"></i>
                            <input type="search" id="buscarParada" class="form-control"
                                placeholder="Acudiente, ubicación o bus...">
                        </div>
                    </div>
                    <div class="parada-filtro">
                        <label for="filtroRuta">Filtrar por ruta</label>
                        <select id="filtroRuta" class="form-select">
                            <option value="">Todas las rutas</option>
                            <option value="sin-asignar">Sin ruta asignada</option>
                            <?php foreach ($rutasFiltro as $idRuta => $nombreRuta): ?>
                                <option value="<?= escaparParada($idRuta) ?>">
                                    <?= escaparParada($nombreRuta) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="parada-filtro-reset">
                        <button type="button" id="limpiarFiltrosParadas" class="btn btn-light">
                            <i class="bi bi-arrow-counterclockwise"></i> Limpiar
                        </button>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table paradas-table align-middle">
                        <thead>
                            <tr>
                                <th>Acudiente</th>
                                <th>Cantidad de estudiantes</th>
                                <th>Ubicación</th>
                                <th>Ruta asignada</th>
                                <th>Bus asignado</th>
                            </tr>
                        </thead>
                        <tbody id="tablaParadas">
                        <?php if (empty($paradas)): ?>
                            <tr class="fila-parada">
                                <td colspan="5" class="text-center py-4">No hay paradas registradas.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($paradas as $parada): ?>
                                <?php
                                $ruta = $parada['ruta'] ?? null;
                                $idRuta = is_array($ruta) ? ($ruta['id_ruta'] ?? '') : '';
                                $nombreRuta = nombreRutaParada($ruta);
                                $acudientes = $parada['acudientes'] ?? [];
                                $buses = $parada['buses'] ?? [];
                                $ubicacion = trim((string) ($parada['direccion'] ?? ''));
                                if ($ubicacion === '') {
                                    $ubicacion = $parada['nombre'] ?? 'Sin ubicación';
                                }
                                ?>
                                <tr class="fila-parada"
                                    data-search="<?= escaparParada(
                                        implode(' ', [
                                            implode(' ', $acudientes),
                                            $ubicacion,
                                            $nombreRuta,
                                            implode(' ', $buses)
                                        ])
                                    ) ?>"
                                    data-ruta="<?= escaparParada($idRuta !== '' ? $idRuta : 'sin-asignar') ?>">
                                    <td>
                                        <?= listaParada($acudientes, 'Sin acudiente') ?>
                                    </td>
                                    <td>
                                        <span class="parada-cantidad">
                                            <?= (int) ($parada['cantidad_estudiantes'] ?? 0) ?>
                                        </span>
                                    </td>
                                    <td title="<?= escaparParada($ubicacion) ?>">
                                        <strong><?= escaparParada($parada['nombre'] ?? 'Sin nombre') ?></strong>
                                        <br><small><?= escaparParada($ubicacion) ?></small>
                                    </td>
                                    <td class="<?= $idRuta === '' ? 'parada-sin-asignar' : '' ?>">
                                        <?php if ($idRuta === ''): ?><i class="bi bi-dash-circle"></i><?php endif; ?>
                                        <?= escaparParada($nombreRuta) ?>
                                    </td>
                                    <td class="<?= empty($buses) ? 'parada-sin-asignar' : '' ?>">
                                        <?php if (empty($buses)): ?><i class="bi bi-dash-circle"></i><?php endif; ?>
                                        <?= listaParada($buses) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div id="sinResultadosParadas" class="text-center py-3 d-none">
                    No se encontraron paradas con esos criterios.
                </div>
            </section>
        </section>
    </main>
</div>

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
></script>
<script
    src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
    integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo="
    crossorigin=""
></script>
<script>
    const paradasMapa = <?= json_encode(
        $paradasMapa,
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP |
        JSON_HEX_APOS | JSON_HEX_QUOT
    ) ?>;

    const mapa = document.getElementById('mapaParadas');
    if (mapa && paradasMapa.length > 0 && typeof L !== 'undefined') {
        const instanciaMapa = L.map(mapa).setView(
            [paradasMapa[0].latitud, paradasMapa[0].longitud],
            13
        );

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors',
            maxZoom: 19
        }).addTo(instanciaMapa);

        const limites = [];
        paradasMapa.forEach((parada) => {
            const radio = Math.max(12, Math.min(30, 12 + parada.cantidad * 2));
            const icono = L.divIcon({
                className: '',
                html: `<div class="parada-marker" style="width:${radio * 2}px;height:${radio * 2}px">${parada.cantidad}</div>`,
                iconSize: [radio * 2, radio * 2],
                iconAnchor: [radio, radio]
            });
            const marcador = L.marker([parada.latitud, parada.longitud], {icon: icono});
            marcador.bindPopup(
                `<strong>${escapeHtml(parada.nombre)}</strong><br>` +
                `${escapeHtml(parada.direccion || 'Sin dirección')}<br>` +
                `<b>${parada.cantidad} estudiante(s)</b>`
            ).addTo(instanciaMapa);
            limites.push([parada.latitud, parada.longitud]);
        });

        if (limites.length > 1) {
            instanciaMapa.fitBounds(limites, {padding: [25, 25]});
        }
    }

    function escapeHtml(valor) {
        return String(valor).replace(/[&<>"']/g, (caracter) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
        }[caracter]));
    }

    const buscar = document.getElementById('buscarParada');
    const filtroRuta = document.getElementById('filtroRuta');
    const sinResultados = document.getElementById('sinResultadosParadas');
    const filas = [...document.querySelectorAll('.fila-parada')];

    function filtrarParadas() {
        const texto = buscar.value.trim().toLowerCase();
        const ruta = filtroRuta.value;
        let visibles = 0;

        filas.forEach((fila) => {
            const coincideTexto = (fila.dataset.search || '').toLowerCase().includes(texto);
            const coincideRuta = !ruta || fila.dataset.ruta === ruta;
            const visible = coincideTexto && coincideRuta;
            fila.classList.toggle('d-none', !visible);
            if (visible) visibles++;
        });

        sinResultados.classList.toggle('d-none', visibles !== 0 || filas.length === 0);
    }

    buscar.addEventListener('input', filtrarParadas);
    filtroRuta.addEventListener('change', filtrarParadas);
    document.getElementById('limpiarFiltrosParadas').addEventListener('click', () => {
        buscar.value = '';
        filtroRuta.value = '';
        filtrarParadas();
    });

    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    if (menuToggle && sidebar && overlay) {
        menuToggle.addEventListener('click', () => {
            sidebar.classList.toggle('sidebar-open');
            overlay.classList.toggle('overlay-visible');
        });
        overlay.addEventListener('click', () => {
            sidebar.classList.remove('sidebar-open');
            overlay.classList.remove('overlay-visible');
        });
    }
</script>
</body>
</html>
