<?php
require_once __DIR__ . '/includes/security.php';
solara_start_session();
solara_send_security_headers();
require_once __DIR__ . '/dbcon.php';

if (isset($_SESSION['codigo'])) {
    $idcodigo = (string)$_SESSION['codigo'];
    $stmt = mysqli_prepare($con, "UPDATE `usuarios` SET `ubicacion` = 'Sesión cerrada' WHERE `usuarios`.`codigo` = ?");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "s", $idcodigo);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();
header("Location: login.php");
exit();
