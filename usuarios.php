<?php
$ubicacion_pagina = 'Usuarios';
$allowed_roles = [1, 2];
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
    <link rel="stylesheet" href="https://cdn.datatables.net/2.3.2/css/dataTables.bootstrap5.min.css">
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
                                <h4>USUARIOS
                                    <button type="button" class="btn btn-primary btn-sm float-end" data-bs-toggle="modal" data-bs-target="#exampleModal">
                                        Nuevo usuario
                                    </button>
                                </h4>
                            </div>
                            <div class="card-body" style="overflow-y:scroll;">
                                <?php include('message.php'); ?>
                                <table id="miTabla" data-dt-length="25" class="table table-bordered table-striped" style="width: 100%;">
                                    <thead>
                                        <tr>
                                            <th>Usuario</th>
                                            <th>Codigo acceso</th>
                                            <th>Rol</th>
                                            <th>Estatus</th>
                                            <th>Huella</th>
                                            <th>Accion</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $query = "SELECT id, nombre, apellidop, apellidom, rol, codigo, estatus, medio, ubicacion, nomina, email, (huella IS NOT NULL) AS huella FROM usuarios WHERE rol <> '12' ORDER BY id DESC";
                                        $query_run = mysqli_query($con, $query);
                                        if (mysqli_num_rows($query_run) > 0) {
                                            foreach ($query_run as $registro) {
                                        ?>
                                                <tr>
                                                    <td><?= e($registro['nombre']); ?> <?= e($registro['apellidop']); ?> <?= e($registro['apellidom']); ?></td>
                                                    <td><?= e($registro['codigo']); ?></td>
                                                    <td>
                                                        <?php
                                                        if ($registro['rol'] === '1') {
                                                            echo "Administrador";
                                                        } else if ($registro['rol'] === '2') {
                                                            echo "Gerencia";
                                                        } else if ($registro['rol'] === '4') {
                                                            echo "Técnico controles";
                                                        } else if ($registro['rol'] === '5') {
                                                            echo "Ing. Diseño";
                                                        } else if ($registro['rol'] === '6') {
                                                            echo "Compras";
                                                        } else if ($registro['rol'] === '7') {
                                                            echo "Almacenista";
                                                        } else if ($registro['rol'] === '8') {
                                                            echo "Técnico mecanico";
                                                        } else if ($registro['rol'] === '9') {
                                                            echo "Ing. Control";
                                                        } else if ($registro['rol'] === '10') {
                                                            echo "Recursos humanos";
                                                        } else if ($registro['rol'] === '12') {
                                                            echo "Monitor Solara";
                                                        } else if ($registro['rol'] === '13') {
                                                            echo "Ing. Laser";
                                                        } else {
                                                            echo "Error, contacte a soporte";
                                                        }
                                                        ?>
                                                    </td>
                                                    <td>
                                                        <?php
                                                        if ($registro['estatus'] === '0') {
                                                            echo "Inactivo";
                                                        } else if ($registro['estatus'] === '1') {
                                                            echo "Activo";
                                                        } else {
                                                            echo "Error, contacte a soporte";
                                                        }
                                                        ?>
                                                    </td>
                                                    <td>
                                                        <?php if (!empty($registro['huella'])) { ?>
                                                            <span class="badge bg-success"><i class="bi bi-fingerprint"></i> Registrada</span>
                                                        <?php } else { ?>
                                                            <span class="badge bg-secondary">Sin huella</span>
                                                        <?php } ?>
                                                    </td>
                                                    <td>
                                                        <?php
                                                        $nombreCompletoJs = htmlspecialchars(
                                                            trim($registro['nombre'] . ' ' . $registro['apellidop'] . ' ' . $registro['apellidom']),
                                                            ENT_QUOTES,
                                                            'UTF-8'
                                                        );
                                                        ?>
                                                        <button type="button"
                                                            class="btn btn-info btn-sm m-1 text-white"
                                                            title="<?= !empty($registro['huella']) ? 'Actualizar huella' : 'Registrar huella'; ?>"
                                                            onclick="SolaraBiometrico.enrollExistingUser(<?= (int)$registro['id']; ?>, '<?= $nombreCompletoJs; ?>')">
                                                            <i class="bi bi-fingerprint"></i>
                                                        </button>
                                                        <a href="editarusuario.php?id=<?= e($registro['id']); ?>" class="btn btn-success btn-sm m-1"><i class="bi bi-pencil-square"></i></a>

                                                        <?php
                                                        if ($registro['id'] != 1) {
                                                            echo '
                                                            <form action="services/codeusuarios.php" method="POST" class="d-inline">
                                                                <button type="submit" name="delete" value="' . $registro['id'] . '" class="btn btn-danger btn-sm m-1 deletebtn"><i class="bi bi-trash-fill"></i></button>
                                                            </form>';
                                                        }
                                                        ?>

                                                    </td>
                                                </tr>
                                        <?php
                                            }
                                        } else {
                                            echo "<td colspan='6'><p>No se encontro ningun usuario</p></td>";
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

    <!-- Modal -->
    <div class="modal fade" id="exampleModal" tabindex="-1" aria-labelledby="exampleModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h1 class="modal-title fs-5" id="exampleModalLabel">NUEVO USUARIO</h1>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form action="services/codeusuarios.php" method="POST" class="row" enctype="multipart/form-data">
                        <div class="form-floating col-12 mt-1">
                            <input type="text" class="form-control" name="nombre" id="nombre" placeholder="Nombre" autocomplete="off" required>
                            <label for="nombre">Nombre</label>
                        </div>

                        <div class="form-floating col-md-6 mt-3">
                            <input type="text" class="form-control" name="apellidop" id="apellidop" placeholder="Apellido paterno" autocomplete="off" required>
                            <label for="apellidop">Apellido paterno</label>
                        </div>

                        <div class="form-floating col-12 col-md-6 mt-3">
                            <input type="text" class="form-control" name="apellidom" id="apellidom" placeholder="Apellido materno" autocomplete="off" required>
                            <label for="apellidom">Apellido Materno</label>
                        </div>

                        <div class="form-floating col-12 mt-3">
                            <input type="int" class="form-control" name="codigo" id="codigo" placeholder="Codigo acceso" autocomplete="off" required>
                            <label for="codigo">Codigo acceso</label>
                        </div>

                        <div class="col-12 mt-3">
                            <label for="medio" class="form-label">Foto de perfil</label>
                            <input type="file" class="form-control" name="medio" id="medio" required>
                        </div>

                        <div class="form-floating col-12 mt-3 mb-3">
                            <select class="form-select" name="rol" id="rol" autocomplete="off" required>
                                <option selected disabled>Seleccione el rol</option>
                                <option value="1">Administrador</option>
                                <option value="2">Gerencia</option>
                                <option value="4">Técnico controles</option>
                                <option value="5">Ing. Diseño</option>
                                <option value="6">Compras</option>
                                <option value="7">Almacenista</option>
                                <option value="8">Técnico mecanico</option>
                                <option value="9">Ing. Control</option>
                                <option value="10">Recursos humanos</option>
                                <option value="13">Ing. Laser</option>

                            </select>
                            <label for="rol">Rol</label>
                        </div>

                        <div class="col-12 mt-1 mb-3">
                            <div class="border rounded p-2 bg-light d-flex align-items-center justify-content-between">
                                <div>
                                    <span class="fw-semibold d-block"><i class="bi bi-fingerprint me-1"></i>Huella dactilar (opcional)</span>
                                    <small id="nuevoUsuarioHuellaEstado" class="text-muted">Puedes capturarla ahora o después desde la tabla.</small>
                                </div>
                                <button type="button" class="btn btn-outline-primary btn-sm" id="btnCapturarHuellaNuevo">
                                    <i class="bi bi-fingerprint"></i> Capturar
                                </button>
                            </div>
                            <input type="hidden" name="huella_template" id="nuevoHuellaTemplate">
                            <input type="hidden" name="huella_imagen" id="nuevoHuellaImagen">
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                            <button type="submit" class="btn btn-primary" name="save">Guardar</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>


    <?php include 'modal_huella.php'; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js" integrity="sha384-WyOxWvTyr1QaMPfiPJSv76iReVthorl5uWlFtZPyK0IEB0hGzo9y5Bp9mYanr8Bu" crossorigin="anonymous"></script>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/2.3.2/js/dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/2.3.2/js/dataTables.bootstrap5.min.js"></script>
    <script src="js/datatables.js"></script>
    <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script src="js/biometrico.js?v=5"></script>
    <script>
        <?php
        if (!empty($_SESSION['reload_biometrico'])) {
            unset($_SESSION['reload_biometrico']);
            echo "document.addEventListener('DOMContentLoaded', function() { SolaraBiometrico.reloadAgentTemplates(); });\n";
        }
        ?>
        document.getElementById('btnCapturarHuellaNuevo')?.addEventListener('click', function() {
            const nombre = [
                document.getElementById('nombre')?.value || '',
                document.getElementById('apellidop')?.value || '',
                document.getElementById('apellidom')?.value || ''
            ].join(' ').trim() || 'Nuevo usuario';

            SolaraBiometrico.enrollNewUser(nombre, function(data) {
                document.getElementById('nuevoHuellaTemplate').value = data.templateBase64 || '';
                document.getElementById('nuevoHuellaImagen').value = data.imageBase64 || '';
                const estado = document.getElementById('nuevoUsuarioHuellaEstado');
                if (estado) {
                    estado.className = 'text-success fw-semibold';
                    estado.textContent = 'Huella capturada y lista para guardarse al crear el usuario.';
                }
            });
        });
        const deleteButtons = document.querySelectorAll('.deletebtn');

        deleteButtons.forEach(button => {
            button.addEventListener('click', (e) => {
                e.preventDefault();

                const id = e.target.value; // Obtener el valor del botón delete

                // Mostrar la alerta de SweetAlert2 para confirmar la eliminación
                Swal.fire({
                    title: '¿Estás seguro que deseas eliminar este registro?',
                    text: '¡No podrás deshacer esta acción!',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    cancelButtonColor: '#3085d6',
                    confirmButtonText: 'Sí, eliminar'
                }).then((result) => {
                    if (result.isConfirmed) {
                        const formData = new FormData();
                        formData.append('delete', id);

                        fetch('services/codeusuarios.php', {
                                method: 'POST',
                                body: formData
                            })
                            .then(response => {
                                setTimeout(() => {
                                    window.location.reload();
                                }, 500);

                            })
                            .catch(error => {
                                console.error('Error:', error);
                            });
                    }
                });
            });
        });
    </script>
    <?php include 'includes/alerts.php'; ?>
</body>

</html>