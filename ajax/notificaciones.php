<?php
$auth_json = true;
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/notificaciones_helper.php';

header('Content-Type: application/json; charset=utf-8');

$codigoUsuario = (string)($_SESSION['codigo'] ?? '');
$rolUsuario    = (int)($_SESSION['rol'] ?? 0);

// Liberar bloqueo de sesión inmediatamente (solo lectura)
session_write_close();

$payload = solara_obtener_notificaciones($con, $rolUsuario, $codigoUsuario);
echo json_encode($payload, JSON_UNESCAPED_UNICODE);
