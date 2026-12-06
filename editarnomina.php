<?php
$ubicacion_pagina = 'Editando usuario';
$allowed_roles = [1, 2, 10];
require_once __DIR__ . '/includes/auth.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Usuarios | Solara</title>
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
                                <h4>EDITAR NÓMINA
                                    <a href="nomina.php" class="btn btn-danger btn-sm float-end">Regresar</a>
                                </h4>
                            </div>
                            <div class="card-body">

                                <?php
                                
                                if (isset($_GET['id'])) {
                                    $registro_id = (int)$_GET['id'];
                                    $query = "SELECT id, nombre, apellidop, apellidom, rol, codigo, estatus, medio, ubicacion, nomina, email FROM usuarios WHERE id='$registro_id' ";
                                    $query_run = mysqli_query($con, $query);

                                    if (mysqli_num_rows($query_run) > 0) {
                                        $registro = mysqli_fetch_array($query_run);
                                        $rol_actual = $registro['rol'];
                                        $estatus_actual = $registro['estatus'];

                                ?>
                                
                                        <form action="services/codeusuarios.php" method="POST" enctype="multipart/form-data">
                                            <input type="hidden" name="id" value="<?= e($registro['id']); ?>">

                                            <div class="row">

                                                <div class="form-floating col-6 mt-3">
                                                    <input type="text" class="form-control" name="nombre" id="nombre" value="<?= e($registro['nombre']); ?>" readonly>
                                                    <label for="nombre">Nombre</label>
                                                </div>

                                                <div class="form-floating col-12 col-md-3 mt-3">
                                                    <input type="text" class="form-control" name="apellidop" id="apellidop" value="<?= e($registro['apellidop']); ?>" readonly>
                                                    <label for="apellidop">Apellido Paterno</label>
                                                </div>

                                                <div class="form-floating col-12 col-md-3 mt-3">
                                                    <input type="text" class="form-control" name="apellidom" id="apellidom" value="<?= e($registro['apellidom']); ?>" readonly>
                                                    <label for="apellidom">Apellido materno</label>
                                                </div>

                                                <div class="form-floating col-7 mt-3">
                                                    <input type="text" class="form-control" name="nomina" id="nomina" value="<?= e($registro['nomina']); ?>">
                                                    <label for="codigo">Cuota por hora</label>
                                                </div>

                                                <div class="col-12 text-center mt-3">
                                                    <button type="submit" name="nominaupdate" class="btn btn-primary">
                                                        Actualizar
                                                    </button>
                                                </div>


                                            </div>
                            </div>

                            </form>
                    <?php
                                    } else {
                                        echo "<h4>No Such Id Found</h4>";
                                    }
                                }
                    ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js" integrity="sha384-WyOxWvTyr1QaMPfiPJSv76iReVthorl5uWlFtZPyK0IEB0hGzo9y5Bp9mYanr8Bu" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <?php include 'includes/alerts.php'; ?>
</body>

</html>