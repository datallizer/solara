<?php
$ubicacion_pagina = 'Asistencia personal';
require_once __DIR__ . '/includes/auth.php';

$esGestorAsistencia = in_array((int)($_SESSION['rol'] ?? 0), [1, 2, 10], true);
$registro_id_seguro = $esGestorAsistencia
    ? (int)($_GET['id'] ?? $_SESSION['codigo'])
    : (int)$_SESSION['codigo'];
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Asistencia personal | Solara</title>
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
            <div class="container mt-5">

                <div class="row justify-content-center mb-4">
                    <div class="col-12">
                        <h3 class="p-2 bg-dark text-light align-items-top" style="text-transform: uppercase;border-radius:5px;">
                            <?php
                            if ($registro_id_seguro > 0) {
                                $registro_id = $registro_id_seguro;
                                $query = "SELECT id, nombre, apellidop, apellidom, rol, codigo, estatus, medio, ubicacion, nomina, email FROM usuarios WHERE codigo = $registro_id AND estatus = 1";
                                $query_run = mysqli_query($con, $query);

                                if (mysqli_num_rows($query_run) > 0) {
                                    $registro = mysqli_fetch_array($query_run);
                                    $nombre = $registro['nombre'];
                                    $apellidop = $registro['apellidop'];
                                    $apellidom = $registro['apellidom'];
                            ?>
                                    <div class="row">
                                        <div class="col-1"><img style="width: 100%;border-radius:5px;height:100px;object-fit: cover;" src="<?= e($registro['medio']); ?>" alt="Foto perfil"></div>
                                        <div class="col-11">
                                            <a href="asistencia.php" class="btn btn-primary btn-sm float-end">Regresar</a>
                                            <b>Asistencia</b><br>
                                            Registro de <b><?= e($registro['nombre']); ?> <?= e($registro['apellidop']); ?> <?= e($registro['apellidom']); ?></b><br>
                                            <p style="font-size: 15px;text-transform:capitalize"><?php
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
                                                                                                    } else {
                                                                                                        echo "Error, contacte a soporte";
                                                                                                    }
                                                                                                    ?></p>

                                        </div>
                                    </div>


                            <?php
                                }
                            }
                            ?>


                        </h3>
                    </div>
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h4 style="text-transform: uppercase;">REGISTRO GENERAL
                                <button id="generalEx" class="btn btn-sm btn-success btn-sm float-end m-1">Excel</button>
                                    <button id="generalPdf" class="btn btn-sm btn-danger btn-sm float-end m-1">PDF</button>
                                </h4>
                            </div>
                            <div class="card-body">
                                <table id="miTabla" data-dt-length="25" class="table table-striped text-center">
                                    <thead>
                                        <tr>
                                            <th scope="col">#</th>
                                            <th scope="col">Entrada</th>
                                            <th scope="col">Salida</th>
                                            <th scope="col">Jornada</th>
                                            <th scope="col">Fecha</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $registro_id = $registro_id_seguro;
                                        $query = "SELECT 
            fecha, 
            MIN(entrada) AS entrada_earliest, 
            MAX(salida) AS salida_latest, 
            SEC_TO_TIME(SUM(TIME_TO_SEC(TIMEDIFF(salida, entrada)))) AS horas_trabajadas_total 
          FROM 
            asistencia 
          WHERE 
            idcodigo = $registro_id 
          GROUP BY 
            fecha";
                                        $query_run = mysqli_query($con, $query);
                                        if (mysqli_num_rows($query_run) > 0) {
                                            $index = 1;
                                            foreach ($query_run as $registro) {
                                                // Calcular individualmente el tiempo de trabajo para cada registro
                                                $entrada_earliest = $registro['entrada_earliest'];
                                                $salida_latest = $registro['salida_latest'];
                                                $horas_trabajadas_individual = date_diff(date_create($entrada_earliest), date_create($salida_latest))->format('%H:%I');

                                                // Mostrar la hora más temprana de entrada y la hora más tardía de salida
                                                $hora_entrada = $registro['entrada_earliest'];
                                                $hora_salida = $registro['salida_latest'];

                                        ?>
                                                <tr>
                                                    <td>
                                                        <p><?= $index++; ?></p>
                                                    </td>
                                                    <td>
                                                        <p><?= $hora_entrada; ?></p>
                                                    </td>
                                                    <td>
                                                        <p><?= $hora_salida; ?></p>
                                                    </td>
                                                    <td>
                                                        <p>
                                                            <?php if ($hora_salida == NULL) {
                                                                echo '-';
                                                            } else {
                                                                echo "$horas_trabajadas_individual <small>hrs</small>";
                                                            } ?>
                                                        </p>
                                                    </td>
                                                    <td>
                                                        <p><?= e($registro['fecha']); ?></p>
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
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h4 style="text-transform: uppercase;">REGISTRO DETALLADO
                                <button id="detalladoEx" class="btn btn-sm btn-success btn-sm float-end m-1">Excel</button>
                                    <button id="detalladoPdf" class="btn btn-sm btn-danger btn-sm float-end m-1">PDF</button>
                                </h4>
                            </div>
                            <div class="card-body">
                                <table id="miTablaDos" data-dt-length="25" class="table table-striped text-center">
                                    <thead>
                                        <tr>
                                            <th scope="col">#</th>
                                            <th scope="col">Entrada</th>
                                            <th scope="col">Salida</th>
                                            <th scope="col">Fecha</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $registro_id = $registro_id_seguro;
                                        $fecha_actual = date('Y-m-d'); // Obtiene la fecha actual en formato 'YYYY-MM-DD'

                                        $query = "SELECT * FROM asistencia WHERE idcodigo = $registro_id";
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
                                                        <?php
                                                        if ($registro['fecha'] < $fecha_actual && $registro['salida'] === NULL) {
                                                            if (isset($_SESSION['rol']) && in_array($_SESSION['rol'], [1, 2, 10])) {
                                                                $esPropio = ($registro['idcodigo'] == $codigo) ? '1' : '0';
                                                        ?>
                                                                <button type="button"
                                                                    class="btn btn-warning btn-completar-salida"
                                                                    data-id="<?= e($registro['id']); ?>"
                                                                    data-codigo="<?= e($registro['idcodigo']); ?>"
                                                                    data-fecha="<?= e($registro['fecha']); ?>"
                                                                    data-entrada="<?= e($registro['entrada']); ?>"
                                                                    data-propio="<?= $esPropio; ?>">
                                                                    Completar
                                                                </button>
                                                        <?php
                                                            }
                                                        } else {
                                                            if ($registro['estatus'] == 0) {
                                                                echo "<p>" . e($registro['salida']) . "</p>";
                                                            } else {
                                                                echo 'En revisión';
                                                            }
                                                        }
                                                        ?>
                                                    </td>
                                                    <td>
                                                        <p><?= e($registro['fecha']); ?></p>
                                                    </td>
                                                </tr>
                                        <?php
                                            }
                                        } else {
                                            echo "<tr><td colspan='5'><p>No se encontró ningún registro</p></td></tr>";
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

        <!-- Modal único reutilizable para completar hora de salida -->
        <div class="modal fade" id="modalCompletarSalida" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h1 class="modal-title fs-5">ACTUALIZAR HORA DE SALIDA</h1>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <form action="services/codeasistencia.php" method="POST" class="row">
                            <input type="hidden" id="mcsId" name="id">
                            <input type="hidden" id="mcsCodigo" name="codigo">
                            <div class="form-floating col-12 mb-3">
                                <input type="text" class="form-control" id="mcsFecha" placeholder="Fecha" disabled>
                                <label for="mcsFecha">Fecha <span class="small">(YYYY/MM/DD)</span></label>
                            </div>
                            <div class="form-floating col-12 mb-3">
                                <input type="time" class="form-control" id="mcsEntrada" placeholder="Entrada" disabled>
                                <label for="mcsEntrada">Hora de entrada</label>
                            </div>
                            <div class="form-floating col-12 mb-3">
                                <input style="background-color:#ffffff;" type="time" class="form-control" name="salidadetail" id="mcsSalida" placeholder="Salida" autocomplete="off" required>
                                <label for="mcsSalida">Ingresa la hora de salida</label>
                            </div>
                            <div class="col-12">
                                <p id="mcsDuracion">La jornada será de: </p>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                                <button type="submit" class="btn btn-primary" id="mcsSubmitBtn" name="solicitar">Solicitar</button>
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
        <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.4/jspdf.plugin.autotable.min.js"></script>
        <script>
            $(document).ready(function() {
                


                $(document).on('click', '.btn-completar-salida', function() {
                    const btn = $(this);
                    $('#mcsId').val(btn.data('id'));
                    $('#mcsCodigo').val(btn.data('codigo'));
                    $('#mcsFecha').val(btn.data('fecha'));
                    $('#mcsEntrada').val(btn.data('entrada'));
                    $('#mcsSalida').val('');
                    $('#mcsDuracion').text('La jornada será de: ');
                    if (String(btn.data('propio')) === '1') {
                        $('#mcsSubmitBtn').attr('name', 'propio').text('Actualizar');
                        $('#mcsSalida').attr('name', 'salida');
                    } else {
                        $('#mcsSubmitBtn').attr('name', 'solicitar').text('Solicitar');
                        $('#mcsSalida').attr('name', 'salidadetail');
                    }
                    new bootstrap.Modal(document.getElementById('modalCompletarSalida')).show();
                });

                $('#mcsSalida').on('input', function() {
                    const entrada = $('#mcsEntrada').val();
                    const salida = $(this).val();
                    if (entrada && salida) {
                        const duracionMs = new Date('2000-01-01 ' + salida) - new Date('2000-01-01 ' + entrada);
                        const h = Math.floor(duracionMs / 3600000);
                        const m = Math.floor((duracionMs % 3600000) / 60000);
                        $('#mcsDuracion').text('La jornada será de: ' + h + ' horas y ' + m + ' minutos.');
                    }
                });

                $('#generalEx').click(function() {
                    // Crear una nueva hoja de cálculo
                    var wb = XLSX.utils.book_new();
                    // Convertir la tabla de datos a un formato Excel
                    var ws = XLSX.utils.table_to_sheet($('#miTabla')[0]);
                    // Agregar la hoja de cálculo al libro de trabajo
                    XLSX.utils.book_append_sheet(wb, ws, "Registros");
                    // Generar el archivo Excel
                    var wbout = XLSX.write(wb, {
                        bookType: 'xlsx',
                        type: 'binary'
                    });

                    // Convertir el archivo Excel a un blob
                    var blob = new Blob([s2ab(wbout)], {
                        type: 'application/octet-stream'
                    });
                    // Crear un objeto URL para el blob
                    var url = URL.createObjectURL(blob);

                    // Crear un enlace para descargar el archivo Excel
                    var link = document.createElement('a');
                    link.href = url;
                    link.download = 'registros.xlsx';
                    // Simular un clic en el enlace para iniciar la descarga
                    link.click();

                    // Liberar el objeto URL
                    URL.revokeObjectURL(url);
                });

                $('#detalladoEx').click(function() {
                    // Clonar la tabla para conservar la original
                    var $tableClone = $('#miTablaDos').clone();
                    // Eliminar los modales del clon
                    $tableClone.find('.modal').remove();

                    // Crear una nueva hoja de cálculo
                    var wb = XLSX.utils.book_new();
                    // Convertir solo la tabla clonada a un formato Excel
                    var ws = XLSX.utils.table_to_sheet($tableClone[0]);
                    // Agregar la hoja de cálculo al libro de trabajo
                    XLSX.utils.book_append_sheet(wb, ws, "Registros Detallados");
                    // Generar el archivo Excel
                    var wbout = XLSX.write(wb, {
                        bookType: 'xlsx',
                        type: 'binary'
                    });

                    // Convertir el archivo Excel a un Blob
                    var blob = new Blob([s2ab(wbout)], {
                        type: 'application/octet-stream'
                    });

                    // Crear un objeto URL para el blob
                    var url = URL.createObjectURL(blob);

                    // Crear un enlace para descargar el archivo Excel
                    var link = document.createElement('a');
                    link.href = url;
                    link.download = 'registros_detallados.xlsx';
                    // Simular un clic en el enlace para iniciar la descarga
                    link.click();

                    // Liberar el objeto URL
                    URL.revokeObjectURL(url);
                });


                // Función auxiliar para convertir una cadena en una matriz de bytes
                function s2ab(s) {
                    var buf = new ArrayBuffer(s.length);
                    var view = new Uint8Array(buf);
                    for (var i = 0; i != s.length; ++i) view[i] = s.charCodeAt(i) & 0xFF;
                    return buf;
                }

                window.jsPDF = window.jspdf.jsPDF;

                $('#generalPdf').click(function() {
                    var doc = new jsPDF();
                    doc.autoTable({
                        html: '#miTabla'
                    });
                    doc.save('registros_general.pdf');
                });

                $('#detalladoPdf').click(function() {
                    // Clonar la tabla para conservar la original
                    var $tableClone = $('#miTablaDos').clone();
                    // Eliminar los modales del clon
                    $tableClone.find('.modal').remove();

                    var doc = new jsPDF();
                    // Solo convertir la tabla clonada a PDF
                    doc.autoTable({
                        html: $tableClone[0]
                    });
                    doc.save('registros_detallados.pdf');
                });
            });
        </script>
    <?php include 'includes/alerts.php'; ?>
</body>

</html>