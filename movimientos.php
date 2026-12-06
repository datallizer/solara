<?php
$ubicacion_pagina = 'Dashboard';
$allowed_roles = [1, 2, 10];
require_once __DIR__ . '/includes/auth.php';

$sql = "SELECT * FROM asistencia WHERE estatus = 1 AND idcodigo = '$codigo' LIMIT 1";
$result = mysqli_query($con, $sql);

// If a matching record is found, set variables for modal content
if (mysqli_num_rows($result) > 0) {
    $registro = mysqli_fetch_assoc($result);
    $entrada = $registro['entrada'];
    $salida = $registro['salida'];
    $fecha = $registro['fecha'];

    // Convertir la hora de entrada y salida a objetos DateTime
    $entrada_dt = new DateTime($entrada);
    $salida_dt = new DateTime($salida);

    // Calcular la diferencia entre la hora de entrada y salida
    $duracion_jornada = $entrada_dt->diff($salida_dt)->format('%H:%I'); // Formato horas:minutos
?>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script>
        $(document).ready(function() {
            $('#revision').modal('show');
        });
    </script>
<?php
}
?>

<!-- Modal solicitud salida -->
<div class="modal fade" id="revision" tabindex="-1" aria-labelledby="exampleModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h1 class="modal-title fs-5" id="exampleModalLabel"><b>COMPLETAR HORA DE SALIDA</b></h1>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form action="services/codeasistencia.php" method="POST" class="row">
                    <input type="hidden" id="id" name="id" value="<?= e($registro['id']); ?>">
                    <input type="hidden" id="codigo" name="codigo" value="<?= e($registro['idcodigo']); ?>">
                    <div class="col-12">
                        <p class="small">Recibiste una solicitud de revisión sobre tu <b>hora de salida</b>, verifica que los datos sean correctos y si estas de acuerdo aprueba la solicitud.</p>
                    </div>
                    <div class="form-floating col-12 mb-3">
                        <input type="text" class="form-control" id="fecha" value="<?= $fecha; ?>" placeholder="Fecha" disabled>
                        <label for="fecha">Fecha <span class="small">(YYYY/MM/DD)</span></label>
                    </div>
                    <div class="form-floating col-6 mb-3">
                        <input type="text" class="form-control" id="entrada" value="<?= $entrada; ?>" placeholder="Entrada" disabled>
                        <label for="entrada">Hora de entrada</label>
                    </div>
                    <div class="form-floating col-6 mb-3">
                        <input style="background-color:#ffdca1;" type="text" class="form-control" id="salida" value="<?= $salida; ?>" placeholder="Salida" disabled>
                        <label for="salida">Hora de salida</label>
                    </div>
                    <div class="col-12">
                        <p>Tu jornada fue de: <b><?= $duracion_jornada; ?></b> <span class="small">hrs</span></p>
                    </div>
                    <div class="modal-footer">
                        <p class="small">Tu jornada total de trabajo se calcula con el número de entradas y salidas que registres en un día, si deseas conocer el total de horas trabajadas para este día puedes consultarlo en <a href="asistenciapersonal.php?id=<?= e($registro['idcodigo']); ?>">asistencia</a>.</p>
                        <button type="submit" class="btn btn-danger" name="rechazar">Rechazar</button>
                        <button type="submit" class="btn btn-success" name="aprobar">Aprobar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="css/styles.css">
    <link rel="shortcut icon" type="image/x-icon" href="images/ics.png" />
    <link rel="stylesheet" href="https://cdn.datatables.net/2.3.2/css/dataTables.bootstrap5.min.css">
    <title>Movimientos | Solara</title>
</head>

<body class="sb-nav-fixed">
    <?php include 'sidenav.php'; ?>
