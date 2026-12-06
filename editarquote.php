<?php
$ubicacion_pagina = 'Editando quote';
$allowed_roles = [1, 2, 4, 5, 6, 7, 9, 13];
require_once __DIR__ . '/includes/auth.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Editar reorden | Solara</title>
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
                        <?php
                                
                                if (isset($_GET['id'])) {
                                    $registro_id = (int)$_GET['id'];
                                    $query = "SELECT * FROM quotes WHERE id='$registro_id' ";
                                    $query_run = mysqli_query($con, $query);

                                    if (mysqli_num_rows($query_run) > 0) {
                                        $registro = mysqli_fetch_array($query_run);

                                ?>
                            <div class="card-header">
                                <h4>EDITAR QUOTE
                                <a href="quotes.php" class="btn btn-danger btn-sm float-end m-1">Regresar</a>
                                <button type="button" class="btn btn-primary btn-sm float-end m-1" data-bs-toggle="modal" data-bs-target="#pdfModal<?= e($registro['id']); ?>">Ver cotizacion <?= e($registro['cotizacion']); ?></button>
                                                        <div class="modal fade" id="pdfModal<?= e($registro['id']); ?>" tabindex="-1" aria-labelledby="pdfModalLabel" aria-hidden="true">
                                                            <div class="modal-dialog modal-lg">
                                                                <div class="modal-content">
                                                                    <div class="modal-header">
                                                                        <h5 class="modal-title text-dark" id="pdfModalLabel">Cotización <?= e($registro['cotizacion']); ?></h5>
                                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                                    </div>
                                                                    <div class="modal-body">
                                                                        <iframe src="<?= e($registro['medio']); ?>" width="100%" height="600px"></iframe>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                    
                                </h4>
                            </div>
                            <div class="card-body">

                                
                                
                                        <form action="services/codequotes.php" method="POST" enctype="multipart/form-data">
                                            <input type="hidden" name="id" value="<?= e($registro['id']); ?>">

                                            <div class="row mt-1">
                                                <div class="form-floating col-12">
                                                    <textarea type="text" style="min-height: 380px;" class="form-control" name="notas" id="notas"><?= e($registro['notas']); ?></textarea>
                                                    <label for="notas">Notas</label>
                                                </div>
                                                <div class="col-12 text-center mt-3">
                                                    <button type="submit" name="update" class="btn btn-warning">
                                                        Actualizar
                                                    </button>
                                                </div>


                                            </div>
                            </div>

                            </form>
                    <?php
                                    } else {
                                        echo "<h4>No such ID found</h4>";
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