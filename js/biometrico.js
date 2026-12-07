/**
 * Integración web con el agente local Solara Biométrico (http://127.0.0.1:5005)
 * Permite capturar huellas en 3 pasos con confirmación visual (aceptar o repetir) en cada captura.
 */
(function (window) {
    function getBridgeUrl() {
        const raw = (window.SOLARA_BIO_URL && typeof window.SOLARA_BIO_URL === 'string')
            ? window.SOLARA_BIO_URL
            : 'http://127.0.0.1:5005';
        return raw.replace(/\/+$/, '');
    }

    let pollTimer = null;
    let currentMode = null; // 'existing' | 'new'
    let currentUserId = null;
    let currentUserName = '';
    let onCompletedCallback = null;
    let isSaving = false;
    let isActionBusy = false;
    let modalInstance = null;
    let buttonsBound = false;

    function getEl(id) {
        return document.getElementById(id);
    }

    async function fetchBridge(path, options = {}) {
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 4000);
        try {
            const extraHeaders = {
                'Content-Type': 'application/json',
                ...(options.headers || {})
            };
            if (window.SOLARA_BIO_KEY) {
                extraHeaders['X-Solara-Key'] = window.SOLARA_BIO_KEY;
            }
            const resp = await fetch(`${getBridgeUrl()}${path}`, {
                ...options,
                signal: controller.signal,
                headers: extraHeaders
            });
            return await resp.json();
        } finally {
            clearTimeout(timeout);
        }
    }

    async function reloadAgentTemplates() {
        try {
            await fetchBridge('/api/reload', { method: 'POST' });
        } catch (_) { }
    }

    async function cancelEnrollment() {
        stopPolling();
        setConfirmVisible(false);
        try {
            await fetchBridge('/api/enroll/cancel', { method: 'POST' });
        } catch (_) { }
    }

    function stopPolling() {
        if (pollTimer) {
            clearInterval(pollTimer);
            pollTimer = null;
        }
    }

    function setAlert(type, text) {
        const box = getEl('bioStatusAlert');
        if (!box) return;
        box.className = `alert alert-${type} mb-3`;
        box.textContent = text;
    }

    function setConfirmVisible(visible, pendingStep, totalSteps) {
        const panel = getEl('bioConfirmActions');
        const btnAccept = getEl('bioBtnAcceptStep');
        const btnRetry = getEl('bioBtnRetryStep');
        if (!panel) return;

        if (visible) {
            panel.classList.remove('d-none');
            if (btnAccept) {
                btnAccept.disabled = isActionBusy;
                if (pendingStep >= totalSteps) {
                    btnAccept.innerHTML = '<i class="bi bi-check-lg me-1"></i>Aceptar y guardar huella';
                } else {
                    btnAccept.innerHTML = `<i class="bi bi-check-lg me-1"></i>Sí, aceptar (${pendingStep}/${totalSteps})`;
                }
            }
            if (btnRetry) {
                btnRetry.disabled = isActionBusy;
            }
        } else {
            panel.classList.add('d-none');
        }
    }

    function updateProgress(step, total) {
        const bar = getEl('bioProgressBar');
        const label = getEl('bioStepText');
        const pct = Math.round((step / total) * 100);
        if (bar) {
            bar.style.width = `${pct}%`;
            bar.setAttribute('aria-valuenow', String(pct));
            bar.textContent = `${step} / ${total}`;
            bar.className = step >= total
                ? 'progress-bar bg-success'
                : 'progress-bar progress-bar-striped progress-bar-animated bg-primary';
        }
        if (label) {
            label.textContent = `Capturas confirmadas: ${step} de ${total}`;
        }
    }

    function updatePreview(imageBase64) {
        const img = getEl('bioPreviewImg');
        const placeholder = getEl('bioPreviewPlaceholder');
        if (!img || !placeholder) return;

        if (imageBase64) {
            img.src = `data:image/bmp;base64,${imageBase64}`;
            img.classList.remove('d-none');
            placeholder.classList.add('d-none');
        } else {
            img.src = '';
            img.classList.add('d-none');
            placeholder.classList.remove('d-none');
        }
    }

    async function handleEnrollmentState(enr) {
        if (!enr) return;

        const step = enr.step || 0;
        const total = enr.totalSteps || 3;
        updateProgress(step, total);

        if (enr.imageBase64) {
            updatePreview(enr.imageBase64);
        } else if (enr.status === 'waiting') {
            updatePreview(null);
        }

        if (!enr.deviceConnected) {
            setConfirmVisible(false);
            setAlert('danger', 'Lector ZKTeco desconectado. Conecta el lector USB para continuar.');
            return;
        }

        if (enr.status === 'confirm' && enr.awaitingConfirmation) {
            setAlert('primary', enr.message || `Captura ${enr.pendingStep || (step + 1)} de ${total} lista. Confirma si se ve clara.`);
            setConfirmVisible(true, enr.pendingStep || (step + 1), total);
            return;
        }

        setConfirmVisible(false);

        if (enr.status === 'warning') {
            setAlert('warning', enr.message || 'Coloca nuevamente el mismo dedo.');
        } else if (enr.status === 'error') {
            setAlert('danger', enr.message || 'Error en el lector biométrico.');
        } else if (enr.status === 'progress' || enr.status === 'waiting') {
            setAlert('info', enr.message || 'Coloca el dedo en el lector biométrico...');
        } else if (enr.status === 'completed' && enr.completed && enr.templateBase64) {
            stopPolling();
            isSaving = true;
            setAlert('success', '¡Las 3 capturas fueron confirmadas! Guardando en el sistema...');

            if (currentMode === 'existing') {
                await saveToServer(currentUserId, enr.templateBase64, enr.imageBase64 || '');
            } else if (currentMode === 'new') {
                if (typeof onCompletedCallback === 'function') {
                    onCompletedCallback({
                        templateBase64: enr.templateBase64,
                        imageBase64: enr.imageBase64 || ''
                    });
                }
                isSaving = false;
                if (modalInstance) modalInstance.hide();
            }
        }
    }

    async function pollEnrollmentStatus() {
        if (isSaving || isActionBusy) return;

        try {
            const data = await fetchBridge('/api/enroll/status', { method: 'GET' });
            if (!data || !data.ok || !data.enrollment) return;
            await handleEnrollmentState(data.enrollment);
        } catch (_) {
            setConfirmVisible(false);
            setAlert('danger', 'Se perdió la conexión con el servicio local Solara Biométrico (127.0.0.1:5005).');
        }
    }

    async function acceptCurrentStep() {
        if (isActionBusy || isSaving) return;
        isActionBusy = true;
        const btnAccept = getEl('bioBtnAcceptStep');
        const btnRetry = getEl('bioBtnRetryStep');
        if (btnAccept) btnAccept.disabled = true;
        if (btnRetry) btnRetry.disabled = true;

        try {
            const data = await fetchBridge('/api/enroll/confirm', { method: 'POST' });
            if (data && data.ok && data.enrollment) {
                isActionBusy = false;
                await handleEnrollmentState(data.enrollment);
            } else {
                setAlert('danger', 'No se pudo confirmar la captura. Intenta de nuevo.');
            }
        } catch (err) {
            setAlert('danger', 'Error de comunicación con el lector: ' + err.message);
        } finally {
            isActionBusy = false;
        }
    }

    async function retryCurrentStep() {
        if (isActionBusy || isSaving) return;
        isActionBusy = true;
        setConfirmVisible(false);
        updatePreview(null);

        try {
            const data = await fetchBridge('/api/enroll/retry', { method: 'POST' });
            if (data && data.ok && data.enrollment) {
                isActionBusy = false;
                await handleEnrollmentState(data.enrollment);
            } else {
                setAlert('warning', 'Coloca nuevamente el dedo en el lector...');
            }
        } catch (err) {
            setAlert('danger', 'Error al reiniciar la captura: ' + err.message);
        } finally {
            isActionBusy = false;
        }
    }

    async function saveToServer(userId, templateBase64, imageBase64) {
        try {
            const resp = await fetch('ajax/api_huella.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'save',
                    user_id: userId,
                    templateBase64,
                    imageBase64
                })
            });
            const result = await resp.json();

            if (result && result.ok) {
                await reloadAgentTemplates();
                if (modalInstance) modalInstance.hide();

                if (window.Swal) {
                    await Swal.fire({
                        title: 'Huella registrada',
                        text: `La huella de ${currentUserName} se guardó y ya está activa para checar asistencia.`,
                        icon: 'success',
                        confirmButtonText: 'OK'
                    });
                } else {
                    alert(`Huella de ${currentUserName} guardada correctamente.`);
                }

                if (typeof onCompletedCallback === 'function') {
                    onCompletedCallback({ templateBase64, imageBase64 });
                } else {
                    window.location.reload();
                }
            } else {
                setAlert('danger', (result && result.error) || 'Error al guardar la huella en el servidor.');
            }
        } catch (err) {
            setAlert('danger', `Error de red al guardar en el servidor: ${err.message}`);
        } finally {
            isSaving = false;
        }
    }

    function bindModalButtonsOnce() {
        if (buttonsBound) return;
        buttonsBound = true;
        getEl('bioBtnAcceptStep')?.addEventListener('click', acceptCurrentStep);
        getEl('bioBtnRetryStep')?.addEventListener('click', retryCurrentStep);
    }

    async function startModalFlow(mode, userId, userName, callback) {
        const modalEl = getEl('modalHuellaBiometrica');
        if (!modalEl) {
            alert('No se encontró el modal biométrico en esta página.');
            return;
        }

        bindModalButtonsOnce();

        currentMode = mode;
        currentUserId = userId;
        currentUserName = userName || 'Usuario';
        onCompletedCallback = callback || null;
        isSaving = false;
        isActionBusy = false;

        const titleEl = getEl('bioModalUserName');
        if (titleEl) titleEl.textContent = currentUserName;

        updateProgress(0, 3);
        updatePreview(null);
        setConfirmVisible(false);
        setAlert('secondary', 'Conectando con el lector biométrico ZKTeco...');

        if (!modalInstance) {
            modalInstance = new bootstrap.Modal(modalEl);
            modalEl.addEventListener('hidden.bs.modal', () => {
                if (!isSaving) {
                    cancelEnrollment();
                }
            });
        }
        modalInstance.show();

        try {
            const status = await fetchBridge('/api/status', { method: 'GET' });
            if (!status || !status.ok) {
                setAlert('danger', 'El servicio local Solara Biométrico no respondió correctamente.');
                return;
            }
            if (!status.deviceConnected) {
                setAlert('danger', status.deviceMessage || 'No se detectó el lector ZKTeco conectado por USB.');
                return;
            }

            const startRes = await fetchBridge('/api/enroll/start', {
                method: 'POST',
                body: JSON.stringify({ userName: currentUserName })
            });

            if (startRes && startRes.ok && startRes.enrollment) {
                setAlert('info', startRes.enrollment.message || 'Coloca el dedo en el lector (captura 1 de 3)...');
                stopPolling();
                pollTimer = setInterval(pollEnrollmentStatus, 350);
            } else {
                setAlert('danger', 'No se pudo iniciar el modo de captura en el lector.');
            }
        } catch (_) {
            setAlert(
                'danger',
                'No se pudo conectar con "Solara Biométrico" en esta computadora (puerto 5005). Verifica que la aplicación esté ejecutándose en la bandeja del sistema.'
            );
        }
    }

    async function deleteFingerprint(userId, userName, callback) {
        let confirmed = false;
        if (window.Swal) {
            const res = await Swal.fire({
                title: '¿Eliminar huella?',
                text: `Se eliminará la huella registrada de ${userName}.`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Sí, eliminar',
                cancelButtonText: 'Cancelar'
            });
            confirmed = res.isConfirmed;
        } else {
            confirmed = confirm(`¿Eliminar la huella registrada de ${userName}?`);
        }

        if (!confirmed) return;

        try {
            const resp = await fetch('ajax/api_huella.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'delete', user_id: userId })
            });
            const data = await resp.json();
            if (data && data.ok) {
                await reloadAgentTemplates();
                if (window.Swal) {
                    await Swal.fire('Eliminada', 'La huella fue eliminada correctamente.', 'success');
                }
                if (typeof callback === 'function') callback();
                else window.location.reload();
            } else {
                alert((data && data.error) || 'No se pudo eliminar la huella.');
            }
        } catch (err) {
            alert('Error de conexión: ' + err.message);
        }
    }

    window.SolaraBiometrico = {
        enrollExistingUser: (userId, userName, cb) => startModalFlow('existing', userId, userName, cb),
        enrollNewUser: (userName, cb) => startModalFlow('new', null, userName, cb),
        deleteFingerprint,
        reloadAgentTemplates,
        cancelEnrollment
    };
})(window);
