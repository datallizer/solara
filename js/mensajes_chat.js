/**
 * Solara Centro de Mensajería Interna
 * Envío AJAX sin recarga, selector inteligente por búsqueda/áreas,
 * vista de mensajes recientes y relevantes (no leídos primero, recibidos y enviados
 * con estado de lectura real) y respuesta en 1 clic.
 */
(function (window, document) {
    'use strict';

    const API_URL = 'ajax/mensajes_chat.php';
    const BADGE_POLL_MS = 30000;
    const MAX_LEN = 200;

    const QUICK_TEMPLATES = [
        'Favor de pasar a oficina cuando tengas oportunidad.',
        '¿Cuál es el estatus actual de tu actividad?',
        'Revisar plano / avance pendiente, por favor.',
        'Enterado, muchas gracias.',
    ];

    const state = {
        destinatarios: [],
        recibidos: [],
        enviados: [],
        resumen: { no_leidos: 0, recibidos_total: 0, enviados_total: 0, pendientes_enviados: 0 },
        selectedCodes: new Set(),
        recipientSearch: '',
        feedTab: 'relevantes', // relevantes | recibidos | enviados
        feedSearch: '',
        replyingTo: null, // { codigo, nombre }
        loading: false,
        sending: false,
        loadedFull: false,
    };

    let pollTimer = null;

    // -------------------------------------------------------------------------
    // Utilidades
    // -------------------------------------------------------------------------
    function esc(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function getInitials(name) {
        if (!name) return '?';
        const parts = name.trim().split(/\s+/);
        return ((parts[0] ? parts[0][0] : '') + (parts[1] ? parts[1][0] : '')).toUpperCase() || '?';
    }

    function formatDateLabel(fechaIso, hora) {
        if (!fechaIso) return hora || '';
        const hoy = new Date();
        const yyyy = hoy.getFullYear();
        const mm = String(hoy.getMonth() + 1).padStart(2, '0');
        const dd = String(hoy.getDate()).padStart(2, '0');
        const hoyStr = `${yyyy}-${mm}-${dd}`;

        const ayer = new Date(hoy.getTime() - 86400000);
        const ayerStr = `${ayer.getFullYear()}-${String(ayer.getMonth() + 1).padStart(2, '0')}-${String(ayer.getDate()).padStart(2, '0')}`;

        let prefix = fechaIso;
        if (fechaIso === hoyStr) prefix = 'Hoy';
        else if (fechaIso === ayerStr) prefix = 'Ayer';
        else {
            const p = fechaIso.split('-');
            if (p.length === 3) prefix = `${p[2]}/${p[1]}/${p[0]}`;
        }
        return hora ? `${prefix} · ${hora}` : prefix;
    }

    function showToast(msg, isError) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: isError ? 'error' : 'success',
                title: msg,
                showConfirmButton: false,
                timer: 2600,
                timerProgressBar: true,
            });
            return;
        }
        const box = document.getElementById('smInlineAlert');
        if (box) {
            box.textContent = msg;
            box.className = 'sm-inline-alert ' + (isError ? 'alert alert-danger' : 'alert alert-success');
            box.style.display = 'block';
            setTimeout(() => { box.style.display = 'none'; }, 3000);
        }
    }

    function renderAvatar(medio, nombre) {
        if (medio) {
            return `<img class="sm-avatar" src="${esc(medio)}" alt="" onerror="this.style.display='none';this.nextElementSibling.style.display='inline-flex';"><span class="sm-avatar-fallback" style="display:none;">${esc(getInitials(nombre))}</span>`;
        }
        return `<span class="sm-avatar-fallback">${esc(getInitials(nombre))}</span>`;
    }

    // -------------------------------------------------------------------------
    // Comunicación con el servidor
    // -------------------------------------------------------------------------
    async function fetchBadgeOnly() {
        try {
            const resp = await fetch(API_URL + '?summary=1', {
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                cache: 'no-store',
            });
            if (!resp.ok) return;
            const data = await resp.json();
            if (data && data.ok) {
                state.resumen.no_leidos = Number(data.no_leidos || 0);
                renderNavBadge();
            }
        } catch (err) {
            // silencioso
        }
    }

    async function fetchFullMessages(manual) {
        if (state.loading) return;
        state.loading = true;
        const icon = document.querySelector('#smRefreshBtn i');
        if (icon && manual) icon.classList.add('sn-spin');

        try {
            const resp = await fetch(API_URL, {
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                cache: 'no-store',
            });
            if (!resp.ok) return;
            const data = await resp.json();
            if (data && data.ok) {
                applyData(data);
            }
        } catch (err) {
            if (manual) showToast('No se pudieron cargar los mensajes.', true);
        } finally {
            state.loading = false;
            if (icon) icon.classList.remove('sn-spin');
        }
    }

    async function postMessageAction(payload) {
        const headers = {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
        };
        if (window.SOLARA_CSRF_TOKEN) {
            headers['X-CSRF-Token'] = window.SOLARA_CSRF_TOKEN;
        }
        const resp = await fetch(API_URL, {
            method: 'POST',
            headers: headers,
            body: JSON.stringify(payload),
        });
        const data = await resp.json();
        if (!resp.ok || !data || !data.ok) {
            throw new Error((data && data.error) || 'No se pudo completar la operación.');
        }
        applyData(data);
        return data;
    }

    function applyData(data) {
        if (Array.isArray(data.destinatarios)) state.destinatarios = data.destinatarios;
        if (Array.isArray(data.recibidos)) state.recibidos = data.recibidos;
        if (Array.isArray(data.enviados)) state.enviados = data.enviados;
        if (data.resumen) state.resumen = data.resumen;
        state.loadedFull = true;

        renderAll();
    }

    // -------------------------------------------------------------------------
    // Renderizado
    // -------------------------------------------------------------------------
    function renderNavBadge() {
        const badge = document.getElementById('smNavBadge');
        if (!badge) return;
        const n = Number(state.resumen.no_leidos || 0);
        if (n <= 0) {
            badge.style.display = 'none';
            badge.textContent = '0';
        } else {
            badge.style.display = '';
            badge.textContent = n > 99 ? '99+' : String(n);
        }
    }

    function renderTemplates() {
        const el = document.getElementById('smTemplates');
        if (!el || el.childElementCount > 0) return;
        el.innerHTML = QUICK_TEMPLATES.map((txt, idx) =>
            `<button type="button" class="sm-tpl-chip" data-sm-tpl="${idx}">${esc(txt.length > 34 ? txt.slice(0, 34) + '…' : txt)}</button>`
        ).join('');
    }

    function updateCharCounterAndButton() {
        const ta = document.getElementById('smMessageInput');
        const counter = document.getElementById('smCharCounter');
        const sendBtn = document.getElementById('smSendBtn');
        const selLabel = document.getElementById('smSelectedCount');

        const text = ta ? ta.value : '';
        const len = text.length;
        if (counter) {
            counter.textContent = `${len} / ${MAX_LEN}`;
            counter.classList.toggle('near', len >= 165 && len < MAX_LEN);
            counter.classList.toggle('full', len >= MAX_LEN);
        }

        const selCount = state.selectedCodes.size;
        if (selLabel) {
            selLabel.textContent = selCount === 0
                ? 'Ninguno seleccionado'
                : (selCount === 1 ? '1 destinatario' : `${selCount} destinatarios`);
        }

        if (sendBtn) {
            sendBtn.disabled = state.sending || text.trim().length === 0 || selCount === 0;
        }
    }

    function renderReplyBanner() {
        const banner = document.getElementById('smReplyBanner');
        if (!banner) return;
        if (!state.replyingTo) {
            banner.style.display = 'none';
            return;
        }
        banner.style.display = 'flex';
        banner.innerHTML = `
            <span><i class="bi bi-reply-fill me-1"></i>Respondiendo a <strong>${esc(state.replyingTo.nombre)}</strong></span>
            <button type="button" class="btn-close btn-sm" id="smClearReply" aria-label="Cancelar respuesta" style="font-size:0.65rem;"></button>
        `;
    }

    function renderRecipients() {
        const listEl = document.getElementById('smRecipientsList');
        if (!listEl) return;

        if (!state.loadedFull) {
            listEl.innerHTML = '<div class="sm-empty py-3">Cargando destinatarios...</div>';
            return;
        }

        const q = state.recipientSearch.trim().toLowerCase();
        const filtered = state.destinatarios.filter(u => {
            if (q === '') return true;
            return (u.nombreCompleto + ' ' + u.rolLabel + ' ' + u.ubicacion).toLowerCase().includes(q);
        });

        if (filtered.length === 0) {
            listEl.innerHTML = '<div class="sm-empty py-3">Sin coincidencias</div>';
            return;
        }

        listEl.innerHTML = filtered.map(u => {
            const isSel = state.selectedCodes.has(u.codigo);
            const ubicHtml = u.ubicacion ? ` · <span class="text-primary">${esc(u.ubicacion)}</span>` : '';
            return `
                <div class="sm-recipient-row ${isSel ? 'selected' : ''}" data-sm-toggle-user="${esc(u.codigo)}">
                    <input type="checkbox" class="form-check-input m-0 flex-shrink-0" ${isSel ? 'checked' : ''} tabindex="-1">
                    ${renderAvatar(u.medio, u.nombreCompleto)}
                    <div class="sm-rec-info">
                        <div class="sm-rec-name">${esc(u.nombreCompleto)}</div>
                        <div class="sm-rec-meta">${esc(u.rolLabel)}${ubicHtml}</div>
                    </div>
                </div>
            `;
        }).join('');

        updateCharCounterAndButton();
    }

    function getFeedMessages() {
        const q = state.feedSearch.trim().toLowerCase();
        let list = [];

        if (state.feedTab === 'recibidos') {
            list = state.recibidos.slice();
        } else if (state.feedTab === 'enviados') {
            list = state.enviados.slice();
        } else {
            // Relevantes: primero recibidos sin leer, luego mezcla reciente (recibidos + enviados) por fecha/id
            const unread = state.recibidos.filter(m => m.estatus === 1);
            const rest = state.recibidos.filter(m => m.estatus !== 1).concat(state.enviados);
            rest.sort((a, b) => {
                if (a.fecha !== b.fecha) return b.fecha.localeCompare(a.fecha);
                return b.id - a.id;
            });
            list = unread.concat(rest.slice(0, 25));
        }

        if (q !== '') {
            list = list.filter(m =>
                (m.mensaje + ' ' + m.personaNombre + ' ' + m.personaRol).toLowerCase().includes(q)
            );
        }
        return list;
    }

    function renderFeedHeader() {
        const r = state.resumen || {};
        document.querySelectorAll('[data-sm-tab]').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.smTab === state.feedTab);
        });

        const unreadEl = document.getElementById('smTabUnreadCount');
        if (unreadEl) {
            const n = Number(r.no_leidos || 0);
            unreadEl.textContent = n;
            unreadEl.style.display = n > 0 ? '' : 'none';
        }
        const recCnt = document.getElementById('smTabRecCount');
        if (recCnt) recCnt.textContent = Number(r.recibidos_total || 0);
        const envCnt = document.getElementById('smTabEnvCount');
        if (envCnt) envCnt.textContent = Number(r.enviados_total || 0);

        const markAllBtn = document.getElementById('smMarkAllReadBtn');
        if (markAllBtn) {
            markAllBtn.style.display = Number(r.no_leidos || 0) > 0 ? '' : 'none';
        }
    }

    function renderFeedList() {
        const listEl = document.getElementById('smFeedList');
        if (!listEl) return;

        if (!state.loadedFull) {
            listEl.innerHTML = '<div class="sm-empty"><i class="bi bi-arrow-repeat sn-spin fs-4 d-block mb-2"></i>Cargando mensajes recientes...</div>';
            return;
        }

        const list = getFeedMessages();
        if (list.length === 0) {
            const msg = state.feedSearch.trim()
                ? 'No hay mensajes que coincidan con tu búsqueda.'
                : (state.feedTab === 'enviados' ? 'Aún no has enviado mensajes.' : 'No tienes mensajes recientes.');
            listEl.innerHTML = `<div class="sm-empty"><i class="bi bi-chat-square-text fs-2 d-block mb-2 text-secondary"></i>${esc(msg)}</div>`;
            return;
        }

        listEl.innerHTML = list.map(m => {
            const isRec = m.direccion === 'recibido';
            const isUnread = isRec && m.estatus === 1;
            const cardCls = isRec
                ? (isUnread ? 'is-unread' : '')
                : (m.estatus === 1 ? 'is-sent-pending' : 'is-sent');

            const dirBadge = isRec
                ? (isUnread
                    ? '<span class="badge text-bg-primary">Nuevo recibido</span>'
                    : '<span class="badge text-bg-light border text-secondary">Recibido</span>')
                : '<span class="badge text-bg-success bg-opacity-10 text-success border border-success-subtle">Enviado</span>';

            let footLeft = '';
            let footRight = '';

            if (isRec) {
                footLeft = isUnread
                    ? '<span class="text-primary fw-semibold"><i class="bi bi-envelope-fill me-1"></i>Pendiente de lectura</span>'
                    : '<span class="text-muted"><i class="bi bi-envelope-open me-1"></i>Leído</span>';

                const markBtn = isUnread
                    ? `<button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" data-sm-mark-read="${m.id}">
                           <i class="bi bi-check2 me-1"></i>Marcar leído
                       </button>`
                    : '';
                const replyBtn = m.puedeResponder
                    ? `<button type="button" class="btn btn-sm btn-primary py-0 px-2" data-sm-reply-code="${esc(m.personaCodigo)}" data-sm-reply-name="${esc(m.personaNombre)}">
                           <i class="bi bi-reply-fill me-1"></i>Responder
                       </button>`
                    : '';
                footRight = `<div class="d-flex gap-1 flex-wrap">${markBtn}${replyBtn}</div>`;
            } else {
                footLeft = m.estatus === 0
                    ? '<span class="sm-status-read"><i class="bi bi-check2-all me-1"></i>Leído por destinatario</span>'
                    : '<span class="sm-status-pending"><i class="bi bi-clock me-1"></i>Aún sin leer</span>';

                const againBtn = `<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" data-sm-reply-code="${esc(m.personaCodigo)}" data-sm-reply-name="${esc(m.personaNombre)}" title="Escribir de nuevo a esta persona">
                    <i class="bi bi-send me-1"></i>Escribir
                </button>`;
                const retractBtn = m.puedeRetirar
                    ? `<button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" data-sm-retract="${m.id}" title="Retirar mensaje antes de que sea leído">
                           <i class="bi bi-trash3"></i>
                       </button>`
                    : '';
                footRight = `<div class="d-flex gap-1 flex-wrap">${againBtn}${retractBtn}</div>`;
            }

            return `
                <div class="sm-msg-card ${cardCls}">
                    <div class="sm-msg-head">
                        <div class="sm-msg-who">
                            ${renderAvatar(m.personaMedio, m.personaNombre)}
                            <div class="min-w-0">
                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                    <strong class="small text-dark">${isRec ? 'De: ' : 'Para: '}${esc(m.personaNombre)}</strong>
                                    ${dirBadge}
                                </div>
                                <div class="text-muted" style="font-size:0.71rem;">${esc(m.personaRol)}</div>
                            </div>
                        </div>
                        <span class="sm-msg-time"><i class="bi bi-clock me-1"></i>${esc(formatDateLabel(m.fecha, m.hora))}</span>
                    </div>
                    <p class="sm-msg-body">${esc(m.mensaje)}</p>
                    <div class="sm-msg-foot">
                        <div>${footLeft}</div>
                        <div>${footRight}</div>
                    </div>
                </div>
            `;
        }).join('');
    }

    function renderAll() {
        renderNavBadge();
        renderTemplates();
        renderReplyBanner();
        renderRecipients();
        renderFeedHeader();
        renderFeedList();
        updateCharCounterAndButton();
    }

    // -------------------------------------------------------------------------
    // Acciones del usuario
    // -------------------------------------------------------------------------
    async function handleSend() {
        const ta = document.getElementById('smMessageInput');
        if (!ta) return;
        const mensaje = ta.value.trim();
        const destinatarios = Array.from(state.selectedCodes);

        if (!mensaje || destinatarios.length === 0) return;

        state.sending = true;
        updateCharCounterAndButton();

        try {
            const data = await postMessageAction({
                action: 'enviar',
                mensaje: mensaje,
                destinatarios: destinatarios,
            });
            ta.value = '';
            state.replyingTo = null;
            renderReplyBanner();
            showToast(data.message || 'Mensaje enviado.', false);
        } catch (err) {
            showToast(err.message, true);
        } finally {
            state.sending = false;
            updateCharCounterAndButton();
        }
    }

    function selectGroup(groupKey) {
        if (groupKey === 'limpiar') {
            state.selectedCodes.clear();
            state.replyingTo = null;
        } else if (groupKey === 'todos') {
            state.destinatarios.forEach(u => state.selectedCodes.add(u.codigo));
        } else {
            const members = state.destinatarios.filter(u => u.grupo === groupKey);
            const allSelected = members.length > 0 && members.every(u => state.selectedCodes.has(u.codigo));
            members.forEach(u => {
                if (allSelected) state.selectedCodes.delete(u.codigo);
                else state.selectedCodes.add(u.codigo);
            });
        }
        renderReplyBanner();
        renderRecipients();
    }

    function startReplyTo(codigo, nombre) {
        state.selectedCodes.clear();
        state.selectedCodes.add(String(codigo));
        state.replyingTo = { codigo: String(codigo), nombre: nombre };
        renderReplyBanner();
        renderRecipients();

        const ta = document.getElementById('smMessageInput');
        if (ta) {
            ta.focus();
        }
    }

    // -------------------------------------------------------------------------
    // Eventos y Arranque
    // -------------------------------------------------------------------------
    function bindEvents() {
        const modal = document.getElementById('exampleModalMensaje');
        if (!modal) return;

        modal.addEventListener('show.bs.modal', () => {
            renderTemplates();
            fetchFullMessages(false);
        });

        modal.addEventListener('click', async (e) => {
            // Toggle usuario destinatario
            const userRow = e.target.closest('[data-sm-toggle-user]');
            if (userRow) {
                const code = userRow.dataset.smToggleUser;
                if (state.selectedCodes.has(code)) state.selectedCodes.delete(code);
                else state.selectedCodes.add(code);
                state.replyingTo = null;
                renderReplyBanner();
                renderRecipients();
                return;
            }

            // Grupos rápidos
            const grpBtn = e.target.closest('[data-sm-group]');
            if (grpBtn) {
                selectGroup(grpBtn.dataset.smGroup);
                return;
            }

            // Plantillas rápidas
            const tplBtn = e.target.closest('[data-sm-tpl]');
            if (tplBtn) {
                const idx = Number(tplBtn.dataset.smTpl);
                const ta = document.getElementById('smMessageInput');
                if (ta && QUICK_TEMPLATES[idx]) {
                    ta.value = QUICK_TEMPLATES[idx].slice(0, MAX_LEN);
                    ta.focus();
                    updateCharCounterAndButton();
                }
                return;
            }

            // Cancelar banner de respuesta
            if (e.target.closest('#smClearReply')) {
                state.replyingTo = null;
                renderReplyBanner();
                return;
            }

            // Cambiar pestaña de historial
            const tabBtn = e.target.closest('[data-sm-tab]');
            if (tabBtn) {
                state.feedTab = tabBtn.dataset.smTab;
                renderFeedHeader();
                renderFeedList();
                return;
            }

            // Responder / Escribir de nuevo
            const replyBtn = e.target.closest('[data-sm-reply-code]');
            if (replyBtn) {
                startReplyTo(replyBtn.dataset.smReplyCode, replyBtn.dataset.smReplyName);
                return;
            }

            // Marcar 1 mensaje como leído
            const markBtn = e.target.closest('[data-sm-mark-read]');
            if (markBtn) {
                markBtn.disabled = true;
                try {
                    const data = await postMessageAction({ action: 'marcar_leido', id: Number(markBtn.dataset.smMarkRead) });
                    showToast(data.message || 'Marcado como leído.', false);
                } catch (err) {
                    showToast(err.message, true);
                }
                return;
            }

            // Marcar todos los recibidos como leídos
            if (e.target.closest('#smMarkAllReadBtn')) {
                try {
                    const data = await postMessageAction({ action: 'marcar_todos_leidos' });
                    showToast(data.message || 'Mensajes marcados como leídos.', false);
                } catch (err) {
                    showToast(err.message, true);
                }
                return;
            }

            // Retirar mensaje enviado aún no leído
            const retractBtn = e.target.closest('[data-sm-retract]');
            if (retractBtn) {
                const msgId = Number(retractBtn.dataset.smRetract);
                let okConfirm = true;
                if (typeof Swal !== 'undefined') {
                    const conf = await Swal.fire({
                        title: '¿Retirar mensaje?',
                        text: 'El destinatario aún no lo ha leído y se eliminará de su bandeja.',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#dc2626',
                        confirmButtonText: 'Sí, retirar',
                        cancelButtonText: 'Cancelar',
                    });
                    okConfirm = conf.isConfirmed;
                } else {
                    okConfirm = window.confirm('¿Retirar este mensaje antes de que sea leído?');
                }
                if (!okConfirm) return;

                try {
                    const data = await postMessageAction({ action: 'retirar_enviado', id: msgId });
                    showToast(data.message || 'Mensaje retirado.', false);
                } catch (err) {
                    showToast(err.message, true);
                }
                return;
            }

            // Refrescar manual
            if (e.target.closest('#smRefreshBtn')) {
                fetchFullMessages(true);
                return;
            }
        });

        const ta = document.getElementById('smMessageInput');
        if (ta) {
            ta.addEventListener('input', updateCharCounterAndButton);
            ta.addEventListener('keydown', (e) => {
                if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
                    e.preventDefault();
                    handleSend();
                }
            });
        }

        const sendBtn = document.getElementById('smSendBtn');
        if (sendBtn) {
            sendBtn.addEventListener('click', handleSend);
        }

        const recSearch = document.getElementById('smRecipientSearch');
        if (recSearch) {
            recSearch.addEventListener('input', () => {
                state.recipientSearch = recSearch.value;
                renderRecipients();
            });
        }

        const feedSearch = document.getElementById('smFeedSearch');
        if (feedSearch) {
            feedSearch.addEventListener('input', () => {
                state.feedSearch = feedSearch.value;
                renderFeedList();
            });
        }
    }

    function startPolling() {
        if (pollTimer) clearInterval(pollTimer);
        pollTimer = setInterval(() => {
            if (document.visibilityState === 'hidden') return;
            const modal = document.getElementById('exampleModalMensaje');
            if (modal && modal.classList.contains('show')) {
                fetchFullMessages(false);
            } else {
                fetchBadgeOnly();
            }
        }, BADGE_POLL_MS);
    }

    function init() {
        if (!document.getElementById('exampleModalMensaje')) return;
        bindEvents();
        fetchBadgeOnly();
        startPolling();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})(window, document);
