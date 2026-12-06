<?php
/**
 * Lógica compartida del Dashboard de Proyectos (catálogo de etapas, permisos, métricas y alertas).
 */

function solara_etapas_catalogo(): array
{
    return [
        6  => ['orden' => 1,  'nombre' => 'Recepción de PO',                               'fase' => 'Ejecución',  'progreso' => 6.25],
        7  => ['orden' => 2,  'nombre' => 'Kick off meeting',                              'fase' => 'Ejecución',  'progreso' => 12.5],
        8  => ['orden' => 3,  'nombre' => 'Visita formal de levantamiento',                'fase' => 'Ejecución',  'progreso' => 18.75],
        9  => ['orden' => 4,  'nombre' => 'Prediseño (mecánico y eléctrico)',              'fase' => 'Ejecución',  'progreso' => 25.0],
        10 => ['orden' => 5,  'nombre' => 'Revisión de diseño/aprobación de cliente',      'fase' => 'Ejecución',  'progreso' => 31.25],
        11 => ['orden' => 6,  'nombre' => 'Actualización de BOM',                          'fase' => 'Ejecución',  'progreso' => 37.5],
        12 => ['orden' => 7,  'nombre' => "Colocación de PO's",                            'fase' => 'Ejecución',  'progreso' => 43.75],
        13 => ['orden' => 8,  'nombre' => 'Construcción del equipo',                       'fase' => 'Ejecución',  'progreso' => 50.0],
        14 => ['orden' => 9,  'nombre' => 'Pruebas internas iniciales',                    'fase' => 'Ejecución',  'progreso' => 56.25],
        15 => ['orden' => 10, 'nombre' => 'Debugging interno y pruebas secundarias',       'fase' => 'Ejecución',  'progreso' => 62.5],
        16 => ['orden' => 11, 'nombre' => 'Buy off interno',                               'fase' => 'Ejecución',  'progreso' => 68.75],
        17 => ['orden' => 12, 'nombre' => 'Buy off con cliente',                           'fase' => 'Ejecución',  'progreso' => 75.0],
        18 => ['orden' => 13, 'nombre' => 'Empaque y envío a instalaciones de cliente',    'fase' => 'Ejecución',  'progreso' => 81.25],
        19 => ['orden' => 14, 'nombre' => 'Instalación con cliente',                       'fase' => 'Validación', 'progreso' => 87.5],
        20 => ['orden' => 15, 'nombre' => 'Arranque y validación de equipo (buy off)',     'fase' => 'Validación', 'progreso' => 93.75],
        21 => ['orden' => 16, 'nombre' => 'Entrenamiento',                                 'fase' => 'Validación', 'progreso' => 100.0],
    ];
}

function solara_rol_encargado_label(int $rol): string
{
    switch ($rol) {
        case 5:
            return 'Ing. Diseño';
        case 9:
            return 'Ing. Control';
        case 13:
            return 'Ing. Laser';
        case 1:
            return 'Admin';
        case 2:
            return 'Gerencia';
        default:
            return 'Encargado';
    }
}

/**
 * Verifica si el usuario actual puede modificar el proyecto indicado.
 * - Roles 1 y 2 (Admin / Gerencia): todos los proyectos.
 * - Roles 5, 9, 13 (Ingenieros): proyectos donde están asignados en encargadoproyecto.
 */
function solara_puede_actualizar_proyecto(mysqli $con, int $proyectoId, int $rol, string $codigo): bool
{
    if (in_array($rol, [1, 2], true)) {
        return true;
    }
    if (!in_array($rol, [5, 9, 13], true) || $codigo === '') {
        return false;
    }
    $stmt = mysqli_prepare($con, "SELECT 1 FROM encargadoproyecto WHERE idproyecto = ? AND codigooperador = ? LIMIT 1");
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, 'is', $proyectoId, $codigo);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_store_result($stmt);
    $ok = mysqli_stmt_num_rows($stmt) > 0;
    mysqli_stmt_close($stmt);
    return $ok;
}

/**
 * Obtiene todos los proyectos activos con sus métricas, encargados y alertas en 4 consultas (sin N+1).
 */
