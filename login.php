<?php
require_once __DIR__ . '/includes/security.php';
solara_start_session();
solara_send_security_headers();
require_once __DIR__ . '/dbcon.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['codigo'])) {
    verify_csrf_or_fail(false);

    // Protección básica contra fuerza bruta en red local (máximo 5 intentos fallidos cada 2 minutos)
    $now = time();
    $lockUntil = (int)($_SESSION['login_lock_until'] ?? 0);
    if ($lockUntil > $now) {
        $waitSec = $lockUntil - $now;
        $_SESSION['alert'] = [
            'title'   => 'DEMASIADOS INTENTOS',
            'message' => "Espera {$waitSec} segundos antes de volver a intentar.",
            'icon'    => 'warning'
        ];
        header("Location: login.php");
        exit();
    }

    $inputCodigo = trim((string)$_POST['codigo']);
    $matchedUser = null;

    if ($inputCodigo !== '') {
        $stmt = mysqli_prepare($con, "SELECT id, nombre, apellidop, apellidom, codigo, codigo_hash, email, rol FROM usuarios WHERE estatus = 1");
        if ($stmt) {
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            while ($candidate = mysqli_fetch_assoc($result)) {
                $hash = $candidate['codigo_hash'] ?? '';
                if ($hash !== '') {
                    if (password_verify($inputCodigo, $hash)) {
                        $matchedUser = $candidate;
                        break;
                    }
                } elseif (hash_equals((string)$candidate['codigo'], $inputCodigo)) {
                    // Migración automática si algún registro antiguo no tenía hash todavía
                    $newHash = password_hash($inputCodigo, PASSWORD_DEFAULT);
                    $stmtMig = mysqli_prepare($con, "UPDATE usuarios SET codigo_hash = ? WHERE id = ?");
                    if ($stmtMig) {
                        $uid = (int)$candidate['id'];
                        mysqli_stmt_bind_param($stmtMig, "si", $newHash, $uid);
                        mysqli_stmt_execute($stmtMig);
                        mysqli_stmt_close($stmtMig);
                    }
                    $matchedUser = $candidate;
                    break;
                }
            }
            mysqli_stmt_close($stmt);
        }
    }

    if ($matchedUser !== null) {
        // Regenerar ID de sesión y limpiar intentos fallidos
        session_regenerate_id(true);
        unset($_SESSION['login_attempts'], $_SESSION['login_lock_until']);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        $nombre    = $matchedUser['nombre'];
        $apellidop = $matchedUser['apellidop'];
        $apellidom = $matchedUser['apellidom'];
        $_SESSION['nombre']    = $nombre;
        $_SESSION['apellidop'] = $apellidop;
        $_SESSION['apellidom'] = $apellidom;
        $_SESSION['codigo']    = $matchedUser['codigo'];
        $_SESSION['email']     = $matchedUser['email'];
        $_SESSION['rol']       = $matchedUser['rol'];

        $hora_actual = date("H:i");
        $message = "Bienvenido " . $nombre . ' ' . $apellidop . ', ingresaste a las ' . $hora_actual;

        if ((int)$_SESSION['rol'] === 8) {
            $_SESSION['message'] = $message;
            header("Location: maquinados.php");
            exit();
        } elseif ((int)$_SESSION['rol'] === 4) {
            $_SESSION['message'] = $message;
            header("Location: ensamble.php");
            exit();
        } elseif ((int)$_SESSION['rol'] === 12) {
            header("Location: monitor.php");
            exit();
        } else {
            $_SESSION['message'] = $message;
            header("Location: dashboard.php");
            exit();
        }
    } else {
        $attempts = (int)($_SESSION['login_attempts'] ?? 0) + 1;
        $_SESSION['login_attempts'] = $attempts;
        if ($attempts >= 5) {
            $_SESSION['login_lock_until'] = $now + 120;
            $_SESSION['login_attempts'] = 0;
        }
        $_SESSION['alert'] = [
            'title'   => 'ACCESO DENEGADO',
            'message' => 'Código incorrecto',
            'icon'    => 'error'
        ];
        header("Location: login.php");
        exit();
    }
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
    <link rel="shortcut icon" type="image/x-icon" href="images/ics.png">
    <link rel="stylesheet" href="css/styles.css">
    <title>Acceso al sistema | Solara</title>
</head>
<style>
    .spinner-overlay {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0, 0, 0, 0.5);
        z-index: 1050;
    }

    .spinner-container {
        position: fixed;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
    }

    .spinner {
        width: 3rem;
        height: 3rem;
    }
