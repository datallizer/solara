<?php
header('Content-Type: text/html; charset=UTF-8');
$ubicacion_pagina = 'Compras';
$allowed_roles = [1, 2, 4, 5, 6, 7, 9, 13];
require_once __DIR__ . '/includes/auth.php';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Compras | Solara</title>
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
                        <a href="comprasfinalizadas.php" class="btn btn-primary btn-sm" id="floatingButton">
                            Compras<br>finalizadas
                        </a>
                        <div class="card">
                            <div class="card-header">
                                <h4>COMPRAS PENDIENTES</h4>
                            </div>
                            <div class="card-body" style="overflow-y:scroll;">
                                <table id="miTabla" data-dt-length="25" class="table table-bordered table-striped" style="width: 100%;">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Solicitante</th>
                                            <th>Rol</th>
                                            <th>Proyecto</th>
                                            <th>PDF</th>
                                            <th>Notas</th>
                                            <th>Estatus</th>
                                            <th>Monto</th>
                                            <?php
                                            if (isset($_SESSION['rol']) && in_array($_SESSION['rol'], [1, 2, 6])) {
                                                echo '<th>Acción</th>';
                                            }
                                            ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $query = "SELECT quotes.*, proyecto.*, quotes.id AS id_quote
                                            FROM quotes 
                                            JOIN proyecto ON quotes.proyecto = proyecto.id
                                            WHERE estatusq = 0
                                            ORDER BY quotes.id ASC";


                                        $query_run = mysqli_query($con, $query);
                                        if (mysqli_num_rows($query_run) > 0) {
                                            foreach ($query_run as $registro) {
                                        ?>
                                                <tr>
                                                    <td><?= e($registro['id_quote']); ?></td>
                                                    <td><?= e($registro['solicitante']); ?></td>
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
                                                        } else if ($registro['rol'] === '13') {
                                                            echo "Ing. Laser";
                                                        } else {
                                                            echo "Error, contacte a soporte";
                                                        }
                                                        ?>
                                                    </td>
                                                    <td><?= e($registro['nombre']); ?></td>
                                                    <td>
                                                        <button type="button" class="btn btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#pdfModal<?= e($registro['id_quote']); ?>">Cotizacion <?= e($registro['cotizacion']); ?></button>
                                                        <div class="modal fade" id="pdfModal<?= e($registro['id_quote']); ?>" tabindex="-1" aria-labelledby="pdfModalLabel" aria-hidden="true">
                                                            <div class="modal-dialog modal-lg">
                                                                <div class="modal-content">
                                                                    <div class="modal-header">
                                                                        <h5 style="text-transform: uppercase;" class="modal-title" id="pdfModalLabel">Compra <?= e($registro['cotizacion']); ?></h5>
                                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                                    </div>
                                                                    <div class="modal-body">
                                                                        <iframe src="<?= e($registro['medio']); ?>" width="100%" height="500px"></iframe>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td><?= e($registro['notas']); ?></td>
                                                    <td><?php
                                                        if ($registro['estatusq'] === '0') {
                                                            echo "Aprobado";
                                                        } elseif ($registro['estatusq'] === '1') {
                                                            echo "Pendiente";
                                                        } elseif ($registro['estatusq'] === '2') {
                                                            echo "Completada";
                                                        } elseif ($registro['estatusq'] === '7') {
                                                            echo "Compra parcial";
                                                        } else {
                                                            echo "Error, contacte a soporte";
                                                        }
                                                        ?>
                                                    </td>
                                                    <td>$<?= e($registro['monto']); ?></td>

                                                    <?php
                                                    if (isset($_SESSION['rol']) && in_array($_SESSION['rol'], [1, 2, 6])) {
                                                    ?>
                                                        <td>
                                                            <form action="services/codequotes.php" method="POST" class="d-inline" id="formCompletar<?= e($registro['id_quote']); ?>">
                                                                <button type="button" onclick="completarCompra(<?= e($registro['id_quote']); ?>)" class="btn btn-success btn-sm m-1"><i class="bi bi-box-fill"></i> Completar</button>
                                                                <input type="hidden" name="completar" value="<?= e($registro['id_quote']); ?>">
                                                                <input type="hidden" id="monto<?= e($registro['id_quote']); ?>" name="monto">
                                                                <input type="hidden" id="estatus<?= e($registro['id_quote']); ?>" name="estatus">
                                                            </form>
                                                        </td>

                                                    <?php
                                                    }
                                                    ?>

                                                </tr>
                                        <?php
                                            }
                                        } else {
                                            echo "<tr><td colspan='9'><p>No se encontró ningún registro</p></td></tr>";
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
        function completarCompra(idQuote) {
            Swal.fire({
                title: '¿La compra fue finalizada?',
                icon: 'success',
                showDenyButton: false,
                showCancelButton: true,
                confirmButtonText: 'Si',
                denyButtonText: 'Parcial',
            }).then((result) => {
                if (result.isConfirmed) {
                    Swal.fire({
                        title: 'Ingrese el costo total de la compra',
                        text: 'Una vez finalizada la compra será archivada',
                        input: 'text',
                        width: '600px',
                        inputAttributes: {
                            min: 0
                        },
                        showCancelButton: true,
                        confirmButtonText: 'Finalizar'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            document.getElementById('monto' + idQuote).value = result.value;
                            document.getElementById('estatus' + idQuote).value = 2;
                            document.getElementById('formCompletar' + idQuote).submit();
                        }
                    });
                } else if (result.isDenied) {
                    Swal.fire({
                        title: 'Ingrese la cantidad comprada',
                        input: 'text',
                        inputAttributes: {
                            min: 0
                        },
                        showCancelButton: true,
                        confirmButtonText: 'Enviar'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            document.getElementById('monto' + idQuote).value = result.value;
                            document.getElementById('estatus' + idQuote).value = 7;
                            document.getElementById('formCompletar' + idQuote).submit();
                        }
                    });
                }
            });
        }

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

                        fetch('services/codequotes.php', {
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