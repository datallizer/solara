<?php
$ubicacion_pagina = 'Monitor de sesiones';
$allowed_roles = [1, 2, 10];
require_once __DIR__ . '/includes/auth.php';

// Lógica para manejar las actualizaciones de las sesiones en tiempo real
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_sessions') {
    $response = array();

    $fecha_actual = date("Y-m-d");
    $hora_actual = date("H:i");

    $query = "SELECT u.nombre, u.apellidop, u.apellidom, u.rol, u.estatus, u.ubicacion,
          (CASE WHEN EXISTS (
              SELECT 1 
              FROM asistencia a 
              WHERE a.idcodigo = u.codigo 
              AND DATE(a.fecha) = '$fecha_actual' 
              AND TIME(a.fecha) <= '$hora_actual' 
              AND a.salida IS NULL
              AND u.ubicacion <> 'Fin de jornada laboral'
          ) THEN '1' ELSE '0' END) AS activo
          FROM usuarios u
          WHERE u.estatus = 1 AND rol <> 1 AND rol <> 2 AND rol <> 12
          ORDER BY u.id DESC";



    $result = mysqli_query($con, $query);

    if (!$result) {
        // Manejo de errores en caso de fallo en la consulta
        echo "Error en la consulta: " . mysqli_error($con);
        exit(); // Finalizar el script en caso de error
    }

    if (mysqli_num_rows($result) > 0) {
        $response['sessions'] = mysqli_fetch_all($result, MYSQLI_ASSOC);
    } else {
        $response['sessions'] = array();
    }

    echo json_encode($response); // Imprimir el resultado de la consulta para verificar si hay datos
    exit(); // Finalizar el script después de devolver la respuesta JSON
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="css/styles.css">
    <link rel="shortcut icon" type="image/x-icon" href="images/ics.png" />
    <link rel="stylesheet" href="https://cdn.datatables.net/2.3.2/css/dataTables.bootstrap5.min.css">
    <title>Sesiones | Solara</title>
</head>

<body class="sb-nav-fixed">
    <?php include 'sidenav.php'; ?>
    <?php include 'mensajes.php'; ?>
    <div id="layoutSidenav">
        <div id="layoutSidenav_content">
            <div class="container-fluid">
                <div class="row justify-content-evenly mt-5 mb-5">
                    <div class="col-12">
                        <h2 class="mb-3">MONITOR DE SESIONES</h2>
                    </div>
                    <div class="col-md-12">
                        <div class="card">
                            <div class="card-header">
                                <h4>SESIONES ACTIVAS</h4>
                            </div>
                            <div class="card-body" style="overflow-y:scroll;">
                                <table id="miTabla" class="table table-bordered table-striped" style="width: 100%;">
                                    <thead>
                                        <tr>
                                            <th>Usuario</th>
                                            <th>Rol</th>
                                            <th>Ubicación</th>
                                            <th>Sesión</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-12 mt-3">
                        <div class="card">
                            <div class="card-header">
                                <h4>SESIONES INACTIVAS</h4>
                            </div>
                            <div class="card-body" style="overflow-y:scroll;">
                                <table id="miTablaDos" class="table table-bordered table-striped" style="width: 100%;">
                                    <thead>
                                        <tr>
                                            <th>Usuario</th>
                                            <th>Rol</th>
                                            <th>Ubicación</th>
                                            <th>Sesión</th>
                                        </tr>
                                    </thead>
                                    <tbody>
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
    <!-- <script src="https://cdn.datatables.net/2.3.2/js/dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/2.3.2/js/dataTables.bootstrap5.min.js"></script> -->
    <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script>
        $(document).ready(function() {
            function getSessions() {
                $.ajax({
                    url: 'sesiones.php?action=get_sessions',
                    type: 'GET',
                    dataType: 'json',
                    success: function(response) {
                        $('#miTabla tbody').empty();
                        $('#miTablaDos tbody').empty();

                        response.sessions.forEach(function(session) {
                            var sessionStatus = session.activo === '1' ? '<i style="color:#09e83a;" class="bi bi-circle-fill"></i> Activo' : '<i style="color:#e80909;" class="bi bi-circle-fill"></i> Inactivo';
                            var sessionRow = '<tr>' +
                                '<td>' + session.nombre + ' ' + session.apellidop + ' ' + session.apellidom + '</td>' +
                                '<td>' + getRoleName(session.rol) + '</td>' +
                                '<td>' + session.ubicacion + '</td>' +
                                '<td>' + sessionStatus + '</td>' +
                                '</tr>';

                            if (session.activo === '1') {
                                $('#miTabla tbody').append(sessionRow);
                            } else {
                                $('#miTablaDos tbody').append(sessionRow);
                            }
                        });
                    }
                });
            }



            getSessions();

            // Inicializar DataTables para las tablas una vez que los datos estén presentes
            // $('#miTabla').DataTable();
            // $('#miTablaDos').DataTable();

            setInterval(getSessions, 5000);

            function getRoleName($roleId) {
                switch ($roleId) {
                    case '1':
                        return "Administrador";
                    case '2':
                        return "Gerencia";
                    case '4':
                        return "Técnico controles";
                    case '5':
                        return "Ing. Diseño";
                    case '6':
                        return "Compras";
                    case '7':
                        return "Almacenista";
                    case '8':
                        return "Técnico mecanico";
                    case '9':
                        return "Ing. Control";
                    case '10':
                        return "Recursos humanos";
                    case '13':
                        return "Ing. Laser";
                    default:
                        return "Error, contacte a soporte";
                }
            }
        });
    </script>
    <?php include 'includes/alerts.php'; ?>
</body>

</html>