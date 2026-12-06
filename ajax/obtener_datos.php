<?php
$auth_json = true;
require_once __DIR__ . '/../includes/auth.php';
session_write_close();
header('Content-Type: application/json; charset=utf-8');

// Una sola consulta agregada en lugar de 1 + 3N consultas en bucle
$sql = "SELECT
            pr.*,
            COALESCE(pl.suma_piezas, 0) AS suma_piezas,
            COALESCE(asg.suma_asignadas, 0) AS suma_asignadas,
            COALESCE(pl.suma_piezas_terminadas, 0) AS suma_piezas_terminadas
        FROM proyecto pr
        LEFT JOIN (
            SELECT
                idproyecto,
                SUM(piezas) AS suma_piezas,
                SUM(CASE WHEN estatusplano = 0 THEN piezas ELSE 0 END) AS suma_piezas_terminadas
            FROM plano
            GROUP BY idproyecto
        ) pl ON pl.idproyecto = pr.id
        LEFT JOIN (
            SELECT
                p.idproyecto,
                SUM(p.piezas) AS suma_asignadas
            FROM plano p
            INNER JOIN (SELECT DISTINCT idplano FROM asignacionplano) a ON a.idplano = p.id
            GROUP BY p.idproyecto
        ) asg ON asg.idproyecto = pr.id
        WHERE pr.estatus = 1
        ORDER BY pr.prioridad ASC";

$query_run = mysqli_query($con, $sql);
$resultado = [];
if ($query_run) {
    while ($registro = mysqli_fetch_assoc($query_run)) {
        $resultado[] = $registro;
    }
}

echo json_encode($resultado);
