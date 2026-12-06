<?php
/**
 * Evalúa si un consumible específico del inventario requiere correo de reorden
 * y lo envía únicamente cuando su stock cambia (invocado desde services/codeinventario.php).
 */
require_once __DIR__ . '/config.php';

if (!function_exists('verificarYEnviarReorden')) {
    function verificarYEnviarReorden(mysqli $con, int $inventarioId): void
    {
        if ($inventarioId <= 0) {
            return;
        }

        $stmt = mysqli_prepare(
            $con,
            "SELECT id, nombre, tipo, proveedor, parte, marca, condicion, costo, cantidad, minimo, maximo, reorden
             FROM inventario
             WHERE id = ? AND tipo = 'Consumible'
             LIMIT 1"
        );
        if (!$stmt) {
            return;
        }
        mysqli_stmt_bind_param($stmt, "i", $inventarioId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $registro = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);

        if (!$registro) {
            return;
        }

        $cantidad = (float)$registro['cantidad'];
        $minimo   = (float)$registro['minimo'];
        $maximo   = (float)$registro['maximo'];
        $reorden  = (int)$registro['reorden'];

        if ($cantidad <= $minimo && $reorden === 1) {
            $rootDir = dirname(__DIR__);
            require_once $rootDir . '/PHPMailer/src/PHPMailer.php';
            require_once $rootDir . '/PHPMailer/src/SMTP.php';
            require_once $rootDir . '/PHPMailer/src/Exception.php';

            $smtpCfg = solara_config('smtp');
            if (empty($smtpCfg['username']) || empty($smtpCfg['password'])) {
                return;
            }

            try {
                $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
                $mail->isSMTP();
                $mail->Host       = $smtpCfg['host'];
                $mail->Port       = (int)$smtpCfg['port'];
                $mail->SMTPAuth   = true;
                $mail->Username   = $smtpCfg['username'];
                $mail->Password   = $smtpCfg['password'];
                $mail->SMTPSecure = $smtpCfg['security'];
                $mail->Timeout    = 8;

                $mail->setFrom($smtpCfg['username'], 'SOLARA AI');
                $mail->addAddress('storage@solara-industries.com');
                $mail->Subject = 'Reorden: Inventario de ID ' . $registro['id'] . ' ' . $registro['nombre'] . ' bajo en stock';
                $mail->CharSet = 'UTF-8';
                $mail->isHTML(true);

                $nombre    = htmlspecialchars((string)$registro['nombre'], ENT_QUOTES, 'UTF-8');
                $proveedor = htmlspecialchars((string)$registro['proveedor'], ENT_QUOTES, 'UTF-8');
                $parte     = htmlspecialchars((string)$registro['parte'], ENT_QUOTES, 'UTF-8');
                $marca     = htmlspecialchars((string)$registro['marca'], ENT_QUOTES, 'UTF-8');
                $condicion = htmlspecialchars((string)$registro['condicion'], ENT_QUOTES, 'UTF-8');
                $costo     = htmlspecialchars((string)$registro['costo'], ENT_QUOTES, 'UTF-8');

                $mail->Body = '
                    <!DOCTYPE html>
                    <html lang="es">
                    <head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"></head>
                    <body style="background-color: #e7e7e7;display: flex;justify-content: center;">
                    <div style="max-width: 500px;background-color: #ffffff;padding: 15px;">
                    <img style="width:100%;" src="https://datallizer.com/images/solarasuperior.jpg" alt="">
                    <h1 style="font-size:25px;margin-top:30px;text-align:left;margin-bottom:30px;"><b>REORDEN</b></h1>
                    <p>El producto id ' . (int)$registro['id'] . ' ' . $nombre . ' tiene un stock bajo.</p>
                    <p><b>Cantidad actual:</b> ' . $cantidad . '</p>
                    <p><b>Minimo recomendado:</b> ' . $minimo . '</p>
                    <p><b>Maximo recomendado:</b> ' . $maximo . '</p>
                    <p style="margin-top:30px;"><b>Detalles</b></p>
                    <p><b>Proveedor:</b> ' . $proveedor . '</p>
                    <p><b>Parte:</b> ' . $parte . '</p>
                    <p><b>Marca:</b> ' . $marca . '</p>
                    <p><b>Condición:</b> ' . $condicion . '</p>
                    <p><b>Costo:</b> $' . $costo . '</p>
                    <p style="font-size:10px;">Este es un email enviado automaticamente por el sistema de planificación de recursos empresariales SOLARA AI, la información previa a sido generada utilizando datos históricos almacenados en la base de datos de SOLARA, es importante tener en cuenta que las cantidades, materiales u otros detalles presentados en esta propuesta podrían estar desactualizados, descontinuados o contener errores. Le recomendamos verificar la precisión de la información presentada antes de tomar decisiones basadas en estos datos desde los submódulos "Inventario" y "Reorden".</p>
                    </div>
                    </body>
                    </html>';

                if ($mail->send()) {
                    $stmtUpd = mysqli_prepare($con, "UPDATE inventario SET reorden = 0 WHERE id = ?");
                    if ($stmtUpd) {
                        mysqli_stmt_bind_param($stmtUpd, "i", $inventarioId);
                        mysqli_stmt_execute($stmtUpd);
                        mysqli_stmt_close($stmtUpd);
                    }
                }
            } catch (\Throwable $e) {
                error_log("Error al enviar correo de reorden para inventario ID $inventarioId: " . $e->getMessage());
            }
        } elseif ($cantidad > $minimo && $reorden === 0) {
            $stmtUpd = mysqli_prepare($con, "UPDATE inventario SET reorden = 1 WHERE id = ?");
            if ($stmtUpd) {
                mysqli_stmt_bind_param($stmtUpd, "i", $inventarioId);
                mysqli_stmt_execute($stmtUpd);
                mysqli_stmt_close($stmtUpd);
            }
        }
    }
}
