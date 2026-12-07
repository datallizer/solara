<?php
$ubicacion_pagina = 'Configuraciones';
$allowed_roles = [1];
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/config_helper.php';

$settings = solara_get_dynamic_settings($con);
$liveBio  = solara_get_biometric_live_status($con, (int)$settings['biometrico_offline_timeout_segundos']);
$smtpCfg  = solara_config('smtp');
$dbCfg    = solara_config('db');
$serverIp = solara_detect_server_lan_ip();
$erpUrl   = solara_detect_erp_base_url();

$initialState = [
    'ok'          => true,
    'timestamp'   => date('H:i:s'),
    'server_ip'   => $serverIp,
    'erp_url'     => $erpUrl,
    'db'          => [
        'host' => (string)($dbCfg['host'] ?? 'localhost'),
        'port' => (int)($dbCfg['port'] ?? 3306),
        'name' => (string)($dbCfg['name'] ?? 'solara'),
        'user' => (string)($dbCfg['user'] ?? 'root'),
    ],
    'biometrico'  => $settings,
    'live_status' => $liveBio,
    'smtp'        => [
        'host'         => (string)($smtpCfg['host'] ?? 'smtp.gmail.com'),
        'port'         => (int)($smtpCfg['port'] ?? 587),
        'security'     => (string)($smtpCfg['security'] ?? 'tls'),
        'username'     => (string)($smtpCfg['username'] ?? ''),
        'has_password' => !empty($smtpCfg['password']),
    ],
];
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="css/styles.css">
    <link rel="shortcut icon" type="image/x-icon" href="images/ics.png" />
    <title>Configuraciones | Solara</title>
    <style>
        .sc-page { background: #f4f6f9; min-height: calc(100vh - 80px); padding-bottom: 3rem; }
        .sc-page label { margin-left: 0 !important; }
        .sc-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; box-shadow: 0 1px 3px rgba(15, 23, 42, .05); }
        .sc-card-head { background: #1f2937; color: #fff; padding: .85rem 1.15rem; border-radius: 11px 11px 0 0; display: flex; align-items: center; justify-content: space-between; gap: .75rem; flex-wrap: wrap; }
        .sc-stat-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 1rem 1.15rem; height: 100%; box-shadow: 0 1px 3px rgba(15, 23, 42, .04); }
        .sc-stat-label { font-size: .74rem; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: #6b7280; }
        .sc-badge-dot { width: 9px; height: 9px; border-radius: 50%; display: inline-block; }
        .sc-step-num { width: 26px; height: 26px; border-radius: 50%; background: #1f2937; color: #fff; font-size: .78rem; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .sc-code { background: #111827; color: #e5e7eb; border-radius: 8px; padding: .65rem .85rem; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: .78rem; overflow-x: auto; }
    </style>
</head>

<body class="sb-nav-fixed">
    <?php include 'sidenav.php'; ?>

    <div id="layoutSidenav">
        <div id="layoutSidenav_content" class="sc-page">
            <div class="container-fluid px-3 px-md-4 pt-4">

                <!-- Encabezado -->
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
                    <div>
                        <h1 class="h3 fw-bold text-dark mb-1">
                            <i class="bi bi-sliders2 me-2 text-primary"></i>Configuraciones del Sistema y Red
                        </h1>
                        <p class="text-muted small mb-0">
                            Administra puertos, comunicación en red local entre Solara Web y el Agente Biométrico, y el servidor de correo SMTP.
                        </p>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge text-bg-light border text-secondary px-3 py-2" id="scLastSync">Sincronizado <?= e($initialState['timestamp']); ?></span>
                        <button type="button" class="btn btn-sm btn-dark rounded-pill px-3" id="scBtnRefresh">
                            <i class="bi bi-arrow-clockwise me-1"></i>Refrescar estado
                        </button>
                    </div>
                </div>

                <!-- Tarjetas de estado en vivo -->
                <div class="row g-3 mb-4">
                    <div class="col-lg-4">
                        <div class="sc-stat-card">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="sc-stat-label"><i class="bi bi-hdd-network me-1"></i>Servidor Web / MySQL</span>
                                <span class="badge text-bg-success">En línea</span>
                            </div>
                            <div class="fw-bold fs-5 text-dark" id="scServerIpDisplay"><?= e($serverIp); ?></div>
                            <div class="small text-muted mt-1 text-break">
                                ERP: <code id="scErpUrlDisplay"><?= e($erpUrl); ?></code><br>
                                MySQL: <code><?= e($initialState['db']['name']); ?></code> · Puerto <code><?= (int)$settings['biometrico_mysql_port']; ?></code>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <div class="sc-stat-card">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="sc-stat-label"><i class="bi bi-fingerprint me-1"></i>Agente Biométrico</span>
                                <span class="badge" id="scBioStatusBadge">Verificando...</span>
                            </div>
                            <div class="fw-bold text-dark" id="scBioHostLine">—</div>
                            <div class="small text-muted mt-1" id="scBioDetailLine">—</div>
                            <div class="mt-2 d-flex gap-2 flex-wrap" id="scBioQuickActions"></div>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <div class="sc-stat-card">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="sc-stat-label"><i class="bi bi-plug me-1"></i>Puente HTTP configurado</span>
                                <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" id="scBtnTestBridge">
                                    <i class="bi bi-activity me-1"></i>Probar puente
                                </button>
                            </div>
                            <div class="fw-bold text-primary text-break" id="scBridgeUrlDisplay"><?= e($settings['bridge_url']); ?></div>
                            <div class="small text-muted mt-1" id="scBridgeTestResult">Haz clic en "Probar puente" para verificar conectividad HTTP.</div>
                        </div>
                    </div>
                </div>

                <!-- Navegación por pestañas -->
                <ul class="nav nav-pills mb-3 gap-2" id="scTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active fw-semibold" data-bs-toggle="pill" data-bs-target="#tabRedBio" type="button" role="tab">
                            <i class="bi bi-router me-1"></i>Red y Biométrico
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link fw-semibold" data-bs-toggle="pill" data-bs-target="#tabDespliegue" type="button" role="tab">
                            <i class="bi bi-pc-display me-1"></i>Instalación en PC Biométrico
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link fw-semibold" data-bs-toggle="pill" data-bs-target="#tabSmtp" type="button" role="tab">
                            <i class="bi bi-envelope-at me-1"></i>Correo SMTP
                        </button>
                    </li>
                </ul>

                <div class="tab-content">
                    <!-- TAB 1: Red y Biométrico -->
                    <div class="tab-pane fade show active" id="tabRedBio" role="tabpanel">
                        <form id="scFormBiometric">
                            <div class="row g-3">
                                <!-- Red y Puente HTTP -->
                                <div class="col-lg-6">
                                    <div class="sc-card h-100">
                                        <div class="sc-card-head">
                                            <span class="fw-bold"><i class="bi bi-diagram-3 me-2 text-info"></i>Comunicación de Red (LAN)</span>
                                            <span class="small text-white-50">Web ↔ SolaraEnrollApp</span>
                                        </div>
                                        <div class="p-3 p-md-4">
                                            <div class="mb-3">
                                                <label class="form-label small fw-bold text-secondary" for="scBridgeHost">IP o Host de la PC con el Lector Biométrico</label>
                                                <div class="input-group">
                                                    <input type="text" class="form-control" id="scBridgeHost" required placeholder="Ej. 192.168.1.50 o 127.0.0.1">
                                                    <button type="button" class="btn btn-outline-secondary" id="scBtnUseLocal" title="Usar 127.0.0.1 (misma PC)">Local</button>
                                                    <button type="button" class="btn btn-outline-primary" id="scBtnUseDetectedIp" style="display:none;" title="Usar la IP LAN reportada por SolaraEnrollApp">Usar IP detectada</button>
                                                </div>
                                                <div class="form-text">Para enrolar huellas desde cualquier PC de la red, usa la IP LAN fija de la PC donde está conectado el lector USB.</div>
                                            </div>

                                            <div class="row g-3 mb-3">
                                                <div class="col-md-4">
                                                    <label class="form-label small fw-bold text-secondary" for="scBridgePort">Puerto Puente HTTP</label>
                                                    <input type="number" class="form-control" id="scBridgePort" min="1024" max="65535" required>
                                                    <div class="form-text">Defecto: <code>5005</code></div>
                                                </div>
                                                <div class="col-md-5">
                                                    <label class="form-label small fw-bold text-secondary" for="scMysqlLanHost">IP Servidor XAMPP / MySQL</label>
                                                    <input type="text" class="form-control" id="scMysqlLanHost" required placeholder="Ej. 192.168.1.32">
                                                    <div class="form-text">Para <code>config.json</code> en red.</div>
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label small fw-bold text-secondary" for="scMysqlPort">Puerto MySQL</label>
                                                    <input type="number" class="form-control" id="scMysqlPort" min="1" max="65535" required>
                                                    <div class="form-text">Defecto: <code>3306</code></div>
                                                </div>
                                            </div>

                                            <div class="mb-3">
                                                <label class="form-label small fw-bold text-secondary" for="scBridgeApiKey">Llave de Seguridad (X-Solara-Key)</label>
                                                <div class="input-group">
                                                    <input type="password" class="form-control" id="scBridgeApiKey" minlength="8" maxlength="120" required>
                                                    <button type="button" class="btn btn-outline-secondary" id="scBtnToggleKey" title="Mostrar / ocultar"><i class="bi bi-eye"></i></button>
                                                    <button type="button" class="btn btn-outline-dark" id="scBtnGenKey" title="Generar nueva llave aleatoria"><i class="bi bi-key-fill me-1"></i>Generar</button>
                                                </div>
                                                <div class="form-text">Se sincroniza automáticamente con <code>SolaraEnrollApp</code> vía MySQL.</div>
                                            </div>

                                            <div class="mb-3">
                                                <label class="form-label small fw-bold text-secondary" for="scAllowedOrigins">Orígenes adicionales permitidos (opcional)</label>
                                                <input type="text" class="form-control" id="scAllowedOrigins" placeholder="http://servidor-solara, http://192.168.1.10:8080">
                                                <div class="form-text">Las IPs privadas de red local (<code>192.168.x.x</code>, <code>10.x.x.x</code>) ya están permitidas automáticamente.</div>
                                            </div>

                                            <div class="form-check form-switch p-3 bg-light border rounded-3">
                                                <input class="form-check-input ms-0 me-2" type="checkbox" role="switch" id="scLanEnabled">
                                                <label class="form-check-label fw-semibold" for="scLanEnabled">
                                                    Habilitar escucha en red local (<code>http://+:PUERTO/</code>)
                                                </label>
                                                <div class="small text-muted mt-1">
                                                    Permite registrar huellas desde cualquier PC de la oficina. Requiere ejecutar el script <code>.bat</code> una vez como Administrador en la PC del biométrico.
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Parámetros del Biométrico -->
                                <div class="col-lg-6">
                                    <div class="sc-card h-100 d-flex flex-column">
                                        <div class="sc-card-head">
                                            <span class="fw-bold"><i class="bi bi-fingerprint me-2 text-warning"></i>Parámetros del Lector y Asistencia</span>
                                            <span class="small text-white-50">Sincronización automática (30s)</span>
                                        </div>
                                        <div class="p-3 p-md-4 flex-grow-1">
                                            <div class="row g-3 mb-3">
                                                <div class="col-md-6">
                                                    <label class="form-label small fw-bold text-secondary" for="scCooldown">Cooldown entre checadas (seg)</label>
                                                    <input type="number" class="form-control" id="scCooldown" min="5" max="3600" required>
                                                    <div class="form-text">Evita registros duplicados si alguien pone el dedo dos veces.</div>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label small fw-bold text-secondary" for="scTemplateRefresh">Recarga de huellas (seg)</label>
                                                    <input type="number" class="form-control" id="scTemplateRefresh" min="15" max="3600" required>
                                                    <div class="form-text">Cada cuánto sincroniza huellas nuevas desde MySQL.</div>
                                                </div>
                                            </div>

                                            <div class="row g-3 mb-3">
                                                <div class="col-md-6">
                                                    <label class="form-label small fw-bold text-secondary" for="scMinScore">Sensibilidad de huella (Score 25–100)</label>
                                                    <input type="number" class="form-control" id="scMinScore" min="25" max="100" required>
                                                    <div class="form-text">Recomendado: <code>50</code>. Mayor valor = más estricto.</div>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label small fw-bold text-secondary" for="scOfflineTimeout">Alerta de desconexión tras (seg)</label>
                                                    <input type="number" class="form-control" id="scOfflineTimeout" min="20" max="600" required>
                                                    <div class="form-text">Tiempo sin latido antes de mostrar la alerta crítica roja.</div>
                                                </div>
                                            </div>

                                            <div class="d-flex flex-column gap-2 p-3 bg-light border rounded-3 mb-3">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input ms-0 me-2" type="checkbox" role="switch" id="scEnableSound">
                                                    <label class="form-check-label fw-semibold" for="scEnableSound">Activar sonidos en la PC del biométrico</label>
                                                </div>
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input ms-0 me-2" type="checkbox" role="switch" id="scEnablePopup">
                                                    <label class="form-check-label fw-semibold" for="scEnablePopup">Mostrar avisos emergentes (Entrada / Salida) en la PC del biométrico</label>
                                                </div>
                                            </div>

                                            <div class="alert alert-info small mb-0">
                                                <i class="bi bi-info-circle-fill me-1"></i>
                                                Al guardar, <strong>SolaraEnrollApp</strong> descarga automáticamente los nuevos valores desde MySQL en menos de 30 segundos y reinicia su puerto HTTP si cambió.
                                            </div>
                                        </div>

                                        <div class="p-3 bg-light border-top d-flex justify-content-end gap-2 rounded-bottom">
                                            <button type="submit" class="btn btn-primary fw-semibold px-4" id="scBtnSaveBio">
                                                <i class="bi bi-save me-1"></i>Guardar configuración de red y biométrico
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>

                    <!-- TAB 2: Despliegue en PC del Biométrico -->
                    <div class="tab-pane fade" id="tabDespliegue" role="tabpanel">
                        <div class="sc-card">
                            <div class="sc-card-head">
                                <span class="fw-bold"><i class="bi bi-box-arrow-down me-2 text-success"></i>Paquete de Configuración para la PC del Biométrico</span>
                                <span class="small text-white-50">Listo para conectar a la red local</span>
                            </div>
                            <div class="p-3 p-md-4">
                                <p class="text-muted small mb-4">
                                    Cuando instales <code>SolaraEnrollApp.exe</code> en otra PC de la empresa (o cambies el puerto del puente para enrolamiento remoto), descarga estos dos archivos ya prellenados con tu configuración actual:
                                </p>

                                <div class="row g-3 mb-4">
                                    <div class="col-md-6">
                                        <div class="p-3 border rounded-3 h-100 d-flex flex-column justify-content-between bg-light">
                                            <div>
                                                <h6 class="fw-bold mb-1"><i class="bi bi-filetype-json text-primary me-1"></i>1. Archivo <code>config.json</code></h6>
                                                <p class="small text-muted mb-3">
                                                    Contiene la IP del servidor MySQL (<code><span id="scDeployMysqlHost"><?= e($settings['biometrico_mysql_lan_host']); ?></span>:<span id="scDeployMysqlPort"><?= (int)$settings['biometrico_mysql_port']; ?></span></code>), credenciales, puerto del puente (<code><span id="scDeployPort1"><?= (int)$settings['biometrico_bridge_port']; ?></span></code>) y llave API. Cópialo junto a <code>SolaraEnrollApp.exe</code>.
                                                </p>
                                            </div>
                                            <a href="ajax/configuraciones_api.php?download=config_json" class="btn btn-primary fw-semibold">
                                                <i class="bi bi-download me-1"></i>Descargar config.json
                                            </a>
                                        </div>
                                    </div>

                                    <div class="col-md-6">
                                        <div class="p-3 border rounded-3 h-100 d-flex flex-column justify-content-between bg-light">
                                            <div>
                                                <h6 class="fw-bold mb-1"><i class="bi bi-shield-lock text-warning me-1"></i>2. Script de Red y Firewall (<code>.bat</code>)</h6>
                                                <p class="small text-muted mb-3">
                                                    Habilita en Windows el permiso HTTP (<code>netsh urlacl</code>) y la regla de Firewall en el puerto <code><span id="scDeployPort2"><?= (int)$settings['biometrico_bridge_port']; ?></span></code> para permitir enrolar huellas desde cualquier PC de tu red.
                                                </p>
                                            </div>
                                            <a href="ajax/configuraciones_api.php?download=firewall_bat" class="btn btn-dark fw-semibold">
                                                <i class="bi bi-terminal me-1"></i>Descargar Configurar_Red_Biometrico.bat
                                            </a>
                                        </div>
                                    </div>
                                </div>

                                <div class="border rounded-3 p-3">
                                    <h6 class="fw-bold mb-3"><i class="bi bi-list-ol me-1"></i>Pasos en la PC donde conectarás el lector USB ZKTeco</h6>
                                    <div class="d-flex flex-column gap-2 small">
                                        <div class="d-flex align-items-start gap-2">
                                            <span class="sc-step-num">1</span>
                                            <div>Copia el archivo <code>config.json</code> descargado dentro de la carpeta de <code>SolaraEnrollApp.exe</code> (asegúrate de que MySQL en XAMPP acepte conexiones de tu usuario desde la red local).</div>
                                        </div>
                                        <div class="d-flex align-items-start gap-2">
                                            <span class="sc-step-num">2</span>
                                            <div>Haz clic derecho sobre <code>Configurar_Red_Biometrico.bat</code> → <strong>Ejecutar como administrador</strong> (solo se hace una vez o si cambias el puerto).</div>
                                        </div>
                                        <div class="d-flex align-items-start gap-2">
                                            <span class="sc-step-num">3</span>
                                            <div>Inicia <code>SolaraEnrollApp.exe</code>. En pocos segundos verás aquí arriba su estado en verde con su IP LAN detectada y podrás presionar <strong>"Usar esta IP"</strong> para enrolar huellas desde cualquier equipo.</div>
                                        </div>
                                    </div>
                                    <div class="alert alert-warning small mt-3 mb-0">
                                        <i class="bi bi-shield-exclamation me-1"></i>
                                        <strong>En el servidor XAMPP (ej. <code>192.168.1.32</code>):</strong> recuerda permitir el puerto TCP de MySQL (<code>3306</code>) en el Firewall del servidor y asegurarte de que tu usuario de MySQL tenga permiso para conectarse desde la red local (<code>'192.168.1.%'</code>).
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 3: Correo SMTP -->
                    <div class="tab-pane fade" id="tabSmtp" role="tabpanel">
                        <div class="row g-3">
                            <div class="col-lg-7">
                                <div class="sc-card">
                                    <div class="sc-card-head">
                                        <span class="fw-bold"><i class="bi bi-envelope-at me-2 text-primary"></i>Credenciales del Servidor SMTP</span>
                                        <span class="small text-white-50">Guardado en includes/config.local.php (fuera de Git)</span>
                                    </div>
                                    <form id="scFormSmtp" class="p-3 p-md-4">
                                        <div class="row g-3 mb-3">
                                            <div class="col-md-6">
                                                <label class="form-label small fw-bold text-secondary" for="scSmtpHost">Servidor SMTP</label>
                                                <input type="text" class="form-control" id="scSmtpHost" required placeholder="smtp.gmail.com">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label small fw-bold text-secondary" for="scSmtpPort">Puerto</label>
                                                <input type="number" class="form-control" id="scSmtpPort" min="1" max="65535" required>
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label small fw-bold text-secondary" for="scSmtpSec">Seguridad</label>
                                                <select class="form-select" id="scSmtpSec">
                                                    <option value="tls">TLS (587)</option>
                                                    <option value="ssl">SSL (465)</option>
                                                    <option value="">Ninguna</option>
                                                </select>
                                            </div>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label small fw-bold text-secondary" for="scSmtpUser">Usuario / Correo emisor</label>
                                            <input type="email" class="form-control" id="scSmtpUser" required placeholder="solarasystemai@gmail.com">
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label small fw-bold text-secondary" for="scSmtpPass">Contraseña / Contraseña de aplicación</label>
                                            <input type="password" class="form-control" id="scSmtpPass" autocomplete="new-password" placeholder="Dejar en blanco para conservar la contraseña actual">
                                            <div class="form-text" id="scSmtpPassHint"></div>
                                        </div>

                                        <div class="d-flex justify-content-end">
                                            <button type="submit" class="btn btn-primary fw-semibold px-4" id="scBtnSaveSmtp">
                                                <i class="bi bi-save me-1"></i>Guardar configuración SMTP
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            <div class="col-lg-5">
                                <div class="sc-card">
                                    <div class="sc-card-head">
                                        <span class="fw-bold"><i class="bi bi-send-check me-2 text-success"></i>Probar Envío de Correo</span>
                                    </div>
                                    <form id="scFormTestSmtp" class="p-3 p-md-4">
                                        <p class="small text-muted">
                                            Envía un correo de verificación usando las credenciales SMTP guardadas para confirmar que los avisos de reorden y minutas funcionen correctamente.
                                        </p>
                                        <div class="mb-3">
                                            <label class="form-label small fw-bold text-secondary" for="scTestEmail">Correo de destino</label>
                                            <input type="email" class="form-control" id="scTestEmail" required placeholder="tu.correo@solara-industries.com">
                                        </div>
                                        <button type="submit" class="btn btn-outline-success fw-semibold w-100" id="scBtnTestSmtp">
                                            <i class="bi bi-envelope-paper me-1"></i>Enviar correo de prueba
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js" integrity="sha384-WyOxWvTyr1QaMPfiPJSv76iReVthorl5uWlFtZPyK0IEB0hGzo9y5Bp9mYanr8Bu" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <?php include 'includes/alerts.php'; ?>
    <script>
        window.SOLARA_CONFIG_INIT = <?= json_encode($initialState, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
    </script>
    <script src="js/configuraciones.js?v=1"></script>
</body>

</html>
