<?php
$ubicacion_pagina = 'Solicitudes de asistencia rechazadas';
$allowed_roles = [1, 2, 10];
require_once __DIR__ . '/includes/auth.php';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Asistencia global | Solara</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/2.3.2/css/dataTables.bootstrap5.min.css">
    <link rel="shortcut icon" type="image/x-icon" href="images/ics.png" />
    <link rel="stylesheet" href="css/admin.css">
    <link rel="stylesheet" href="css/styles.css">
</head>

<body class="sb-nav-fixed">
    <?php include 'sidenav.php'; ?>
<?php include 'mensajes.php'; ?>
    <div id="layoutSidenav">
        <div id="layoutSidenav_content">
            <div class="container mt-5">

                <div class="row justify-content-center">
                    <div class="col-12">
                        <h3 class="p-2 bg-dark text-light align-items-top" style="text-transform: uppercase;border-radius:5px;">
                            SOLICITUDES RECHAZADAS
                            <a href="asistencia.php" class="btn btn-danger btn-sm float-end">Regresar</a>
                        </h3>
                    </div>
                    <div class="col-md-12">
                        <div class="card">
                            <div class="card-header">
                                <h4 style="text-transform: uppercase;">REGISTRO DETALLADO</h4>
                            </div>
                            <div class="card-body">
                                <table id="miTablaDos" data-dt-length="25" class="table table-striped text-center">
                                    <thead>
                                        <tr>
                                            <th scope="col">#</th>
                                            <th scope="col">Entrada</th>
                                            <th scope="col">Salida rechazada</th>
                                            <th scope="col">Empleado</th>
                                            <th scope="col">Fecha</th>
                                            <th scope="col">Acción</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $fecha_actual = date('Y-m-d'); // Obtiene la fecha actual en formato 'YYYY-MM-DD'

                                        $query = "SELECT asistencia.*, usuarios.nombre, usuarios.apellidop FROM asistencia INNER JOIN usuarios ON asistencia.idcodigo = usuarios.codigo WHERE asistencia.estatus = 2";
                                        $query_run = mysqli_query($con, $query);

                                        if (mysqli_num_rows($query_run) > 0) {
                                            foreach ($query_run as $registro) {
                                        ?>
                                                <tr>
                                                    <td>
                                                        <p><?= e($registro['id']); ?></p>
                                                    </td>
                                                    <td>
                                                        <p><?= e($registro['entrada']); ?></p>
                                                    </td>
                                                    <td>
                                                        <p><?= e($registro['salida']); ?></p>
                                                    </td>
                                                    <td>
                                                        <p><?= e($registro['nombre']); ?> <?= e($registro['apellidop']); ?></p>
                                                    </td>
                                                    <td>
                                                        <p><?= e($registro['fecha']); ?></p>
                                                    </td>
                                                    <td>
                                                        <button type="button" class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#exampleModal<?= e($registro['id']); ?>">Completar</button>
                                                        <!-- Modal para solicitud de salida -->
                                                        <div class="modal fade" id="exampleModal<?= e($registro['id']); ?>" tabindex="-1" aria-labelledby="exampleModalLabel<?= e($registro['id']); ?>" aria-hidden="true">
                                                            <div class="modal-dialog">
                                                                <div class="modal-content">
                                                                    <div class="modal-header">
                                                                        <h1 class="modal-title fs-5" id="exampleModalLabel<?= e($registro['id']); ?>">ACTUALIZAR HORA DE SALIDA</h1>
                                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                                    </div>
                                                                    <div class="modal-body">
                                                                        <form id="asistenciaForm" action="services/codeasistencia.php" method="POST" class="row">
                                                                            <input type="hidden" id="id" name="id" value="<?= e($registro['id']); ?>">
                                                                            <input type="hidden" id="codigo" name="codigo" value="<?= e($registro['idcodigo']); ?>">
                                                                            <div class="form-floating col-12 mb-3">
                                                                                <input type="text" class="form-control" id="fecha" value="<?= e($registro['fecha']); ?>" placeholder="Fecha" autocomplete="off" disabled>
                                                                                <label for="fecha">Fecha <span class="small">(YYYY/MM/DD)</span></label>
                                                                            </div>
                                                                            <div class="form-floating col-12 mb-3">
                                                                                <input type="time" class="form-control" id="entrada" value="<?= e($registro['entrada']); ?>" placeholder="Entrada" autocomplete="off" disabled>
                                                                                <label for="entrada">Hora de entrada</label>
                                                                            </div>
                                                                            <div class="form-floating col-12 mb-3">
                                                                                <input type="time" class="form-control" id="salidarechazada" value="<?= e($registro['salida']); ?>" placeholder="Salida rechazada" autocomplete="off" disabled>
                                                                                <label for="salidarechazada">Hora de salida rechazada</label>
                                                                            </div>
                                                                            <div class="form-floating col-12 mb-3">
                                                                                <input style="background-color:#ffffff;" type="time" class="form-control" name="salida" id="salida" placeholder="Salida" autocomplete="off" required>
                                                                                <label for="salida">Nueva hora de salida</label>
                                                                            </div>
                                                                            <div class="col-12">
                                                                                <p id="duracionJornada">La jornada será de: </p>
                                                                            </div>
                                                                            <div class="modal-footer">
                                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                                                                                <button type="submit" class="btn btn-primary" name="solicitar">Solicitar</button>
                                                                            </div>
                                                                        </form>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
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

        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js" integrity="sha384-WyOxWvTyr1QaMPfiPJSv76iReVthorl5uWlFtZPyK0IEB0hGzo9y5Bp9mYanr8Bu" crossorigin="anonymous"></script>
        <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
        <script src="https://cdn.datatables.net/2.3.2/js/dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/2.3.2/js/dataTables.bootstrap5.min.js"></script>
    <script src="js/datatables.js"></script>
        <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
        <script>
            document.getElementById("asistenciaForm").addEventListener("submit", function(event) {
                // Obtener la hora de entrada y salida
                var entrada = new Date("<?= e($registro['fecha']); ?> " + document.getElementById("entrada").value);
                var salida = new Date("<?= e($registro['fecha']); ?> " + document.getElementById("salida").value);

                // Verificar si la hora de salida es anterior a la hora de entrada
                if (salida <= entrada) {
                    // Mostrar un mensaje de error con SweetAlert
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: '¡La hora de salida no puede ser anterior o igual a la hora de entrada!'
                    });
                    // Prevenir el envío del formulario
                    event.preventDefault();
                }
            });

            var salidaInput = document.getElementById("salida");
            salidaInput.addEventListener("input", function() {
                // Obtener la hora de entrada y salida
                var entrada = new Date("<?= e($registro['fecha']); ?> " + document.getElementById("entrada").value);
                var salida = new Date("<?= e($registro['fecha']); ?> " + this.value);

                // Calcular la diferencia en milisegundos
                var diferencia = salida.getTime() - entrada.getTime();

                // Convertir la diferencia de milisegundos a horas y minutos
                var horas = Math.floor(diferencia / (1000 * 60 * 60));
                var minutos = Math.floor((diferencia % (1000 * 60 * 60)) / (1000 * 60));

                // Mostrar la duración de la jornada en el párrafo
                document.getElementById("duracionJornada").textContent = "La jornada será de: " + horas + " horas y " + minutos + " minutos";
            });
        </script>
    <?php include 'includes/alerts.php'; ?>
</body>

</html>