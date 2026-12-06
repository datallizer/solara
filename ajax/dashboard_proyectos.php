<?php
$auth_json = true;
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dashboard_helper.php';

header('Content-Type: application/json; charset=utf-8');

$codigoUsuario = (string)($_SESSION['codigo'] ?? '');
$rolUsuario    = (int)($_SESSION['rol'] ?? 0);

// =========================================================================
// GET: Consultar estado actual del dashboard
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    session_write_close();
    $data = solara_obtener_proyectos_dashboard($con, $rolUsuario, $codigoUsuario);
    if (isset($data['error'])) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => $data['error']], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode([
        'ok'               => true,
        'timestamp'        => date('H:i:s'),
        'rol'              => $rolUsuario,
        'esAdminOGerencia' => in_array($rolUsuario, [1, 2], true),
        'catalogoEtapas'   => solara_etapas_catalogo(),
        'resumen'          => $data['resumen'],
        'proyectos'        => $data['proyectos'],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// =========================================================================
// POST: Actualizaciones rápidas desde el dashboard (CSRF validado por auth.php)
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawBody = file_get_contents('php://input');
    $payload = json_decode($rawBody ?: '', true);
    if (!is_array($payload)) {
        $payload = $_POST;
    }

    $action     = (string)($payload['action'] ?? '');
    $proyectoId = (int)($payload['id'] ?? 0);

    if ($proyectoId <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'ID de proyecto inválido.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!solara_puede_actualizar_proyecto($con, $proyectoId, $rolUsuario, $codigoUsuario)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'No tienes permisos para actualizar este proyecto.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $catalogo = solara_etapas_catalogo();

    if ($action === 'update_etapa') {
        $etapa = (int)($payload['etapa'] ?? 0);
        if (!isset($catalogo[$etapa])) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'La etapa seleccionada no es válida.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $stmt = mysqli_prepare($con, "UPDATE proyecto SET etapa = ? WHERE id = ? AND estatus = 1");
        if (!$stmt) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'Error al preparar actualización.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        mysqli_stmt_bind_param($stmt, 'ii', $etapa, $proyectoId);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        if (!$ok) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'No se pudo actualizar la etapa.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $data = solara_obtener_proyectos_dashboard($con, $rolUsuario, $codigoUsuario);
        echo json_encode([
            'ok'        => true,
            'message'   => 'Etapa actualizada a "' . $catalogo[$etapa]['nombre'] . '".',
            'timestamp' => date('H:i:s'),
            'resumen'   => $data['resumen'] ?? [],
            'proyectos' => $data['proyectos'] ?? [],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'update_rapido') {
        $etapa       = (int)($payload['etapa'] ?? 0);
        $prioridad   = (int)($payload['prioridad'] ?? 1);
        $fechainicio = trim((string)($payload['fechainicio'] ?? ''));
        $fechafin    = trim((string)($payload['fechafin'] ?? ''));
        $detalles    = trim((string)($payload['detalles'] ?? ''));

        if (!isset($catalogo[$etapa])) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Seleccione una etapa válida (1 a 16).'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($prioridad < 1 || $prioridad > 30) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'La prioridad debe estar entre 1 y 30.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $dateRegex = '/^\d{4}-\d{2}-\d{2}$/';
        if (!preg_match($dateRegex, $fechainicio) || !preg_match($dateRegex, $fechafin)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Las fechas de inicio y finalización deben tener formato válido.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($fechafin < $fechainicio) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'La fecha de finalización no puede ser anterior a la fecha de inicio.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (mb_strlen($detalles, 'UTF-8') > 2000) {
            $detalles = mb_substr($detalles, 0, 2000, 'UTF-8');
        }

        $stmt = mysqli_prepare(
            $con,
            "UPDATE proyecto SET etapa = ?, prioridad = ?, fechainicio = ?, fechafin = ?, detalles = ? WHERE id = ? AND estatus = 1"
        );
        if (!$stmt) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'Error al preparar actualización.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        mysqli_stmt_bind_param($stmt, 'iisssi', $etapa, $prioridad, $fechainicio, $fechafin, $detalles, $proyectoId);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        if (!$ok) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'No se pudo actualizar el proyecto.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $data = solara_obtener_proyectos_dashboard($con, $rolUsuario, $codigoUsuario);
        echo json_encode([
            'ok'        => true,
            'message'   => 'Proyecto actualizado correctamente.',
            'timestamp' => date('H:i:s'),
            'resumen'   => $data['resumen'] ?? [],
            'proyectos' => $data['proyectos'] ?? [],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'archivar') {
        if (!in_array($rolUsuario, [1, 2], true)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Solo Dirección/Administración puede archivar proyectos.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $stmt = mysqli_prepare($con, "UPDATE proyecto SET estatus = 0 WHERE id = ?");
        if (!$stmt) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'Error al preparar archivado.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        mysqli_stmt_bind_param($stmt, 'i', $proyectoId);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        if (!$ok) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'No se pudo archivar el proyecto.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $data = solara_obtener_proyectos_dashboard($con, $rolUsuario, $codigoUsuario);
        echo json_encode([
            'ok'        => true,
            'message'   => 'Proyecto archivado (movido a proyectos finalizados).',
            'timestamp' => date('H:i:s'),
            'resumen'   => $data['resumen'] ?? [],
            'proyectos' => $data['proyectos'] ?? [],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Acción no reconocida.'], JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'error' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE);
