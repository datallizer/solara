<?php
require_once __DIR__ . '/dbcon.php';
?>

<link rel="stylesheet" href="css/sidenav.css">
<link rel="stylesheet" href="css/notificaciones.css?v=1">

<body class="sb-nav-fixed">
    <nav class="sb-topnav navbar navbar-expand navbar-dark bg-dark" style="min-height: 80px;">
        <a class="navbar-brand" href="dashboard.php"><img style="width: 200px;margin-left:15px;" src="images/logolateral.png" alt=""></a>
        <button class="btn btn-link btn-sm order-1 order-lg-0 me-4 me-lg-0" id="sidebarToggle" href="#!"><i class="bi bi-list fs-4"></i></button>
        <ul class="navbar-nav ms-auto ms-md-12 me-3 me-lg-12 align-items-center">
            <!-- Centro de Notificaciones Inteligente (carga dinámica vía AJAX) -->
            <li class="nav-item dropdown m-1">
                <a class="nav-link sn-bell-btn" id="snBellBtn" href="#" role="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Centro de notificaciones">
                    <i class="bi bi-bell-fill"></i>
                    <span class="sn-badge" id="snBellBadge" style="display:none;">0</span>
                </a>

                <div class="dropdown-menu dropdown-menu-end sn-dropdown" id="snDropdownPanel" aria-labelledby="snBellBtn">
                    <div class="sn-header">
                        <div>
                            <h6 class="sn-header-title">
                                <i class="bi bi-bell-fill text-warning"></i>
                                Centro de notificaciones
                            </h6>
                            <div class="sn-header-sub" id="snHeaderSub">Sincronizando...</div>
                        </div>
                        <div class="sn-header-actions">
                            <button type="button" class="sn-icon-btn" id="snMarkAllBtn" title="Marcar visibles como vistas en esta sesión" style="display:none;">
                                <i class="bi bi-check2-all"></i> Vistas
                            </button>
                            <button type="button" class="sn-icon-btn" id="snRefreshBtn" title="Actualizar ahora">
                                <i class="bi bi-arrow-clockwise"></i>
                            </button>
                        </div>
                    </div>

                    <div class="sn-inline-feedback" id="snInlineFeedback"></div>

                    <div class="sn-controls">
                        <div id="snSearchWrap" style="display:none;">
                            <input type="search" id="snSearchInput" class="sn-search-input" placeholder="Filtrar alertas por proyecto, persona o tipo...">
                        </div>
                        <div class="sn-tabs" id="snTabs"></div>
                    </div>

                    <div class="sn-list" id="snList">
                        <div class="sn-empty">
                            <i class="bi bi-arrow-repeat sn-spin fs-4 d-block mb-2"></i>
                            Cargando notificaciones...
                        </div>
                    </div>

                    <div class="sn-footer">
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-secondary" id="snToggleHiddenBtn" style="display:none;font-size:0.75rem;"></button>
                        <a href="dashboard.php" class="ms-auto">Ir al Dashboard <i class="bi bi-arrow-right-short"></i></a>
                    </div>
                </div>
            </li>

            <li class="m-1">
                <a style="color:#000;padding:3px 7px;border-radius:5px;" class="nav-link btn-warning" href="logout.php" role="button">
                    <i class="bi bi-box-arrow-right"></i> Salir
                </a>
            </li>
        </ul>
    </nav>
    <div id="layoutSidenav">
        <div id="layoutSidenav_nav">
            <nav class="sb-sidenav accordion sb-sidenav-dark" id="sidenavAccordion">
                <div class="sb-sidenav-menu">
                    <?php
                    $paginaActual = strtolower(basename($_SERVER['PHP_SELF'] ?? ''));

                    // Mapa de páginas (incluyendo vistas de edición/detalle/finalizados) -> [módulo, acordeón]
                    $mapaSidenav = [
                        'dashboard.php'                      => ['inicio', null],

                        'usuarios.php'                       => ['usuarios', 'rrhh'],
                        'editarusuario.php'                  => ['usuarios', 'rrhh'],
                        'asistencia.php'                     => ['asistencia', 'rrhh'],
                        'asistenciageneral.php'              => ['asistencia', 'rrhh'],
                        'asistenciapersonal.php'             => ['asistencia', 'rrhh'],
                        'solicitudesrechazadasasistencia.php'=> ['asistencia', 'rrhh'],
                        'nomina.php'                         => ['nomina', 'rrhh'],
                        'nominapersonal.php'                 => ['nomina', 'rrhh'],
                        'editarnomina.php'                   => ['nomina', 'rrhh'],
                        'sesiones.php'                       => ['sesiones', 'rrhh'],
                        'movimientos.php'                    => ['movimientos', 'rrhh'],
                        'permisos.php'                       => ['permisos', 'rrhh'],
                        'historialpermisos.php'              => ['permisos', 'rrhh'],
                        'permisosrechazados.php'             => ['permisos', 'rrhh'],

                        'anteproyectos.php'                  => ['anteproyectos', 'proyectos'],
                        'anteproyectosfinalizados.php'       => ['anteproyectos', 'proyectos'],
                        'proyectos.php'                      => ['proyectos', 'proyectos'],
                        'proyectosfinalizados.php'           => ['proyectos', 'proyectos'],
                        'editarproyecto.php'                 => ['proyectos', 'proyectos'],
                        'encargadoproyecto.php'              => ['proyectos', 'proyectos'],
                        'ingenieria.php'                     => ['ingenieria', 'proyectos'],
                        'ingenieriafinalizados.php'          => ['ingenieria', 'proyectos'],
                        'editaringenieria.php'               => ['ingenieria', 'proyectos'],

                        'maquinados.php'                     => ['maquinados', 'procesos'],
                        'maquinadosfinalizados.php'          => ['maquinados', 'procesos'],
                        'editarmaquinado.php'                => ['maquinados', 'procesos'],
                        'carga-multiple-planos.php'          => ['maquinados', 'procesos'],
                        'inicioactividades.php'              => ['maquinados', 'procesos'],
                        'verplano.php'                       => ['maquinados', 'procesos'],
                        'imprimirplano.php'                  => ['maquinados', 'procesos'],
                        'ensamble.php'                       => ['ensamble', 'procesos'],
                        'ensamblesfinalizados.php'           => ['ensamble', 'procesos'],
                        'editardiagrama.php'                 => ['ensamble', 'procesos'],
                        'inicioactividadesensamble.php'      => ['ensamble', 'procesos'],
                        'verdiagrama.php'                    => ['ensamble', 'procesos'],
                        'bom.php'                            => ['bom', 'procesos'],
                        'estadisticas.php'                   => ['estadisticas', 'procesos'],
                        'estadisticacontrol.php'             => ['estadisticas', 'procesos'],
                        'estadisticaensamble.php'            => ['estadisticas', 'procesos'],
                        'estadisticaoperadores.php'          => ['estadisticas', 'procesos'],
                        'estadisticaplano.php'               => ['estadisticas', 'procesos'],
                        'estadisticasplano.php'              => ['estadisticas', 'procesos'],

                        'inventario.php'                     => ['inventario', 'almacen'],
                        'editarinventario.php'               => ['inventario', 'almacen'],
                        'reorden.php'                        => ['reorden', 'almacen'],
                        'editarreorden.php'                  => ['reorden', 'almacen'],
                        'quotes.php'                         => ['quotes', 'almacen'],
                        'editarquote.php'                    => ['quotes', 'almacen'],
                        'vercotizacion.php'                  => ['quotes', 'almacen'],
                        'compras.php'                        => ['compras', 'almacen'],
                        'comprasfinalizadas.php'             => ['compras', 'almacen'],
                        'vercompra.php'                      => ['compras', 'almacen'],

                        'motivos.php'                        => ['motivos', null],
                        'editarmotivo.php'                   => ['motivos', null],
                        'editarmotivoensamble.php'           => ['motivos', null],
                        'editarmotivoinicio.php'             => ['motivos', null],
                        'actividades.php'                    => ['actividades', null],
                        'editaractividadcontrol.php'         => ['actividades', null],
                        'editaractividadmecanica.php'        => ['actividades', null],
                        'configuraciones.php'                => ['configuraciones', null],
                        'soporte.php'                        => ['soporte', null],
                    ];

                    $moduloActivo   = $mapaSidenav[$paginaActual][0] ?? '';
                    $acordeonActivo = $mapaSidenav[$paginaActual][1] ?? null;

                    $navCls = function (string $mod) use ($moduloActivo): string {
                        return $moduloActivo === $mod ? 'nav-link active' : 'nav-link';
                    };
                    $accBtnCls = function (string $acc) use ($acordeonActivo): string {
                        return $acordeonActivo === $acc ? 'nav-link sb-parent-active' : 'nav-link collapsed';
                    };
                    $accExpanded = function (string $acc) use ($acordeonActivo): string {
                        return $acordeonActivo === $acc ? 'true' : 'false';
                    };
                    $accPanelCls = function (string $acc) use ($acordeonActivo): string {
                        return $acordeonActivo === $acc ? 'collapse show' : 'collapse';
                    };
                    ?>
                    <div class="nav">
                        <div class="sb-sidenav-menu-heading">Principal</div>
                        <a class="<?= $navCls('inicio'); ?>" href="dashboard.php">
                            <div class="sb-nav-link-icon"><i class="bi bi-speedometer2"></i></div>
                            Inicio
                        </a>
                        <div class="sb-sidenav-menu-heading">Modulos</div>
                        <a class="<?= $accBtnCls('rrhh'); ?>" href="#" data-bs-toggle="collapse" data-bs-target="#collapsePagesFour" aria-expanded="<?= $accExpanded('rrhh'); ?>" aria-controls="collapsePagesFour">
                            <div class="sb-nav-link-icon"><i class="bi bi-person-arms-up"></i></div>
                            RRHH
                            <div class="sb-sidenav-collapse-arrow"><i class="bi bi-chevron-down"></i></div>
                        </a>
                        <div class="<?= $accPanelCls('rrhh'); ?>" id="collapsePagesFour" aria-labelledby="headingTwo" data-bs-parent="#sidenavAccordion">
                            <nav class="sb-sidenav-menu-nested nav accordion" id="sidenavAccordionRRHH">
                                <?php
                                if (isset($_SESSION['rol']) && in_array($_SESSION['rol'], [1, 2])) {
                                    echo '<a class="' . $navCls('usuarios') . '" href="usuarios.php">Usuarios</a>';
                                }
                                if (isset($_SESSION['rol']) && in_array($_SESSION['rol'], [1, 2, 10])) {
                                    echo '<a class="' . $navCls('asistencia') . '" href="asistencia.php">Asistencia</a>';
                                    echo '<a class="' . $navCls('nomina') . '" href="nomina.php">Nómina</a>';
                                    echo '<a class="' . $navCls('sesiones') . '" href="sesiones.php">Sesiones</a>';
                                    echo '<a class="' . $navCls('movimientos') . '" href="movimientos.php">Movimientos</a>';
                                    echo '<a class="' . $navCls('permisos') . '" href="permisos.php">Permisos</a>';
                                } else if (isset($_SESSION['rol']) && in_array($_SESSION['rol'], [3, 4, 5, 6, 7, 8, 9, 13])) {
                                    echo '<a class="' . $navCls('asistencia') . '" href="asistenciapersonal.php?id=' . e($_SESSION['codigo']) . '">Asistencia</a>';
                                    echo '<a class="' . $navCls('movimientos') . '" href="dashboard.php">Movimientos</a>';
                                    echo '<a class="' . $navCls('permisos') . '" href="permisos.php">Permisos</a>';
                                }
                                ?>
                            </nav>
                        </div>

                        <?php
                        if (isset($_SESSION['rol']) && in_array($_SESSION['rol'], [1, 2, 3, 5, 9, 13])) {
                            echo '<a class="' . $accBtnCls('proyectos') . '" href="#" data-bs-toggle="collapse" data-bs-target="#collapseProjects" aria-expanded="' . $accExpanded('proyectos') . '" aria-controls="collapseProjects">
                            <div class="sb-nav-link-icon"><i class="bi bi-shield-fill-check"></i></div>
                            Proyectos
                            <div class="sb-sidenav-collapse-arrow"><i class="bi bi-chevron-down"></i></div>
                        </a>';
                        }
                        ?>
                        <div class="<?= $accPanelCls('proyectos'); ?>" id="collapseProjects" aria-labelledby="headingOne" data-bs-parent="#sidenavAccordion">
                            <nav class="sb-sidenav-menu-nested nav">
                                <?php
                                if (isset($_SESSION['rol']) && in_array($_SESSION['rol'], [1, 2, 5, 9, 13])) {
                                    echo '<a class="' . $navCls('anteproyectos') . '" href="anteproyectos.php">Anteproyectos</a>';
                                    echo '<a class="' . $navCls('proyectos') . '" href="proyectos.php">Proyectos</a>';
                                    echo '<a class="' . $navCls('ingenieria') . '" href="ingenieria.php">Ingeniería</a>';
                                }
                                ?>
                            </nav>
                        </div>

                        <?php
                        if (isset($_SESSION['rol']) && in_array($_SESSION['rol'], [1, 2, 3, 4, 5, 8, 9, 13])) {
                            echo '<a class="' . $accBtnCls('procesos') . '" href="#" data-bs-toggle="collapse" data-bs-target="#collapseLayouts" aria-expanded="' . $accExpanded('procesos') . '" aria-controls="collapseLayouts">
                            <div class="sb-nav-link-icon"><i class="bi bi-shield-fill-check"></i></div>
                            Procesos
                            <div class="sb-sidenav-collapse-arrow"><i class="bi bi-chevron-down"></i></div>
                        </a>';
                        }
                        ?>
                        <div class="<?= $accPanelCls('procesos'); ?>" id="collapseLayouts" aria-labelledby="headingOne" data-bs-parent="#sidenavAccordion">
                            <nav class="sb-sidenav-menu-nested nav">
                                <?php
                                if (isset($_SESSION['rol']) && in_array($_SESSION['rol'], [1, 2, 8, 5, 9, 13])) {
                                    echo '<a class="' . $navCls('maquinados') . '" href="maquinados.php">Maquinados</a>';
                                }
                                if (isset($_SESSION['rol']) && in_array($_SESSION['rol'], [1, 2, 4, 5, 9, 13])) {
                                    echo '<a class="' . $navCls('ensamble') . '" href="ensamble.php">Ensamble</a>';
                                }
                                if (isset($_SESSION['rol']) && in_array($_SESSION['rol'], [1, 2, 5, 9, 13])) {
                                    echo '<a class="' . $navCls('bom') . '" href="bom.php">BOM</a>';
                                }
                                if (isset($_SESSION['rol']) && in_array($_SESSION['rol'], [1, 2, 5, 9, 10, 13])) {
                                    echo '<a class="' . $navCls('estadisticas') . '" href="estadisticas.php">Estadisticas</a>';
                                }
                                ?>
                            </nav>
                        </div>

                        <a class="<?= $accBtnCls('almacen'); ?>" href="#" data-bs-toggle="collapse" data-bs-target="#collapsePages" aria-expanded="<?= $accExpanded('almacen'); ?>" aria-controls="collapsePages">
                            <div class="sb-nav-link-icon"><i class="bi bi-book-half"></i></div>
                            Almacen
                            <div class="sb-sidenav-collapse-arrow"><i class="bi bi-chevron-down"></i></div>
                        </a>
                        <div class="<?= $accPanelCls('almacen'); ?>" id="collapsePages" aria-labelledby="headingTwo" data-bs-parent="#sidenavAccordion">
                            <nav class="sb-sidenav-menu-nested nav accordion" id="sidenavAccordionAlmacen">
                                <?php
                                if (isset($_SESSION['rol']) && in_array($_SESSION['rol'], [1, 2, 4, 5, 6, 7, 8, 9, 13])) {
                                    echo '<a class="' . $navCls('inventario') . '" href="inventario.php">Inventario</a>';
                                }
                                if (isset($_SESSION['rol']) && in_array($_SESSION['rol'], [1, 2, 6, 7])) {
                                    echo '<a class="' . $navCls('reorden') . '" href="reorden.php">Reorden</a>';
                                }
                                if (isset($_SESSION['rol']) && in_array($_SESSION['rol'], [1, 2, 4, 5, 6, 7, 9, 13])) {
                                    echo '<a class="' . $navCls('quotes') . '" href="quotes.php">Quotes</a>';
                                    echo '<a class="' . $navCls('compras') . '" href="compras.php">Compras</a>';
                                }
                                ?>
                            </nav>
                        </div>

                        <div class="sb-sidenav-menu-heading">Panel de control</div>
                        <?php
                        if (isset($_SESSION['rol']) && in_array($_SESSION['rol'], [1, 2])) {
                            echo '<a class="' . $navCls('motivos') . '" href="motivos.php">
                            <div class="sb-nav-link-icon"><i class="bi bi-sign-stop"></i></div>
                            Motivos
                        </a>
                        <a class="' . $navCls('actividades') . '" href="actividades.php">
                            <div class="sb-nav-link-icon"><i class="bi bi-check2-circle"></i></div>
                            Actividades
                        </a>';
                        }
                        if (isset($_SESSION['rol']) && (int)$_SESSION['rol'] === 1) {
                            echo '<a class="' . $navCls('configuraciones') . '" href="configuraciones.php">
                            <div class="sb-nav-link-icon"><i class="bi bi-sliders2"></i></div>
                            Configuraciones
                        </a>';
                        }
                        ?>

                        <a class="<?= $navCls('soporte'); ?>" href="soporte.php">
                            <div class="sb-nav-link-icon"><i class="bi bi-headset"></i></div>
                            Soporte
                        </a>
                    </div>
                </div>
                <div class="sb-sidenav-footer">
                    <?php
                    if (isset($_SESSION['codigo'])) {
                        $registro_id = mysqli_real_escape_string($con, (string)$_SESSION['codigo']);
                        $query = "SELECT usuarios.medio, usuarios.nombre, usuarios.apellidop, usuarios.apellidom, usuarios.rol FROM usuarios WHERE codigo='$registro_id' AND estatus = 1";
                        $query_run = mysqli_query($con, $query);
                        if ($query_run && mysqli_num_rows($query_run) > 0) {
                            $registro = mysqli_fetch_array($query_run);
                    ?>
                            <div class="row">
                                <div class="col-5"><img style="width: 100%;border-radius:5px;height:92px;object-fit: cover;object-position:top;" src="<?= e($registro['medio']); ?>" alt="Foto perfil">
                                </div>
                                <div class="col-7">
                                    <p style="margin-left: -10px;"><?= e($registro['nombre']); ?>
                                        <?= e($registro['apellidop']); ?>
                                        <?= e($registro['apellidom']); ?> <br>
                                        <small style="font-size: 11px;"><?php
                                                                        if ($registro['rol'] === '1') {
                                                                            echo "Administrador";
                                                                        } else if ($registro['rol'] === '2') {
                                                                            echo "Gerencia";
                                                                        } else if ($registro['rol'] === '4') {
                                                                            echo "Técnico controles";
                                                                        } else if ($registro['rol'] === '5') {
                                                                            echo "Ing. Diseño";
                                                                        } else if ($registro['rol'] === '6') {
                                                                            echo "Compras";
                                                                        } else if ($registro['rol'] === '7') {
                                                                            echo "Almacenista";
                                                                        } else if ($registro['rol'] === '8') {
                                                                            echo "Técnico mecanico";
                                                                        } else if ($registro['rol'] === '9') {
                                                                            echo "Ing. Control";
                                                                        } else if ($registro['rol'] === '10') {
                                                                            echo "Recursos humanos";
                                                                        } else if ($registro['rol'] === '13') {
                                                                            echo "Ing. Laser";
                                                                        } else {
                                                                            echo "Error, contacte a soporte";
                                                                        }
                                                                        ?></small>
                                    </p>

                                </div>
                            </div>
                    <?php
                        } else {
                            echo "<p>Error contacte a soporte</p>";
                        }
                    }
                    ?>
                </div>
            </nav>
        </div>
    </div>
</body>

<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
<script src="js/sidenav.js"></script>
<script src="js/notificaciones.js?v=1"></script>
