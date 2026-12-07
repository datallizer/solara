<?php
/**
 * Motor centralizado e inteligente del Centro de Notificaciones de Solara.
 *
 * Mantiene el 100% de las notificaciones prioritarias originales e incorpora
 * nuevas alertas críticas (reorden de inventario, fechas vencidas/sin etapa,
 * trabajos detenidos en taller, permisos vigentes, minutas pendientes y tareas
 * activas para técnicos), ordenadas por prioridad y filtradas por rol/asignación.
 */

function solara_notif_texto_asignados(int $cuenta, int $diasSinAsignacion, string $tipo): string
{
    $singular = ($tipo === 'ensamble') ? 'un ensamble asignado' : 'un maquinado asignado';
    $dos      = ($tipo === 'ensamble') ? 'dos ensambles asignados' : 'dos maquinados asignados';
    $tres     = ($tipo === 'ensamble') ? 'tres ensambles asignados' : 'tres maquinados asignados';
    $ninguno  = ($tipo === 'ensamble') ? 'no tiene ningún ensamble asignado' : 'no tiene ningún maquinado asignado';

    if ($cuenta === 0) {
        $diasTxt = $diasSinAsignacion === 1 ? '1 día' : ($diasSinAsignacion . ' días');
        return "$ninguno ($diasTxt sin asignación).";
    }
    if ($cuenta === 1) return "tiene $singular.";
    if ($cuenta === 2) return "tiene $dos.";
    if ($cuenta === 3) return "tiene $tres.";
    return "tiene $cuenta asignados.";
}

