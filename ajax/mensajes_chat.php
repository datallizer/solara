<?php
$auth_json = true;
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

$codigoUsuario = (string)($_SESSION['codigo'] ?? '');
$rolUsuario    = (int)($_SESSION['rol'] ?? 0);

function solara_msg_rol_info(int $rol): array
{
    switch ($rol) {
        case 1:  return ['label' => 'Administrador',     'grupo' => 'direccion'];
        case 2:  return ['label' => 'Gerencia',          'grupo' => 'direccion'];
        case 4:  return ['label' => 'Técnico controles', 'grupo' => 'taller'];
        case 5:  return ['label' => 'Ing. Diseño',       'grupo' => 'ingenieria'];
        case 6:  return ['label' => 'Compras',           'grupo' => 'compras'];
        case 7:  return ['label' => 'Almacenista',       'grupo' => 'compras'];
        case 8:  return ['label' => 'Técnico mecánico',  'grupo' => 'taller'];
        case 9:  return ['label' => 'Ing. Control',      'grupo' => 'ingenieria'];
        case 10: return ['label' => 'Recursos Humanos',  'grupo' => 'rrhh'];
        case 13: return ['label' => 'Ing. Laser',        'grupo' => 'ingenieria'];
        default: return ['label' => 'Usuario',           'grupo' => 'otros'];
    }
}

