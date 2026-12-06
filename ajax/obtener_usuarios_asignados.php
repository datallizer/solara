<?php
$auth_json = true;
require_once __DIR__ . '/../includes/auth.php';
session_write_close();
if (isset($_POST['idplano'])) {
    $idPlano = $_POST['idplano'];

    // Conexión a la base de datos (asegúrate de incluir tu archivo de conexión aquí)


    $query = "SELECT codigooperador FROM asignacionplano WHERE idplano = ?";
    $stmt = $con->prepare($query);
    $stmt->bind_param("i", $idPlano);
    $stmt->execute();
    $result = $stmt->get_result();

    $usuariosAsignados = [];
    while ($row = $result->fetch_assoc()) {
        $usuariosAsignados[] = $row['codigooperador'];
    }

    header('Content-Type: application/json');
    echo json_encode($usuariosAsignados);
}
?>
