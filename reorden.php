<?php
$ubicacion_pagina = 'Reorden';
$allowed_roles = [1, 2, 6, 7];
require_once __DIR__ . '/includes/auth.php';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Reorden | Solara</title>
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
                <div class="row mb-5 mt-5">
                    <div class="col-md-12">
                        <div class="card">
                            <div class="card-header">
                                <h4>REORDEN</h4>
                            </div>
                            <div class="card-body" style="overflow-y:scroll;">
                                <table id="miTabla" data-dt-order='[[0,"asc"]]' data-dt-length="100" class="table table-bordered table-striped" style="width: 100%;text-align:center;">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Material</th>
                                            <th>Parte</th>
                                            <th>Cantidad actual</th>
                                            <th>Maximo</th>
                                            <th>Minimo</th>
                                            <th>Accion</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $query = "SELECT * FROM inventario WHERE tipo = 'Consumible' ORDER BY id DESC";
                                        $query_run = mysqli_query($con, $query);
                                        if (mysqli_num_rows($query_run) > 0) {
                                            while ($registro = mysqli_fetch_assoc($query_run)) {
                                        ?>
                                                <tr>
                                                    <td><?= e($registro['id']); ?></td>
                                                    <td><?= e($registro['nombre']); ?></td>
                                                    <td><?= e($registro['parte']); ?></td>
                                                    <td>
                                                        <p><?= e($registro['cantidad']); ?></p>
                                                    </td>
                                                    <td>
                                                        <p><?= e($registro['maximo']); ?></p>
                                                    </td>
                                                    <td>
                                                        <p><?= e($registro['minimo']); ?></p>
                                                    </td>
                                                    <td>
                                                        <a href="editarreorden.php?id=<?= e($registro['id']); ?>" class="btn btn-success btn-sm m-1"><i class="bi bi-pencil-square"></i></a>
                                                    </td>
                                                </tr>
                                        <?php
                                            }
                                        } else {
                                            echo "<tr><td colspan='6'><p>No se encontró ningún registro</p></td></tr>";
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
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/2.3.2/js/dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/2.3.2/js/dataTables.bootstrap5.min.js"></script>
    <script src="js/datatables.js"></script>
    <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script>
        $(document).ready(function() {
            

            // Obtener todas las filas de la tabla y procesar cada una
            $('#miTabla tbody tr').each(function() {
                var cantidad = parseInt($(this).find('td:eq(3)').text()); // Obtener el valor de cantidad (columna 3)

                // Obtener los valores de máximo y mínimo de la misma fila
                var minimo = parseInt($(this).find('td:eq(5)').text());
                var maximo = parseInt($(this).find('td:eq(4)').text());

                // Evaluar las condiciones y aplicar la clase correspondiente al <td> de cantidad
                if (cantidad <= minimo) {
                    $(this).find('td:eq(3)').addClass('menor-minimo');
                } else if (cantidad <= (maximo / 4)) {
                    $(this).find('td:eq(3)').addClass('menor-cuarto');
                } else {
                    $(this).find('td:eq(3)').addClass('mayor-cuarto');
                }
            });
        });
    </script>
    <?php include 'includes/alerts.php'; ?>
</body>

</html>