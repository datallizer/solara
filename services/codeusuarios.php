<?php
require_once __DIR__ . '/../includes/auth.php';
chdir(dirname(__DIR__));

if (isset($_POST['delete'])) {
    require_role([1, 2]);
    $registro_id = (int)($_POST['delete'] ?? 0);
    if ($registro_id <= 1) {
        $_SESSION['message'] = "No se puede eliminar este usuario.";
        header("Location: ../usuarios.php");
        exit(0);
    }

    $stmt = mysqli_prepare($con, "DELETE FROM usuarios WHERE id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "i", $registro_id);
    $query_run = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if ($query_run) {
        $_SESSION['message'] = "Usuario eliminado exitosamente";
    } else {
        $_SESSION['message'] = "Error al eliminar el usuario, contácte a soporte";
    }
    header("Location: ../usuarios.php");
    exit(0);
}

if (isset($_POST['update'])) {
    require_role([1, 2]);
    $id        = (int)($_POST['id'] ?? 0);
    $nombre    = trim((string)($_POST['nombre'] ?? ''));
    $apellidop = trim((string)($_POST['apellidop'] ?? ''));
    $apellidom = trim((string)($_POST['apellidom'] ?? ''));
    $codigo    = trim((string)($_POST['codigo'] ?? ''));
    $rol       = (int)($_POST['rol'] ?? 0);
    $estatus   = (int)($_POST['estatus'] ?? 1);

    if ($id <= 0 || $nombre === '' || $apellidop === '') {
        $_SESSION['message'] = "Datos de usuario inválidos.";
        header("Location: ../usuarios.php");
        exit(0);
    }

    $upload_dir = './usuarios/';
    $file_path  = $upload_dir . $id . '.jpg';

    if (isset($_FILES['nuevaFoto']) && ($_FILES['nuevaFoto']['size'] ?? 0) > 0) {
        [$imgOk, $imgErr] = validate_uploaded_file(
            $_FILES['nuevaFoto'],
            ['jpg', 'jpeg', 'png', 'gif', 'webp'],
            ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
            5 * 1024 * 1024
        );
        if (!$imgOk) {
            $_SESSION['message'] = $imgErr;
            header("Location: ../usuarios.php");
            exit(0);
        }

        if (file_exists($file_path)) {
            unlink($file_path);
        }

        $image_tmp_name = $_FILES['nuevaFoto']['tmp_name'];
        $image_info = @getimagesize($image_tmp_name);
        $image_type = $image_info ? $image_info[2] : 0;

        switch ($image_type) {
            case IMAGETYPE_JPEG:
                $src_image = imagecreatefromjpeg($image_tmp_name);
                break;
            case IMAGETYPE_PNG:
                $src_image = imagecreatefrompng($image_tmp_name);
                break;
            case IMAGETYPE_GIF:
                $src_image = imagecreatefromgif($image_tmp_name);
                break;
            default:
                $_SESSION['message'] = "Formato de imagen no soportado";
                header("Location: ../usuarios.php");
                exit(0);
        }

        if ($src_image) {
            imagejpeg($src_image, $file_path, 90);
            imagedestroy($src_image);
            $stmtImg = mysqli_prepare($con, "UPDATE usuarios SET medio = ? WHERE id = ?");
            mysqli_stmt_bind_param($stmtImg, "si", $file_path, $id);
            mysqli_stmt_execute($stmtImg);
            mysqli_stmt_close($stmtImg);
        }
    }

    $codigoHash = password_hash($codigo, PASSWORD_DEFAULT);
    $stmtUpd = mysqli_prepare(
        $con,
        "UPDATE usuarios SET nombre = ?, apellidop = ?, apellidom = ?, codigo = ?, codigo_hash = ?, rol = ?, estatus = ? WHERE id = ?"
    );
    mysqli_stmt_bind_param($stmtUpd, "sssssiii", $nombre, $apellidop, $apellidom, $codigo, $codigoHash, $rol, $estatus, $id);
    $query_run = mysqli_stmt_execute($stmtUpd);
    mysqli_stmt_close($stmtUpd);

    $_SESSION['message'] = $query_run
        ? "Usuario editado exitosamente"
        : "Error al editar el usuario, contácte a soporte";
    header("Location: ../usuarios.php");
    exit(0);
}

if (isset($_POST['nominaupdate'])) {
    require_role([1, 2, 10]);
    $id     = (int)($_POST['id'] ?? 0);
    $nomina = trim((string)($_POST['nomina'] ?? ''));

    $stmtNom = mysqli_prepare($con, "UPDATE usuarios SET nomina = ? WHERE id = ?");
    mysqli_stmt_bind_param($stmtNom, "si", $nomina, $id);
    $query_run = mysqli_stmt_execute($stmtNom);
    mysqli_stmt_close($stmtNom);

    if ($query_run) {
        $idcodigo     = (string)$_SESSION['codigo'];
        $fecha_actual = date("Y-m-d");
        $hora_actual  = date("H:i");
        $detalles     = "Edito la nómina del usuario ID: $id, monto: $nomina";
        $stmtHist = mysqli_prepare($con, "INSERT INTO historial (idcodigo, detalles, hora, fecha) VALUES (?, ?, ?, ?)");
        mysqli_stmt_bind_param($stmtHist, "ssss", $idcodigo, $detalles, $hora_actual, $fecha_actual);
        mysqli_stmt_execute($stmtHist);
        mysqli_stmt_close($stmtHist);

        $_SESSION['message'] = "Nómina editada exitosamente";
    } else {
        $_SESSION['message'] = "Error al editar la nómina, contacte a soporte";
    }
    header("Location: ../nomina.php");
    exit(0);
}

if (isset($_POST['save'])) {
    require_role([1, 2]);
    $nombre    = trim((string)($_POST['nombre'] ?? ''));
    $apellidop = trim((string)($_POST['apellidop'] ?? ''));
    $apellidom = trim((string)($_POST['apellidom'] ?? ''));
    $codigo    = trim((string)($_POST['codigo'] ?? ''));
    $rol       = (int)($_POST['rol'] ?? 0);

    $stmtCheck = mysqli_prepare($con, "SELECT id FROM usuarios WHERE codigo = ? LIMIT 1");
    mysqli_stmt_bind_param($stmtCheck, "s", $codigo);
    mysqli_stmt_execute($stmtCheck);
    mysqli_stmt_store_result($stmtCheck);
    $exists = mysqli_stmt_num_rows($stmtCheck) > 0;
    mysqli_stmt_close($stmtCheck);

    if ($exists) {
        $_SESSION['message'] = "Este código ya está en uso";
        header("Location: ../usuarios.php");
        exit(0);
    }

    $codigoHash = password_hash($codigo, PASSWORD_DEFAULT);
    $estatus = 1;
    $stmtIns = mysqli_prepare(
        $con,
        "INSERT INTO usuarios (nombre, apellidop, apellidom, codigo, codigo_hash, estatus, rol, email) VALUES (?, ?, ?, ?, ?, ?, ?, '')"
    );
    mysqli_stmt_bind_param($stmtIns, "sssssii", $nombre, $apellidop, $apellidom, $codigo, $codigoHash, $estatus, $rol);
    $query_run = mysqli_stmt_execute($stmtIns);
    $id = $query_run ? (int)mysqli_insert_id($con) : 0;
    mysqli_stmt_close($stmtIns);

    if ($query_run && $id > 0) {
        $ruta_imagen = '';
        if (isset($_FILES['medio']) && $_FILES['medio']['error'] === UPLOAD_ERR_OK) {
            [$imgOk] = validate_uploaded_file(
                $_FILES['medio'],
                ['jpg', 'jpeg', 'png', 'gif', 'webp'],
                ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
                5 * 1024 * 1024
            );
            if ($imgOk) {
                $imagen_tmp     = $_FILES['medio']['tmp_name'];
                $imagen_destino = 'usuarios/' . $id . '.jpg';
                $rawBytes = @file_get_contents($imagen_tmp);
                $imagen = $rawBytes ? @imagecreatefromstring($rawBytes) : false;
                if ($imagen) {
                    imagejpeg($imagen, $imagen_destino, 90);
                    imagedestroy($imagen);
                    $ruta_imagen = './' . $imagen_destino;
                }
            }
        }

        if ($ruta_imagen !== '') {
            $stmtImg = mysqli_prepare($con, "UPDATE usuarios SET medio = ? WHERE id = ?");
            mysqli_stmt_bind_param($stmtImg, "si", $ruta_imagen, $id);
            mysqli_stmt_execute($stmtImg);
            mysqli_stmt_close($stmtImg);
        }

        if (!empty($_POST['huella_template'])) {
            $tplBin = base64_decode($_POST['huella_template'], true);
            $imgBin = !empty($_POST['huella_imagen']) ? base64_decode($_POST['huella_imagen'], true) : null;
            if ($tplBin !== false && strlen($tplBin) >= 20) {
                $stmtFp = mysqli_prepare($con, "UPDATE usuarios SET huella = ?, huella3 = ?, fid = ? WHERE id = ?");
                if ($stmtFp) {
                    $null1 = null;
                    $null2 = null;
                    mysqli_stmt_bind_param($stmtFp, "bbii", $null1, $null2, $id, $id);
                    mysqli_stmt_send_long_data($stmtFp, 0, $tplBin);
                    if ($imgBin !== false && $imgBin !== null) {
                        mysqli_stmt_send_long_data($stmtFp, 1, $imgBin);
                    }
                    mysqli_stmt_execute($stmtFp);
                    mysqli_stmt_close($stmtFp);
                    $_SESSION['reload_biometrico'] = true;
                }
            }
        }

        $fecha_actual = date("Y-m-d");
        $hora_actual  = date("H:i");
        $detalles     = "Registro un nuevo usuario, nombre: $nombre $apellidop $apellidom, rol: $rol";
        $idcodigoStr  = (string)$_SESSION['codigo'];
        $stmtHist = mysqli_prepare($con, "INSERT INTO historial (idcodigo, detalles, hora, fecha) VALUES (?, ?, ?, ?)");
        mysqli_stmt_bind_param($stmtHist, "ssss", $idcodigoStr, $detalles, $hora_actual, $fecha_actual);
        mysqli_stmt_execute($stmtHist);
        mysqli_stmt_close($stmtHist);

        $_SESSION['message'] = "Usuario creado exitosamente";
    } else {
        $_SESSION['message'] = "Error al crear el usuario, contacte a soporte";
    }
    header("Location: ../usuarios.php");
    exit(0);
}

if (isset($_POST['emailsave'])) {
    $email    = trim((string)($_POST['email'] ?? ''));
    $idcodigo = (string)$_SESSION['codigo'];

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $_SESSION['message'] = "Ingresa un correo electrónico válido.";
        header("Location: ../dashboard.php");
        exit();
    }

    $stmtMail = mysqli_prepare($con, "UPDATE usuarios SET email = ? WHERE codigo = ?");
    mysqli_stmt_bind_param($stmtMail, "ss", $email, $idcodigo);
    $result = mysqli_stmt_execute($stmtMail);
    mysqli_stmt_close($stmtMail);

    if ($result) {
        $_SESSION['email']   = $email;
        $_SESSION['message'] = "Email guardado correctamente.";
        header("Location: ../dashboard.php");
        exit();
    } else {
        $_SESSION['message'] = "Email no guardado, contacte a soporte.";
        header("Location: ../logout.php");
        exit();
    }
}

header("Location: ../usuarios.php");
exit();