function solara_obtener_datos_mensajes(mysqli $con, string $codigoUsuario, bool $incluirDestinatarios = true): array
{
    $codigoEsc = mysqli_real_escape_string($con, $codigoUsuario);

    // 1. Destinatarios activos (opcional para polling ligero de solo badge)
    $destinatarios = [];
    if ($incluirDestinatarios) {
        $sqlUsers = "SELECT codigo, nombre, apellidop, apellidom, rol, medio, ubicacion
                     FROM usuarios
                     WHERE estatus = 1 AND rol <> 12 AND codigo <> '$codigoEsc'
                     ORDER BY FIELD(rol, 1, 2, 5, 9, 13, 6, 7, 10, 4, 8), nombre ASC";
        if ($resU = mysqli_query($con, $sqlUsers)) {
            while ($u = mysqli_fetch_assoc($resU)) {
                $rolInfo = solara_msg_rol_info((int)$u['rol']);
                $destinatarios[] = [
                    'codigo'         => (string)$u['codigo'],
                    'nombreCompleto' => trim($u['nombre'] . ' ' . $u['apellidop'] . ' ' . $u['apellidom']),
                    'nombreCorto'    => trim($u['nombre'] . ' ' . $u['apellidop']),
                    'rol'            => (int)$u['rol'],
                    'rolLabel'       => $rolInfo['label'],
                    'grupo'          => $rolInfo['grupo'],
                    'medio'          => (string)($u['medio'] ?? ''),
                    'ubicacion'      => trim((string)($u['ubicacion'] ?? '')),
                ];
            }
        }
    }

    // 2. Mensajes recibidos (priorizando no leídos primero, luego más recientes)
    $recibidos = [];
    $noLeidos = 0;
    $sqlRec = "SELECT m.id, m.mensaje, m.estatus, m.emisor, m.fecha, m.hora,
                      u.nombre, u.apellidop, u.apellidom, u.medio, u.rol, u.estatus AS emisor_activo
               FROM mensajes m
               LEFT JOIN usuarios u ON m.emisor = u.codigo
               WHERE m.idcodigo = '$codigoEsc'
               ORDER BY m.estatus DESC, m.fecha DESC, m.id DESC
               LIMIT 30";
    if ($resR = mysqli_query($con, $sqlRec)) {
        while ($r = mysqli_fetch_assoc($resR)) {
            $est = (int)$r['estatus'];
            if ($est === 1) $noLeidos++;
            $emisorCod = (string)$r['emisor'];
            $esSistema = ($emisorCod === '999' || empty($r['nombre']));
            $nombreEmisor = $esSistema
                ? 'SOLARA Sistema'
                : trim($r['nombre'] . ' ' . $r['apellidop'] . ' ' . $r['apellidom']);
            $rolInfo = $esSistema
                ? ['label' => 'Notificación automática', 'grupo' => 'sistema']
                : solara_msg_rol_info((int)($r['rol'] ?? 0));

            $recibidos[] = [
                'id'             => (int)$r['id'],
                'direccion'      => 'recibido',
                'mensaje'        => (string)$r['mensaje'],
                'estatus'        => $est, // 1 = no leído, 0 = leído
                'fecha'          => (string)$r['fecha'],
                'hora'           => (string)$r['hora'],
                'personaCodigo'  => $emisorCod,
                'personaNombre'  => $nombreEmisor,
                'personaRol'     => $rolInfo['label'],
                'personaMedio'   => $esSistema ? 'images/ics.png' : (string)($r['medio'] ?? ''),
                'esSistema'      => $esSistema,
                'puedeResponder' => (!$esSistema && (int)($r['emisor_activo'] ?? 0) === 1 && $emisorCod !== $codigoUsuario),
            ];
        }
    }

    // Conteo exacto de no leídos totales (por si hubiera > 30)
    if ($resCnt = mysqli_query($con, "SELECT COUNT(*) AS c FROM mensajes WHERE idcodigo = '$codigoEsc' AND estatus = 1")) {
        $noLeidos = (int)(mysqli_fetch_assoc($resCnt)['c'] ?? $noLeidos);
    }

    // 3. Mensajes enviados recientes (con estado de lectura real del destinatario)
    $enviados = [];
    $pendientesEnviados = 0;
    if ($incluirDestinatarios) {
        $sqlEnv = "SELECT m.id, m.mensaje, m.estatus, m.idcodigo, m.fecha, m.hora,
                          u.nombre, u.apellidop, u.apellidom, u.medio, u.rol
                   FROM mensajes m
                   LEFT JOIN usuarios u ON m.idcodigo = u.codigo
                   WHERE m.emisor = '$codigoEsc'
                   ORDER BY m.fecha DESC, m.id DESC
                   LIMIT 30";
        if ($resE = mysqli_query($con, $sqlEnv)) {
            while ($e = mysqli_fetch_assoc($resE)) {
                $est = (int)$e['estatus'];
                if ($est === 1) $pendientesEnviados++;
                $nombreDest = !empty($e['nombre'])
                    ? trim($e['nombre'] . ' ' . $e['apellidop'] . ' ' . $e['apellidom'])
                    : ('Usuario #' . $e['idcodigo']);
                $rolInfo = solara_msg_rol_info((int)($e['rol'] ?? 0));

                $enviados[] = [
                    'id'            => (int)$e['id'],
                    'direccion'     => 'enviado',
                    'mensaje'       => (string)$e['mensaje'],
                    'estatus'       => $est, // 1 = sin leer aún, 0 = ya leído
                    'fecha'         => (string)$e['fecha'],
                    'hora'          => (string)$e['hora'],
                    'personaCodigo' => (string)$e['idcodigo'],
                    'personaNombre' => $nombreDest,
                    'personaRol'    => $rolInfo['label'],
                    'personaMedio'  => (string)($e['medio'] ?? ''),
                    'puedeRetirar'  => ($est === 1),
                ];
            }
        }
    }

    return [
        'ok'            => true,
        'timestamp'     => date('H:i:s'),
        'resumen'       => [
            'no_leidos'           => $noLeidos,
            'recibidos_total'     => count($recibidos),
            'enviados_total'      => count($enviados),
            'pendientes_enviados' => $pendientesEnviados,
        ],
        'destinatarios' => $destinatarios,
        'recibidos'     => $recibidos,
        'enviados'      => $enviados,
    ];
}

