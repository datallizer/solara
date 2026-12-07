/**
 * Módulo Configuraciones de Red, Biométrico y SMTP — Solara ERP
 */
(function (window, document) {
    'use strict';

    const API_URL = 'ajax/configuraciones_api.php';
    let currentData = null;

    function esc(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function showAlert(title, text, icon) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({ title: title, text: text, icon: icon || 'info', confirmButtonText: 'OK' });
        } else {
            alert(title + ': ' + text);
        }
    }

    function showToast(msg, icon) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: icon || 'success',
                title: msg,
                showConfirmButton: false,
                timer: 3200,
                timerProgressBar: true,
            });
        }
    }

    async function apiPost(payload) {
        const headers = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
        if (window.SOLARA_CSRF_TOKEN) headers['X-CSRF-Token'] = window.SOLARA_CSRF_TOKEN;

        const resp = await fetch(API_URL, {
            method: 'POST',
            headers: headers,
            body: JSON.stringify(payload),
        });
        const data = await resp.json();
        return { ok: resp.ok && data && data.ok, status: resp.status, data: data || {} };
    }

    function applyState(data, hydrateInputs) {
        currentData = data;
        const bio = data.biometrico || {};
        const live = data.live_status || {};
        const smtp = data.smtp || {};

        const syncEl = document.getElementById('scLastSync');
        if (syncEl && data.timestamp) syncEl.textContent = 'Sincronizado ' + data.timestamp;

        const serverIpEl = document.getElementById('scServerIpDisplay');
        if (serverIpEl && data.server_ip) serverIpEl.textContent = data.server_ip;

        // Estado en vivo del agente biométrico
        const badge = document.getElementById('scBioStatusBadge');
        const hostLine = document.getElementById('scBioHostLine');
        const detailLine = document.getElementById('scBioDetailLine');
        const quickActions = document.getElementById('scBioQuickActions');

        if (badge) {
            if (live.connected) {
                badge.className = 'badge text-bg-success';
                badge.textContent = 'Lector conectado';
            } else if (live.online) {
                badge.className = 'badge text-bg-warning text-dark';
                badge.textContent = 'USB desconectado';
            } else {
                badge.className = 'badge text-bg-danger';
                badge.textContent = 'Sin conexión';
            }
        }

        if (hostLine) {
            const pc = live.host || 'Sin equipo reportando';
            const ipTxt = live.lanIp ? ` (${live.lanIp})` : '';
            hostLine.textContent = pc + ipTxt;
        }

        if (detailLine) {
            const parts = [];
            if (live.port) {
                parts.push('Puerto ' + live.port + (live.lanListening ? ' (LAN activo)' : ' (solo local)'));
            }
            if (live.online) {
                parts.push(live.templates + ' huellas');
                parts.push('latido hace ' + live.segs + 's');
            } else if (live.updated_at) {
                parts.push('último latido: ' + live.updated_at);
            } else {
                parts.push(live.msg || 'Sin reportes');
            }
            detailLine.textContent = parts.join(' · ');
        }

        const btnUseDetected = document.getElementById('scBtnUseDetectedIp');
        if (btnUseDetected) {
            if (live.lanIp) {
                btnUseDetected.style.display = '';
                btnUseDetected.dataset.ip = live.lanIp;
                btnUseDetected.textContent = 'Usar ' + live.lanIp;
            } else {
                btnUseDetected.style.display = 'none';
            }
        }

        if (quickActions) {
            let qa = '';
            if (live.lanIp && bio.biometrico_bridge_host !== live.lanIp) {
                qa += `<button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" id="scQuickUseLanIp" data-ip="${esc(live.lanIp)}">
                    <i class="bi bi-magic me-1"></i>Usar IP ${esc(live.lanIp)}
                </button>`;
            }
            if (live.online && bio.biometrico_bridge_lan_enabled && !live.lanListening) {
                qa += `<span class="badge text-bg-warning text-dark">Ejecuta el .bat en ${esc(live.host || 'la PC del lector')} para abrir LAN</span>`;
            }
            quickActions.innerHTML = qa;
        }

        const bridgeDisplay = document.getElementById('scBridgeUrlDisplay');
        if (bridgeDisplay && bio.bridge_url) {
            bridgeDisplay.textContent = bio.bridge_url;
        }

        const deployHost = document.getElementById('scDeployMysqlHost');
        const deployMysqlPort = document.getElementById('scDeployMysqlPort');
        const deployP1 = document.getElementById('scDeployPort1');
        const deployP2 = document.getElementById('scDeployPort2');
        if (deployHost) deployHost.textContent = bio.biometrico_mysql_lan_host || data.server_ip || '127.0.0.1';
        if (deployMysqlPort) deployMysqlPort.textContent = bio.biometrico_mysql_port || 3306;
        if (deployP1) deployP1.textContent = bio.biometrico_bridge_port || 5005;
        if (deployP2) deployP2.textContent = bio.biometrico_bridge_port || 5005;

        if (hydrateInputs) {
            document.getElementById('scBridgeHost').value = bio.biometrico_bridge_host || '127.0.0.1';
            document.getElementById('scBridgePort').value = bio.biometrico_bridge_port || 5005;
            document.getElementById('scMysqlLanHost').value = bio.biometrico_mysql_lan_host || data.server_ip || '127.0.0.1';
            document.getElementById('scMysqlPort').value = bio.biometrico_mysql_port || 3306;
            document.getElementById('scBridgeApiKey').value = bio.biometrico_bridge_api_key || '';
            document.getElementById('scAllowedOrigins').value = bio.biometrico_allowed_origins || '';
            document.getElementById('scLanEnabled').checked = Boolean(Number(bio.biometrico_bridge_lan_enabled));
            document.getElementById('scCooldown').value = bio.biometrico_cooldown_segundos || 60;
            document.getElementById('scTemplateRefresh').value = bio.biometrico_template_refresh_segundos || 60;
            document.getElementById('scMinScore').value = bio.biometrico_min_match_score || 50;
            document.getElementById('scOfflineTimeout').value = bio.biometrico_offline_timeout_segundos || 60;
            document.getElementById('scEnableSound').checked = Boolean(Number(bio.biometrico_enable_sound));
            document.getElementById('scEnablePopup').checked = Boolean(Number(bio.biometrico_enable_popup));

            document.getElementById('scSmtpHost').value = smtp.host || 'smtp.gmail.com';
            document.getElementById('scSmtpPort').value = smtp.port || 587;
            document.getElementById('scSmtpSec').value = smtp.security ?? 'tls';
            document.getElementById('scSmtpUser').value = smtp.username || '';
            document.getElementById('scSmtpPass').value = '';

            const passHint = document.getElementById('scSmtpPassHint');
            if (passHint) {
                passHint.innerHTML = smtp.has_password
                    ? '<span class="text-success"><i class="bi bi-shield-check me-1"></i>Ya existe una contraseña guardada. Déjalo vacío si no deseas cambiarla.</span>'
                    : '<span class="text-warning"><i class="bi bi-exclamation-triangle me-1"></i>Aún no hay contraseña SMTP configurada.</span>';
            }
        }
    }

    async function refreshStatus(hydrate) {
        const btn = document.getElementById('scBtnRefresh');
        if (btn) btn.disabled = true;
        try {
            const resp = await fetch(API_URL, { headers: { 'Accept': 'application/json' }, cache: 'no-store' });
            const data = await resp.json();
            if (data && data.ok) {
                applyState(data, hydrate);
            }
        } catch (err) {
            showToast('No se pudo refrescar el estado.', 'error');
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    async function handleSaveBiometric(e) {
        e.preventDefault();
        const btn = document.getElementById('scBtnSaveBio');
        if (btn) btn.disabled = true;

        try {
            const res = await apiPost({
                action: 'save_biometric',
                biometrico_bridge_host: document.getElementById('scBridgeHost').value.trim(),
                biometrico_bridge_port: Number(document.getElementById('scBridgePort').value),
                biometrico_mysql_lan_host: document.getElementById('scMysqlLanHost').value.trim(),
                biometrico_mysql_port: Number(document.getElementById('scMysqlPort').value),
                biometrico_bridge_api_key: document.getElementById('scBridgeApiKey').value.trim(),
                biometrico_allowed_origins: document.getElementById('scAllowedOrigins').value.trim(),
                biometrico_bridge_lan_enabled: document.getElementById('scLanEnabled').checked ? 1 : 0,
                biometrico_cooldown_segundos: Number(document.getElementById('scCooldown').value),
                biometrico_template_refresh_segundos: Number(document.getElementById('scTemplateRefresh').value),
                biometrico_min_match_score: Number(document.getElementById('scMinScore').value),
                biometrico_offline_timeout_segundos: Number(document.getElementById('scOfflineTimeout').value),
                biometrico_enable_sound: document.getElementById('scEnableSound').checked ? 1 : 0,
                biometrico_enable_popup: document.getElementById('scEnablePopup').checked ? 1 : 0,
            });

            if (!res.ok) {
                showAlert('Error al guardar', res.data.error || 'Revisa los campos ingresados.', 'error');
                return;
            }

            if (res.data.biometrico) {
                window.SOLARA_BIO_URL = res.data.biometrico.bridge_url;
                window.SOLARA_BIO_KEY = res.data.biometrico.biometrico_bridge_api_key;
            }
            await refreshStatus(true);
            showAlert('Configuración guardada', res.data.message || 'Guardado correctamente.', 'success');
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    async function handleTestBridge() {
        const btn = document.getElementById('scBtnTestBridge');
        const out = document.getElementById('scBridgeTestResult');
        if (btn) btn.disabled = true;
        if (out) out.innerHTML = '<span class="text-secondary"><i class="bi bi-hourglass-split me-1"></i>Probando conexión...</span>';

        try {
            const res = await apiPost({
                action: 'test_bridge',
                host: document.getElementById('scBridgeHost').value.trim(),
                port: Number(document.getElementById('scBridgePort').value),
                api_key: document.getElementById('scBridgeApiKey').value.trim(),
            });

            if (res.ok) {
                const br = res.data.bridge || {};
                const dev = br.deviceConnected ? 'Lector USB conectado' : 'Agente activo (USB desconectado)';
                out.innerHTML = `<span class="text-success fw-semibold"><i class="bi bi-check-circle-fill me-1"></i>OK (${res.data.latency} ms) · ${esc(dev)}</span>`;
                showToast(res.data.message || 'Puente accesible', 'success');
            } else {
                out.innerHTML = `<span class="text-danger"><i class="bi bi-x-circle-fill me-1"></i>${esc(res.data.error || 'Sin respuesta')}</span>`;
            }
        } catch (err) {
            if (out) out.innerHTML = '<span class="text-danger">Error de red al probar el puente.</span>';
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    async function handleSaveSmtp(e) {
        e.preventDefault();
        const btn = document.getElementById('scBtnSaveSmtp');
        if (btn) btn.disabled = true;

        try {
            const res = await apiPost({
                action: 'save_smtp',
                host: document.getElementById('scSmtpHost').value.trim(),
                port: Number(document.getElementById('scSmtpPort').value),
                security: document.getElementById('scSmtpSec').value,
                username: document.getElementById('scSmtpUser').value.trim(),
                password: document.getElementById('scSmtpPass').value,
            });
            if (!res.ok) {
                showAlert('Error SMTP', res.data.error || 'No se pudo guardar.', 'error');
                return;
            }
            document.getElementById('scSmtpPass').value = '';
            await refreshStatus(true);
            showToast(res.data.message || 'SMTP guardado.', 'success');
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    async function handleTestSmtp(e) {
        e.preventDefault();
        const btn = document.getElementById('scBtnTestSmtp');
        if (btn) btn.disabled = true;
        try {
            const res = await apiPost({
                action: 'test_smtp',
                to: document.getElementById('scTestEmail').value.trim(),
            });
            if (res.ok) {
                showAlert('Correo enviado', res.data.message, 'success');
            } else {
                showAlert('Fallo al enviar prueba', res.data.error || 'Verifica las credenciales SMTP.', 'error');
            }
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    function generateRandomKey() {
        const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789-_';
        const arr = new Uint8Array(28);
        if (window.crypto && window.crypto.getRandomValues) {
            window.crypto.getRandomValues(arr);
        } else {
            for (let i = 0; i < arr.length; i++) arr[i] = Math.floor(Math.random() * 256);
        }
        let out = 'Solara-';
        for (let i = 0; i < arr.length; i++) out += chars[arr[i] % chars.length];
        return out;
    }

    function bindEvents() {
        document.getElementById('scFormBiometric')?.addEventListener('submit', handleSaveBiometric);
        document.getElementById('scFormSmtp')?.addEventListener('submit', handleSaveSmtp);
        document.getElementById('scFormTestSmtp')?.addEventListener('submit', handleTestSmtp);
        document.getElementById('scBtnTestBridge')?.addEventListener('click', handleTestBridge);
        document.getElementById('scBtnRefresh')?.addEventListener('click', () => refreshStatus(false));

        document.getElementById('scBtnUseLocal')?.addEventListener('click', () => {
            document.getElementById('scBridgeHost').value = '127.0.0.1';
        });

        document.getElementById('scBtnUseDetectedIp')?.addEventListener('click', (e) => {
            const ip = e.currentTarget.dataset.ip;
            if (ip) document.getElementById('scBridgeHost').value = ip;
        });

        document.addEventListener('click', (e) => {
            const qBtn = e.target.closest('#scQuickUseLanIp');
            if (qBtn && qBtn.dataset.ip) {
                document.getElementById('scBridgeHost').value = qBtn.dataset.ip;
                showToast('IP ' + qBtn.dataset.ip + ' cargada en el formulario. Presiona Guardar para aplicar.', 'info');
            }
        });

        document.getElementById('scBtnToggleKey')?.addEventListener('click', (e) => {
            const inp = document.getElementById('scBridgeApiKey');
            if (!inp) return;
            const isPwd = inp.type === 'password';
            inp.type = isPwd ? 'text' : 'password';
            e.currentTarget.innerHTML = isPwd ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
        });

        document.getElementById('scBtnGenKey')?.addEventListener('click', () => {
            const inp = document.getElementById('scBridgeApiKey');
            if (inp) {
                inp.value = generateRandomKey();
                inp.type = 'text';
                showToast('Nueva llave generada. Recuerda guardar para sincronizarla.', 'info');
            }
        });

        // Actualizar tarjeta de estado en vivo cada 15 segundos sin sobreescribir inputs
        setInterval(() => {
            if (document.visibilityState === 'visible') {
                refreshStatus(false);
            }
        }, 15000);
    }

    function init() {
        bindEvents();
        if (window.SOLARA_CONFIG_INIT) {
            applyState(window.SOLARA_CONFIG_INIT, true);
        } else {
            refreshStatus(true);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})(window, document);
