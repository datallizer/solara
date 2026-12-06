<?php
require_once __DIR__ . '/../includes/auth.php';
chdir(dirname(__DIR__));

$rolActual = (int)($_SESSION['rol'] ?? 0);
$esGestorAsistencia = in_array($rolActual, [1, 2, 10], true);

if (isset($_POST['propio'])) {
    $id     = (int)($_POST['id'] ?? 0);
    $salida = trim((string)($_POST['salida'] ?? ''));
    $codigo = (int)($_POST['codigo'] ?? 0);

    // Evitar IDOR: solo puede editar su propia salida (o RRHH/Admin)
    if (!$esGestorAsistencia && $codigo !== (int)$_SESSION['codigo']) {
        require_role([1, 2, 10]);
    }

    if ($esGestorAsistencia) {
        $stmt = mysqli_prepare($con, "UPDATE `asistencia` SET `salida` = ? WHERE `id` = ?");
        mysqli_stmt_bind_param($stmt, "si", $salida, $id);
    } else {
        $miCodigo = (int)$_SESSION['codigo'];
        $stmt = mysqli_prepare($con, "UPDATE `asistencia` SET `salida` = ? WHERE `id` = ? AND `idcodigo` = ?");
        mysqli_stmt_bind_param($stmt, "sii", $salida, $id, $miCodigo);
    }
    $query_run = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    $_SESSION['message'] = $query_run
        ? "Hora de salida actualizada exitosamente"
        : "Error al actualizar hora de salida, contácte a soporte";
    header("Location: ../asistenciapersonal.php?id=$codigo");
    exit(0);
}

if (isset($_POST['solicitar'])) {
    $id     = (int)($_POST['id'] ?? 0);
    $salida = trim((string)($_POST['salidadetail'] ?? ''));
    $codigo = (int)($_POST['codigo'] ?? 0);

    if (!$esGestorAsistencia && $codigo !== (int)$_SESSION['codigo']) {
        require_role([1, 2, 10]);
    }

    $stmt = mysqli_prepare($con, "UPDATE `asistencia` SET `salida` = ?, `estatus` = 1 WHERE `id` = ?");
    mysqli_stmt_bind_param($stmt, "si", $salida, $id);
    $query_run = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    $_SESSION['message'] = $query_run
        ? "Solicitud enviada exitosamente"
        : "Error al enviar la solicitud, contácte a soporte";
    header("Location: ../asistenciapersonal.php?id=$codigo");
    exit(0);
}

if (isset($_POST['aprobar'])) {
    require_role([1, 2, 10]);
    $id     = (int)($_POST['id'] ?? 0);
    $codigo = (int)($_POST['codigo'] ?? 0);

    $stmt = mysqli_prepare($con, "UPDATE `asistencia` SET `estatus` = 0 WHERE `id` = ?");
    mysqli_stmt_bind_param($stmt, "i", $id);
    $query_run = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    $_SESSION['message'] = $query_run
        ? "Hora de salida aprobada exitosamente"
        : "Error al aprobar la hora de salida, contácte a soporte";
    header("Location: ../asistenciapersonal.php?id=$codigo");
    exit(0);
}

if (isset($_POST['rechazar'])) {
    require_role([1, 2, 10]);
    $id     = (int)($_POST['id'] ?? 0);
    $codigo = (int)($_POST['codigo'] ?? 0);

    $stmt = mysqli_prepare($con, "UPDATE `asistencia` SET `estatus` = 2 WHERE `id` = ?");
    mysqli_stmt_bind_param($stmt, "i", $id);
    $query_run = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    $_SESSION['message'] = $query_run
        ? "Hora de salida rechazada, se notifico a RRHH para su revisión"
        : "Error rechazar la hora de salida, contácte a soporte";
    header("Location: ../asistenciapersonal.php?id=$codigo");
    exit(0);
}

header("Location: ../asistencia.php");
exit(0);
