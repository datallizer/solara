<?php
/**
 * Helpers centrales de seguridad para Solara (sesión, cabeceras, CSRF, RBAC, XSS, uploads).
 * Compatible con operación en red local (HTTP por IP interna) y HTTPS.
 */

if (!function_exists('solara_start_session')) {
    function solara_start_session(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443);

            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');

            session_set_cookie_params([
                'lifetime' => 0,
                'path'     => '/',
                'secure'   => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }
    }
}

if (!function_exists('solara_send_security_headers')) {
    function solara_send_security_headers(): void
    {
        if (headers_sent()) {
            return;
        }
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    }
}

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        solara_start_session();
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
    }
}

if (!function_exists('solara_get_login_url')) {
    function solara_get_login_url(): string
    {
        $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_FILENAME'] ?? ''));
        $rootDir   = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: '');
        return ($rootDir !== '' && $scriptDir !== $rootDir && strpos($scriptDir, $rootDir . '/') === 0)
            ? '../login.php'
            : 'login.php';
    }
}

if (!function_exists('solara_get_dashboard_url')) {
    function solara_get_dashboard_url(): string
    {
        $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_FILENAME'] ?? ''));
        $rootDir   = str_replace('\\', '/', realpath(__DIR__ . '/..') ?: '');
        return ($rootDir !== '' && $scriptDir !== $rootDir && strpos($scriptDir, $rootDir . '/') === 0)
            ? '../dashboard.php'
            : 'dashboard.php';
    }
}

if (!function_exists('verify_csrf_or_fail')) {
    function verify_csrf_or_fail(bool $json = false): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        $expected = csrf_token();
        $provided = $_POST['csrf_token'] ?? '';
        if ($provided === '' && !empty($_SERVER['HTTP_X_CSRF_TOKEN'])) {
            $provided = (string)$_SERVER['HTTP_X_CSRF_TOKEN'];
        }

        if (!is_string($provided) || $provided === '' || !hash_equals($expected, $provided)) {
            if ($json) {
                if (!headers_sent()) {
                    http_response_code(403);
                    header('Content-Type: application/json; charset=utf-8');
                }
                echo json_encode([
                    'ok'    => false,
                    'error' => 'Token de seguridad (CSRF) inválido o expirado. Recarga la página.'
                ]);
                exit();
            }

            $_SESSION['alert'] = [
                'title'   => 'SESIÓN EXPIRADA',
                'message' => 'Tu formulario expiró por seguridad. Recarga la página e intenta nuevamente.',
                'icon'    => 'warning'
            ];
            $back = $_SERVER['HTTP_REFERER'] ?? solara_get_dashboard_url();
            header('Location: ' . $back);
            exit();
        }
    }
}

if (!function_exists('require_role')) {
    function require_role(array $allowedRoles, bool $json = false): void
    {
        $rolActual = (int)($_SESSION['rol'] ?? 0);
        $allowedInt = array_map('intval', $allowedRoles);
        if (!in_array($rolActual, $allowedInt, true)) {
            if ($json) {
                if (!headers_sent()) {
                    http_response_code(403);
                    header('Content-Type: application/json; charset=utf-8');
                }
                echo json_encode([
                    'ok'    => false,
                    'error' => 'No tienes permisos suficientes para realizar esta acción.'
                ]);
                exit();
            }

            $_SESSION['alert'] = [
                'title'   => 'ACCESO DENEGADO',
                'message' => 'No tienes permisos para acceder a este módulo o acción.',
                'icon'    => 'error'
            ];
            header('Location: ' . solara_get_dashboard_url());
            exit();
        }
    }
}

if (!function_exists('validate_uploaded_file')) {
    /**
     * Valida archivo subido por tamaño, extensión y MIME real (finfo).
     * Retorna [bool $ok, string $error].
     */
    function validate_uploaded_file(array $file, array $allowedExtensions, array $allowedMimes, int $maxBytes = 20971520): array
    {
        if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
            return [false, 'No se pudo subir el archivo correctamente.'];
        }
        if (($file['size'] ?? 0) <= 0 || ($file['size'] ?? 0) > $maxBytes) {
            $mb = round($maxBytes / 1048576);
            return [false, "El archivo excede el tamaño máximo permitido ({$mb} MB) o está vacío."];
        }

        $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExtensions, true)) {
            return [false, 'Extensión de archivo no permitida. Solo se aceptan: ' . implode(', ', $allowedExtensions)];
        }

        if (function_exists('finfo_open') && is_file($file['tmp_name'])) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = finfo_file($finfo, $file['tmp_name']);
                finfo_close($finfo);
                if ($mime && !in_array($mime, $allowedMimes, true)) {
                    return [false, "El contenido del archivo ($mime) no corresponde a un formato permitido."];
                }
            }
        }

        return [true, ''];
    }
}