</style>

<body>
    <div class="container-fluid">
        <div style="min-height: 100vh;" class="row justify-content-evenly align-items-center loginform text-center">
            <div class="col-3">
                <img src="images/logo.png" alt="Logotipo">
            </div>
            <div class="col-4">
                <?php include 'message.php'; ?>
                <h2 class="mb-1">ACCESO AL SISTEMA</h2>
                <p id="reloj"><?php echo date("Y-m-d / H:i:s"); ?></p> <!-- Muestra la fecha y hora actual -->
                <form action="" method="post" class="row justify-content-evenly">
                    <?= csrf_field(); ?>
                    <div class="col-11 mb-4"><input id="inputCodigo" style="width: 100%;padding:10px 10px;" type="password" name="codigo" autocomplete="off" required></div>
                    <div class="col-3 colbtnlogin"><a class="btn btn-outline-dark btnlogin" onclick="agregarValor(1)">1</a></div>
                    <div class="col-3 colbtnlogin"><a class="btn btn-outline-dark btnlogin" onclick="agregarValor(2)">2</a></div>
                    <div class="col-3 colbtnlogin"><a class="btn btn-outline-dark btnlogin" onclick="agregarValor(3)">3</a></div>
                    <div class="col-3 colbtnlogin"><a class="btn btn-outline-dark btnlogin" onclick="agregarValor(4)">4</a></div>
                    <div class="col-3 colbtnlogin"><a class="btn btn-outline-dark btnlogin" onclick="agregarValor(5)">5</a></div>
                    <div class="col-3 colbtnlogin"><a class="btn btn-outline-dark btnlogin" onclick="agregarValor(6)">6</a></div>
                    <div class="col-3 colbtnlogin"><a class="btn btn-outline-dark btnlogin" onclick="agregarValor(7)">7</a></div>
                    <div class="col-3 colbtnlogin"><a class="btn btn-outline-dark btnlogin" onclick="agregarValor(8)">8</a></div>
                    <div class="col-3 colbtnlogin"><a class="btn btn-outline-dark btnlogin" onclick="agregarValor(9)">9</a></div>
                    <div class="col-3 colbtnlogin"><a class="btn btn-danger btnlogin" onclick="borrarUltimoCaracter()"><i class="bi bi-arrow-left"></i></a></div>
                    <div class="col-3 colbtnlogin"><a class="btn btn-outline-dark btnlogin" onclick="agregarValor(0)">0</a></div>
                    <div class="col-3 colbtnlogin"><button type="submit" class="btn btn-success btnlogin"><i class="bi bi-check2"></i></button></div>
                </form>
            </div>
        </div>
    </div>
    <div class="spinner-overlay" style="z-index: 99999999999999999999999999999999999999999999999999999999999999999999;">
        <div class="spinner-container">
            <div class="spinner-grow text-primary spinner" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js" integrity="sha384-WyOxWvTyr1QaMPfiPJSv76iReVthorl5uWlFtZPyK0IEB0hGzo9y5Bp9mYanr8Bu" crossorigin="anonymous"></script>
    <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

    <script>
        function agregarValor(valor) {
            var input = document.getElementById('inputCodigo');
            input.value += valor;
        }

        function borrarUltimoCaracter() {
            var input = document.getElementById('inputCodigo');
            var valor = input.value;
            input.value = valor.substring(0, valor.length - 1);
        }

        function actualizarHora() {
            const ahora = new Date();
            const anio = ahora.getFullYear();
            const mes = String(ahora.getMonth() + 1).padStart(2, '0'); // Los meses empiezan desde 0
            const dia = String(ahora.getDate()).padStart(2, '0');
            const hora = String(ahora.getHours()).padStart(2, '0');
            const minutos = String(ahora.getMinutes()).padStart(2, '0');
            const segundos = String(ahora.getSeconds()).padStart(2, '0');

            const formato = `${anio}-${mes}-${dia} / ${hora}:${minutos}:${segundos}`;
            document.getElementById('reloj').textContent = formato;
        }

        setInterval(actualizarHora, 1000); // Actualizar cada segundo


        $(document).ready(function() {
            $('form').on('submit', function(e) {
                e.preventDefault();

                $('.spinner-overlay').show(); // Muestra el spinner

                var buttonName = $(this).find('button[type=submit]:focus').attr('name');

                var form = this;
                $('<input>').attr({
                    type: 'hidden',
                    name: buttonName
                }).appendTo(form);

                form.submit();
            });
        });
    </script>
    <?php include 'includes/alerts.php'; ?>
</body>

</html>