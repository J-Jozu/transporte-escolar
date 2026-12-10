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

require_once __DIR__ . '/../controllers/RutasController.php';
require_once __DIR__ . '/../Test/RutasControllerMock.php';

function escaparRuta($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

$mensaje = $_SESSION['mensaje_ruta'] ?? '';
$tipoMensaje = $_SESSION['tipo_mensaje_ruta'] ?? 'success';
unset($_SESSION['mensaje_ruta'], $_SESSION['tipo_mensaje_ruta']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'eliminar') {
    try {
        eliminarRutaMock((string) ($_POST['id_ruta'] ?? ''));
        $_SESSION['mensaje_ruta'] = 'La ruta se eliminó correctamente.';
        $_SESSION['tipo_mensaje_ruta'] = 'success';
    } catch (InvalidArgumentException $e) {
        $_SESSION['mensaje_ruta'] = $e->getMessage();
        $_SESSION['tipo_mensaje_ruta'] = 'danger';
    } catch (Throwable $e) {
        error_log('Error al eliminar ruta mock: ' . $e->getMessage());
        $_SESSION['mensaje_ruta'] = 'No se pudo eliminar la ruta. Inténtalo nuevamente.';
        $_SESSION['tipo_mensaje_ruta'] = 'danger';
    }

    header('Location: rutas.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'guardar') {
    try {
        $idsParadas = json_decode(
            (string) ($_POST['ids_paradas'] ?? ''),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        if (!is_array($idsParadas)) {
            throw new InvalidArgumentException('La lista de ubicaciones no es válida.');
        }

        guardarRutaMock(
            (string) ($_POST['id_ruta'] ?? ''),
            (string) ($_POST['nombre'] ?? ''),
            (string) ($_POST['id_bus'] ?? ''),
            $idsParadas
        );

        $_SESSION['mensaje_ruta'] = 'La ruta se guardó correctamente.';
        $_SESSION['tipo_mensaje_ruta'] = 'success';
    } catch (InvalidArgumentException $e) {
        $_SESSION['mensaje_ruta'] = $e->getMessage();
        $_SESSION['tipo_mensaje_ruta'] = 'danger';
    } catch (Throwable $e) {
        error_log('Error al guardar ruta: ' . $e->getMessage());
        $_SESSION['mensaje_ruta'] =
            'No se pudo guardar la ruta. Verifica que la migración de rutas esté aplicada e inténtalo nuevamente.';
        $_SESSION['tipo_mensaje_ruta'] = 'danger';
    }

    header('Location: rutas.php');
    exit;
}

$datosRutas = ['rutas' => [], 'paradas' => [], 'buses' => []];
$errorCarga = '';

try {
    $datosRutas = cargarDatosRutasMock();
} catch (Throwable $e) {
    error_log('Error al cargar rutas: ' . $e->getMessage());
    $errorCarga =
        'No se pudieron cargar las rutas mock. Inténtalo nuevamente.';
}

$nombreUsuario = trim(
    ($_SESSION['nombre'] ?? '') . ' ' . ($_SESSION['apellido'] ?? '')
);

if ($nombreUsuario === '') {
    $nombreUsuario = $_SESSION['correo'] ?? 'Administrador';
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de Rutas | MIRUTA</title>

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
    <link rel="stylesheet" href="assets/css/rutas.css">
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
            <a href="rutas.php" class="nav-link active" aria-current="page">
                <i class="bi bi-signpost-2-fill"></i><span>Rutas</span>
            </a>
            <a href="paradas.php" class="nav-link">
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
                    <strong><?= escaparRuta($nombreUsuario) ?></strong>
                    <small>Administrador</small>
                </div>
                <a href="cerrar-sesion.php" class="logout-button" title="Cerrar sesión">
                    <i class="bi bi-box-arrow-right"></i><span>Salir</span>
                </a>
            </div>
        </header>

        <section class="dashboard-content rutas-content">
            <div class="page-heading">
                <div>
                    <h2>Gestión de Rutas</h2>
                    <p>Organiza las ubicaciones de recogida y asigna un bus a cada recorrido.</p>
                </div>
            </div>

            <?php if ($mensaje !== ''): ?>
                <div class="alert alert-<?= escaparRuta($tipoMensaje) ?> alert-dismissible fade show" role="alert">
                    <?= escaparRuta($mensaje) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                </div>
            <?php endif; ?>

            <?php if ($errorCarga !== ''): ?>
                <div class="alert alert-danger" role="alert"><?= escaparRuta($errorCarga) ?></div>
            <?php endif; ?>

            <div class="rutas-workspace">
                <div class="rutas-map-column">
                    <section class="rutas-map-panel">
                        <div class="rutas-map-heading">
                            <div>
                                <h5><i class="bi bi-map"></i> Mapa del recorrido</h5>
                                <p id="mapaRutaSubtitulo">Selecciona una ruta o crea una nueva para configurar sus paradas.</p>
                            </div>
                            <span class="map-legend"><i></i> Parada de la ruta</span>
                        </div>
                        <div id="mapaRuta"></div>
                    </section>

                    <section class="buses-panel">
                        <div class="buses-panel-heading">
                            <div>
                                <h5><i class="bi bi-bus-front"></i> Busitos activos</h5>
                                <p>Selecciona el bus que realizará este recorrido.</p>
                            </div>
                            <span id="resumenCapacidad" class="capacity-summary">Selecciona una ruta</span>
                        </div>
                        <div id="listaBuses" class="buses-strip"></div>
                    </section>
                </div>

                <aside class="rutas-sidebar">
                    <section class="rutas-list-panel">
                        <div class="rutas-list-heading">
                            <div>
                                <h5>Rutas</h5>
                                <p>Elige una ruta para editarla.</p>
                            </div>
                            <button
                                type="button"
                                id="crearRuta"
                                class="btn btn-primary btn-add-route"
                                aria-label="Crear ruta"
                                title="Crear ruta"
                            >
                                <i class="bi bi-plus-lg"></i>
                            </button>
                        </div>
                        <div id="listaRutas" class="rutas-list"></div>
                        <div id="rutasVacias" class="routes-empty d-none">
                            <i class="bi bi-signpost-2"></i>
                            <span>Aún no hay rutas. Usa + para crear una.</span>
                        </div>
                    </section>

                    <section id="editorRuta" class="route-editor d-none">
                        <div class="route-editor-heading">
                            <div>
                                <h5 id="tituloEditorRuta">Configurar ruta</h5>
                                <p>Arrastra las ubicaciones para armar el recorrido.</p>
                            </div>
                            <button type="button" id="cerrarEditorRuta" class="btn-close" aria-label="Cerrar editor"></button>
                        </div>

                        <label for="nombreRuta" class="route-name-label">Nombre de la ruta</label>
                        <input type="text" id="nombreRuta" class="form-control" maxlength="100">

                        <div class="route-stops-heading">
                            <span><i class="bi bi-signpost"></i> Paradas de la ruta</span>
                            <span id="contadorParadas" class="stop-count">0</span>
                        </div>
                        <div id="listaParadasRuta" class="location-list route-dropzone" data-target="route"></div>
                        <div id="vacioRuta" class="drop-hint">
                            <i class="bi bi-arrow-down-up"></i>
                            Arrastra aquí las ubicaciones que quieres agregar.
                        </div>

                        <div class="locations-heading">
                            <div>
                                <span><i class="bi bi-geo-alt"></i> Ubicaciones</span>
                                <small id="contadorUbicaciones">0 disponibles</small>
                            </div>
                            <button type="button" id="toggleFiltros" class="btn btn-light btn-filter" aria-label="Filtrar ubicaciones">
                                <i class="bi bi-funnel"></i>
                            </button>
                        </div>
                        <div id="filtrosUbicaciones" class="location-filter d-none">
                            <i class="bi bi-search"></i>
                            <input type="search" id="buscarUbicacion" class="form-control"
                                placeholder="Filtrar por nombre o dirección...">
                        </div>
                        <div id="listaUbicaciones" class="location-list locations-dropzone" data-target="available"></div>
                        <div id="vacioUbicaciones" class="drop-hint">
                            Todas las ubicaciones están en esta ruta.
                        </div>

                        <div id="mensajeCapacidad" class="capacity-warning d-none" role="status"></div>
                        <form id="formGuardarRuta" method="POST" action="rutas.php">
                            <input type="hidden" name="accion" value="guardar">
                            <input type="hidden" name="id_ruta" id="inputIdRuta">
                            <input type="hidden" name="nombre" id="inputNombreRuta">
                            <input type="hidden" name="id_bus" id="inputIdBus">
                            <input type="hidden" name="ids_paradas" id="inputIdsParadas">
                            <button type="submit" id="guardarRuta" class="btn btn-primary btn-save-route" disabled>
                                <i class="bi bi-check2-circle"></i> Guardar ruta
                            </button>
                        </form>
                    </section>
                </aside>
            </div>
        </section>
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script>
    const rutasIniciales = <?= json_encode(
        $datosRutas['rutas'],
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP |
        JSON_HEX_APOS | JSON_HEX_QUOT
    ) ?>;
    const ubicaciones = <?= json_encode(
        $datosRutas['paradas'],
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP |
        JSON_HEX_APOS | JSON_HEX_QUOT
    ) ?>;
    const busesActivos = <?= json_encode(
        $datosRutas['buses'],
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP |
        JSON_HEX_APOS | JSON_HEX_QUOT
    ) ?>;

    const rutas = rutasIniciales.map((ruta) => ({
        ...ruta,
        draft: false,
        busId: ruta.id_bus || '',
        stopIds: (ruta.paradas || []).map((parada) => String(parada.id_parada)),
        name: ruta.nombre
    }));

    let rutaSeleccionada = null;
    let draggedStopId = null;
    let mapaLeaflet = null;
    let capaRuta = null;

    const listaRutas = document.getElementById('listaRutas');
    const listaBuses = document.getElementById('listaBuses');
    const editorRuta = document.getElementById('editorRuta');
    const listaParadasRuta = document.getElementById('listaParadasRuta');
    const listaUbicaciones = document.getElementById('listaUbicaciones');
    const btnGuardarRuta = document.getElementById('guardarRuta');
    const mapaSubtitulo = document.getElementById('mapaRutaSubtitulo');

    function htmlSeguro(valor) {
        return String(valor ?? '').replace(/[&<>"']/g, (caracter) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
        }[caracter]));
    }

    function obtenerUbicacion(id) {
        return ubicaciones.find((ubicacion) => String(ubicacion.id_parada) === String(id));
    }

    function rutaDeUbicacion(ubicacion) {
        return rutas.find((ruta) => String(ruta.id_ruta || '') === String(ubicacion.id_ruta || ''));
    }

    function cantidadEstudiantesRuta() {
        if (!rutaSeleccionada) return 0;
        const estudiantes = new Set();
        rutaSeleccionada.stopIds.forEach((id) => {
            const ubicacion = obtenerUbicacion(id);
            (ubicacion?.ids_estudiantes || []).forEach((idEstudiante) => estudiantes.add(idEstudiante));
        });
        return estudiantes.size;
    }

    function renderRutas() {
        listaRutas.replaceChildren();
        rutas.forEach((ruta) => {
            const fila = document.createElement('div');
            fila.className = 'route-item-row';
            const item = document.createElement('button');
            item.type = 'button';
            item.className = `route-item${ruta === rutaSeleccionada ? ' selected' : ''}`;
            item.setAttribute('aria-pressed', ruta === rutaSeleccionada ? 'true' : 'false');
            const bus = busesActivos.find((actual) => String(actual.id_bus) === String(ruta.busId));
            const total = ruta.stopIds.reduce((suma, id) => suma + (Number(obtenerUbicacion(id)?.cantidad_estudiantes) || 0), 0);
            item.innerHTML = `
                <span class="route-item-icon"><i class="bi bi-signpost-2"></i></span>
                <span class="route-item-copy">
                    <strong>${htmlSeguro(ruta.name)}</strong>
                    <small>${ruta.stopIds.length} paradas · ${htmlSeguro(bus?.placa || 'Sin bus')}</small>
                </span>
                <i class="bi bi-chevron-right route-chevron"></i>`;
            item.addEventListener('click', () => seleccionarRuta(ruta));
            item.title = `${total} estudiante(s)`;
            fila.append(item);

            if (!ruta.draft) {
                const formularioEliminar = document.createElement('form');
                formularioEliminar.method = 'POST';
                formularioEliminar.action = 'rutas.php';
                formularioEliminar.className = 'route-delete-form';
                formularioEliminar.addEventListener('submit', (evento) => {
                    if (!window.confirm(`¿Eliminar la ruta "${ruta.name}"? Sus paradas quedarán disponibles.`)) {
                        evento.preventDefault();
                    }
                });
                formularioEliminar.innerHTML = `
                    <input type="hidden" name="accion" value="eliminar">
                    <input type="hidden" name="id_ruta" value="${htmlSeguro(ruta.id_ruta)}">
                    <button type="submit" class="route-delete-button" aria-label="Eliminar ${htmlSeguro(ruta.name)}" title="Eliminar ruta">
                        <i class="bi bi-trash"></i>
                    </button>`;
                fila.append(formularioEliminar);
            }
            listaRutas.append(fila);
        });
        document.getElementById('rutasVacias').classList.toggle('d-none', rutas.length > 0);
    }

    function seleccionarRuta(ruta) {
        rutaSeleccionada = ruta;
        editorRuta.classList.remove('d-none');
        document.getElementById('tituloEditorRuta').textContent =
            ruta.draft ? 'Nueva ruta' : 'Editar ruta';
        document.getElementById('nombreRuta').value = ruta.name;
        mapaSubtitulo.textContent = `Configurando ${ruta.name}`;
        renderRutas();
        renderEditor();
        window.setTimeout(() => mapaLeaflet?.invalidateSize(), 100);
    }

    function crearItemUbicacion(ubicacion, enRuta, indice) {
        const item = document.createElement('div');
        item.className = `location-item${enRuta ? ' in-route' : ''}`;
        item.draggable = true;
        item.dataset.stopId = String(ubicacion.id_parada);
        item.dataset.targetIndex = String(indice);
        item.innerHTML = `
            ${enRuta ? `<span class="location-order">${indice + 1}</span>` : '<i class="bi bi-grip-vertical drag-grip"></i>'}
            <span class="location-copy">
                <strong>${htmlSeguro(ubicacion.nombre)}</strong>
                <small>${htmlSeguro(ubicacion.direccion || 'Sin dirección')}</small>
                ${!enRuta && ubicacion.id_ruta ? `<em>Actualmente en ${htmlSeguro(rutaDeUbicacion(ubicacion)?.nombre || 'otra ruta')}</em>` : ''}
            </span>
            <span class="location-students"><i class="bi bi-people"></i>${Number(ubicacion.cantidad_estudiantes) || 0}</span>`;

        item.addEventListener('dragstart', (evento) => {
            draggedStopId = item.dataset.stopId;
            evento.dataTransfer.setData('text/plain', draggedStopId);
            evento.dataTransfer.effectAllowed = 'move';
            item.classList.add('dragging');
        });
        item.addEventListener('dragend', () => item.classList.remove('dragging'));
        item.addEventListener('dragover', (evento) => evento.preventDefault());
        item.addEventListener('drop', (evento) => {
            evento.preventDefault();
            evento.stopPropagation();
            const id = evento.dataTransfer.getData('text/plain') || draggedStopId;
            moverUbicacion(id, item.dataset.targetIndex, enRuta);
        });
        return item;
    }

    function renderEditor() {
        if (!rutaSeleccionada) return;
        listaParadasRuta.replaceChildren();
        listaUbicaciones.replaceChildren();

        rutaSeleccionada.stopIds.forEach((id, indice) => {
            const ubicacion = obtenerUbicacion(id);
            if (ubicacion) listaParadasRuta.append(crearItemUbicacion(ubicacion, true, indice));
        });

        const filtro = document.getElementById('buscarUbicacion').value.trim().toLocaleLowerCase();
        const disponibles = ubicaciones.filter((ubicacion) => {
            if (rutaSeleccionada.stopIds.includes(String(ubicacion.id_parada))) return false;
            const texto = `${ubicacion.nombre || ''} ${ubicacion.direccion || ''}`.toLocaleLowerCase();
            return texto.includes(filtro);
        });

        disponibles.forEach((ubicacion, indice) => {
            listaUbicaciones.append(crearItemUbicacion(ubicacion, false, indice));
        });

        document.getElementById('contadorParadas').textContent = String(rutaSeleccionada.stopIds.length);
        document.getElementById('vacioRuta').classList.toggle('d-none', rutaSeleccionada.stopIds.length > 0);
        document.getElementById('contadorUbicaciones').textContent = `${disponibles.length} disponibles`;
        document.getElementById('vacioUbicaciones').classList.toggle('d-none', disponibles.length > 0);
        renderBuses();
        renderMapa();
        actualizarValidacion();
    }

    function moverUbicacion(id, indiceDestino, destinoRuta) {
        if (!rutaSeleccionada || !id) return;
        const stopId = String(id);
        const desde = rutaSeleccionada.stopIds.indexOf(stopId);
        if (destinoRuta && desde !== -1) {
            rutaSeleccionada.stopIds.splice(desde, 1);
        }

        if (destinoRuta) {
            const indice = Number(indiceDestino);
            if (indiceDestino !== '' && Number.isInteger(indice) && indice >= 0) {
                rutaSeleccionada.stopIds.splice(Math.min(indice, rutaSeleccionada.stopIds.length), 0, stopId);
            } else if (desde === -1) {
                rutaSeleccionada.stopIds.push(stopId);
            } else {
                rutaSeleccionada.stopIds.splice(desde, 0, stopId);
            }
        } else if (desde !== -1) {
            rutaSeleccionada.stopIds.splice(desde, 1);
        }

        renderRutas();
        renderEditor();
    }

    function configurarZonaDrop(zona, esRuta) {
        zona.addEventListener('dragover', (evento) => {
            evento.preventDefault();
            zona.classList.add('drop-active');
        });
        zona.addEventListener('dragleave', (evento) => {
            if (!zona.contains(evento.relatedTarget)) zona.classList.remove('drop-active');
        });
        zona.addEventListener('drop', (evento) => {
            evento.preventDefault();
            zona.classList.remove('drop-active');
            const id = evento.dataTransfer.getData('text/plain') || draggedStopId;
            if (!id) return;
            if (esRuta) {
                moverUbicacion(id, '', true);
            } else {
                moverUbicacion(id, '', false);
            }
        });
    }

    function renderBuses() {
        listaBuses.replaceChildren();
        busesActivos.forEach((bus) => {
            const propietario = rutas.find((ruta) =>
                ruta !== rutaSeleccionada && String(ruta.busId) === String(bus.id_bus)
            );
            const boton = document.createElement('button');
            boton.type = 'button';
            boton.className = `bus-card${rutaSeleccionada?.busId === String(bus.id_bus) ? ' selected' : ''}`;
            boton.disabled = !rutaSeleccionada || Boolean(propietario);
            boton.innerHTML = `
                <i class="bi bi-bus-front-fill"></i>
                <strong>${htmlSeguro(bus.placa)}</strong>
                <small>${Number(bus.capacidad)} estudiantes</small>
                ${propietario ? `<small class="bus-unavailable">Asignado a ${htmlSeguro(propietario.name)}</small>` : ''}`;
            boton.addEventListener('click', () => {
                rutaSeleccionada.busId = String(bus.id_bus);
                renderBuses();
                actualizarValidacion();
                renderRutas();
            });
            listaBuses.append(boton);
        });

        const bus = busesActivos.find((actual) => String(actual.id_bus) === String(rutaSeleccionada?.busId || ''));
        const estudiantes = cantidadEstudiantesRuta();
        const resumen = document.getElementById('resumenCapacidad');
        if (!rutaSeleccionada) {
            resumen.textContent = 'Selecciona una ruta';
        } else if (!bus) {
            resumen.textContent = `${estudiantes} estudiante(s) · Falta asignar bus`;
        } else {
            resumen.textContent = `${estudiantes} / ${Number(bus.capacidad)} estudiantes`;
            resumen.classList.toggle('capacity-over', estudiantes > Number(bus.capacidad));
        }
        if (!rutaSeleccionada) resumen.classList.remove('capacity-over');
    }

    function renderMapa() {
        if (!mapaLeaflet || !capaRuta) return;
        capaRuta.clearLayers();
        const seleccionadas = new Set(rutaSeleccionada?.stopIds || []);
        const puntosRuta = [];

        ubicaciones.forEach((ubicacion) => {
            if (!Number.isFinite(Number(ubicacion.latitud)) || !Number.isFinite(Number(ubicacion.longitud))) return;
            const estaEnRuta = seleccionadas.has(String(ubicacion.id_parada));
            const punto = [Number(ubicacion.latitud), Number(ubicacion.longitud)];
            const indice = rutaSeleccionada?.stopIds.indexOf(String(ubicacion.id_parada)) ?? -1;
            const icono = L.divIcon({
                className: 'route-map-icon',
                html: `<span class="map-stop-dot${estaEnRuta ? ' selected' : ''}">${estaEnRuta ? indice + 1 : ''}</span>`,
                iconSize: [32, 32],
                iconAnchor: [16, 16]
            });
            L.marker(punto, {icon: icono})
                .bindPopup(`<strong>${htmlSeguro(ubicacion.nombre)}</strong><br>${htmlSeguro(ubicacion.direccion || 'Sin dirección')}<br>${Number(ubicacion.cantidad_estudiantes) || 0} estudiante(s)`)
                .addTo(capaRuta);
        });

        (rutaSeleccionada?.stopIds || []).forEach((id) => {
            const ubicacion = obtenerUbicacion(id);
            if (
                ubicacion &&
                Number.isFinite(Number(ubicacion.latitud)) &&
                Number.isFinite(Number(ubicacion.longitud))
            ) {
                puntosRuta.push([Number(ubicacion.latitud), Number(ubicacion.longitud)]);
            }
        });

        if (puntosRuta.length > 1) {
            L.polyline(puntosRuta, {color: '#2459a9', weight: 5, opacity: 0.8}).addTo(capaRuta);
        }
        if (puntosRuta.length > 1) {
            mapaLeaflet.fitBounds(puntosRuta, {padding: [35, 35]});
        } else if (puntosRuta.length === 1) {
            mapaLeaflet.setView(puntosRuta[0], 14);
        } else {
            const puntoInicial = ubicaciones.find((ubicacion) =>
                Number.isFinite(Number(ubicacion.latitud)) && Number.isFinite(Number(ubicacion.longitud))
            );
            if (puntoInicial) mapaLeaflet.setView([Number(puntoInicial.latitud), Number(puntoInicial.longitud)], 12);
        }
    }

    function actualizarValidacion() {
        if (!rutaSeleccionada) return;
        const nombre = document.getElementById('nombreRuta').value.trim();
        rutaSeleccionada.name = nombre || 'Ruta sin nombre';
        const bus = busesActivos.find((actual) => String(actual.id_bus) === String(rutaSeleccionada.busId || ''));
        const estudiantes = cantidadEstudiantesRuta();
        const mensaje = document.getElementById('mensajeCapacidad');
        let error = '';

        if (!bus) {
            error = 'Asigna un bus activo para poder guardar la ruta.';
        } else if (estudiantes > Number(bus.capacidad)) {
            error = `La ruta tiene ${estudiantes} estudiantes y el bus admite ${Number(bus.capacidad)}.`;
        } else if (rutaSeleccionada.stopIds.length === 0) {
            error = 'Agrega al menos una ubicación para guardar la ruta.';
        } else if (!nombre) {
            error = 'Escribe un nombre para la ruta.';
        }

        const excede = Boolean(bus && estudiantes > Number(bus.capacidad));
        mensaje.textContent = error;
        mensaje.classList.toggle('d-none', !error);
        mensaje.classList.toggle('capacity-warning-over', excede);
        btnGuardarRuta.disabled = Boolean(error);
        renderRutas();
        renderBuses();
    }

    document.getElementById('crearRuta').addEventListener('click', () => {
        const numero = rutas.length + 1;
        const nuevaRuta = {
            id_ruta: '',
            name: `Ruta ${numero}`,
            busId: '',
            stopIds: [],
            draft: true,
            paradas: []
        };
        rutas.push(nuevaRuta);
        seleccionarRuta(nuevaRuta);
        document.getElementById('nombreRuta').focus();
    });

    document.getElementById('cerrarEditorRuta').addEventListener('click', () => {
        if (rutaSeleccionada?.draft) {
            rutas.splice(rutas.indexOf(rutaSeleccionada), 1);
        }
        rutaSeleccionada = null;
        editorRuta.classList.add('d-none');
        mapaSubtitulo.textContent = 'Selecciona una ruta o crea una nueva para configurar sus paradas.';
        renderRutas();
        renderBuses();
        renderMapa();
    });

    document.getElementById('nombreRuta').addEventListener('input', () => {
        actualizarValidacion();
        mapaSubtitulo.textContent = `Configurando ${document.getElementById('nombreRuta').value.trim() || 'ruta'}`;
    });
    document.getElementById('buscarUbicacion').addEventListener('input', renderEditor);
    document.getElementById('toggleFiltros').addEventListener('click', () => {
        document.getElementById('filtrosUbicaciones').classList.toggle('d-none');
        if (!document.getElementById('filtrosUbicaciones').classList.contains('d-none')) {
            document.getElementById('buscarUbicacion').focus();
        } else {
            document.getElementById('buscarUbicacion').value = '';
            renderEditor();
        }
    });

    document.getElementById('formGuardarRuta').addEventListener('submit', (evento) => {
        if (!rutaSeleccionada || btnGuardarRuta.disabled) {
            evento.preventDefault();
            return;
        }
        document.getElementById('inputIdRuta').value = rutaSeleccionada.id_ruta || '';
        document.getElementById('inputNombreRuta').value = document.getElementById('nombreRuta').value.trim();
        document.getElementById('inputIdBus').value = rutaSeleccionada.busId;
        document.getElementById('inputIdsParadas').value = JSON.stringify(rutaSeleccionada.stopIds);
    });

    configurarZonaDrop(listaParadasRuta, true);
    configurarZonaDrop(listaUbicaciones, false);

    if (typeof L !== 'undefined') {
        mapaLeaflet = L.map('mapaRuta').setView([8.98, -79.52], 10);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors',
            maxZoom: 19
        }).addTo(mapaLeaflet);
        capaRuta = L.layerGroup().addTo(mapaLeaflet);
        renderMapa();
    }

    renderRutas();
    renderBuses();
    if (rutas.length > 0) seleccionarRuta(rutas[0]);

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