// =========================================================================
// GET: Obtener badge o datos completos del centro de mensajería
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    session_write_close();
    $soloResumen = !empty($_GET['summary']);
    if ($soloResumen) {
        $codigoEsc = mysqli_real_escape_string($con, $codigoUsuario);
        $noLeidos = 0;
        if ($resCnt = mysqli_query($con, "SELECT COUNT(*) AS c FROM mensajes WHERE idcodigo = '$codigoEsc' AND estatus = 1")) {
            $noLeidos = (int)(mysqli_fetch_assoc($resCnt)['c'] ?? 0);
        }
        echo json_encode([
            'ok'        => true,
            'timestamp' => date('H:i:s'),
            'no_leidos' => $noLeidos,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(solara_obtener_datos_mensajes($con, $codigoUsuario, true), JSON_UNESCAPED_UNICODE);
    exit;
}

// =========================================================================
// POST: Enviar mensaje, marcar leído o retirar mensaje no leído
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawBody = file_get_contents('php://input');
    $payload = json_decode($rawBody ?: '', true);
    if (!is_array($payload)) {
        $payload = $_POST;
    }

    $action = (string)($payload['action'] ?? '');

    if ($action === 'enviar') {
        $mensaje = trim((string)($payload['mensaje'] ?? ''));
        $dests   = $payload['destinatarios'] ?? [];

        if ($mensaje === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Escribe un mensaje antes de enviar.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (mb_strlen($mensaje, 'UTF-8') > 200) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'El mensaje no puede exceder los 200 caracteres.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (!is_array($dests) || count($dests) === 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Selecciona al menos un destinatario.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Filtrar destinatarios únicos y válidos
        $destCodes = [];
        foreach ($dests as $d) {
            $code = trim((string)$d);
            if ($code !== '' && ctype_digit($code) && $code !== $codigoUsuario) {
                $destCodes[$code] = $code;
            }
        }
        if (empty($destCodes)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Los destinatarios seleccionados no son válidos.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Validar que existan y estén activos
        $inList = implode(',', array_map('intval', array_values($destCodes)));
        $validCodes = [];
        if ($resV = mysqli_query($con, "SELECT codigo FROM usuarios WHERE estatus = 1 AND rol <> 12 AND codigo IN ($inList)")) {
            while ($rowV = mysqli_fetch_assoc($resV)) {
                $validCodes[] = (string)$rowV['codigo'];
            }
        }
        if (empty($validCodes)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'No se encontraron destinatarios activos válidos.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $fecha   = date('Y-m-d');
        $hora    = date('H:i');
        $estatus = 1;

        $stmt = mysqli_prepare($con, "INSERT INTO mensajes (mensaje, idcodigo, emisor, fecha, hora, estatus) VALUES (?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'Error al preparar el envío.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $enviadosOk = 0;
        foreach ($validCodes as $destId) {
            $destInt = (int)$destId;
            mysqli_stmt_bind_param($stmt, 'sisssi', $mensaje, $destInt, $codigoUsuario, $fecha, $hora, $estatus);
            if (mysqli_stmt_execute($stmt)) {
                $enviadosOk++;
            }
        }
        mysqli_stmt_close($stmt);

        $data = solara_obtener_datos_mensajes($con, $codigoUsuario, true);
        $data['message'] = $enviadosOk === 1
            ? 'Mensaje enviado correctamente.'
            : "Mensaje enviado a $enviadosOk destinatarios.";
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'marcar_leido') {
        $msgId = (int)($payload['id'] ?? 0);
        if ($msgId <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'ID de mensaje inválido.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $codInt = (int)$codigoUsuario;
        $stmt = mysqli_prepare($con, "UPDATE mensajes SET estatus = 0 WHERE id = ? AND idcodigo = ?");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'ii', $msgId, $codInt);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
        $data = solara_obtener_datos_mensajes($con, $codigoUsuario, true);
        $data['message'] = 'Mensaje marcado como leído.';
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'marcar_todos_leidos') {
        $codInt = (int)$codigoUsuario;
        $stmt = mysqli_prepare($con, "UPDATE mensajes SET estatus = 0 WHERE idcodigo = ? AND estatus = 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $codInt);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
        $data = solara_obtener_datos_mensajes($con, $codigoUsuario, true);
        $data['message'] = 'Todos los mensajes fueron marcados como leídos.';
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'retirar_enviado') {
        $msgId = (int)($payload['id'] ?? 0);
        if ($msgId <= 0) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'ID inválido.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $stmt = mysqli_prepare($con, "DELETE FROM mensajes WHERE id = ? AND emisor = ? AND estatus = 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'is', $msgId, $codigoUsuario);
            mysqli_stmt_execute($stmt);
            $affected = mysqli_stmt_affected_rows($stmt);
            mysqli_stmt_close($stmt);
        } else {
            $affected = 0;
        }

        if ($affected <= 0) {
            http_response_code(409);
            echo json_encode(['ok' => false, 'error' => 'El mensaje ya fue leído por el destinatario o no existe.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $data = solara_obtener_datos_mensajes($con, $codigoUsuario, true);
        $data['message'] = 'Mensaje retirado antes de ser leído.';
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Acción no reconocida.'], JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'error' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE);
