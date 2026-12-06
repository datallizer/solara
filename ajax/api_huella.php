<?php
$auth_json = true;
$allowed_roles = [1, 2];
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método no permitido.']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
    $data = $_POST;
}

$action = isset($data['action']) ? trim($data['action']) : '';
$userId = isset($data['user_id']) ? intval($data['user_id']) : 0;

if ($userId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'ID de usuario inválido.']);
    exit;
}

if ($action === 'save') {
    $templateB64 = isset($data['templateBase64']) ? trim($data['templateBase64']) : '';
    $imageB64 = isset($data['imageBase64']) ? trim($data['imageBase64']) : '';

    if ($templateB64 === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'No se recibió la plantilla biométrica de la huella.']);
        exit;
    }

    $templateBin = base64_decode($templateB64, true);
    if ($templateBin === false || strlen($templateBin) < 20) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'La plantilla biométrica es inválida.']);
        exit;
    }

    $imageBin = null;
    if ($imageB64 !== '') {
        $decodedImg = base64_decode($imageB64, true);
        if ($decodedImg !== false) {
            $imageBin = $decodedImg;
        }
    }

    $stmt = mysqli_prepare($con, "UPDATE usuarios SET huella = ?, huella3 = ?, fid = ? WHERE id = ?");
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Error al preparar la consulta: ' . mysqli_error($con)]);
        exit;
    }

    $null1 = null;
    $null2 = null;
    mysqli_stmt_bind_param($stmt, "bbii", $null1, $null2, $userId, $userId);
    mysqli_stmt_send_long_data($stmt, 0, $templateBin);
    if ($imageBin !== null) {
        mysqli_stmt_send_long_data($stmt, 1, $imageBin);
    }

    $ok = mysqli_stmt_execute($stmt);
    $err = mysqli_stmt_error($stmt);
    mysqli_stmt_close($stmt);

    if ($ok) {
        echo json_encode([
            'ok' => true,
            'message' => 'Huella registrada correctamente en la base de datos.'
        ]);
    } else {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'No se pudo guardar la huella: ' . $err]);
    }
    exit;
}

if ($action === 'delete') {
    $stmt = mysqli_prepare($con, "UPDATE usuarios SET huella = NULL, huella2 = NULL, huella3 = NULL, fid = NULL WHERE id = ?");
    if (!$stmt) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Error al preparar la consulta.']);
        exit;
    }

    mysqli_stmt_bind_param($stmt, "i", $userId);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if ($ok) {
        echo json_encode(['ok' => true, 'message' => 'Huella eliminada correctamente.']);
    } else {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'No se pudo eliminar la huella.']);
    }
    exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'error' => 'Acción no reconocida.']);
