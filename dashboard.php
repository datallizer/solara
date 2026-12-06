<?php
$ubicacion_pagina = 'Dashboard';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/dashboard_helper.php';

$codigoUsuario = (string)($_SESSION['codigo'] ?? '');
$rolUsuario    = (int)($_SESSION['rol'] ?? 0);
$esAdminOGerencia = in_array($rolUsuario, [1, 2], true);

// Deep-link desde notificaciones (?proyecto_id= / ?internas_id= / ?focus_id= / ?filter=)
$deepLink = null;
if (isset($_GET['proyecto_id'])) {
    $deepLink = [
        'id'         => (int)$_GET['proyecto_id'],
        'etapa'      => 13,
        'openStages' => true,
        'mensaje'    => 'Actualiza la etapa a "Construcción del equipo"',
    ];
} elseif (isset($_GET['internas_id'])) {
    $deepLink = [
        'id'         => (int)$_GET['internas_id'],
        'etapa'      => 14,
        'openStages' => true,
        'mensaje'    => 'Actualiza la etapa a "Pruebas internas iniciales"',
    ];
} elseif (isset($_GET['focus_id'])) {
    $deepLink = [
        'id'         => (int)$_GET['focus_id'],
        'etapa'      => null,
        'openStages' => !empty($_GET['open_stages']),
        'mensaje'    => !empty($_GET['open_stages']) ? 'Selecciona la etapa actual de este proyecto' : '',
    ];
} elseif (isset($_GET['filter']) && in_array($_GET['filter'], ['todos', 'alertas', 'mios', 'construccion', 'vencidos'], true)) {
    $deepLink = [
        'filter' => (string)$_GET['filter'],
    ];
}

// Precarga inicial desde servidor (0 parpadeo al cargar la página)
$dashboardData = solara_obtener_proyectos_dashboard($con, $rolUsuario, $codigoUsuario);
$catalogoEtapas = solara_etapas_catalogo();

$initialPayload = [
    'ok'               => true,
    'timestamp'        => date('H:i:s'),
    'rol'              => $rolUsuario,
    'esAdminOGerencia' => $esAdminOGerencia,
    'catalogoEtapas'   => $catalogoEtapas,
    'resumen'          => $dashboardData['resumen'] ?? [],
    'proyectos'        => $dashboardData['proyectos'] ?? [],
];
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="css/styles.css">
    <link rel="stylesheet" href="css/dashboard.css?v=1">
    <link rel="shortcut icon" type="image/x-icon" href="images/ics.png" />
    <title>Dashboard | Solara</title>
</head>