function solara_obtener_proyectos_dashboard(mysqli $con, int $rolUsuario, string $codigoUsuario): array
{
    $catalogo = solara_etapas_catalogo();
    $esAdminOGerencia = in_array($rolUsuario, [1, 2], true);

    // 1. Proyectos activos
    $sqlProyectos = "SELECT id, nombre, cliente, detalles, prioridad, etapa, fechainicio, fechafin, estatus
                     FROM proyecto
                     WHERE estatus = 1
                       AND nombre <> 'Maquinados'
                       AND nombre <> 'Cotizaciones y Pruebas'
                     ORDER BY prioridad ASC, id DESC";
    $resProy = mysqli_query($con, $sqlProyectos);
    if (!$resProy) {
        return ['error' => 'Error al consultar proyectos'];
    }

    $proyectosRaw = [];
    $ids = [];
    while ($row = mysqli_fetch_assoc($resProy)) {
        $id = (int)$row['id'];
        $ids[] = $id;
        $proyectosRaw[$id] = $row;
    }

    if (empty($ids)) {
        return [
            'proyectos' => [],
            'resumen'   => [
                'total'               => 0,
                'con_alertas'         => 0,
                'en_construccion'     => 0,
                'vencidos'            => 0,
                'por_vencer'          => 0,
                'mis_proyectos'       => 0,
                'acciones_pendientes' => 0,
            ],
        ];
    }

    $idList = implode(',', $ids);

    // 2. Encargados por proyecto (una sola consulta)
    $encargadosPorProyecto = [];
    $sqlEnc = "SELECT ep.idproyecto, u.codigo, u.nombre, u.apellidop, u.apellidom, u.medio, u.rol
               FROM encargadoproyecto ep
               INNER JOIN usuarios u ON ep.codigooperador = u.codigo
               WHERE ep.idproyecto IN ($idList)
               ORDER BY u.rol ASC, u.nombre ASC";
    if ($resEnc = mysqli_query($con, $sqlEnc)) {
        while ($e = mysqli_fetch_assoc($resEnc)) {
            $pid = (int)$e['idproyecto'];
            $encargadosPorProyecto[$pid][] = [
                'codigo'      => (string)$e['codigo'],
                'nombre'      => trim($e['nombre'] . ' ' . $e['apellidop'] . ' ' . $e['apellidom']),
                'nombreCorto' => trim($e['nombre'] . ' ' . $e['apellidop']),
                'medio'       => (string)($e['medio'] ?? ''),
                'rol'         => (int)$e['rol'],
                'rolLabel'    => solara_rol_encargado_label((int)$e['rol']),
            ];
        }
    }

    // 3. Resumen de planos / maquinados (archivoplano estatus 0 + plano estatus 1,2,3 + plano total)
    $planosPorProyecto = [];
    $sqlPlanos = "SELECT idproyecto,
                         SUM(CASE WHEN origen = 'archivo' AND estatusplano = 0 THEN 1 ELSE 0 END) AS fin_planos,
                         SUM(CASE WHEN origen = 'archivo' AND estatusplano = 0 THEN piezas ELSE 0 END) AS fin_piezas,
                         SUM(CASE WHEN origen = 'activo' AND estatusplano IN (1, 2, 3) THEN 1 ELSE 0 END) AS pend_planos,
                         SUM(CASE WHEN origen = 'activo' AND estatusplano IN (1, 2, 3) THEN piezas ELSE 0 END) AS pend_piezas,
                         SUM(CASE WHEN origen = 'activo' THEN 1 ELSE 0 END) AS total_en_tabla_plano,
                         SUM(CASE WHEN origen = 'activo' AND estatusplano != 0 THEN 1 ELSE 0 END) AS activos_no_cero
                  FROM (
                      SELECT idproyecto, estatusplano, COALESCE(piezas, 0) AS piezas, 'archivo' AS origen
                      FROM archivoplano
                      WHERE idproyecto IN ($idList) AND estatusplano = 0
                      UNION ALL
                      SELECT idproyecto, estatusplano, COALESCE(piezas, 0) AS piezas, 'activo' AS origen
                      FROM plano
                      WHERE idproyecto IN ($idList)
                  ) t
                  GROUP BY idproyecto";
    if ($resPl = mysqli_query($con, $sqlPlanos)) {
        while ($p = mysqli_fetch_assoc($resPl)) {
            $planosPorProyecto[(int)$p['idproyecto']] = [
                'fin_planos'           => (int)$p['fin_planos'],
                'fin_piezas'           => (int)$p['fin_piezas'],
                'pend_planos'          => (int)$p['pend_planos'],
                'pend_piezas'          => (int)$p['pend_piezas'],
                'total_en_tabla_plano' => (int)$p['total_en_tabla_plano'],
                'activos_no_cero'      => (int)$p['activos_no_cero'],
            ];
        }
    }

    // 4. Resumen de diagramas / ensambles (una sola consulta)
    $diagramasPorProyecto = [];
    $sqlDiag = "SELECT idproyecto,
                       COUNT(*) AS total_en_tabla_diagrama,
                       SUM(CASE WHEN estatusplano = 0 THEN 1 ELSE 0 END) AS fin_diag,
                       SUM(CASE WHEN estatusplano = 0 THEN COALESCE(piezas, 0) ELSE 0 END) AS fin_piezas,
                       SUM(CASE WHEN estatusplano IN (0, 1, 2, 3) THEN 1 ELSE 0 END) AS total_diag,
                       SUM(CASE WHEN estatusplano IN (0, 1, 2, 3) THEN COALESCE(piezas, 0) ELSE 0 END) AS total_piezas,
                       SUM(CASE WHEN estatusplano != 0 THEN 1 ELSE 0 END) AS pend_no_cero
                FROM diagrama
                WHERE idproyecto IN ($idList)
                GROUP BY idproyecto";
    if ($resDg = mysqli_query($con, $sqlDiag)) {
        while ($d = mysqli_fetch_assoc($resDg)) {
            $diagramasPorProyecto[(int)$d['idproyecto']] = [
                'total_en_tabla_diagrama' => (int)$d['total_en_tabla_diagrama'],
                'fin_diag'                => (int)$d['fin_diag'],
                'fin_piezas'              => (int)$d['fin_piezas'],
                'total_diag'              => (int)$d['total_diag'],
                'total_piezas'            => (int)$d['total_piezas'],
                'pend_no_cero'            => (int)$d['pend_no_cero'],
            ];
        }
    }

    $hoy = new DateTime(date('Y-m-d'));
    $proyectos = [];
    $resumen = [
        'total'               => 0,
        'con_alertas'         => 0,
        'en_construccion'     => 0,
        'vencidos'            => 0,
        'por_vencer'          => 0,
        'mis_proyectos'       => 0,
        'acciones_pendientes' => 0,
    ];

    foreach ($proyectosRaw as $id => $reg) {
        $etapa = (int)$reg['etapa'];
        $etapaInfo = $catalogo[$etapa] ?? null;

        // Cálculo de tiempo
        $fechainicio = (string)($reg['fechainicio'] ?? '');
        $fechafin    = (string)($reg['fechafin'] ?? '');
        $diasTotales = 0;
        $diasRestantes = 0;
        $diasAtraso = 0;
        $progresoTiempo = 0.0;
        $estadoTiempo = 'sin_fecha';

        if ($fechainicio !== '' && $fechafin !== '' && $fechainicio !== '0000-00-00' && $fechafin !== '0000-00-00') {
            try {
                $inicio = new DateTime($fechainicio);
                $fin    = new DateTime($fechafin);
                $diasTotales = (int)$inicio->diff($fin)->days;

                if ($hoy > $fin) {
                    $diasRestantes = 0;
                    $diasAtraso = (int)$fin->diff($hoy)->days;
                    $progresoTiempo = 100.0;
                    $estadoTiempo = 'vencido';
                } elseif ($diasTotales <= 0) {
                    $diasRestantes = 0;
                    $progresoTiempo = 100.0;
                    $estadoTiempo = 'por_vencer';
                } else {
                    $diasRestantes = (int)$hoy->diff($fin)->days;
                    $progresoTiempo = 100.0 - ($diasRestantes / $diasTotales) * 100.0;
                    if ($progresoTiempo < 0) $progresoTiempo = 0.0;
                    if ($progresoTiempo > 100) $progresoTiempo = 100.0;
                    $estadoTiempo = ($diasRestantes <= 7) ? 'por_vencer' : 'en_tiempo';
                }
            } catch (Exception $ex) {
                $estadoTiempo = 'sin_fecha';
            }
        }

        $encargados = $encargadosPorProyecto[$id] ?? [];
        $codigosEncargados = array_column($encargados, 'codigo');
        $esMiProyecto = ($codigoUsuario !== '' && in_array($codigoUsuario, $codigosEncargados, true));
        $puedeEditar = $esAdminOGerencia || (in_array($rolUsuario, [5, 9, 13], true) && $esMiProyecto);
        $puedeArchivar = $esAdminOGerencia;

        // Métricas de taller (maquinados + ensambles)
        $pl = $planosPorProyecto[$id] ?? [
            'fin_planos' => 0, 'fin_piezas' => 0, 'pend_planos' => 0, 'pend_piezas' => 0,
            'total_en_tabla_plano' => 0, 'activos_no_cero' => 0,
        ];
        $dg = $diagramasPorProyecto[$id] ?? [
            'total_en_tabla_diagrama' => 0, 'fin_diag' => 0, 'fin_piezas' => 0,
            'total_diag' => 0, 'total_piezas' => 0, 'pend_no_cero' => 0,
        ];

        $totalPlanos = $pl['fin_planos'] + $pl['pend_planos'];
        $totalPiezasPlanos = $pl['fin_piezas'] + $pl['pend_piezas'];

        // Alertas inteligentes (reglas de negocio de Solara)
        $alertas = [];

        if ($etapaInfo === null) {
            $alertas[] = [
                'tipo'           => 'sin_etapa',
                'severidad'      => 'danger',
                'titulo'         => 'Etapa sin asignar',
                'mensaje'        => 'Este proyecto no tiene una etapa válida asignada.',
                'accion_tipo'    => 'abrir_etapas',
                'accion_label'   => 'Asignar etapa',
                'etapa_sugerida' => 6,
            ];
        }

        if ($etapa < 13 && ($pl['total_en_tabla_plano'] > 0 || $dg['total_en_tabla_diagrama'] > 0)) {
            $detalleTrabajo = [];
            if ($pl['total_en_tabla_plano'] > 0) {
                $detalleTrabajo[] = $pl['total_en_tabla_plano'] . ' plano(s)';
            }
            if ($dg['total_en_tabla_diagrama'] > 0) {
                $detalleTrabajo[] = $dg['total_en_tabla_diagrama'] . ' diagrama(s)';
            }
            $alertas[] = [
                'tipo'           => 'subir_construccion',
                'severidad'      => 'warning',
                'titulo'         => 'Etapa desactualizada',
                'mensaje'        => 'Ya tiene ' . implode(' y ', $detalleTrabajo) . ' registrados; corresponde a "Construcción del equipo".',
                'accion_tipo'    => 'set_etapa',
                'accion_label'   => 'Pasar a Construcción',
                'etapa_sugerida' => 13,
            ];
        }

        if ($etapa === 13 && $pl['activos_no_cero'] === 0 && $dg['pend_no_cero'] === 0) {
            $alertas[] = [
                'tipo'           => 'subir_pruebas',
                'severidad'      => 'info',
                'titulo'         => 'Listo para siguiente etapa',
                'mensaje'        => 'Sin maquinados ni ensambles pendientes; listo para "Pruebas internas iniciales".',
                'accion_tipo'    => 'set_etapa',
                'accion_label'   => 'Pasar a Pruebas iniciales',
                'etapa_sugerida' => 14,
            ];
        }

        if ($estadoTiempo === 'vencido') {
            $alertas[] = [
                'tipo'           => 'fecha_vencida',
                'severidad'      => 'danger',
                'titulo'         => 'Fecha vencida',
                'mensaje'        => 'La fecha de entrega venció hace ' . $diasAtraso . ' ' . ($diasAtraso === 1 ? 'día' : 'días') . '.',
                'accion_tipo'    => 'editar_fecha',
                'accion_label'   => 'Reprogramar fecha',
                'etapa_sugerida' => null,
            ];
        } elseif ($estadoTiempo === 'por_vencer') {
            $alertas[] = [
                'tipo'           => 'por_vencer',
                'severidad'      => 'warning',
                'titulo'         => $diasRestantes === 0 ? 'Vence hoy' : 'Próximo a vencer',
                'mensaje'        => $diasRestantes === 0
                    ? 'La fecha límite de este proyecto es hoy.'
                    : 'Quedan ' . $diasRestantes . ' ' . ($diasRestantes === 1 ? 'día' : 'días') . ' para la fecha límite.',
                'accion_tipo'    => 'editar_fecha',
                'accion_label'   => 'Ajustar fecha',
                'etapa_sugerida' => null,
            ];
        }

        $urgenciaScore = 0;
        foreach ($alertas as $al) {
            if ($al['tipo'] === 'sin_etapa')              $urgenciaScore += 50;
            elseif ($al['tipo'] === 'subir_construccion') $urgenciaScore += 45;
            elseif ($al['tipo'] === 'subir_pruebas')      $urgenciaScore += 40;
            elseif ($al['tipo'] === 'fecha_vencida')      $urgenciaScore += 30;
            elseif ($al['tipo'] === 'por_vencer')         $urgenciaScore += 15;
        }

        $siguienteEtapa = null;
        if ($etapa >= 6 && $etapa < 21 && isset($catalogo[$etapa + 1])) {
            $siguienteEtapa = [
                'valor'  => $etapa + 1,
                'nombre' => $catalogo[$etapa + 1]['nombre'],
                'orden'  => $catalogo[$etapa + 1]['orden'],
            ];
        }

        $resumen['total']++;
        if (!empty($alertas)) $resumen['con_alertas']++;
        if ($etapa === 13) $resumen['en_construccion']++;
        if ($estadoTiempo === 'vencido') $resumen['vencidos']++;
        if ($estadoTiempo === 'por_vencer') $resumen['por_vencer']++;
        if ($esMiProyecto) $resumen['mis_proyectos']++;
        if ($puedeEditar && !empty($alertas)) $resumen['acciones_pendientes']++;

        $proyectos[] = [
            'id'             => $id,
            'nombre'         => (string)$reg['nombre'],
            'cliente'        => (string)($reg['cliente'] ?? ''),
            'detalles'       => (string)($reg['detalles'] ?? ''),
            'prioridad'      => (int)$reg['prioridad'],
            'fechainicio'    => $fechainicio,
            'fechafin'       => $fechafin,
            'diasTotales'    => $diasTotales,
            'diasRestantes'  => $diasRestantes,
            'diasAtraso'     => $diasAtraso,
            'progresoTiempo' => round($progresoTiempo, 1),
            'estadoTiempo'   => $estadoTiempo,
            'etapa'          => $etapa,
            'etapaValida'    => $etapaInfo !== null,
            'etapaOrden'     => $etapaInfo ? $etapaInfo['orden'] : 0,
            'etapaNombre'    => $etapaInfo ? $etapaInfo['nombre'] : 'Sin etapa asignada',
            'etapaFase'      => $etapaInfo ? $etapaInfo['fase'] : 'Pendiente',
            'progresoEtapa'  => $etapaInfo ? $etapaInfo['progreso'] : 0.0,
            'siguienteEtapa' => $siguienteEtapa,
            'encargados'     => $encargados,
            'esMiProyecto'   => $esMiProyecto,
            'puedeEditar'    => $puedeEditar,
            'puedeArchivar'  => $puedeArchivar,
            'urgenciaScore'  => $urgenciaScore,
            'alertas'        => $alertas,
            'taller'         => [
                'mostrar'               => ($etapa === 13 || $totalPlanos > 0 || $dg['total_diag'] > 0),
                'planosFinalizados'     => $pl['fin_planos'],
                'planosTotal'           => $totalPlanos,
                'piezasMaquinadas'      => $pl['fin_piezas'],
                'piezasMaquinadosTotal' => $totalPiezasPlanos,
                'planosCompletos'       => ($totalPlanos > 0 && $pl['fin_planos'] === $totalPlanos) || ($etapa === 13 && $totalPlanos === 0),
                'diagramasFinalizados'  => $dg['fin_diag'],
                'diagramasTotal'        => $dg['total_diag'],
                'piezasEnsambladas'     => $dg['fin_piezas'],
                'piezasEnsambleTotal'   => $dg['total_piezas'],
                'diagramasCompletos'    => ($dg['total_diag'] > 0 && $dg['fin_diag'] === $dg['total_diag']) || ($etapa === 13 && $dg['total_diag'] === 0),
            ],
        ];
    }

    return [
        'proyectos' => $proyectos,
        'resumen'   => $resumen,
    ];
}
