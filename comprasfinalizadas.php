<?php
header('Content-Type: text/html; charset=UTF-8');
$ubicacion_pagina = 'Compras finalizadas';
$allowed_roles = [1, 2, 4, 5, 6, 7, 9, 13];
require_once __DIR__ . '/includes/auth.php';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Compras finalizadas | Solara</title>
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
                        <a href="compras.php" class="btn btn-primary btn-sm" id="floatingButton">
                            Compras<br>pendientes
                        </a>
                        <div class="card">
                            <div class="card-header">
                                <h4><button id="generatePDF" class="btn btn-primary float-end">Generar PDF</button>
                                    COMPRAS FINALIZADAS</h4>
                            </div>
                            <div class="card-body" style="overflow-y:scroll;">
                                <table id="miTablaDos" data-dt-order='[[1,"desc"]]' class="table table-bordered table-striped" style="width: 100%;">
                                    <thead>
                                        <tr>
                                            <th></th>
                                            <th>#</th>
                                            <th>Solicitante</th>
                                            <th>Rol</th>
                                            <th>Proyecto</th>
                                            <th>PDF</th>
                                            <th>Notas</th>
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
                                        $query = "SELECT archivoquotes.*, proyecto.*, archivoquotes.id AS id_quote
                                            FROM archivoquotes 
                                            JOIN proyecto ON archivoquotes.proyecto = proyecto.id
                                            WHERE estatusq = 2
                                            ORDER BY archivoquotes.id ASC";


                                        $query_run = mysqli_query($con, $query);
                                        if (mysqli_num_rows($query_run) > 0) {
                                            foreach ($query_run as $registro) {
                                        ?>
                                                <tr>
                                                    <td>
                                                        <input type="checkbox" class="select-row" data-id="<?= e($registro['id_quote']); ?>" data-nombre="<?= e($registro['nombre']); ?>" data-cotizacion="<?= e($registro['cotizacion']); ?>" data-monto="<?= e($registro['monto']); ?>" data-nota="<?= e($registro['notas']); ?>">
                                                    </td>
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
                                                        <a href="vercompra.php?id=<?= e($registro['id_quote']); ?>" class="btn btn-outline-dark btn-sm">Cotizacion <?= e($registro['cotizacion']); ?></a>
                                                    </td>
                                                    <td><?= e($registro['notas']); ?></td>
                                                    <td>$<?= e($registro['monto']); ?></td>

                                                    <?php
                                                    if (isset($_SESSION['rol']) && in_array($_SESSION['rol'], [1, 2, 6])) {
                                                    ?>
                                                        <td>
                                                            <form action="services/codequotes.php" method="POST" class="d-inline">
                                                                <button type="submit" name="delete" value="<?= e($registro['id_quote']); ?>" class="btn btn-danger btn-sm m-1 deletebtn"><i class="bi bi-trash-fill deletebtn"></i></button>
                                                            </form>
                                                            <button type="button" value="<?= e($registro['id_quote']); ?>" class="btn btn-warning btn-sm m-1" data-bs-toggle="modal" data-bs-target="#exampleModalDos<?= e($registro['id_quote']); ?>"><i class="bi bi-pencil-square"></i></button>
                                                        </td>
                                                        <div class="modal fade" id="exampleModalDos<?= e($registro['id_quote']); ?>" tabindex="-1" aria-labelledby="exampleModalLabel<?= e($registro['id_quote']); ?>" aria-hidden="true">
                                                            <div class="modal-dialog">
                                                                <div class="modal-content">
                                                                    <div class="modal-header">
                                                                        <h1 class="modal-title fs-5" style="text-transform: uppercase;" id="tituloPlanoDos<?= e($registro['id_quote']); ?>">EDITAR <?= e($registro['cotizacion']); ?></h1>
                                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                                    </div>
                                                                    <div class="modal-body">
                                                                        <form action="services/codequotes.php" method="POST" class="row">
                                                                            <input type="hidden" name="id" value="<?= e($registro['id_quote']); ?>" id="id">
                                                                            <input type="hidden" class="form-control" name="pasado" id="pasado<?= e($registro['id_quote']); ?>" value="<?= e($registro['monto']); ?>">
                                                                            <input type="hidden" class="form-control" name="cotizacion" id="cotizacion<?= e($registro['id_quote']); ?>" value="<?= e($registro['cotizacion']); ?>">

                                                                            <div class="form-floating col-12 mb-3">
                                                                                <input type="text" class="form-control" name="monto" id="monto<?= e($registro['id_quote']); ?>" placeholder="Monto" value="<?= e($registro['monto']); ?>">
                                                                                <label style="padding-left: 0px;" for="monto<?= e($registro['id_quote']); ?>">Monto</label>
                                                                            </div>

                                                                            <div class="modal-footer">
                                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                                                                                <button type="submit" class="btn btn-primary" name="updatemonto">Guardar</button>
                                                                            </div>
                                                                        </form>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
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
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.4/jspdf.plugin.autotable.min.js"></script>

    <script>
        $(document).ready(function() {

            // Variable para saber si ya se ha aplicado el filtro
            let isFiltered = false;

            // Escuchar el evento de seleccionar un checkbox
            $(document).on('change', '.select-row', function() {
                const nombre = $(this).data('nombre');
                const isChecked = $(this).prop('checked');

                if (isChecked) {
                    // Si el checkbox está marcado, aplicar filtro y seleccionar todas las filas con el mismo nombre
                    if (!isFiltered) {
                        // Aplicar filtro en la búsqueda de DataTables
                        table.search(nombre).draw();
                        isFiltered = true;
                    }

                    // Marcar todas las filas que coincidan con el nombre
                    table.rows({
                        search: 'applied'
                    }).every(function() {
                        const rowNode = this.node();
                        const rowNombre = $(rowNode).find('.select-row').data('nombre');

                        // Si el nombre coincide, marcar la fila
                        if (rowNombre === nombre) {
                            $(rowNode).find('.select-row').prop('checked', true);
                        }
                    });
                } else {
                    // Si el checkbox está desmarcado, permitir desmarcar la fila
                    if ($('.select-row:checked').length === 0) {
                        // Si no hay más checkboxes seleccionados, restablecer el filtro
                        table.search('').draw();
                        isFiltered = false;
                    }
                }
            });

            // Generar el PDF cuando se hace clic en el botón
            $('#generatePDF').on('click', function() {
                let selectedRows = [];

                // Recoger todas las filas seleccionadas
                $('.select-row:checked').each(function() {
                    selectedRows.push({
                        id: $(this).data('id'),
                        nombre: $(this).data('nombre'),
                        cotizacion: $(this).data('cotizacion'),
                        monto: $(this).data('monto'),
                        nota: $(this).data('nota')
                    });
                });

                if (selectedRows.length > 0) {
                    // Llamar a la función para generar el PDF
                    generatePDF(selectedRows);
                } else {
                    alert('Por favor selecciona al menos una fila.');
                }
            });

            function generatePDF(rows) {
                const {
                    jsPDF
                } = window.jspdf;
                const doc = new jsPDF();

                // La URL de la imagen o base64 de la imagen (ejemplo de base64)
                const imgData = 'images/logolateral.png'; // Reemplaza esto con tu imagen base64

                // Añadir la imagen en la parte superior derecha
                const margin = 10; // Margen desde el borde derecho
                const imgWidth = 38; // Ancho de la imagen
                const imgHeight = 15; // Alto de la imagen
                const pageWidth = doc.internal.pageSize.width; // Ancho de la página
                doc.addImage(imgData, 'PNG', pageWidth - imgWidth - margin, margin, imgWidth, imgHeight);

                // Título del PDF
                const nombreUpper = rows.length > 0 ? rows[0].nombre.toUpperCase() : '';
                doc.text(`COMPRAS ${nombreUpper}`, 10, 30); // Ajusta la posición Y si es necesario

                // Definir las columnas de la tabla
                const head = [
                    ['#', 'Cotización', 'Notas', 'Monto']
                ];

                // Definir las filas de la tabla con los datos seleccionados
                const body = rows.map((row, index) => [
                    index + 1,
                    row.cotizacion,
                    row.nota,
                    `$${parseFloat(row.monto || 0).toFixed(2)}` // Manejar valores vacíos o indefinidos
                ]);

                // Calcular el total de los montos
                const totalMonto = rows.reduce((total, row) => {
                    const monto = typeof row.monto === 'string' ?
                        parseFloat(row.monto.replace(/[$,]/g, '')) || 0 :
                        parseFloat(row.monto) || 0;

                    return total + monto;
                }, 0);

                // Añadir una fila de total al final de la tabla
                body.push(['', '', 'Total', `$${totalMonto.toFixed(2)}`]);

                // Crear la tabla usando autoTable
                doc.autoTable({
                    head: head,
                    body: body,
                    startY: 40 // Iniciar la tabla después del título y la imagen
                });

                // Guardar el PDF
                doc.save(`COMPRAS_${nombreUpper}.pdf`);
            }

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