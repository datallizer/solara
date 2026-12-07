<?php
/**
 * Helper centralizado para leer y guardar configuraciones dinámicas del sistema
 * (tabla `configuracion_sistema` + archivo local gitignorado `includes/config.local.php`).
 */

require_once __DIR__ . '/config.php';

/**
 * Detecta la IP IPv4 privada (LAN) más probable del servidor XAMPP actual.
 */
function solara_detect_server_lan_ip(): string
{
    $candidates = [];

    // Si el usuario está entrando al ERP por la IP LAN del servidor, esa es la más precisa
    if (!empty($_SERVER['HTTP_HOST'])) {
        $httpHost = preg_replace('/:\d+$/', '', (string)$_SERVER['HTTP_HOST']);
        if (filter_var($httpHost, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && $httpHost !== '127.0.0.1') {
            $candidates[] = $httpHost;
        }
    }

    if (!empty($_SERVER['SERVER_ADDR']) && filter_var($_SERVER['SERVER_ADDR'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $candidates[] = $_SERVER['SERVER_ADDR'];
    }

    $hostName = gethostname();
    if ($hostName !== false) {
        $ips = @gethostbynamel($hostName);
        if (is_array($ips)) {
            foreach ($ips as $ip) {
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                    $candidates[] = $ip;
                }
            }
        }
    }

    // Priorizar IPs privadas reales evitando adaptadores virtuales comunes (VirtualBox 192.168.56.x)
    foreach ($candidates as $ip) {
        if (preg_match('/^(192\.168\.|10\.|172\.(1[6-9]|2\d|3[0-1])\.)/', $ip) && !preg_match('/^192\.168\.56\./', $ip)) {
            return $ip;
        }
    }

    foreach ($candidates as $ip) {
        if (preg_match('/^(192\.168\.|10\.|172\.(1[6-9]|2\d|3[0-1])\.)/', $ip)) {
            return $ip;
        }
    }

    foreach ($candidates as $ip) {
        if ($ip !== '127.0.0.1') {
            return $ip;
        }
    }

    return '127.0.0.1';
}

/**
 * Devuelve la URL base del ERP conservando esquema, IP/host, puerto (ej. :81) y subcarpeta (/solara).
 */
function solara_detect_erp_base_url(): string
{
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443);
    $scheme = $isHttps ? 'https' : 'http';

    $host = !empty($_SERVER['HTTP_HOST'])
        ? (string)$_SERVER['HTTP_HOST']
        : (solara_detect_server_lan_ip() . ((int)($_SERVER['SERVER_PORT'] ?? 80) !== 80 ? ':' . (int)$_SERVER['SERVER_PORT'] : ''));

    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/solara/configuraciones.php'));
    $scriptDir = preg_replace('#/(ajax|services|includes)$#', '', rtrim($scriptDir, '/'));

    return $scheme . '://' . $host . ($scriptDir !== '' ? $scriptDir : '') . '/';
}

/**
 * Devuelve la configuración dinámica combinada (BD `configuracion_sistema` > `config.local.php` > defaults).
 */
function solara_get_dynamic_settings(mysqli $con): array
{
    $fileBio = solara_config('biometric');
    $fileDb  = solara_config('db');
    $defaultUrl = (string)($fileBio['bridge_url'] ?? 'http://127.0.0.1:5005');
    $parsedUrl  = @parse_url($defaultUrl);
    $defHost    = !empty($parsedUrl['host']) ? (string)$parsedUrl['host'] : '127.0.0.1';
    $defPort    = !empty($parsedUrl['port']) ? (int)$parsedUrl['port'] : 5005;

    $settings = [
        'biometrico_bridge_host'               => $defHost,
        'biometrico_bridge_port'               => $defPort,
        'biometrico_bridge_lan_enabled'        => 1,
        'biometrico_bridge_api_key'            => (string)($fileBio['api_key'] ?? 'SolaraBio-LAN-2026-Key'),
        'biometrico_allowed_origins'           => '',
        'biometrico_cooldown_segundos'         => 60,
        'biometrico_template_refresh_segundos' => 60,
        'biometrico_min_match_score'           => 50,
        'biometrico_enable_sound'              => 1,
        'biometrico_enable_popup'              => 1,
        'biometrico_offline_timeout_segundos'  => 60,
        'biometrico_mysql_lan_host'            => solara_detect_server_lan_ip(),
        'biometrico_mysql_port'                => (int)($fileDb['port'] ?? 3306),
    ];

    $res = @mysqli_query($con, "SELECT clave, valor FROM configuracion_sistema WHERE clave LIKE 'biometrico_%'");
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $k = (string)$row['clave'];
            $v = (string)$row['valor'];
            if (!array_key_exists($k, $settings)) {
                continue;
            }
            if (is_int($settings[$k])) {
                $settings[$k] = (int)$v;
            } else {
                $settings[$k] = trim($v);
            }
        }
    }

    // Saneamiento de rangos seguros
    if ($settings['biometrico_bridge_host'] === '') {
        $settings['biometrico_bridge_host'] = '127.0.0.1';
    }
    if ($settings['biometrico_bridge_port'] < 1024 || $settings['biometrico_bridge_port'] > 65535) {
        $settings['biometrico_bridge_port'] = 5005;
    }
    if ($settings['biometrico_offline_timeout_segundos'] < 20 || $settings['biometrico_offline_timeout_segundos'] > 600) {
        $settings['biometrico_offline_timeout_segundos'] = 60;
    }
    if ($settings['biometrico_cooldown_segundos'] < 5 || $settings['biometrico_cooldown_segundos'] > 3600) {
        $settings['biometrico_cooldown_segundos'] = 60;
    }
    if ($settings['biometrico_template_refresh_segundos'] < 15 || $settings['biometrico_template_refresh_segundos'] > 3600) {
        $settings['biometrico_template_refresh_segundos'] = 60;
    }
    if ($settings['biometrico_min_match_score'] < 25 || $settings['biometrico_min_match_score'] > 100) {
        $settings['biometrico_min_match_score'] = 50;
    }
    if ($settings['biometrico_mysql_lan_host'] === '') {
        $settings['biometrico_mysql_lan_host'] = solara_detect_server_lan_ip();
    }
    if ($settings['biometrico_mysql_port'] < 1 || $settings['biometrico_mysql_port'] > 65535) {
        $settings['biometrico_mysql_port'] = 3306;
    }

    $settings['bridge_url'] = 'http://' . $settings['biometrico_bridge_host'] . ':' . $settings['biometrico_bridge_port'];

    return $settings;
}

