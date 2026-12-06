<?php
$ubicacion_pagina = 'Editando usuario';
$allowed_roles = [1, 2];
require_once __DIR__ . '/includes/auth.php';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Editar usuarios | Solara</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css">
    <link rel="shortcut icon" type="image/x-icon" href="images/ics.png" />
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
                                <h4>EDITAR USUARIO
                                    <a href="usuarios.php" class="btn btn-danger btn-sm float-end">Regresar</a>
                                </h4>
                            </div>
                            <div class="card-body">

                                <?php

                                if (isset($_GET['id'])) {
                                    $registro_id = (int)$_GET['id'];
                                    $query = "SELECT id, nombre, apellidop, apellidom, rol, codigo, estatus, medio, ubicacion, nomina, email, (huella IS NOT NULL) AS huella, huella3 FROM usuarios WHERE id='' LIMIT 1";
                                    $query_run = mysqli_query($con, $query);

                                    if (mysqli_num_rows($query_run) > 0) {
                                        $registro = mysqli_fetch_array($query_run);
                                        $rol_actual = $registro['rol'];
                                        $estatus_actual = $registro['estatus'];

                                ?>

                                        <form action="services/codeusuarios.php" method="POST" enctype="multipart/form-data">
                                            <input type="hidden" name="id" value="<?= e($registro['id']); ?>">

                                            <div class="row mt-1">
                                                <div class="form-group mt-3 col-11 mb-3">
                                                    <label for="nuevaFoto">Seleccionar nueva foto:</label>
                                                    <input type="file" class="form-control" id="nuevaFoto" name="nuevaFoto">
                                                </div>
                                                <div class="form-group mb-3 col-1 text-center">
                                                    <?php
                                                    // Mostrar la imagen actual si existe
                                                    if (!empty($registro['medio'])) {
                                                        echo '<img src="' . $registro['medio'] . '" alt="Foto actual" style="width:100%;">';
                                                    } else {
                                                        echo 'No hay foto actual.';
                                                    }
                                                    ?>
                                                </div>

                                                <div class="form-floating col-12">
                                                    <input type="text" class="form-control" name="nombre" id="nombre" value="<?= e($registro['nombre']); ?>">
                                                    <label for="nombre">Nombre</label>
                                                </div>

                                                <div class="form-floating col-12 col-md-6 mt-3">
                                                    <input type="text" class="form-control" name="apellidop" id="apellidop" value="<?= e($registro['apellidop']); ?>">
                                                    <label for="apellidop">Apellido Paterno</label>
                                                </div>

                                                <div class="form-floating col-12 col-md-6 mt-3">
                                                    <input type="text" class="form-control" name="apellidom" id="apellidom" value="<?= e($registro['apellidom']); ?>">
                                                    <label for="apellidom">Apellido materno</label>
                                                </div>

                                                <div class="form-floating col-12 mt-3">
                                                    <input type="text" class="form-control" name="codigo" id="codigo" value="<?= e($registro['codigo']); ?>" readonly>
                                                    <label for="codigo">Codigo de acceso</label>
                                                </div>

                                                <div class="form-floating col-12 col-md-7 mt-3">
                                                    <select class="form-select" name="estatus" id="estatus">
                                                        <option disabled>Seleccione un estatus</option>
                                                        <option value="0" <?= ($estatus_actual == 0) ? 'selected' : ''; ?>>Inactivo</option>
                                                        <option value="1" <?= ($estatus_actual == 1) ? 'selected' : ''; ?>>Activo</option>
                                                    </select>
                                                    <label for="estatus">Estatus</label>
                                                </div>

                                                <div class="form-floating col-12 col-md-5 mt-3">
                                                    <select class="form-select" name="rol" id="rol">
                                                        <option disabled>Seleccione un rol</option>
                                                        <option value="1" <?= ($rol_actual == 1) ? 'selected' : ''; ?>>Administrador</option>
                                                        <option value="2" <?= ($rol_actual == 2) ? 'selected' : ''; ?>>Gerencia</option>
                                                        <option value="4" <?= ($rol_actual == 4) ? 'selected' : ''; ?>>Tecnico controles</option>
                                                        <option value="5" <?= ($rol_actual == 5) ? 'selected' : ''; ?>>Ing- Diseño</option>
                                                        <option value="6" <?= ($rol_actual == 6) ? 'selected' : ''; ?>>Compras</option>
                                                        <option value="7" <?= ($rol_actual == 7) ? 'selected' : ''; ?>>Almacenista</option>
                                                        <option value="8" <?= ($rol_actual == 8) ? 'selected' : ''; ?>>Tecnico mecanico</option>
                                                        <option value="9" <?= ($rol_actual == 9) ? 'selected' : ''; ?>>Ing.Control</option>
                                                        <option value="10" <?= ($rol_actual == 10) ? 'selected' : ''; ?>>Recursos humanos</option>
                                                        <option value="13" <?= ($rol_actual == 13) ? 'selected' : ''; ?>>Ing. Laser</option>
                                                    </select>
                                                    <label for="rol">Rol</label>
                                                </div>

                                                <div class="col-12 mt-4">
                                                    <?php
                                                    $tieneHuella = !empty($registro['huella']);
                                                    $nombreCompletoEdit = htmlspecialchars(
                                                        trim($registro['nombre'] . ' ' . $registro['apellidop'] . ' ' . $registro['apellidom']),
                                                        ENT_QUOTES,
                                                        'UTF-8'
                                                    );
                                                    ?>
                                                    <div class="card border-secondary">
                                                        <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
                                                            <div class="d-flex align-items-center gap-3">
                                                                <?php if (!empty($registro['huella3'])) { ?>
                                                                    <img src="data:image/bmp;base64,<?= base64_encode($registro['huella3']); ?>" alt="Huella registrada" class="border rounded bg-white p-1" style="width: 68px; height: 78px; object-fit: contain;">
                                                                <?php } else { ?>
                                                                    <div class="border rounded bg-light d-flex align-items-center justify-content-center text-muted" style="width: 68px; height: 78px;">
                                                                        <i class="bi bi-fingerprint" style="font-size: 2rem;"></i>
                                                                    </div>
                                                                <?php } ?>
                                                                <div>
                                                                    <h6 class="mb-1">Huella dactilar (ZKTeco)</h6>
                                                                    <?php if ($tieneHuella) { ?>
                                                                        <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Huella registrada</span>
                                                                    <?php } else { ?>
                                                                        <span class="badge bg-secondary">Sin huella registrada</span>
                                                                    <?php } ?>
                                                                    <div class="small text-muted mt-1">Se utiliza para registrar automáticamente entrada y salida en Asistencia.</div>
                                                                </div>
                                                            </div>
                                                            <div class="d-flex gap-2">
                                                                <button type="button" class="btn btn-info text-white" onclick="SolaraBiometrico.enrollExistingUser(<?= (int)$registro['id']; ?>, '<?= $nombreCompletoEdit; ?>')">
                                                                    <i class="bi bi-fingerprint me-1"></i><?= $tieneHuella ? 'Actualizar huella' : 'Registrar huella'; ?>
                                                                </button>
                                                                <?php if ($tieneHuella) { ?>
                                                                    <button type="button" class="btn btn-outline-danger" onclick="SolaraBiometrico.deleteFingerprint(<?= (int)$registro['id']; ?>, '<?= $nombreCompletoEdit; ?>')">
                                                                        <i class="bi bi-trash"></i> Eliminar huella
                                                                    </button>
                                                                <?php } ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                <div class="col-12 text-center mt-3">
                                                    <button type="submit" name="update" class="btn btn-primary">
                                                        Actualizar usuario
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

    <?php include 'modal_huella.php'; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js" integrity="sha384-WyOxWvTyr1QaMPfiPJSv76iReVthorl5uWlFtZPyK0IEB0hGzo9y5Bp9mYanr8Bu" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="js/biometrico.js?v=5"></script>
    <?php include 'includes/alerts.php'; ?>
</body>

</html>