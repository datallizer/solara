<?php
$ubicacion_pagina = 'BOM';
$allowed_roles = [1, 2, 5, 9, 13];
require_once __DIR__ . '/includes/auth.php';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>BOM | Solara</title>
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
                                <div class="row">
                                    <div class="col-6">
                                        <h4>BOM</h4>
                                    </div>
                                    <div class="col-6">
                                        <form id="generarPDFForm" action="generar_pdf.php" method="POST">
                                            <input type="hidden" id="idsSeleccionados" name="idsSeleccionados">
                                            <button type="button" class="btn btn-sm btn-success float-end m-1" onclick="generarPDF()">Propuesta</button>
                                        </form>
                                        <button type="button" class="btn btn-primary btn-sm float-end m-1" data-bs-toggle="modal" data-bs-target="#exampleModal">
                                            Nuevo BOM
                                        </button>

                                    </div>
                                </div>
                            </div>

                            <div class="card-body" style="overflow-y:scroll;">
                                <table id="miTabla" data-dt-order='[[1,"asc"]]' class="table table-bordered table-striped" style="width: 100%;">
                                    <thead>
                                        <tr>
                                            <th></th>
                                            <th>#</th>
                                            <th>Material</th>
                                            <th>Piezas</th>
                                            <th>Proveedor</th>
                                            <th>Descripcion</th>
                                            <th>Marca</th>
                                            <th>Condicion</th>
                                            <th>Costo unitario</th>
                                            <th>Costo total</th>
                                            <th>Acción</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $query = "SELECT * FROM bom ORDER BY id DESC";
                                        $query_run = mysqli_query($con, $query);
                                        if (mysqli_num_rows($query_run) > 0) {
                                            foreach ($query_run as $registro) {
                                        ?>
                                                <tr>
                                                    <td><input type="checkbox" name="seleccionados[]" value="<?= e($registro['id']); ?>"></td>
                                                    <td><?= e($registro['id']); ?></td>
                                                    <td><?= e($registro['nombre']); ?></td>
                                                    <td><input type="text" class="form-control piezas-container" name="piezas[]" id="piezasSeleccionadas_<?= e($registro['id']); ?>" placeholder="Cantidad" autocomplete="off"></td>
                                                    <td><?= e($registro['proveedor']); ?></td>
                                                    <td><?= e($registro['descripcion']); ?></td>
                                                    <td><?= e($registro['marca']); ?></td>
                                                    <td><?= e($registro['condicion']); ?></td>
                                                    <td>$<?= e($registro['costo']); ?></td>
                                                    <td><input type="text" class="form-control costoTotal" name="costoTotal[]" id="costoTotal_<?= e($registro['id']); ?>" readonly></td>
                                                    <td>
                                                        <button type="submit" name="delete" value="<?= e($registro['id']); ?>" class="btn btn-danger btn-sm m-1 deletebtn"><i class="bi bi-trash-fill"></i></button>
                                                    </td>
                                                </tr>
                                        <?php
                                            }
                                        } else {
                                            echo "<tr><td colspan='11'><p>No se encontró ningún registro</p></td></tr>";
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
                    <h1 class="modal-title fs-5" id="exampleModalLabel">NUEVO BOM</h1>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form action="services/codebom.php" method="POST" class="row">
                        <div class="form-floating col-12 mt-1">
                            <input type="text" class="form-control" name="nombre" id="nombre" placeholder="Nombre" autocomplete="off" required>
                            <label for="nombre">Nombre</label>
                        </div>

                        <div class="form-floating col-6 mt-3">
                            <input type="text" class="form-control" name="proveedor" id="proveedor" placeholder="Proveedor" autocomplete="off" required>
                            <label for="proveedor">Proveedor</label>
                        </div>

                        <div class="form-floating col-6 mt-3">
                            <select class="form-select" name="condicion" id="condicion" autocomplete="off" required>
                                <option selected disabled>Seleccione una opcion</option>
                                <option value="Nuevo">Nuevo</option>
                                <option value="Usado">Usado</option>
                            </select>
                            <label for="condicion">Condición</label>
                        </div>

                        <div class="form-floating col-7 mt-3">
                            <input type="text" class="form-control" name="marca" id="marca" placeholder="Marca" autocomplete="off" required>
                            <label for="marca">Marca</label>
                        </div>

                        <div class="form-floating col-5 mt-3">
                            <input type="text" class="form-control" name="costo" id="costo" placeholder="Costo" autocomplete="off" required>
                            <label for="costo">Costo unitario</label>
                        </div>

                        <div class="form-floating mb-3 mt-3">
                            <textarea class="form-control" id="descripcion" name="descripcion" placeholder="Descripción" style="min-height: 150px;"></textarea>
                            <label for="descripcion" class="form-label">Descripción</label>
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js" integrity="sha384-WyOxWvTyr1QaMPfiPJSv76iReVthorl5uWlFtZPyK0IEB0hGzo9y5Bp9mYanr8Bu" crossorigin="anonymous"></script>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/2.3.2/js/dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/2.3.2/js/dataTables.bootstrap5.min.js"></script>
    <script src="js/datatables.js"></script>
    <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script>
        $(document).ready(function() {
            // Ocultar inicialmente los campos de piezas y costoTotal
            $('.piezas-container, .costoTotal').hide();

            // Manejar el cambio en el checkbox
            $('input[name="seleccionados[]"]').change(function() {
                var isChecked = $(this).is(':checked');
                var $row = $(this).closest('tr');
                var $piezasInput = $row.find('.piezas-container');
                var $costoTotalInput = $row.find('.costoTotal');

                // Mostrar u ocultar los campos según el estado del checkbox
                if (isChecked) {
                    $piezasInput.show();
                    $costoTotalInput.show();
                } else {
                    $piezasInput.hide();
                    $costoTotalInput.hide();
                    $piezasInput.val(''); // Limpiar el valor del input de piezas
                    $costoTotalInput.val(''); // Limpiar el valor del input de costoTotal
                }
            });

            // Manejar el evento 'input' en los campos de piezas para calcular el costo total
            $('.piezas-container').on('input', function() {
                var $row = $(this).closest('tr');
                var $costoUnitario = parseFloat($row.find('td:nth-child(9)').text().replace('$', ''));
                var piezas = parseFloat($(this).val());
                var costoTotal = isNaN($costoUnitario) || isNaN(piezas) ? 0 : $costoUnitario * piezas;
                $row.find('.costoTotal').val('$' + costoTotal.toFixed(2)); // Actualizar el valor del campo de costoTotal
            });
        });

        function generarPDF() {
            var seleccionados = document.getElementsByName('seleccionados[]');
            var idsSeleccionados = [];

            for (var i = 0; i < seleccionados.length; i++) {
                if (seleccionados[i].checked) {
                    var id = seleccionados[i].value;
                    var piezas = document.getElementById('piezasSeleccionadas_' + id).value;
                    var costoTotal = document.getElementById('costoTotal_' + id).value;

                    console.log("ID:", id);
                    console.log("Piezas:", piezas);
                    console.log("Costo Total:", costoTotal);

                    var item = {
                        id: id,
                        piezas: piezas,
                        costoTotal: costoTotal
                    };
                    idsSeleccionados.push(item);
                }
            }

            if (idsSeleccionados.length > 0) {
                document.getElementById('idsSeleccionados').value = JSON.stringify(idsSeleccionados);
                document.getElementById('generarPDFForm').submit();
            } else {
                Swal.fire({
                    title: 'Error',
                    text: 'Por favor, seleccione al menos un material para generar la propuesta.',
                    icon: 'error',
                    confirmButtonText: 'OK'
                });
            }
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
                        fetch('services/codebom.php', {
                                method: 'POST',
                                body: formData
                            })
                            .then(response => {
                                setTimeout(() => {
                                    window.location.reload();
                                }, 1000);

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