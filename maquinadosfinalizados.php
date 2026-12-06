<?php
header('Content-Type: text/html; charset=UTF-8');
$ubicacion_pagina = 'Maquinados';
$allowed_roles = [1, 2, 5, 8, 9, 13];
require_once __DIR__ . '/includes/auth.php';

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Maquinados finalizados | Solara</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/2.3.2/css/dataTables.bootstrap5.min.css">
    <link rel="shortcut icon" type="image/x-icon" href="images/ics.png" />
    <link rel="stylesheet" href="css/styles.css">
</head>
<body class="sb-nav-fixed">
    <?php include 'sidenav.php'; ?>
<?php include 'mensajes.php'; ?>
    <div id="layoutSidenav">
        <div id="layoutSidenav_content">
            <div class="container-fluid">
                <a href="maquinados.php" class="btn btn-primary btn-sm" id="floatingButton">
                    Maquinados<br>activos
                </a>
                <div class="row mb-5 mt-5">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h4>MAQUINADOS FINALIZADOS</h4>
                            </div>
                            <div class="card-body">
                                <table id="miTablaDos" data-dt-length="100" class="table table-bordered table-striped" style="width: 100%;">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Proyecto</th>
                                            <th>Plano / actividad asociados</th>
                                            <th>Número de piezas</th>
                                            <th>Operadores asignados</th>
                                            <th>Prioridad</th>
                                            <th>Nivel de pieza</th>
                                            <th>Accion</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $query = "SELECT proyecto.*, archivoplano.*, archivoplano.id AS idplano
                                        FROM archivoplano 
                                        JOIN proyecto ON archivoplano.idproyecto = proyecto.id
                                        WHERE estatusplano = 0 
                                        ORDER BY idplano DESC";
                                        $query_run = mysqli_query($con, $query);
                                        if (mysqli_num_rows($query_run) > 0) {
                                            foreach ($query_run as $registro) {
                                        ?>
                                                <tr>
                                                    <td><?= e($registro['idplano']); ?></td>
                                                    <td><?= e($registro['nombre']); ?></td>
                                                    <td>
                                                        <?php
                                                        // Verifica si 'medio' está vacío o no
                                                        if (empty($registro['medio'])) {
                                                        ?>
                                                            <p><b><?= e($registro['nombreplano']); ?>:</b> <?= e($registro['actividad']); ?></p>
                                                        <?php
                                                        } else {
                                                        ?>
                                                            <a href="verplano.php?id=<?= e($registro['id']); ?>" class="btn btn-outline-dark btn-sm">Plano <?= e($registro['nombreplano']); ?></a>
                                                        <?php
                                                        }
                                                        ?>
                                                    </td>
                                                    <td class="text-center"><?= e($registro['piezas']); ?></td>
                                                    <td>
                                                        <?php
                                                        $queryAsignacion = "SELECT archivoasignacionplano.*, usuarios.nombre, usuarios.apellidop, usuarios.apellidom, usuarios.codigo
                                                            FROM archivoasignacionplano
                                                            JOIN usuarios ON archivoasignacionplano.codigooperador = usuarios.codigo
                                                            WHERE archivoasignacionplano.idplano = " . $registro['id'];
                                                        $query_run_asignacion = mysqli_query($con, $queryAsignacion);

                                                        if (mysqli_num_rows($query_run_asignacion) > 0) {
                                                            foreach ($query_run_asignacion as $asignacion) {
                                                                echo '<p>' . $asignacion['nombre'] . ' ' . $asignacion['apellidop'] . ' ' . $asignacion['apellidom'] . '</p>';
                                                            }
                                                        } else {
                                                            echo '-';
                                                        }
                                                        ?>
                                                    </td>
                                                    <td class="text-center"><?= e($registro['prioridad']); ?></td>
                                                    <?php
                                                    if ($registro['nivel'] === '1') {
                                                        echo "<td style='background-color:#e50000 !important;color:#fff;'>Nivel 1</td>";
                                                    } elseif ($registro['nivel'] === '2') {
                                                        echo "<td style='background-color:#e56f00 !important;color:#fff;'>Nivel 2</td>";
                                                    } elseif ($registro['nivel'] === '3') {
                                                        echo "<td style='background-color:#e5da00 !important'>Nivel 3</td>";
                                                    } elseif ($registro['nivel'] === '4') {
                                                        echo "<td style='background-color:#17e500 !important'>Nivel 4</td>";
                                                    } else {
                                                        echo "<td>Error, contacte a soporte</td>";
                                                    }
                                                    ?>
                                                    <td>
                                                        <a href="editarmaquinado.php?id=<?= e($registro['id']); ?>" class="btn btn-success btn-sm m-1"><i class="bi bi-pencil-square"></i></a>
                                                    </td>
                                                </tr>
                                        <?php
                                            }
                                        } else {
                                            echo "<td colspan='7'><p>No se encontro ningun registro</p></td>";
                                        }
                                        ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js" integrity="sha384-WyOxWvTyr1QaMPfiPJSv76iReVthorl5uWlFtZPyK0IEB0hGzo9y5Bp9mYanr8Bu" crossorigin="anonymous"></script>
    <!-- Incluir los archivos de PDF.js -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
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