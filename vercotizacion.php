<?php
$ubicacion_pagina = 'Visualizador de quotes';
require_once __DIR__ . '/includes/auth.php';

// Verificar si se recibe un parámetro "id" a través de la URL
if (isset($_GET['id'])) {

    $plano_id = $_GET['id'];

    // Consulta para obtener el PDF según el ID del plano
    $query = "SELECT * FROM quotes WHERE id = $plano_id";
    $result = mysqli_query($con, $query);

    if ($result && mysqli_num_rows($result) > 0) {
        $plano = mysqli_fetch_assoc($result);
        $pdf_content = $plano['medio']; // Suponiendo que el contenido del PDF se almacena en la columna 'medio'

        // Mostrar el PDF si se encontró y se pudo obtener el contenido
        if ($pdf_content) {
?>
            <!DOCTYPE html>
            <html lang="es">

            <head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width, initial-scale=1.0">
                <meta http-equiv="X-UA-Compatible" content="ie=edge">
                <title>Ver cotización | Solara</title>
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
                            <div class="row" style="margin-top: 35px;">
                                <div class="col-md-12" style="width: 100%; height: 100vh;">
                                    <embed src="<?= e($registro['medio']); ?>" type="application/pdf" width="100%" height="100%" />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js" integrity="sha384-WyOxWvTyr1QaMPfiPJSv76iReVthorl5uWlFtZPyK0IEB0hGzo9y5Bp9mYanr8Bu" crossorigin="anonymous"></script>
                <!-- Incluir los archivos de PDF.js -->
                <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
                <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
                <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <?php include 'includes/alerts.php'; ?>
</body>

            </html>
<?php
        } else {
            echo "No se encontró el PDF correspondiente al ID del plano.";
        }
    } else {
        echo "No se encontró el plano con el ID proporcionado.";
    }

    mysqli_close($con); // Cerrar la conexión a la base de datos
} else {
    echo "ID de cotizacion no válido.";
}
?>