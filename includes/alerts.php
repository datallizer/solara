<?php
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/config_helper.php';

$solaraCsrf = csrf_token();
$solaraBioKey = '';
$solaraBioUrl = '';
// Solo exponer la configuración del puente biométrico a roles con permiso de gestionar usuarios (Admin / Gerencia)
if (in_array((int)($_SESSION['rol'] ?? 0), [1, 2], true)) {
    if (isset($con) && $con instanceof mysqli) {
        $dynBio       = solara_get_dynamic_settings($con);
        $solaraBioUrl = (string)$dynBio['bridge_url'];
        $solaraBioKey = (string)$dynBio['biometrico_bridge_api_key'];
    } else {
        $solaraBioCfg = solara_config('biometric');
        $solaraBioUrl = (string)($solaraBioCfg['bridge_url'] ?? 'http://127.0.0.1:5005');
        $solaraBioKey = (string)($solaraBioCfg['api_key'] ?? '');
    }
}
?>
<script>
    window.SOLARA_CSRF_TOKEN = <?= json_encode($solaraCsrf, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    <?php if ($solaraBioUrl !== ''): ?>
    window.SOLARA_BIO_URL = <?= json_encode($solaraBioUrl, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    <?php endif; ?>
    <?php if ($solaraBioKey !== ''): ?>
    window.SOLARA_BIO_KEY = <?= json_encode($solaraBioKey, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    <?php endif; ?>
</script>
<script src="js/security.js?v=1"></script>
<?php
$solaraAlertData = null;

if (!empty($_SESSION['alert']) && is_array($_SESSION['alert'])) {
    $solaraAlertData = $_SESSION['alert'];
    unset($_SESSION['alert']);
} elseif (!empty($_SESSION['message'])) {
    $solaraAlertData = [
        'title'   => 'NOTIFICACIÓN',
        'message' => (string)$_SESSION['message'],
        'icon'    => 'info'
    ];
    unset($_SESSION['message']);
}

if ($solaraAlertData !== null):
    $alertTitle   = json_encode($solaraAlertData['title'] ?? 'NOTIFICACIÓN', JSON_HEX_TAG | JSON_HEX_AMP);
    $alertMessage = !empty($solaraAlertData['message']) ? json_encode($solaraAlertData['message'], JSON_HEX_TAG | JSON_HEX_AMP) : null;
    $alertIcon    = json_encode(strtolower($solaraAlertData['icon'] ?? 'info'), JSON_HEX_TAG | JSON_HEX_AMP);
?>
    <script>
        (function () {
            function showSolaraAlert() {
                if (typeof Swal === 'undefined') return;
                Swal.fire({
                    title: <?= $alertTitle ?>,
                    <?php if ($alertMessage !== null): ?>
                    text: <?= $alertMessage ?>,
                    <?php endif; ?>
                    icon: <?= $alertIcon ?>,
                    confirmButtonText: 'OK'
                });
            }
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', showSolaraAlert);
            } else {
                showSolaraAlert();
            }
        })();
    </script>
<?php endif; ?>
