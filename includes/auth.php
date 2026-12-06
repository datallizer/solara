<?php
require_once __DIR__ . '/security.php';
solara_start_session();
solara_send_security_headers();

require_once __DIR__ . '/../dbcon.php';

$solaraAuthOk = false;
$codigo = $_SESSION['codigo'] ?? null;

if ($codigo !== null && $codigo !== '') {
    $stmtAuth = mysqli_prepare($con, "SELECT codigo, rol, estatus FROM usuarios WHERE codigo = ? AND estatus = 1 LIMIT 1");
    if ($stmtAuth) {
        $codigoStr = (string)$codigo;
        mysqli_stmt_bind_param($stmtAuth, "s", $codigoStr);
        mysqli_stmt_execute($stmtAuth);
        mysqli_stmt_bind_result($stmtAuth, $dbCodigo, $dbRol, $dbEstatus);
        if (mysqli_stmt_fetch($stmtAuth)) {
            $solaraAuthOk = true;
            // Mantener el rol en sesión sincronizado con la base de datos
            $_SESSION['rol'] = $dbRol;
        }
        mysqli_stmt_close($stmtAuth);
    }
}

if (!$solaraAuthOk) {
    if (!empty($auth_json)) {
        if (!headers_sent()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'ok'    => false,
            'error' => 'Sesión no autorizada.'
        ]);
        exit();
    }

    $_SESSION['alert'] = [
        'title'   => 'SESIÓN NO INICIADA',
        'message' => 'Para acceder debes iniciar sesión primero',
        'icon'    => 'info'
    ];
    header('Location: ' . solara_get_login_url());
    exit();
}

// Garantizar que exista token CSRF activo en la sesión
csrf_token();

// Validar CSRF automáticamente en todas las peticiones POST a services/ y ajax/
$scriptPathNorm = str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME'] ?? '');
$isServiceOrAjax = (strpos($scriptPathNorm, '/services/') !== false || strpos($scriptPathNorm, '/ajax/') !== false);
if ($isServiceOrAjax && $_SERVER['REQUEST_METHOD'] === 'POST' && empty($skip_csrf)) {
    verify_csrf_or_fail(!empty($auth_json));
}

// Validar roles permitidos si la página/servicio definió $allowed_roles
if (!empty($allowed_roles) && is_array($allowed_roles)) {
    require_role($allowed_roles, !empty($auth_json));
}

// Actualizar ubicación del usuario si la vista definió $ubicacion_pagina
if (!empty($ubicacion_pagina) && is_string($ubicacion_pagina)) {
    $stmtUbic = mysqli_prepare($con, "UPDATE `usuarios` SET `ubicacion` = ? WHERE `usuarios`.`codigo` = ?");
    if ($stmtUbic) {
        $codigoStr = (string)$codigo;
        mysqli_stmt_bind_param($stmtUbic, "ss", $ubicacion_pagina, $codigoStr);
        mysqli_stmt_execute($stmtUbic);
        mysqli_stmt_close($stmtUbic);
    }
}