<?php include 'mensajes.php'; ?>
    <div id="layoutSidenav">
        <div id="layoutSidenav_content">
            <div class="container-fluid">
                <div class="row justify-content-md-center justify-content-start mt-5 mb-5">
                    <div class="col-12">
                        <h2 class="mb-3">MOVIMIENTOS DEL SISTEMA</h2>
                    </div>
                    <?php
                    $verTodosMov = isset($_GET['todos']) && $_GET['todos'] === '1';
                    $fechaDesdeMov = isset($_GET['desde']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['desde'])
                        ? $_GET['desde']
                        : date('Y-m-d', strtotime('-30 days'));
                    $fechaHastaMov = isset($_GET['hasta']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['hasta'])
                        ? $_GET['hasta']
                        : date('Y-m-d');
                    ?>
                    <div class="col-12 p-3 text-center" style="border: 1.5px solid #e7e7e7;">
                        <form method="GET" class="row g-2 align-items-end justify-content-end mb-3 text-start">
                            <div class="col-auto">
                                <label class="form-label small mb-0">Desde</label>
                                <input type="date" name="desde" class="form-control form-control-sm" value="<?= e($fechaDesdeMov); ?>">
                            </div>
                            <div class="col-auto">
                                <label class="form-label small mb-0">Hasta</label>
                                <input type="date" name="hasta" class="form-control form-control-sm" value="<?= e($fechaHastaMov); ?>">
                            </div>
                            <div class="col-auto">
                                <button type="submit" class="btn btn-primary btn-sm">Filtrar</button>
                                <a href="movimientos.php?todos=1" class="btn btn-outline-secondary btn-sm">Ver todo</a>
                            </div>
                        </form>
                        <table id="miTabla" class="table table-striped">
                            <thead>
                                <tr>
                                    <th scope="col">#</th>
                                    <th scope="col">Usuario</th>
                                    <th scope="col">Detalles</th>
                                    <th scope="col">Hora</th>
                                    <th scope="col">Fecha</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $whereFecha = $verTodosMov ? "" : " AND h.fecha BETWEEN '$fechaDesdeMov' AND '$fechaHastaMov'";
                                if (isset($_SESSION['rol']) && in_array($_SESSION['rol'], [1, 2])) {
                                    $query = "SELECT h.id, h.detalles, h.hora, h.fecha, u.nombre, u.apellidop, u.apellidom
                                              FROM historial h
                                              INNER JOIN usuarios u ON h.idcodigo = u.codigo
                                              WHERE 1=1 $whereFecha
                                              ORDER BY h.id DESC";
                                } else {
                                    $codigoInt = (int)$codigo;
                                    $query = "SELECT h.id, h.detalles, h.hora, h.fecha, u.nombre, u.apellidop, u.apellidom
                                              FROM historial h
                                              INNER JOIN usuarios u ON h.idcodigo = u.codigo
                                              WHERE u.codigo = $codigoInt $whereFecha
                                              ORDER BY h.id DESC";
                                }

                                $query_run = mysqli_query($con, $query);

                                if ($query_run && mysqli_num_rows($query_run) > 0) {
                                    foreach ($query_run as $registro) {
                                ?>
                                        <tr>
                                            <td>
                                                <p><?= e($registro['id']); ?></p>
                                            </td>
                                            <td><?= e($registro['nombre'] . ' ' . $registro['apellidop'] . ' ' . $registro['apellidom']); ?></td>
                                            <td>
                                                <p><?= e($registro['detalles']); ?></p>
                                            </td>
                                            <td>
                                                <p><?= e($registro['hora']); ?></p>
                                            </td>
                                            <td>
                                                <p><?= e($registro['fecha']); ?></p>
                                            </td>
                                        </tr>
                                <?php
                                    }
                                }
                                ?>

                            </tbody>
                        </table>
                    </div>

                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js" integrity="sha384-WyOxWvTyr1QaMPfiPJSv76iReVthorl5uWlFtZPyK0IEB0hGzo9y5Bp9mYanr8Bu" crossorigin="anonymous"></script>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/2.3.2/js/dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/2.3.2/js/dataTables.bootstrap5.min.js"></script>
    <script src="js/datatables.js"></script>
    <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script>

        </script>
    <?php include 'includes/alerts.php'; ?>
</body>

</html>