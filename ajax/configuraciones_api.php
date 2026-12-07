<?php
$allowed_roles = [1];
$isDownload = ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET['download']));
$auth_json = !$isDownload;
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/config_helper.php';

// =========================================================================
// DESCARGAS (config.json y script .bat de red para la PC del biométrico)
// =========================================================================
if ($isDownload) {
    session_write_close();
    $download = (string)$_GET['download'];
    $settings = solara_get_dynamic_settings($con);
    $dbCfg    = solara_config('db');

    if ($download === 'config_json') {
        $origins = [];
        if ($settings['biometrico_allowed_origins'] !== '') {
            foreach (explode(',', $settings['biometrico_allowed_origins']) as $o) {
                $o = trim($o);
                if ($o !== '') $origins[] = $o;
            }
        }

        $jsonPayload = [
            'DbServer'                 => $settings['biometrico_mysql_lan_host'],
            'DbPort'                   => (int)$settings['biometrico_mysql_port'],
            'DbUser'                   => (string)($dbCfg['user'] ?? 'root'),
            'DbPassword'               => (string)($dbCfg['pass'] ?? ''),
            'DbName'                   => (string)($dbCfg['name'] ?? 'solara'),
            'BridgePort'               => (int)$settings['biometrico_bridge_port'],
            'ListenOnLan'              => (bool)$settings['biometrico_bridge_lan_enabled'],
            'BridgeApiKey'             => (string)$settings['biometrico_bridge_api_key'],
            'AllowLanOrigins'          => true,
            'AllowedOrigins'           => $origins,
            'CooldownSeconds'          => (int)$settings['biometrico_cooldown_segundos'],
            'TemplateRefreshSeconds'   => (int)$settings['biometrico_template_refresh_segundos'],
            'MinMatchScore'            => (int)$settings['biometrico_min_match_score'],
            'EnableSoundFeedback'      => (bool)$settings['biometrico_enable_sound'],
            'EnablePopupNotifications' => (bool)$settings['biometrico_enable_popup'],
        ];

        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="config.json"');
        header('Cache-Control: no-store');
        echo json_encode($jsonPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($download === 'firewall_bat') {
        $port = (int)$settings['biometrico_bridge_port'];
        $bat  = "@echo off\r\n"
              . "chcp 65001 >nul\r\n"
              . "echo ==========================================================\r\n"
              . "echo  SOLARA BIOMETRICO - Configuracion de Red y Firewall LAN\r\n"
              . "echo  Puerto configurado: {$port}\r\n"
              . "echo ==========================================================\r\n"
              . "echo.\r\n"
              . "net session >nul 2>&1\r\n"
              . "if %errorlevel% neq 0 (\r\n"
              . "    echo [ERROR] Ejecuta este archivo con clic derecho -> 'Ejecutar como administrador'.\r\n"
              . "    pause\r\n"
              . "    exit /b 1\r\n"
              . ")\r\n"
              . "echo 1. Reservando permiso HTTP URLACL para puerto {$port}...\r\n"
              . "netsh http delete urlacl url=http://+:{$port}/ >nul 2>&1\r\n"
              . "netsh http add urlacl url=http://+:{$port}/ user=Everyone >nul 2>&1\r\n"
              . "if %errorlevel% neq 0 (\r\n"
              . "    netsh http add urlacl url=http://+:{$port}/ user=Todos\r\n"
              . ")\r\n"
              . "echo 2. Abriendo puerto TCP {$port} en Firewall de Windows (Red Privada/Dominio)...\r\n"
              . "netsh advfirewall firewall delete rule name=\"Solara Biometrico (Puerto {$port})\" >nul 2>&1\r\n"
              . "netsh advfirewall firewall add rule name=\"Solara Biometrico (Puerto {$port})\" dir=in action=allow protocol=TCP localport={$port} profile=private,domain\r\n"
              . "echo.\r\n"
              . "echo [OK] Listo! Ahora reinicia SolaraEnrollApp o espera 30 segundos para que escuche en la red local.\r\n"
              . "pause\r\n";

        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="Configurar_Red_Biometrico_Puerto_' . $port . '.bat"');
        header('Cache-Control: no-store');
        echo $bat;
        exit;
    }

    http_response_code(400);
    echo 'Tipo de descarga inválido.';
    exit;
}

header('Content-Type: application/json; charset=utf-8');

// =========================================================================
// GET: Estado actual y parámetros del sistema
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    session_write_close();
    $settings = solara_get_dynamic_settings($con);
    $liveBio  = solara_get_biometric_live_status($con, (int)$settings['biometrico_offline_timeout_segundos']);
    $smtpCfg  = solara_config('smtp');
    $dbCfg    = solara_config('db');

    echo json_encode([
        'ok'           => true,
        'timestamp'    => date('H:i:s'),
        'server_ip'    => solara_detect_server_lan_ip(),
        'erp_url'      => solara_detect_erp_base_url(),
        'db'           => [
            'host' => (string)($dbCfg['host'] ?? 'localhost'),
            'port' => (int)($dbCfg['port'] ?? 3306),
            'name' => (string)($dbCfg['name'] ?? 'solara'),
            'user' => (string)($dbCfg['user'] ?? 'root'),
        ],
        'biometrico'   => $settings,
        'live_status'  => $liveBio,
        'smtp'         => [
            'host'         => (string)($smtpCfg['host'] ?? 'smtp.gmail.com'),
            'port'         => (int)($smtpCfg['port'] ?? 587),
            'security'     => (string)($smtpCfg['security'] ?? 'tls'),
            'username'     => (string)($smtpCfg['username'] ?? ''),
            'has_password' => !empty($smtpCfg['password']),
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// =========================================================================
// POST: Guardar configuraciones o ejecutar pruebas de conectividad
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $payload = json_decode($raw ?: '', true);
    if (!is_array($payload)) {
        $payload = $_POST;
    }

    $action = (string)($payload['action'] ?? '');

    // 1. Guardar Red + Puente Biométrico + Parámetros de Asistencia
    if ($action === 'save_biometric') {
        $bridgeHost = trim((string)($payload['biometrico_bridge_host'] ?? '127.0.0.1'));
        $bridgePort = (int)($payload['biometrico_bridge_port'] ?? 5005);
        $lanEnabled = !empty($payload['biometrico_bridge_lan_enabled']) ? 1 : 0;
        $apiKey     = trim((string)($payload['biometrico_bridge_api_key'] ?? ''));
        $origins    = trim((string)($payload['biometrico_allowed_origins'] ?? ''));
        $cooldown   = (int)($payload['biometrico_cooldown_segundos'] ?? 60);
        $tplRefresh = (int)($payload['biometrico_template_refresh_segundos'] ?? 60);
        $minScore   = (int)($payload['biometrico_min_match_score'] ?? 50);
        $sound      = !empty($payload['biometrico_enable_sound']) ? 1 : 0;
        $popup      = !empty($payload['biometrico_enable_popup']) ? 1 : 0;
        $timeout    = (int)($payload['biometrico_offline_timeout_segundos'] ?? 60);
        $mysqlHost  = trim((string)($payload['biometrico_mysql_lan_host'] ?? solara_detect_server_lan_ip()));
        $mysqlPort  = (int)($payload['biometrico_mysql_port'] ?? 3306);

        // Quitar esquema http:// si el usuario lo pegó por accidente
        $bridgeHost = preg_replace('#^https?://#i', '', $bridgeHost);
        $bridgeHost = preg_replace('#[:/].*$#', '', $bridgeHost);
        $mysqlHost  = preg_replace('#^https?://#i', '', $mysqlHost);
        $mysqlHost  = preg_replace('#[:/].*$#', '', $mysqlHost);

        if ($bridgeHost === '' || !preg_match('/^[a-zA-Z0-9.\-]+$/', $bridgeHost)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'La IP o host del equipo biométrico no es válida.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($bridgePort < 1024 || $bridgePort > 65535) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'El puerto del puente debe estar entre 1024 y 65535.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (strlen($apiKey) < 8 || strlen($apiKey) > 120) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'La llave API del puente debe tener entre 8 y 120 caracteres.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($mysqlHost === '' || !preg_match('/^[a-zA-Z0-9.\-]+$/', $mysqlHost)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'La IP o host del servidor MySQL no es válida.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($mysqlPort < 1 || $mysqlPort > 65535) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'El puerto MySQL debe estar entre 1 y 65535.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($cooldown < 5 || $cooldown > 3600) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'El cooldown entre registros debe estar entre 5 y 3600 segundos.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($tplRefresh < 15 || $tplRefresh > 3600) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'La recarga de huellas debe estar entre 15 y 3600 segundos.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($minScore < 25 || $minScore > 100) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'La sensibilidad (MinMatchScore) debe estar entre 25 y 100.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($timeout < 20 || $timeout > 600) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'El tiempo de alerta por desconexión debe estar entre 20 y 600 segundos.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $pairs = [
            'biometrico_bridge_host'               => $bridgeHost,
            'biometrico_bridge_port'               => $bridgePort,
            'biometrico_bridge_lan_enabled'        => $lanEnabled,
            'biometrico_bridge_api_key'            => $apiKey,
            'biometrico_allowed_origins'           => $origins,
            'biometrico_cooldown_segundos'         => $cooldown,
            'biometrico_template_refresh_segundos' => $tplRefresh,
            'biometrico_min_match_score'           => $minScore,
            'biometrico_enable_sound'              => $sound,
            'biometrico_enable_popup'              => $popup,
            'biometrico_offline_timeout_segundos'  => $timeout,
            'biometrico_mysql_lan_host'            => $mysqlHost,
            'biometrico_mysql_port'                => $mysqlPort,
        ];

        if (!solara_save_system_settings($con, $pairs)) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'No se pudo guardar en la base de datos.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Mantener sincronizado config.local.php como respaldo local
        solara_update_local_config([
            'biometric' => [
                'bridge_url' => "http://{$bridgeHost}:{$bridgePort}",
                'api_key'    => $apiKey,
            ],
        ]);

        echo json_encode([
            'ok'         => true,
            'message'    => 'Configuración de red y biométrico guardada. SolaraEnrollApp sincronizará los cambios automáticamente en los próximos 30 segundos.',
            'biometrico' => solara_get_dynamic_settings($con),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 2. Probar conectividad HTTP hacia el puente de SolaraEnrollApp (desde el servidor)
    if ($action === 'test_bridge') {
        $settings   = solara_get_dynamic_settings($con);
        $bridgeHost = trim((string)($payload['host'] ?? $settings['biometrico_bridge_host']));
        $bridgePort = (int)($payload['port'] ?? $settings['biometrico_bridge_port']);
        $apiKey     = trim((string)($payload['api_key'] ?? $settings['biometrico_bridge_api_key']));

        $bridgeHost = preg_replace('#^https?://#i', '', $bridgeHost);
        $bridgeHost = preg_replace('#[:/].*$#', '', $bridgeHost);

        // Restringir el destino a localhost o IPs privadas RFC-1918 (prevenir SSRF)
        $isAllowedHost = ($bridgeHost === 'localhost' || $bridgeHost === '127.0.0.1' ||
            preg_match('/^(192\.168\.|10\.|172\.(1[6-9]|2\d|3[0-1])\.)/', $bridgeHost));
        if (!$isAllowedHost || $bridgePort < 1024 || $bridgePort > 65535) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Solo se permite probar direcciones locales o de red privada LAN (192.168.x.x, 10.x.x.x, 172.16-31.x.x).'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $url = "http://{$bridgeHost}:{$bridgePort}/api/status";
        $t0  = microtime(true);

        $ctx = stream_context_create([
            'http' => [
                'method'        => 'GET',
                'timeout'       => 4,
                'ignore_errors' => true,
                'header'        => "Accept: application/json\r\nX-Solara-Key: {$apiKey}\r\n",
            ],
        ]);
        $respBody = @file_get_contents($url, false, $ctx);
        $ms       = (int)round((microtime(true) - $t0) * 1000);

        $statusLine = $http_response_header[0] ?? '';
        $httpCode   = 0;
        if (preg_match('/\s(\d{3})\s/', $statusLine, $m)) {
            $httpCode = (int)$m[1];
        }

        if ($respBody === false || $httpCode === 0) {
            echo json_encode([
                'ok'      => false,
                'error'   => "No se pudo conectar a {$url} ({$ms} ms). Verifica que SolaraEnrollApp esté ejecutándose en ese equipo y que el puerto {$bridgePort} esté abierto en el Firewall (ejecuta el script .bat de red).",
                'url'     => $url,
                'latency' => $ms,
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $json = json_decode($respBody, true);
        if ($httpCode === 401 || $httpCode === 403) {
            echo json_encode([
                'ok'      => false,
                'error'   => "El puente respondió HTTP {$httpCode} (Llave API incorrecta o acceso denegado). Asegúrate de que la llave coincida con SolaraEnrollApp.",
                'url'     => $url,
                'latency' => $ms,
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        echo json_encode([
            'ok'      => ($httpCode >= 200 && $httpCode < 300),
            'url'     => $url,
            'latency' => $ms,
            'bridge'  => is_array($json) ? $json : ['raw' => $respBody],
            'message' => "Conexión exitosa con {$url} en {$ms} ms.",
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 3. Guardar configuración SMTP en includes/config.local.php
    if ($action === 'save_smtp') {
        $host     = trim((string)($payload['host'] ?? 'smtp.gmail.com'));
        $port     = (int)($payload['port'] ?? 587);
        $security = strtolower(trim((string)($payload['security'] ?? 'tls')));
        $username = trim((string)($payload['username'] ?? ''));
        $password = (string)($payload['password'] ?? '');

        if ($host === '' || !preg_match('/^[a-zA-Z0-9.\-]+$/', $host)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Host SMTP inválido.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($port < 1 || $port > 65535) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Puerto SMTP inválido.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (!in_array($security, ['tls', 'ssl', ''], true)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Seguridad SMTP debe ser tls, ssl o vacío.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $existingSmtp = solara_config('smtp');
        $finalPass = ($password !== '') ? $password : (string)($existingSmtp['password'] ?? '');

        $ok = solara_update_local_config([
            'smtp' => [
                'host'     => $host,
                'port'     => $port,
                'security' => $security,
                'username' => $username,
                'password' => $finalPass,
            ],
        ]);

        if (!$ok) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'No se pudo escribir includes/config.local.php. Verifica permisos del directorio.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        echo json_encode([
            'ok'      => true,
            'message' => 'Configuración SMTP guardada correctamente en includes/config.local.php.',
            'smtp'    => [
                'host'         => $host,
                'port'         => $port,
                'security'     => $security,
                'username'     => $username,
                'has_password' => $finalPass !== '',
            ],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 4. Probar envío SMTP
    if ($action === 'test_smtp') {
        $dest = trim((string)($payload['to'] ?? ''));
        if ($dest === '' || !filter_var($dest, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Ingresa un correo electrónico válido para la prueba.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $smtpCfg = solara_config('smtp');
        if (empty($smtpCfg['username']) || empty($smtpCfg['password'])) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Configura y guarda primero el usuario y contraseña SMTP.'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $rootDir = dirname(__DIR__);
        require_once $rootDir . '/PHPMailer/src/PHPMailer.php';
        require_once $rootDir . '/PHPMailer/src/SMTP.php';
        require_once $rootDir . '/PHPMailer/src/Exception.php';

        try {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host       = (string)$smtpCfg['host'];
            $mail->Port       = (int)$smtpCfg['port'];
            $mail->SMTPAuth   = true;
            $mail->Username   = (string)$smtpCfg['username'];
            $mail->Password   = (string)$smtpCfg['password'];
            if (!empty($smtpCfg['security'])) {
                $mail->SMTPSecure = (string)$smtpCfg['security'];
            }
            $mail->Timeout = 10;
            $mail->CharSet = 'UTF-8';

            $mail->setFrom((string)$smtpCfg['username'], 'SOLARA AI');
            $mail->addAddress($dest);
            $mail->isHTML(true);
            $mail->Subject = 'Prueba SMTP exitosa — Solara ERP';
            $mail->Body    = '<p>Este es un correo de prueba enviado desde el módulo <strong>Configuraciones</strong> de <strong>Solara ERP</strong> el ' . date('d/m/Y H:i:s') . '.</p>';
            $mail->send();

            echo json_encode(['ok' => true, 'message' => "Correo de prueba enviado correctamente a {$dest}."], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $ex) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'Error SMTP: ' . $ex->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Acción no reconocida.'], JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'error' => 'Método no permitido.'], JSON_UNESCAPED_UNICODE);
