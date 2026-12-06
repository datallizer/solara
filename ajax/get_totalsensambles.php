<?php
$auth_json = true;
require_once __DIR__ . '/../includes/auth.php';
session_write_close();
header('Content-Type: application/json; charset=utf-8');

$query = "SELECT
            SUM(estatusplano = '1') AS asignados,
            SUM(estatusplano = '3') AS progreso,
            SUM(estatusplano = '2') AS pausados
          FROM diagrama
          WHERE estatusplano IN ('1', '2', '3')";
$result = mysqli_query($con, $query);
$row = $result ? mysqli_fetch_assoc($result) : [];

echo json_encode([
    'asignados' => (int)($row['asignados'] ?? 0),
    'progreso'  => (int)($row['progreso'] ?? 0),
    'pausados'  => (int)($row['pausados'] ?? 0),
]);