<body class="sb-nav-fixed">
    <?php include 'sidenav.php'; ?>
    <?php include 'mensajes.php'; ?>

    <div id="layoutSidenav">
        <div id="layoutSidenav_content" class="sd-page">
            <div class="container-fluid px-3 px-md-4 pt-4">

                <!-- Encabezado y controles de actualización en vivo -->
                <div class="sd-header">
                    <div>
                        <h1 class="sd-title"><i class="bi bi-speedometer2 me-2 text-primary"></i>Dashboard de Proyectos</h1>
                        <p class="sd-subtitle">Seguimiento en tiempo real del avance, alertas y fechas de entrega de proyectos activos.</p>
                    </div>
                    <div class="sd-live-bar">
                        <span class="sd-live-pill" title="Sincronización automática cada 30 segundos">
                            <span class="sd-live-dot" id="sdLiveDot"></span>
                            <span id="sdLastUpdated">Actualizado <?= e($initialPayload['timestamp']); ?></span>
                        </span>
                        <div class="form-check form-switch mb-0 d-flex align-items-center gap-2 bg-white border rounded-pill px-3 py-1" style="font-size:0.8rem;">
                            <input class="form-check-input m-0" type="checkbox" role="switch" id="sdToggleAuto" checked>
                            <label class="form-check-label m-0 text-secondary fw-semibold" for="sdToggleAuto" style="margin-left:0 !important;">Auto 30s</label>
                        </div>
                        <button type="button" class="btn btn-sm btn-dark rounded-pill px-3" id="sdBtnRefresh">
                            <i class="bi bi-arrow-clockwise me-1"></i>Actualizar
                        </button>
                        <?php if (in_array($rolUsuario, [1, 2, 5, 9, 13], true)): ?>
                            <a href="proyectos.php" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                                <i class="bi bi-kanban me-1"></i>Proyectos
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Tarjetas KPI clickeables -->
                <div class="sd-kpi-grid">
                    <button type="button" class="sd-kpi active" data-filter="todos">
                        <div>
                            <div class="sd-kpi-label">Proyectos activos</div>
                            <div class="sd-kpi-value" id="sdKpiTotal"><?= (int)($initialPayload['resumen']['total'] ?? 0); ?></div>
                            <div class="sd-kpi-hint">Ver todos los proyectos</div>
                        </div>
                        <div class="sd-kpi-icon blue"><i class="bi bi-folder2-open"></i></div>
                    </button>

                    <button type="button" class="sd-kpi" data-filter="alertas">
                        <div>
                            <div class="sd-kpi-label">Requieren atención</div>
                            <div class="sd-kpi-value" id="sdKpiAlertas"><?= (int)($initialPayload['resumen']['con_alertas'] ?? 0); ?></div>
                            <div class="sd-kpi-hint">Etapa desactualizada o fecha</div>
                        </div>
                        <div class="sd-kpi-icon amber"><i class="bi bi-exclamation-triangle-fill"></i></div>
                    </button>

                    <button type="button" class="sd-kpi" data-filter="construccion">
                        <div>
                            <div class="sd-kpi-label">En construcción</div>
                            <div class="sd-kpi-value" id="sdKpiConstruccion"><?= (int)($initialPayload['resumen']['en_construccion'] ?? 0); ?></div>
                            <div class="sd-kpi-hint">Etapa 8/16 (Maquinados / Ensambles)</div>
                        </div>
                        <div class="sd-kpi-icon indigo"><i class="bi bi-tools"></i></div>
                    </button>

                    <button type="button" class="sd-kpi" data-filter="vencidos">
                        <div>
                            <div class="sd-kpi-label">Fecha crítica</div>
                            <div class="sd-kpi-value" id="sdKpiVencidos"><?= (int)(($initialPayload['resumen']['vencidos'] ?? 0) + ($initialPayload['resumen']['por_vencer'] ?? 0)); ?></div>
                            <div class="sd-kpi-hint" id="sdKpiVencidosHint">
                                <?= (int)($initialPayload['resumen']['vencidos'] ?? 0); ?> vencidos · <?= (int)($initialPayload['resumen']['por_vencer'] ?? 0); ?> por vencer
                            </div>
                        </div>
                        <div class="sd-kpi-icon red"><i class="bi bi-calendar-x-fill"></i></div>
                    </button>
                </div>

                <!-- Centro de acciones rápidas sugeridas (solo si hay alertas accionables para el usuario) -->
                <div class="sd-action-center" id="sdActionCenter" style="display:none;"></div>

                <!-- Barra de búsqueda, filtros rápidos, orden y modo de vista -->
                <div class="sd-toolbar">
                    <div class="sd-search-wrap">
                        <i class="bi bi-search"></i>
                        <input type="search" id="sdSearchInput" class="form-control form-control-sm" placeholder="Buscar por proyecto, cliente, etapa o encargado...">
                    </div>

                    <div class="sd-filter-pills">
                        <button type="button" class="sd-pill-btn active" data-filter="todos">
                            Todos <span class="sd-pill-count">0</span>
                        </button>
                        <button type="button" class="sd-pill-btn" data-filter="alertas">
                            <i class="bi bi-bell-fill text-warning"></i> Con alertas <span class="sd-pill-count">0</span>
                        </button>
                        <button type="button" class="sd-pill-btn" data-filter="mios" style="display:none;">
                            <i class="bi bi-person-check-fill text-primary"></i> Mis proyectos <span class="sd-pill-count">0</span>
                        </button>
                        <button type="button" class="sd-pill-btn" data-filter="construccion">
                            En construcción <span class="sd-pill-count">0</span>
                        </button>
                        <button type="button" class="sd-pill-btn" data-filter="vencidos">
                            Fecha crítica <span class="sd-pill-count">0</span>
                        </button>
                    </div>

                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <select id="sdSortSelect" class="form-select form-select-sm" style="width:auto;" aria-label="Ordenar proyectos">
                            <option value="prioridad">Orden: Prioridad</option>
                            <option value="alertas">Orden: Alertas primero</option>
                            <option value="tiempo">Orden: Menor tiempo restante</option>
                            <option value="avance">Orden: Mayor avance</option>
                        </select>

                        <div class="btn-group btn-group-sm" role="group" aria-label="Modo de vista">
                            <button type="button" class="btn btn-outline-secondary active" data-sd-view="detallada" title="Vista detallada">
                                <i class="bi bi-view-stacked"></i>
                            </button>
                            <button type="button" class="btn btn-outline-secondary" data-sd-view="compacta" title="Vista compacta en 2 columnas">
                                <i class="bi bi-grid-fill"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-2 px-1">
                    <span class="small text-muted fw-semibold" id="sdVisibleCount"></span>
                    <?php if (in_array($rolUsuario, [1, 2, 5, 9, 13], true)): ?>
                        <span class="small text-muted d-none d-md-inline">
                            <i class="bi bi-cursor-fill me-1"></i>Tip: haz clic en cualquier bloque de la barra de etapas para actualizarla al instante.
                        </span>
                    <?php endif; ?>
                </div>

                <!-- Contenedor dinámico de tarjetas de proyecto -->
                <div class="sd-projects-list" id="sdProjectsList"></div>

            </div>
        </div>
    </div>

    <!-- Modal 1: Selector visual interactivo de las 16 etapas -->
    <div class="modal fade sd-modal" id="sdModalEtapas" tabindex="-1" aria-labelledby="sdStageModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-dark text-white">
                    <div>
                        <h5 class="modal-title text-uppercase fw-bold mb-0" id="sdStageModalTitle">Actualizar etapa</h5>
                        <div class="small text-white-50" id="sdStageModalSubtitle"></div>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning py-2 px-3 small fw-semibold mb-3" id="sdStageModalBanner" style="display:none;"></div>

                    <div class="mb-3">
                        <div class="small fw-bold text-uppercase text-secondary mb-2">
                            <i class="bi bi-play-circle me-1"></i>Ejecución (Etapas 1 a 13)
                        </div>
                        <div class="sd-stepper-grid" id="sdStageGridEjecucion"></div>
                    </div>

                    <div>
                        <div class="small fw-bold text-uppercase text-secondary mb-2">
                            <i class="bi bi-patch-check me-1"></i>Validación y Entrega (Etapas 14 a 16)
                        </div>
                        <div class="sd-stepper-grid" id="sdStageGridValidacion"></div>
                    </div>
                </div>
                <div class="modal-footer bg-light d-flex justify-content-between">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-warning fw-semibold text-dark px-4" id="sdBtnSaveStage">
                        <i class="bi bi-check-lg me-1"></i>Guardar etapa
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal 2: Edición rápida del proyecto (Fechas, Prioridad, Etapa, Detalles) -->
    <div class="modal fade sd-modal" id="sdModalRapido" tabindex="-1" aria-labelledby="sdEditModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <form id="sdFormRapido">
                    <div class="modal-header bg-dark text-white">
                        <div>
                            <h5 class="modal-title text-uppercase fw-bold mb-0" id="sdEditModalTitle">Actualización rápida</h5>
                            <div class="small text-white-50" id="sdEditModalCliente"></div>
                        </div>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="sdEditId" value="">

                        <div class="row g-3">
                            <div class="col-md-8">
                                <label for="sdEditEtapa" class="form-label small fw-bold text-secondary">Etapa del proyecto</label>
                                <select class="form-select" id="sdEditEtapa" required>
                                    <optgroup label="Ejecución">
                                        <?php foreach ($catalogoEtapas as $val => $info): ?>
                                            <?php if ($val <= 18): ?>
                                                <option value="<?= (int)$val; ?>"><?= (int)$info['orden']; ?>. <?= e($info['nombre']); ?></option>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </optgroup>
                                    <optgroup label="Validación">
                                        <?php foreach ($catalogoEtapas as $val => $info): ?>
                                            <?php if ($val >= 19): ?>
                                                <option value="<?= (int)$val; ?>"><?= (int)$info['orden']; ?>. <?= e($info['nombre']); ?></option>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </optgroup>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label for="sdEditPrioridad" class="form-label small fw-bold text-secondary">Prioridad</label>
                                <select class="form-select" id="sdEditPrioridad" required>
                                    <?php for ($i = 1; $i <= 30; $i++): ?>
                                        <option value="<?= $i; ?>">Nivel <?= $i; ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label for="sdEditFechaInicio" class="form-label small fw-bold text-secondary">Fecha de inicio</label>
                                <input type="date" class="form-control" id="sdEditFechaInicio" required>
                            </div>

                            <div class="col-md-6">
                                <label for="sdEditFechaFin" class="form-label small fw-bold text-secondary">Fecha de finalización</label>
                                <input type="date" class="form-control" id="sdEditFechaFin" required>
                                <div class="d-flex gap-1 mt-1 flex-wrap">
                                    <span class="small text-muted me-1 align-self-center">Extender:</span>
                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" data-sd-add-days="7">+7 días</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" data-sd-add-days="15">+15 días</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" data-sd-add-days="30">+30 días</button>
                                </div>
                            </div>

                            <div class="col-12">
                                <label for="sdEditDetalles" class="form-label small fw-bold text-secondary">Detalles / Notas de seguimiento</label>
                                <textarea class="form-control" id="sdEditDetalles" rows="3" maxlength="2000" placeholder="Notas importantes, bloqueos o comentarios de avance..."></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light d-flex justify-content-between flex-wrap gap-2">
                        <div class="d-flex gap-2 flex-wrap">
                            <a href="#" id="sdEditFullLink" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-box-arrow-up-right me-1"></i>Formulario completo
                            </a>
                            <button type="button" class="btn btn-sm btn-outline-danger" id="sdBtnArchivar" style="display:none;">
                                <i class="bi bi-archive me-1"></i>Archivar proyecto
                            </button>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" class="btn btn-primary fw-semibold px-4" id="sdBtnSaveRapido">
                                <i class="bi bi-save me-1"></i>Guardar cambios
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js" integrity="sha384-WyOxWvTyr1QaMPfiPJSv76iReVthorl5uWlFtZPyK0IEB0hGzo9y5Bp9mYanr8Bu" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <?php include 'includes/alerts.php'; ?>
    <script>
        window.SOLARA_DASHBOARD_INIT = <?= json_encode($initialPayload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
        window.SOLARA_DASHBOARD_DEEPLINK = <?= json_encode($deepLink, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
    </script>
    <script src="js/dashboard.js?v=1"></script>
</body>

</html>