function solara_obtener_notificaciones(mysqli $con, int $rolUsuario, string $codigoUsuario): array
{
    $items = [];
    $codigoInt = (int)$codigoUsuario;
    $codigoEsc = mysqli_real_escape_string($con, $codigoUsuario);
    $esAdminOGerencia = in_array($rolUsuario, [1, 2], true);

    // =========================================================================
    // 0. [MÁXIMA PRIORIDAD #1] Estado en vivo del Lector Biométrico de Asistencia
    // =========================================================================
    $bioAlertaTitulo  = '';
    $bioAlertaMensaje = '';
    $bioAlertaId      = 'emergencia-biometrico-offline';
    $bioTimeoutSegs   = 60;

    $sqlBio = "SELECT clave, valor, updated_at, TIMESTAMPDIFF(SECOND, updated_at, NOW()) AS segs
               FROM configuracion_sistema
               WHERE clave IN ('biometrico_estado', 'biometrico_offline_timeout_segundos')";
    $resBio = mysqli_query($con, $sqlBio);
    $bioRow = null;
    if ($resBio) {
        while ($rB = mysqli_fetch_assoc($resBio)) {
            if ($rB['clave'] === 'biometrico_estado') {
                $bioRow = $rB;
            } elseif ($rB['clave'] === 'biometrico_offline_timeout_segundos') {
                $tVal = (int)$rB['valor'];
                if ($tVal >= 20 && $tVal <= 600) {
                    $bioTimeoutSegs = $tVal;
                }
            }
        }
    }

    if (!$bioRow) {
        $bioAlertaTitulo  = 'BIOMÉTRICO SIN CONEXIÓN';
        $bioAlertaMensaje = 'No hay ningún lector biométrico reportando estado al servidor. No se está registrando asistencia.';
    } else {
        $segs = isset($bioRow['segs']) ? (int)$bioRow['segs'] : 99999;
        $bioData = json_decode((string)$bioRow['valor'], true);
        if (!is_array($bioData)) {
            $bioData = [];
        }
        $connected = !empty($bioData['connected']);
        $host      = trim((string)($bioData['host'] ?? ''));
        $hostTxt   = $host !== '' ? " ($host)" : '';
        $msgEstado = trim((string)($bioData['msg'] ?? ''));
        $templates = isset($bioData['templates']) ? (int)$bioData['templates'] : -1;

        if ($segs > $bioTimeoutSegs) {
            $mins = max(1, (int)round($segs / 60));
            $tiempoTxt = $mins < 60
                ? ($mins === 1 ? 'hace 1 min' : "hace $mins min")
                : ('desde ' . $bioRow['updated_at']);
            $bioAlertaId      = 'emergencia-biometrico-timeout';
            $bioAlertaTitulo  = 'BIOMÉTRICO SIN CONEXIÓN';
            $bioAlertaMensaje = "El servicio de asistencia biométrica{$hostTxt} no responde ({$tiempoTxt}). No se está registrando asistencia.";
        } elseif (!$connected) {
            $bioAlertaId      = 'emergencia-biometrico-desconectado';
            $bioAlertaTitulo  = 'SENSOR BIOMÉTRICO DESCONECTADO';
            $detalle          = $msgEstado !== '' ? " · {$msgEstado}" : '';
            $bioAlertaMensaje = "El lector USB está desconectado{$hostTxt}. No se está registrando asistencia{$detalle}";
        } elseif ($templates === 0) {
            $bioAlertaId      = 'emergencia-biometrico-sin-huellas';
            $bioAlertaTitulo  = 'BIOMÉTRICO SIN HUELLAS CARGADAS';
            $bioAlertaMensaje = "El lector{$hostTxt} está conectado pero no tiene huellas activas cargadas para registrar asistencia.";
        }
    }

    if ($bioAlertaTitulo !== '') {
        $bioUrl = in_array($rolUsuario, [1, 2, 10], true)
            ? 'asistencia.php'
            : ('asistenciapersonal.php?id=' . urlencode($codigoUsuario));

        $items[] = [
            'id'            => $bioAlertaId,
            'categoria'     => 'rrhh',
            'etiqueta'      => 'ALERTA CRÍTICA · BIOMÉTRICO',
            'badgeColor'    => 'danger',
            'prioridad'     => 'critica',
            'emergencia'    => true,
            'noDescartable' => true,
            'peso'          => 999,
            'titulo'        => $bioAlertaTitulo,
            'mensaje'       => $bioAlertaMensaje,
            'url'           => $bioUrl,
            'avatar'        => '',
            'icono'         => 'bi-fingerprint',
            'esNueva'       => true,
        ];
    }

    // =========================================================================
    // 1. [ORIGINAL] Aviso Proyectos: Etapa desactualizada -> Construcción (13)
    // =========================================================================
    if (in_array($rolUsuario, [1, 2, 5, 9, 13], true)) {
        if ($esAdminOGerencia) {
            $sql = "SELECT DISTINCT p.id, p.nombre
                    FROM proyecto p
                    LEFT JOIN plano pl ON p.id = pl.idproyecto
                    LEFT JOIN diagrama dg ON p.id = dg.idproyecto
                    WHERE (pl.idproyecto IS NOT NULL OR dg.idproyecto IS NOT NULL)
                      AND p.estatus = 1
                      AND p.etapa < 13
                      AND p.nombre NOT IN ('Cotizaciones y Pruebas', 'Maquinados')
                    ORDER BY p.prioridad ASC, p.id DESC";
        } else {
            $sql = "SELECT DISTINCT p.id, p.nombre
                    FROM proyecto p
                    INNER JOIN encargadoproyecto ep ON p.id = ep.idproyecto AND ep.codigooperador = '$codigoEsc'
                    LEFT JOIN plano pl ON p.id = pl.idproyecto
                    LEFT JOIN diagrama dg ON p.id = dg.idproyecto
                    WHERE (pl.idproyecto IS NOT NULL OR dg.idproyecto IS NOT NULL)
                      AND p.estatus = 1
                      AND p.etapa < 13
                      AND p.nombre NOT IN ('Cotizaciones y Pruebas', 'Maquinados')
                    ORDER BY p.prioridad ASC, p.id DESC";
        }
        if ($res = mysqli_query($con, $sql)) {
            while ($row = mysqli_fetch_assoc($res)) {
                $pid = (int)$row['id'];
                $items[] = [
                    'id'          => "proj-construccion-$pid",
                    'categoria'   => 'proyectos',
                    'etiqueta'    => 'Aviso Proyectos',
                    'badgeColor'  => 'warning',
                    'prioridad'   => 'critica',
                    'peso'        => 100,
                    'titulo'      => (string)$row['nombre'],
                    'mensaje'     => 'Etapa desactualizada: ya tiene trabajo en taller. Actualiza a "Construcción del equipo".',
                    'url'         => "dashboard.php?proyecto_id=$pid",
                    'avatar'      => 'images/ics.png',
                    'icono'       => 'bi-tools',
                    'esNueva'     => false,
                    'accionRapida' => [
                        'label'    => 'Pasar a Construcción',
                        'endpoint' => 'ajax/dashboard_proyectos.php',
                        'payload'  => ['action' => 'update_etapa', 'id' => $pid, 'etapa' => 13],
                    ],
                ];
            }
        }
    }

    // =========================================================================
    // 2. [ORIGINAL] Aviso Proyectos: Etapa 13 lista -> Pruebas internas iniciales (14)
    // =========================================================================
    if (in_array($rolUsuario, [1, 2, 5, 9, 13], true)) {
        if ($esAdminOGerencia) {
            $sql = "SELECT p.id, p.nombre
                    FROM proyecto p
                    WHERE p.estatus = 1
                      AND p.etapa = 13
                      AND p.nombre NOT IN ('Cotizaciones y Pruebas', 'Maquinados')
                      AND NOT EXISTS (SELECT 1 FROM plano WHERE idproyecto = p.id AND estatusplano != 0)
                      AND NOT EXISTS (SELECT 1 FROM diagrama WHERE idproyecto = p.id AND estatusplano != 0)
                    ORDER BY p.prioridad ASC, p.id DESC";
        } else {
            $sql = "SELECT DISTINCT p.id, p.nombre
                    FROM proyecto p
                    INNER JOIN encargadoproyecto ep ON p.id = ep.idproyecto AND ep.codigooperador = '$codigoEsc'
                    WHERE p.estatus = 1
                      AND p.etapa = 13
                      AND p.nombre NOT IN ('Cotizaciones y Pruebas', 'Maquinados')
                      AND NOT EXISTS (SELECT 1 FROM plano WHERE idproyecto = p.id AND estatusplano != 0)
                      AND NOT EXISTS (SELECT 1 FROM diagrama WHERE idproyecto = p.id AND estatusplano != 0)
                    ORDER BY p.prioridad ASC, p.id DESC";
        }
        if ($res = mysqli_query($con, $sql)) {
            while ($row = mysqli_fetch_assoc($res)) {
                $pid = (int)$row['id'];
                $items[] = [
                    'id'          => "proj-pruebas-$pid",
                    'categoria'   => 'proyectos',
                    'etiqueta'    => 'Aviso Proyectos',
                    'badgeColor'  => 'info',
                    'prioridad'   => 'critica',
                    'peso'        => 98,
                    'titulo'      => (string)$row['nombre'],
                    'mensaje'     => 'Sin maquinados ni ensambles pendientes. Actualiza a "Pruebas internas iniciales".',
                    'url'         => "dashboard.php?internas_id=$pid",
                    'avatar'      => 'images/ics.png',
                    'icono'       => 'bi-arrow-up-circle-fill',
                    'esNueva'     => false,
                    'accionRapida' => [
                        'label'    => 'Pasar a Pruebas iniciales',
                        'endpoint' => 'ajax/dashboard_proyectos.php',
                        'payload'  => ['action' => 'update_etapa', 'id' => $pid, 'etapa' => 14],
                    ],
                ];
            }
        }
    }

    // =========================================================================
    // 3. [ORIGINAL] Aviso Maquinados: Técnicos mecánicos con <= 3 asignaciones
    // =========================================================================
    if (in_array($rolUsuario, [1, 2, 5, 13], true)) {
        $sql = "SELECT u.codigo, u.nombre, u.apellidop, u.apellidom, u.medio,
                       COUNT(p.id) AS cuenta,
                       DATEDIFF(CURDATE(), COALESCE((
                           SELECT MAX(fechareinicio)
                           FROM historialoperadores
                           WHERE idcodigo = u.codigo AND fechareinicio IS NOT NULL
                       ), CURDATE())) AS diasSinAsignacion
                FROM usuarios u
                LEFT JOIN asignacionplano ap ON ap.codigooperador = u.codigo
                LEFT JOIN plano p ON ap.idplano = p.id AND p.estatusplano IN (1, 2, 3)
                WHERE u.rol = 8 AND u.estatus = 1
                GROUP BY u.codigo, u.nombre, u.apellidop, u.apellidom, u.medio
                HAVING cuenta <= 3
                ORDER BY cuenta ASC, diasSinAsignacion DESC";
        if ($res = mysqli_query($con, $sql)) {
            while ($u = mysqli_fetch_assoc($res)) {
                $cuenta = (int)$u['cuenta'];
                $dias   = max(0, (int)$u['diasSinAsignacion']);
                $nombre = trim($u['nombre'] . ' ' . $u['apellidop'] . ' ' . $u['apellidom']);
                $prio   = ($cuenta === 0) ? 'critica' : (($cuenta === 1) ? 'alta' : 'normal');
                $peso   = ($cuenta === 0) ? 92 : (($cuenta === 1) ? 62 : 35);

                $items[] = [
                    'id'          => 'maq-op-' . $u['codigo'] . '-' . $cuenta,
                    'categoria'   => 'taller',
                    'etiqueta'    => 'Aviso Maquinados',
                    'badgeColor'  => 'primary',
                    'prioridad'   => $prio,
                    'peso'        => $peso,
                    'titulo'      => $nombre,
                    'mensaje'     => ucfirst(solara_notif_texto_asignados($cuenta, $dias, 'maquinado')),
                    'url'         => 'maquinados.php',
                    'avatar'      => (string)($u['medio'] ?? ''),
                    'icono'       => 'bi-gear-fill',
                    'esNueva'     => false,
                ];
            }
        }
    }

    // =========================================================================
    // 4. [ORIGINAL - CORREGIDO] Aviso Ensambles: Técnicos controles con <= 3 asignaciones
    // =========================================================================
    if (in_array($rolUsuario, [1, 2, 9, 13], true)) {
        $sql = "SELECT u.codigo, u.nombre, u.apellidop, u.apellidom, u.medio,
                       COUNT(d.id) AS cuenta,
                       DATEDIFF(CURDATE(), COALESCE((
                           SELECT MAX(fechareinicio)
                           FROM historialensamble
                           WHERE idcodigo = u.codigo AND fechareinicio IS NOT NULL
                       ), CURDATE())) AS diasSinAsignacion
                FROM usuarios u
                LEFT JOIN asignaciondiagrama ad ON ad.codigooperador = u.codigo
                LEFT JOIN diagrama d ON ad.idplano = d.id AND d.estatusplano IN (1, 2, 3)
                WHERE u.rol = 4 AND u.estatus = 1
                GROUP BY u.codigo, u.nombre, u.apellidop, u.apellidom, u.medio
                HAVING cuenta <= 3
                ORDER BY cuenta ASC, diasSinAsignacion DESC";
        if ($res = mysqli_query($con, $sql)) {
            while ($u = mysqli_fetch_assoc($res)) {
                $cuenta = (int)$u['cuenta'];
                $dias   = max(0, (int)$u['diasSinAsignacion']);
                $nombre = trim($u['nombre'] . ' ' . $u['apellidop'] . ' ' . $u['apellidom']);
                $prio   = ($cuenta === 0) ? 'critica' : (($cuenta === 1) ? 'alta' : 'normal');
                $peso   = ($cuenta === 0) ? 90 : (($cuenta === 1) ? 60 : 33);

                $items[] = [
                    'id'          => 'ens-op-' . $u['codigo'] . '-' . $cuenta,
                    'categoria'   => 'taller',
                    'etiqueta'    => 'Aviso Ensambles',
                    'badgeColor'  => 'secondary',
                    'prioridad'   => $prio,
                    'peso'        => $peso,
                    'titulo'      => $nombre,
                    'mensaje'     => ucfirst(solara_notif_texto_asignados($cuenta, $dias, 'ensamble')),
                    'url'         => 'ensamble.php',
                    'avatar'      => (string)($u['medio'] ?? ''),
                    'icono'       => 'bi-cpu-fill',
                    'esNueva'     => false,
                ];
            }
        }
    }

    // =========================================================================
    // 5. [ORIGINAL] Aviso Quotes: Cotizaciones pendientes de autorizar (estatusq = 1)
    // =========================================================================
    if ($esAdminOGerencia) {
        $sql = "SELECT q.id, q.solicitante, q.cotizacion, u.medio
                FROM quotes q
                LEFT JOIN usuarios u ON q.solicitante = CONCAT(u.nombre, ' ', u.apellidop, ' ', u.apellidom)
                WHERE q.estatusq = 1
                ORDER BY q.id DESC";
        if ($res = mysqli_query($con, $sql)) {
            while ($q = mysqli_fetch_assoc($res)) {
                $cot = trim((string)($q['cotizacion'] ?? ''));
                $items[] = [
                    'id'          => 'quote-' . (int)$q['id'],
                    'categoria'   => 'compras',
                    'etiqueta'    => 'Aviso Quotes',
                    'badgeColor'  => 'success',
                    'prioridad'   => 'alta',
                    'peso'        => 76,
                    'titulo'      => (string)$q['solicitante'],
                    'mensaje'     => 'Registró una nueva cotización pendiente de revisión' . ($cot !== '' ? ": $cot." : '.'),
                    'url'         => 'quotes.php',
                    'avatar'      => (string)($q['medio'] ?? ''),
                    'icono'       => 'bi-file-earmark-text-fill',
                    'esNueva'     => false,
                ];
            }
        }
    }

    // =========================================================================
    // 6. [ORIGINAL] Aviso Compras: Compras pendientes (estatusq = 0)
    // =========================================================================
    if (in_array($rolUsuario, [1, 2, 4, 6, 7, 13], true)) {
        $sql = "SELECT q.id, q.solicitante, q.cotizacion, u.medio
                FROM quotes q
                LEFT JOIN usuarios u ON q.solicitante = CONCAT(u.nombre, ' ', u.apellidop, ' ', u.apellidom)
                WHERE q.estatusq = 0
                ORDER BY q.id DESC";
        if ($res = mysqli_query($con, $sql)) {
            while ($c = mysqli_fetch_assoc($res)) {
                $items[] = [
                    'id'          => 'compra-' . (int)$c['id'],
                    'categoria'   => 'compras',
                    'etiqueta'    => 'Aviso Compras',
                    'badgeColor'  => 'danger',
                    'prioridad'   => 'alta',
                    'peso'        => 78,
                    'titulo'      => 'Compra pendiente',
                    'mensaje'     => trim((string)$c['cotizacion']) . ' (solicitó: ' . trim((string)$c['solicitante']) . ').',
                    'url'         => 'compras.php',
                    'avatar'      => (string)($c['medio'] ?? ''),
                    'icono'       => 'bi-cart-check-fill',
                    'esNueva'     => false,
                ];
            }
        }
    }

    // =========================================================================
    // 7. [ORIGINAL] Aviso Anteproyectos (Admin/Gerencia): Bloques y BOMs por aprobar
    // =========================================================================
    if ($esAdminOGerencia) {
        $sqlMed = "SELECT pm.id, pm.tipo, u.medio, p.nombre
                   FROM proyectomedios pm
                   LEFT JOIN usuarios u ON u.codigo = pm.idcodigo
                   LEFT JOIN proyecto p ON p.id = pm.idproyecto
                   WHERE pm.estatus = 1 AND p.etapa = 3
                   ORDER BY pm.id ASC";
        if ($res = mysqli_query($con, $sqlMed)) {
            while ($m = mysqli_fetch_assoc($res)) {
                $items[] = [
                    'id'          => 'ante-medio-' . (int)$m['id'],
                    'categoria'   => 'proyectos',
                    'etiqueta'    => 'Aviso Anteproyectos',
                    'badgeColor'  => 'info',
                    'prioridad'   => 'alta',
                    'peso'        => 75,
                    'titulo'      => (string)$m['nombre'],
                    'mensaje'     => trim((string)$m['tipo']) . ' a bloques pendiente de aprobar.',
                    'url'         => 'anteproyectos.php',
                    'avatar'      => (string)($m['medio'] ?? ''),
                    'icono'       => 'bi-diagram-3-fill',
                    'esNueva'     => false,
                ];
            }
        }

        $sqlBom = "SELECT pb.id, pb.tipo, u.medio, p.nombre
                   FROM proyectoboms pb
                   LEFT JOIN usuarios u ON u.codigo = pb.idcodigo
                   LEFT JOIN proyecto p ON p.id = pb.idproyecto
                   WHERE pb.estatus = 1
                   ORDER BY pb.id ASC";
        if ($res = mysqli_query($con, $sqlBom)) {
            while ($b = mysqli_fetch_assoc($res)) {
                $items[] = [
                    'id'          => 'ante-bom-' . (int)$b['id'],
                    'categoria'   => 'proyectos',
                    'etiqueta'    => 'Aviso Anteproyectos',
                    'badgeColor'  => 'purple',
                    'prioridad'   => 'alta',
                    'peso'        => 74,
                    'titulo'      => (string)$b['nombre'],
                    'mensaje'     => 'BOM ' . trim((string)$b['tipo']) . ' pendiente de aprobar.',
                    'url'         => 'anteproyectos.php',
                    'avatar'      => (string)($b['medio'] ?? ''),
                    'icono'       => 'bi-file-earmark-spreadsheet-fill',
                    'esNueva'     => false,
                ];
            }
        }
    }

    // =========================================================================
    // 8. [ORIGINAL] Aviso Ingeniería + Anteproyectos pendientes (Roles 5, 9, 13)
    // =========================================================================
    if (in_array($rolUsuario, [5, 9, 13], true)) {
        $sqlIng = "SELECT i.id, i.nombreplano, p.nombre AS proyecto_nombre, u.medio
                   FROM ingenieria i
                   INNER JOIN proyecto p ON i.idproyecto = p.id
                   INNER JOIN asignacioningenieria ai ON ai.idplano = i.id
                   INNER JOIN usuarios u ON ai.codigooperador = u.codigo
                   WHERE ai.codigooperador = '$codigoEsc'
                     AND i.estatusplano = 1
                   ORDER BY i.prioridad ASC";
        if ($res = mysqli_query($con, $sqlIng)) {
            while ($ing = mysqli_fetch_assoc($res)) {
                $items[] = [
                    'id'          => 'ing-act-' . (int)$ing['id'],
                    'categoria'   => 'proyectos',
                    'etiqueta'    => 'Aviso Ingeniería',
                    'badgeColor'  => 'dark',
                    'prioridad'   => 'alta',
                    'peso'        => 77,
                    'titulo'      => (string)$ing['nombreplano'],
                    'mensaje'     => 'Actividad de ingeniería pendiente en ' . (string)$ing['proyecto_nombre'] . '.',
                    'url'         => 'ingenieria.php',
                    'avatar'      => (string)($ing['medio'] ?? ''),
                    'icono'       => 'bi-compass-fill',
                    'esNueva'     => false,
                ];
            }
        }

        // Agendar visita (etapa 2)
        $sqlAg = "SELECT DISTINCT p.id, p.nombre, u.medio
                  FROM proyecto p
                  INNER JOIN encargadoproyecto ep ON p.id = ep.idproyecto
                  LEFT JOIN usuarios u ON u.codigo = '$codigoEsc'
                  WHERE p.etapa = 2
                    AND p.estatus IN (1, 2)
                    AND ep.codigooperador = '$codigoEsc'";
        if ($res = mysqli_query($con, $sqlAg)) {
            while ($ag = mysqli_fetch_assoc($res)) {
                $items[] = [
                    'id'          => 'ante-visita-' . (int)$ag['id'],
                    'categoria'   => 'proyectos',
                    'etiqueta'    => 'Aviso Anteproyectos',
                    'badgeColor'  => 'info',
                    'prioridad'   => 'alta',
                    'peso'        => 73,
                    'titulo'      => (string)$ag['nombre'],
                    'mensaje'     => 'Agenda la visita formal de levantamiento.',
                    'url'         => 'anteproyectos.php',
                    'avatar'      => (string)($ag['medio'] ?? ''),
                    'icono'       => 'bi-calendar-plus-fill',
                    'esNueva'     => false,
                ];
            }
        }

        // Cargar Diseño/Diagrama a bloques (etapa 3)
        $sqlMedIng = "SELECT DISTINCT p.id, p.nombre, u.medio
                      FROM proyecto p
                      INNER JOIN encargadoproyecto ep ON p.id = ep.idproyecto
                      LEFT JOIN usuarios u ON u.codigo = '$codigoEsc'
                      WHERE p.etapa = 3
                        AND p.estatus IN (1, 2)
                        AND ep.codigooperador = '$codigoEsc'
                        AND NOT EXISTS (
                            SELECT 1 FROM proyectomedios pm
                            WHERE pm.idproyecto = p.id AND pm.estatus IN (1, 3) AND pm.idcodigo = '$codigoEsc'
                        )";
        if ($res = mysqli_query($con, $sqlMedIng)) {
            while ($mi = mysqli_fetch_assoc($res)) {
                $items[] = [
                    'id'          => 'ante-cargar-bloques-' . (int)$mi['id'],
                    'categoria'   => 'proyectos',
                    'etiqueta'    => 'Aviso Anteproyectos',
                    'badgeColor'  => 'info',
                    'prioridad'   => 'alta',
                    'peso'        => 72,
                    'titulo'      => (string)$mi['nombre'],
                    'mensaje'     => 'Carga el Diseño/Diagrama a bloques del anteproyecto.',
                    'url'         => 'anteproyectos.php',
                    'avatar'      => (string)($mi['medio'] ?? ''),
                    'icono'       => 'bi-upload',
                    'esNueva'     => false,
                ];
            }
        }

        // Cargar BOM Diseño/Control (etapa 4)
        $sqlBomIng = "SELECT DISTINCT p.id, p.nombre, u.medio
                      FROM proyecto p
                      INNER JOIN encargadoproyecto ep ON p.id = ep.idproyecto
                      LEFT JOIN usuarios u ON u.codigo = '$codigoEsc'
                      WHERE p.etapa = 4
                        AND p.estatus IN (1, 2)
                        AND ep.codigooperador = '$codigoEsc'
                        AND NOT EXISTS (
                            SELECT 1 FROM proyectoboms pb
                            WHERE pb.idproyecto = p.id AND pb.estatus IN (1, 3) AND pb.idcodigo = '$codigoEsc'
                        )";
        if ($res = mysqli_query($con, $sqlBomIng)) {
            while ($bi = mysqli_fetch_assoc($res)) {
                $items[] = [
                    'id'          => 'ante-cargar-bom-' . (int)$bi['id'],
                    'categoria'   => 'proyectos',
                    'etiqueta'    => 'Aviso Anteproyectos',
                    'badgeColor'  => 'purple',
                    'prioridad'   => 'alta',
                    'peso'        => 71,
                    'titulo'      => (string)$bi['nombre'],
                    'mensaje'     => 'Carga el BOM de Diseño/Control del anteproyecto.',
                    'url'         => 'anteproyectos.php',
                    'avatar'      => (string)($bi['medio'] ?? ''),
                    'icono'       => 'bi-file-earmark-arrow-up-fill',
                    'esNueva'     => false,
                ];
            }
        }
    }

    // =========================================================================
    // 9. [NUEVA] Reorden de Inventario: Consumibles con stock <= mínimo
    // =========================================================================
    if (in_array($rolUsuario, [1, 2, 6, 7], true)) {
        $sqlReo = "SELECT id, nombre, parte, cantidad, minimo
                   FROM inventario
                   WHERE tipo = 'Consumible' AND minimo > 0 AND cantidad <= minimo
                   ORDER BY (cantidad <= 0) DESC, (minimo - cantidad) DESC, id DESC
                   LIMIT 12";
        if ($res = mysqli_query($con, $sqlReo)) {
            while ($inv = mysqli_fetch_assoc($res)) {
                $cant = (int)$inv['cantidad'];
                $min  = (int)$inv['minimo'];
                $agotado = ($cant <= 0);
                $items[] = [
                    'id'          => 'inv-reorden-' . (int)$inv['id'],
                    'categoria'   => 'inventario',
                    'etiqueta'    => $agotado ? 'Stock Agotado' : 'Reorden Inventario',
                    'badgeColor'  => $agotado ? 'danger' : 'warning',
                    'prioridad'   => $agotado ? 'critica' : 'alta',
                    'peso'        => $agotado ? 95 : 70,
                    'titulo'      => trim((string)$inv['nombre']),
                    'mensaje'     => 'Parte: ' . trim((string)$inv['parte']) . " · Stock actual: $cant (mínimo: $min).",
                    'url'         => 'editarreorden.php?id=' . (int)$inv['id'],
                    'avatar'      => '',
                    'icono'       => 'bi-box-seam-fill',
                    'esNueva'     => true,
                ];
            }
        }
    }

    // =========================================================================
    // 10. [NUEVA] Proyectos sin etapa asignada / vencidos / por vencer (<= 7 días)
    // =========================================================================
    if (in_array($rolUsuario, [1, 2, 5, 9, 13], true)) {
        if ($esAdminOGerencia) {
            $sqlProj = "SELECT id, nombre, etapa, fechafin, DATEDIFF(fechafin, CURDATE()) AS diff_dias
                        FROM proyecto
                        WHERE estatus = 1
                          AND nombre NOT IN ('Cotizaciones y Pruebas', 'Maquinados')
                          AND (
                              etapa < 6 OR etapa > 21
                              OR (fechafin IS NOT NULL AND fechafin <> '0000-00-00' AND fechafin <= DATE_ADD(CURDATE(), INTERVAL 7 DAY))
                          )
                        ORDER BY (etapa < 6 OR etapa > 21) DESC, diff_dias ASC";
        } else {
            $sqlProj = "SELECT DISTINCT p.id, p.nombre, p.etapa, p.fechafin, DATEDIFF(p.fechafin, CURDATE()) AS diff_dias
                        FROM proyecto p
                        INNER JOIN encargadoproyecto ep ON p.id = ep.idproyecto AND ep.codigooperador = '$codigoEsc'
                        WHERE p.estatus = 1
                          AND p.nombre NOT IN ('Cotizaciones y Pruebas', 'Maquinados')
                          AND (
                              p.etapa < 6 OR p.etapa > 21
                              OR (p.fechafin IS NOT NULL AND p.fechafin <> '0000-00-00' AND p.fechafin <= DATE_ADD(CURDATE(), INTERVAL 7 DAY))
                          )
                        ORDER BY (p.etapa < 6 OR p.etapa > 21) DESC, diff_dias ASC";
        }

        if ($res = mysqli_query($con, $sqlProj)) {
            $vencidosCount = 0;
            while ($p = mysqli_fetch_assoc($res)) {
                $pid   = (int)$p['id'];
                $etapa = (int)$p['etapa'];
                $diff  = isset($p['diff_dias']) ? (int)$p['diff_dias'] : null;

                if ($etapa < 6 || $etapa > 21) {
                    $items[] = [
                        'id'          => "proj-sinetapa-$pid",
                        'categoria'   => 'proyectos',
                        'etiqueta'    => 'Sin Etapa',
                        'badgeColor'  => 'danger',
                        'prioridad'   => 'critica',
                        'peso'        => 94,
                        'titulo'      => (string)$p['nombre'],
                        'mensaje'     => 'Proyecto activo sin etapa válida asignada.',
                        'url'         => "dashboard.php?focus_id=$pid&open_stages=1",
                        'avatar'      => 'images/ics.png',
                        'icono'       => 'bi-exclamation-octagon-fill',
                        'esNueva'     => true,
                    ];
                }

                if ($diff !== null && $diff < 0) {
                    $vencidosCount++;
                    // Mostrar detalle de los 4 más urgentes para evitar saturar la lista si hay muchos
                    if ($vencidosCount <= 4) {
                        $atraso = abs($diff);
                        $items[] = [
                            'id'          => "proj-vencido-$pid",
                            'categoria'   => 'proyectos',
                            'etiqueta'    => 'Fecha Vencida',
                            'badgeColor'  => 'danger',
                            'prioridad'   => 'alta',
                            'peso'        => 68,
                            'titulo'      => (string)$p['nombre'],
                            'mensaje'     => 'Fecha límite vencida hace ' . $atraso . ($atraso === 1 ? ' día' : ' días') . ' (' . $p['fechafin'] . ').',
                            'url'         => "dashboard.php?focus_id=$pid",
                            'avatar'      => 'images/ics.png',
                            'icono'       => 'bi-calendar-x-fill',
                            'esNueva'     => true,
                        ];
                    }
                } elseif ($diff !== null && $diff >= 0 && $diff <= 7) {
                    $items[] = [
                        'id'          => "proj-porvencer-$pid",
                        'categoria'   => 'proyectos',
                        'etiqueta'    => 'Próximo a Vencer',
                        'badgeColor'  => 'warning',
                        'prioridad'   => 'alta',
                        'peso'        => 66,
                        'titulo'      => (string)$p['nombre'],
                        'mensaje'     => $diff === 0
                            ? 'La fecha de entrega es HOY.'
                            : ('Vence en ' . $diff . ($diff === 1 ? ' día' : ' días') . ' (' . $p['fechafin'] . ').'),
                        'url'         => "dashboard.php?focus_id=$pid",
                        'avatar'      => 'images/ics.png',
                        'icono'       => 'bi-clock-history',
                        'esNueva'     => true,
                    ];
                }
            }

            if ($vencidosCount > 4) {
                $extra = $vencidosCount - 4;
                $items[] = [
                    'id'          => 'proj-vencidos-extra-' . $vencidosCount,
                    'categoria'   => 'proyectos',
                    'etiqueta'    => 'Fechas Vencidas',
                    'badgeColor'  => 'danger',
                    'prioridad'   => 'normal',
                    'peso'        => 50,
                    'titulo'      => "+$extra proyectos vencidos más",
                    'mensaje'     => "Hay un total de $vencidosCount proyectos con fecha de entrega vencida. Revisa el filtro \"Fecha crítica\" en el Dashboard.",
                    'url'         => 'dashboard.php?filter=vencidos',
                    'avatar'      => '',
                    'icono'       => 'bi-calendar2-x-fill',
                    'esNueva'     => true,
                ];
            }
        }
    }

    // =========================================================================
    // 11. [NUEVA] Maquinados y Ensambles detenidos/pausados (estatusplano = 2)
    // =========================================================================
    if (in_array($rolUsuario, [1, 2, 5, 13], true)) {
        $sqlPlDet = "SELECT pl.id, pl.nombreplano, pl.actividad, pr.nombre AS proyecto_nombre
                     FROM plano pl
                     LEFT JOIN proyecto pr ON pl.idproyecto = pr.id
                     WHERE pl.estatusplano = 2
                     ORDER BY pl.nivel ASC, pl.id DESC
                     LIMIT 6";
        if ($res = mysqli_query($con, $sqlPlDet)) {
            while ($d = mysqli_fetch_assoc($res)) {
                $titulo = trim((string)($d['nombreplano'] ?: $d['actividad'] ?: ('Plano #' . $d['id'])));
                $items[] = [
                    'id'          => 'maq-detenido-' . (int)$d['id'],
                    'categoria'   => 'taller',
                    'etiqueta'    => 'Maquinado Pausado',
                    'badgeColor'  => 'warning',
                    'prioridad'   => 'alta',
                    'peso'        => 64,
                    'titulo'      => $titulo,
                    'mensaje'     => 'Detenido en taller · Proyecto: ' . ($d['proyecto_nombre'] ?: 'Sin proyecto') . '.',
                    'url'         => 'maquinados.php',
                    'avatar'      => '',
                    'icono'       => 'bi-pause-circle-fill',
                    'esNueva'     => true,
                ];
            }
        }
    }

    if (in_array($rolUsuario, [1, 2, 9, 13], true)) {
        $sqlDgDet = "SELECT dg.id, dg.nombreplano, dg.actividad, pr.nombre AS proyecto_nombre
                     FROM diagrama dg
                     LEFT JOIN proyecto pr ON dg.idproyecto = pr.id
                     WHERE dg.estatusplano = 2
                     ORDER BY dg.nivel ASC, dg.id DESC
                     LIMIT 6";
        if ($res = mysqli_query($con, $sqlDgDet)) {
            while ($d = mysqli_fetch_assoc($res)) {
                $titulo = trim((string)($d['nombreplano'] ?: $d['actividad'] ?: ('Diagrama #' . $d['id'])));
                $items[] = [
                    'id'          => 'ens-detenido-' . (int)$d['id'],
                    'categoria'   => 'taller',
                    'etiqueta'    => 'Ensamble Pausado',
                    'badgeColor'  => 'warning',
                    'prioridad'   => 'alta',
                    'peso'        => 63,
                    'titulo'      => $titulo,
                    'mensaje'     => 'Detenido en ensamble · Proyecto: ' . ($d['proyecto_nombre'] ?: 'Sin proyecto') . '.',
                    'url'         => 'ensamble.php',
                    'avatar'      => '',
                    'icono'       => 'bi-pause-circle-fill',
                    'esNueva'     => true,
                ];
            }
        }
    }

    // =========================================================================
    // 12. [NUEVA] Solicitudes de Permisos vigentes por aprobar (Roles 1, 2, 10)
    // =========================================================================
    if (in_array($rolUsuario, [1, 2, 10], true)) {
        $sqlPerm = "SELECT pm.id, pm.detalle, pm.fecha, pm.tiempo, u.nombre, u.apellidop, u.apellidom, u.medio
                    FROM permisos pm
                    INNER JOIN usuarios u ON pm.idcodigo = u.codigo
                    WHERE pm.estatus = 1 AND pm.fecha >= CURDATE()
                    ORDER BY pm.fecha ASC, pm.id DESC
                    LIMIT 8";
        if ($res = mysqli_query($con, $sqlPerm)) {
            while ($pm = mysqli_fetch_assoc($res)) {
                $sol = trim($pm['nombre'] . ' ' . $pm['apellidop'] . ' ' . $pm['apellidom']);
                $items[] = [
                    'id'          => 'rrhh-permiso-' . (int)$pm['id'],
                    'categoria'   => 'rrhh',
                    'etiqueta'    => 'Permiso Pendiente',
                    'badgeColor'  => 'primary',
                    'prioridad'   => 'alta',
                    'peso'        => 76,
                    'titulo'      => $sol,
                    'mensaje'     => 'Solicita permiso (' . $pm['fecha'] . ', ' . $pm['tiempo'] . ' hrs): ' . mb_substr((string)$pm['detalle'], 0, 75),
                    'url'         => 'permisos.php',
                    'avatar'      => (string)($pm['medio'] ?? ''),
                    'icono'       => 'bi-calendar-check-fill',
                    'esNueva'     => true,
                ];
            }
        }
    }

    // =========================================================================
    // 13. [NUEVA] Visitas agendadas sin minuta cerrada (agendaproyectos.estatus = 1)
    // =========================================================================
    if (in_array($rolUsuario, [1, 2, 5, 9, 13], true)) {
        if ($esAdminOGerencia) {
            $sqlMin = "SELECT a.id, a.dia, a.hora, p.nombre AS proyecto_nombre
                       FROM agendaproyectos a
                       INNER JOIN proyecto p ON p.id = a.idproyecto
                       WHERE a.estatus = 1 AND a.dia <= CURDATE()
                       ORDER BY a.dia ASC
                       LIMIT 5";
        } else {
            $sqlMin = "SELECT DISTINCT a.id, a.dia, a.hora, p.nombre AS proyecto_nombre
                       FROM agendaproyectos a
                       INNER JOIN proyecto p ON p.id = a.idproyecto
                       LEFT JOIN encargadoproyecto ep ON ep.idproyecto = p.id AND ep.codigooperador = '$codigoEsc'
                       WHERE a.estatus = 1
                         AND a.dia <= CURDATE()
                         AND (a.idcodigo = '$codigoEsc' OR ep.idproyecto IS NOT NULL)
                       ORDER BY a.dia ASC
                       LIMIT 5";
        }
        if ($res = mysqli_query($con, $sqlMin)) {
            while ($m = mysqli_fetch_assoc($res)) {
                $items[] = [
                    'id'          => 'ante-minuta-' . (int)$m['id'],
                    'categoria'   => 'proyectos',
                    'etiqueta'    => 'Minuta Pendiente',
                    'badgeColor'  => 'warning',
                    'prioridad'   => 'alta',
                    'peso'        => 69,
                    'titulo'      => (string)$m['proyecto_nombre'],
                    'mensaje'     => 'Visita del ' . $m['dia'] . ' (' . $m['hora'] . ') sin minuta enviada.',
                    'url'         => 'anteproyectos.php',
                    'avatar'      => '',
                    'icono'       => 'bi-journal-text',
                    'esNueva'     => true,
                ];
            }
        }
    }

    // =========================================================================
    // 14. [NUEVA] Tareas asignadas para Técnicos de Taller (Roles 4 y 8)
    // =========================================================================
    if ($rolUsuario === 8) {
        $sqlTecM = "SELECT pl.id, pl.nombreplano, pl.actividad, pl.estatusplano, pr.nombre AS proyecto_nombre
                    FROM plano pl
                    INNER JOIN asignacionplano ap ON ap.idplano = pl.id
                    LEFT JOIN proyecto pr ON pl.idproyecto = pr.id
                    WHERE ap.codigooperador = $codigoInt AND pl.estatusplano IN (1, 2, 3)
                    ORDER BY FIELD(pl.estatusplano, 3, 2, 1), pl.nivel ASC
                    LIMIT 8";
        if ($res = mysqli_query($con, $sqlTecM)) {
            while ($t = mysqli_fetch_assoc($res)) {
                $est = (int)$t['estatusplano'];
                $estLabel = $est === 3 ? 'En proceso' : ($est === 2 ? 'Pausado' : 'Asignado');
                $items[] = [
                    'id'          => 'tec-maq-' . (int)$t['id'] . '-' . $est,
                    'categoria'   => 'taller',
                    'etiqueta'    => 'Mi Maquinado',
                    'badgeColor'  => $est === 2 ? 'warning' : ($est === 3 ? 'success' : 'primary'),
                    'prioridad'   => $est === 2 ? 'alta' : 'normal',
                    'peso'        => $est === 3 ? 75 : ($est === 2 ? 70 : 45),
                    'titulo'      => trim((string)($t['nombreplano'] ?: $t['actividad'] ?: ('Plano #' . $t['id']))),
                    'mensaje'     => "Estatus: $estLabel · Proyecto: " . ($t['proyecto_nombre'] ?: 'General') . '.',
                    'url'         => 'maquinados.php',
                    'avatar'      => '',
                    'icono'       => 'bi-wrench-adjustable',
                    'esNueva'     => true,
                ];
            }
        }
    }

    if ($rolUsuario === 4) {
        $sqlTecE = "SELECT dg.id, dg.nombreplano, dg.actividad, dg.estatusplano, pr.nombre AS proyecto_nombre
                    FROM diagrama dg
                    INNER JOIN asignaciondiagrama ad ON ad.idplano = dg.id
                    LEFT JOIN proyecto pr ON dg.idproyecto = pr.id
                    WHERE ad.codigooperador = $codigoInt AND dg.estatusplano IN (1, 2, 3)
                    ORDER BY FIELD(dg.estatusplano, 3, 2, 1), dg.nivel ASC
                    LIMIT 8";
        if ($res = mysqli_query($con, $sqlTecE)) {
            while ($t = mysqli_fetch_assoc($res)) {
                $est = (int)$t['estatusplano'];
                $estLabel = $est === 3 ? 'En proceso' : ($est === 2 ? 'Pausado' : 'Asignado');
                $items[] = [
                    'id'          => 'tec-ens-' . (int)$t['id'] . '-' . $est,
                    'categoria'   => 'taller',
                    'etiqueta'    => 'Mi Ensamble',
                    'badgeColor'  => $est === 2 ? 'warning' : ($est === 3 ? 'success' : 'secondary'),
                    'prioridad'   => $est === 2 ? 'alta' : 'normal',
                    'peso'        => $est === 3 ? 75 : ($est === 2 ? 70 : 45),
                    'titulo'      => trim((string)($t['nombreplano'] ?: $t['actividad'] ?: ('Diagrama #' . $t['id']))),
                    'mensaje'     => "Estatus: $estLabel · Proyecto: " . ($t['proyecto_nombre'] ?: 'General') . '.',
                    'url'         => 'ensamble.php',
                    'avatar'      => '',
                    'icono'       => 'bi-cpu',
                    'esNueva'     => true,
                ];
            }
        }
    }

    // Ordenar inteligentemente por peso descendente (críticas y prioritarias siempre primero)
    usort($items, function ($a, $b) {
        if ($b['peso'] !== $a['peso']) {
            return $b['peso'] <=> $a['peso'];
        }
        return strcmp($a['titulo'], $b['titulo']);
    });

    // Resumen de contadores
    $contadores = [
        'total'      => count($items),
        'criticas'   => 0,
        'altas'      => 0,
        'normales'   => 0,
        'categorias' => [
            'proyectos'  => 0,
            'taller'     => 0,
            'compras'    => 0,
            'inventario' => 0,
            'rrhh'       => 0,
        ],
    ];

    foreach ($items as $it) {
        if ($it['prioridad'] === 'critica') $contadores['criticas']++;
        elseif ($it['prioridad'] === 'alta') $contadores['altas']++;
        else $contadores['normales']++;

        $cat = $it['categoria'];
        if (isset($contadores['categorias'][$cat])) {
            $contadores['categorias'][$cat]++;
        }
    }

    return [
        'ok'             => true,
        'timestamp'      => date('H:i:s'),
        'contadores'     => $contadores,
        'notificaciones' => $items,
    ];
}
