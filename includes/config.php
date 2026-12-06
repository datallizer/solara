<?php

/**
 * Configuración central de Solara.
 * Las credenciales reales deben vivir en includes/config.local.php (excluido en .gitignore).
 */
if (!function_exists('solara_config')) {
    function solara_config(?string $section = null)
    {
        static $cfg = null;
        if ($cfg === null) {
            $defaults = [
                'db' => [
                    'host' => 'localhost',
                    'user' => 'root',
                    'pass' => '',
                    'name' => 'solara',
                    'port' => 3306,
                ],
                'smtp' => [
                    'host'     => 'smtp.gmail.com',
                    'port'     => 587,
                    'username' => '',
                    'password' => '',
                    'security' => 'tls',
                ],
                'biometric' => [
                    'bridge_url' => 'http://127.0.0.1:5005',
                    'api_key'    => 'SolaraBio-LAN-2026-Key',
                ],
            ];

            $localFile = __DIR__ . '/config.local.php';
            if (is_file($localFile)) {
                $local = require $localFile;
                if (is_array($local)) {
                    $cfg = array_replace_recursive($defaults, $local);
                } else {
                    $cfg = $defaults;
                }
            } else {
                $cfg = $defaults;
            }
        }

        if ($section === null) {
            return $cfg;
        }
        return $cfg[$section] ?? [];
    }
}
