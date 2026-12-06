<?php
$ubicacion_pagina = 'Editando registro de maquinados';
$allowed_roles = [1, 2, 5, 9, 13];
require_once __DIR__ . '/includes/auth.php';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Editar maquinado | Solara</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css">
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
                    <div class="col-md-12">
                        <div class="card">
                            <div class="card-header">
                                <h4>EDITAR PLANO
                                    <a href="maquinados.php" class="btn btn-danger btn-sm float-end">
                                        Regresar
                                    </a>
                                </h4>
                            </div>
                            <div class="card-body">

                                <?php

                                if (isset($_GET['id'])) {
                                    $registro_id = (int)$_GET['id'];
                                    $query = "SELECT proyecto.*, plano.*
                                    FROM plano 
                                    JOIN proyecto ON plano.idproyecto = proyecto.id 
                                    JOIN asignacionplano ON asignacionplano.idplano = plano.id 
                                    JOIN usuarios ON asignacionplano.codigooperador = usuarios.codigo WHERE plano.id='$registro_id' ";
                                    $query_run = mysqli_query($con, $query);

                                    if (mysqli_num_rows($query_run) > 0) {
                                        $registro = mysqli_fetch_array($query_run);
                                        $pieza_actual = $registro['nivel'];
                                        $estatus_actual = $registro['estatusplano'];

                                ?>

                                        <form action="services/codemaquinados.php" method="POST" enctype="multipart/form-data">
                                            <input type="hidden" name="id" value="<?= e($registro['id']); ?>">

                                            <div class="row mt-1">

                                                <div class="form-floating col-12 col-md-4 mt-3">
                                                    <input type="text" class="form-control" id="nombreplano" name="nombreplano" value="<?= e($registro['nombreplano']); ?>">
                                                    <label for="nombreplano">Nombre del plano</label>
                                                </div>

                                                <div class="col-12 col-md-7 mt-3 form-floating">
                                                    <select class="form-select" name="nivel" id="nivel">
                                                        <option disabled>Seleccione una modalidad</option>
                                                        <option value="1" <?= ($pieza_actual == 1) ? 'selected' : ''; ?>>Nivel 1</option>
                                                        <option value="2" <?= ($pieza_actual == 2) ? 'selected' : ''; ?>>Nivel 2</option>
                                                        <option value="3" <?= ($pieza_actual == 3) ? 'selected' : ''; ?>>Nivel 3</option>
                                                        <option value="4" <?= ($pieza_actual == 4) ? 'selected' : ''; ?>>Nivel 4</option>
                                                    </select>
                                                    <label style="margin-left: 10px;" for="nivel">Nivel de pieza</label>
                                                </div>

                                                <div class="form-floating col-5 mt-3">
                                                    <input type="text" class="form-control" id="piezas" name="piezas" value="<?= e($registro['piezas']); ?>">
                                                    <label for="piezas">Número de piezas</label>
                                                </div>
                                                
                                                <div class="col-12 col-md-7 mt-3 form-floating">
                                                    <select class="form-select" name="estatusplano" id="estatusplano">
                                                        <option disabled>Seleccione un estatus</option>
                                                        <option value="0" <?= ($estatus_actual == 0) ? 'selected' : ''; ?>>Terminado</option>
                                                        <option value="1" <?= ($estatus_actual == 1) ? 'selected' : ''; ?>>Asignado</option>
                                                        <option value="2" <?= ($estatus_actual == 2) ? 'selected' : ''; ?>>Pausado</option>
                                                        <option value="3" <?= ($estatus_actual == 3) ? 'selected' : ''; ?>>En proceso</option>
                                                    </select>
                                                    <label style="margin-left: 10px;" for="estatusplano">Estatus del plano</label>
                                                </div>

                                                <?php
                                                // Verifica si 'medio' está vacío o no
                                                if (empty($registro['medio'])) {
                                                ?>
                                                    <div class="form-floating col-7 mt-3">
                                                        <input type="text" class="form-control" id="actividad" name="actividad" value="<?= e($registro['actividad']); ?>">
                                                        <label for="actividad">Actividad</label>
                                                    </div>
                                                <?php
                                                } else {
                                                ?>
                                                    <div class="mt-3">
                                                        <label for="medio" class="form-label">Diagrama PDF</label>
                                                        <input class="form-control" type="file" id="medio" name="medio" max="100000">
                                                    </div>
                                                    <input type="hidden" class="form-control" id="actividad" name="actividad" value="">
                                                <?php
                                                }
                                                ?>

                                                <div class="col-12 text-center mt-3 d-flex align-items-center justify-content-center">
                                                    <button type="submit" name="update" class="btn btn-warning">
                                                        Actualizar plano
                                                    </button>
                                                </div>
                                            </div>
                            </div>
                            </form>
                    <?php
                                    } else {
                                        echo "<h4>No se encontro ningun registro con este ID</h4>";
                                    }
                                }
                    ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal -->
    <div class="modal fade" id="exampleModal" tabindex="-1" aria-labelledby="exampleModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h1 class="modal-title fs-5" id="exampleModalLabel">NUEVO USUARIO</h1>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form action="services/codeusuarios.php" method="POST">
                        <div class="row">
                            <div class="col-12 mtop">
                                <input type="text" class="form-control" name="nombre" id="nombre" placeholder="Nombre" autocomplete="off" required>
                            </div>

                            <div class="col-6 mtop">
                                <input type="text" class="form-control" name="apellidop" id="apellidop" placeholder="Apellido paterno" autocomplete="off" required>
                            </div>

                            <div class="col-6 mtop">
                                <input type="text" class="form-control" name="apellidom" id="apellidom" placeholder="Apellido materno" autocomplete="off" required>
                            </div>

                            <div class="col-5 mtop">
                                <input type="text" class="form-control" name="username" id="username" placeholder="Nombre de usuario" autocomplete="off" required>
                            </div>

                            <div class="col-7 mtop">
                                <input type="password" class="form-control" name="password" id="password" placeholder="Password" autocomplete="off" required>
                            </div>

                            <div class="col-12 mtop">
                                <select class="form-select" name="rol" id="rol" autocomplete="off" required>
                                    <option disabled>Categoría</option>
                                    <option value="1">Bachillerato</option>
                                    <option value="2">Licenciatura escolarizada</option>
                                    <option value="3">Licenciatura ejecutiva</option>
                                    <option value="4">Administrador</option>
                                    <option value="5">Control escolar</option>
                                </select>
                            </div>
                        </div>


                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                    <button type="submit" class="btn btn-primary" name="save">Guardar</button>
                </div>
                </form>
            </div>
        </div>
    </div>


    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js" integrity="sha384-WyOxWvTyr1QaMPfiPJSv76iReVthorl5uWlFtZPyK0IEB0hGzo9y5Bp9mYanr8Bu" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <?php include 'includes/alerts.php'; ?>
</body>

</html>