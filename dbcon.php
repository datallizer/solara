<?php
require_once __DIR__ . '/includes/config.php';

$dbCfg = solara_config('db');
$con = mysqli_connect(
    $dbCfg['host'],
    $dbCfg['user'],
    $dbCfg['pass'],
    $dbCfg['name'],
    (int)($dbCfg['port'] ?? 3306)
);

if (!$con) {
    error_log('Error de conexión MySQL en Solara: ' . mysqli_connect_error());
    die('Error de conexión con la base de datos. Contacte a soporte.');
}

mysqli_set_charset($con, 'utf8mb4');