/**
 * Guarda pares clave => valor en `configuracion_sistema`.
 */
function solara_save_system_settings(mysqli $con, array $pairs): bool
{
    $stmt = mysqli_prepare(
        $con,
        "INSERT INTO configuracion_sistema (clave, valor, updated_at)
         VALUES (?, ?, NOW())
         ON DUPLICATE KEY UPDATE valor = VALUES(valor), updated_at = NOW()"
    );
    if (!$stmt) {
        return false;
    }

    foreach ($pairs as $clave => $valor) {
        $k = (string)$clave;
        $v = (string)$valor;
        mysqli_stmt_bind_param($stmt, 'ss', $k, $v);
        if (!mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            return false;
        }
    }

    mysqli_stmt_close($stmt);
    return true;
}

/**
 * Actualiza de forma segura el archivo local gitignorado `includes/config.local.php`
 * conservando las secciones no modificadas.
 */
function solara_update_local_config(array $patch): bool
{
    $localFile = __DIR__ . '/config.local.php';
    $current = solara_config();
    if (!is_array($current)) {
        $current = [];
    }

    $merged = array_replace_recursive($current, $patch);

    $export = "<?php\n/**\n * Configuración local de Solara (excluida de Git).\n * Generada/actualizada desde el módulo Configuraciones.\n */\nreturn " . var_export($merged, true) . ";\n";

    $tmpFile = $localFile . '.tmp';
    if (@file_put_contents($tmpFile, $export, LOCK_EX) === false) {
        return false;
    }
    if (!@rename($tmpFile, $localFile)) {
        @unlink($tmpFile);
        return @file_put_contents($localFile, $export, LOCK_EX) !== false;
    }
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($localFile, true);
    }
    return true;
}

/**
 * Obtiene el último latido reportado por `SolaraEnrollApp` desde `configuracion_sistema`.
 */
function solara_get_biometric_live_status(mysqli $con, int $timeoutSec = 60): array
{
    $res = @mysqli_query(
        $con,
        "SELECT valor, updated_at, TIMESTAMPDIFF(SECOND, updated_at, NOW()) AS segs
         FROM configuracion_sistema
         WHERE clave = 'biometrico_estado'
         LIMIT 1"
    );
    if (!$res || mysqli_num_rows($res) === 0) {
        return [
            'online'        => false,
            'connected'     => false,
            'stale'         => true,
            'segs'          => null,
            'updated_at'    => null,
            'host'          => '',
            'lanIp'         => '',
            'port'          => null,
            'lanListening'  => false,
            'mode'          => '',
            'templates'     => 0,
            'msg'           => 'Sin reportes del servicio biométrico.',
        ];
    }

    $row  = mysqli_fetch_assoc($res);
    $segs = isset($row['segs']) ? (int)$row['segs'] : 99999;
    $data = json_decode((string)$row['valor'], true);
    if (!is_array($data)) {
        $data = [];
    }

    $stale     = ($segs > $timeoutSec);
    $connected = !$stale && !empty($data['connected']);

    return [
        'online'       => !$stale,
        'connected'    => $connected,
        'stale'        => $stale,
        'segs'         => $segs,
        'updated_at'   => (string)$row['updated_at'],
        'host'         => (string)($data['host'] ?? ''),
        'lanIp'        => (string)($data['lanIp'] ?? ''),
        'port'         => isset($data['port']) ? (int)$data['port'] : null,
        'lanListening' => !empty($data['lanListening']),
        'mode'         => (string)($data['mode'] ?? ''),
        'templates'    => (int)($data['templates'] ?? 0),
        'msg'          => (string)($data['msg'] ?? ''),
    ];
}
