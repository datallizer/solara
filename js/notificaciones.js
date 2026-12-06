/**
 * Solara Centro de Notificaciones Inteligente
 * Carga asíncrona, auto-refresco cada 45s, filtros por categoría/prioridad,
 * acciones rápidas en 1 clic y control de notificaciones vistas por sesión.
 */
(function (window, document) {
    'use strict';

    const API_URL = 'ajax/notificaciones.php';
    const REFRESH_MS = 45000;
    const DISMISSED_KEY = 'solara_notif_dismissed_v1';

    const CAT_LABELS = {
        proyectos:  'Proyectos',
        taller:     'Taller',
        compras:    'Compras',
        inventario: 'Inventario',
        rrhh:       'RRHH',
    };

    const state = {
        items: [],
        contadores: { total: 0, criticas: 0, altas: 0, normales: 0, categorias: {} },
        timestamp: '',
        tab: 'todas', // todas | criticas | proyectos | taller | compras | inventario | rrhh
        search: '',
        showHidden: false,
        dismissed: new Set(),
        loading: false,
        loadedOnce: false,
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

    function loadDismissed() {
        try {
            const raw = sessionStorage.getItem(DISMISSED_KEY);
            if (!raw) return;
            const arr = JSON.parse(raw);
            if (Array.isArray(arr)) {
                state.dismissed = new Set(arr);
            }
        } catch (e) {
            state.dismissed = new Set();
        }
    }

    function saveDismissed() {
        try {
            sessionStorage.setItem(DISMISSED_KEY, JSON.stringify(Array.from(state.dismissed)));
        } catch (e) {
            // ignorar cuota llena
        }
    }

    function showFeedback(msg, isError) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: isError ? 'error' : 'success',
                title: msg,
                showConfirmButton: false,
                timer: 2800,
                timerProgressBar: true,
            });
            return;
        }
        const fb = document.getElementById('snInlineFeedback');
        if (fb) {
            fb.textContent = msg;
            fb.style.display = 'block';
            fb.style.background = isError ? '#fef2f2' : '#ecfdf5';
            fb.style.color = isError ? '#991b1b' : '#065f46';
            setTimeout(() => { fb.style.display = 'none'; }, 3200);
        }
    }

    // -------------------------------------------------------------------------
    // Carga de notificaciones desde el servidor
    // -------------------------------------------------------------------------
    async function fetchNotifications(manual) {
        if (state.loading) return;
        state.loading = true;

        const refreshIcon = document.querySelector('#snRefreshBtn i');
        if (refreshIcon && manual) refreshIcon.classList.add('sn-spin');

        try {
            const resp = await fetch(API_URL, {
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                cache: 'no-store',
            });
            if (!resp.ok) return;
            const data = await resp.json();
            if (!data || !data.ok) return;

            state.items = Array.isArray(data.notificaciones) ? data.notificaciones : [];
            state.contadores = data.contadores || state.contadores;
            state.timestamp = data.timestamp || '';
            state.loadedOnce = true;

            // Limpiar IDs ocultos que ya no existen en el servidor
            const currentIds = new Set(state.items.map(i => i.id));
            let changed = false;
            state.dismissed.forEach(id => {
                if (!currentIds.has(id)) {
                    state.dismissed.delete(id);
                    changed = true;
                }
            });
            if (changed) saveDismissed();

            renderAll();
        } catch (err) {
            // Silencioso en polling en segundo plano
        } finally {
            state.loading = false;
            if (refreshIcon) refreshIcon.classList.remove('sn-spin');
        }
    }

    // -------------------------------------------------------------------------
    // Acción rápida en 1 clic desde una notificación
    // -------------------------------------------------------------------------
    async function runQuickAction(btn, item) {
        if (!item || !item.accionRapida) return;
        btn.disabled = true;
        const origHtml = btn.innerHTML;
        btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Guardando...';

        try {
            const headers = {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
            };
            if (window.SOLARA_CSRF_TOKEN) {
                headers['X-CSRF-Token'] = window.SOLARA_CSRF_TOKEN;
            }
            const resp = await fetch(item.accionRapida.endpoint, {
                method: 'POST',
                headers: headers,
                body: JSON.stringify(item.accionRapida.payload),
            });
            const data = await resp.json();
            if (!resp.ok || !data || !data.ok) {
                showFeedback((data && data.error) || 'No se pudo actualizar.', true);
                btn.disabled = false;
                btn.innerHTML = origHtml;
                return;
            }

            showFeedback(data.message || 'Actualizado correctamente.', false);
            await fetchNotifications(false);

            // Notificar a dashboard.php si está abierto para que se refresque al instante
            window.dispatchEvent(new CustomEvent('solara:project-updated', { detail: data }));
        } catch (err) {
            showFeedback('Error de red al aplicar la acción.', true);
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    }

    // -------------------------------------------------------------------------
    // Filtrado y Renderizado
    // -------------------------------------------------------------------------
    function getActiveItems() {
        return state.items.filter(it => it.noDescartable || state.showHidden || !state.dismissed.has(it.id));
    }

    function getUnreadItems() {
        return state.items.filter(it => it.noDescartable || !state.dismissed.has(it.id));
    }

    function getFilteredItems() {
        const q = state.search.trim().toLowerCase();
        return getActiveItems().filter(it => {
            if (state.tab === 'criticas' && it.prioridad !== 'critica') return false;
            if (state.tab !== 'todas' && state.tab !== 'criticas' && it.categoria !== state.tab) return false;

            if (q !== '') {
                const hay = (it.titulo + ' ' + it.mensaje + ' ' + it.etiqueta).toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });
    }

    function renderBadge() {
        const badge = document.getElementById('snBellBadge');
        const bellBtn = document.getElementById('snBellBtn');
        if (!badge) return;

        const unread = getUnreadItems();
        const unreadCount = unread.length;
        const unreadCrit = unread.filter(i => i.prioridad === 'critica').length;
        const hasEmergencia = unread.some(i => Boolean(i.emergencia));

        if (bellBtn) {
            bellBtn.classList.toggle('sn-bell-emergencia', hasEmergencia);
            bellBtn.title = hasEmergencia
                ? 'ALERTA CRÍTICA: Sensor biométrico desconectado o sin registro de asistencia'
                : 'Centro de notificaciones';
        }

        if (unreadCount === 0) {
            badge.style.display = 'none';
            badge.textContent = '0';
            badge.classList.remove('sn-badge-pulse', 'sn-badge-normal');
            return;
        }

        badge.style.display = '';
        badge.textContent = unreadCount > 99 ? '99+' : String(unreadCount);
        badge.classList.toggle('sn-badge-normal', unreadCrit === 0);
        badge.classList.toggle('sn-badge-pulse', unreadCrit > 0);
    }

    function renderHeaderAndControls() {
        const sub = document.getElementById('snHeaderSub');
        const unread = getUnreadItems();
        const unreadCrit = unread.filter(i => i.prioridad === 'critica').length;
        if (sub) {
            sub.textContent = state.loadedOnce
                ? (`${unread.length} pendientes${unreadCrit > 0 ? ' · ' + unreadCrit + ' críticas' : ''}${state.timestamp ? ' · ' + state.timestamp : ''}`)
                : 'Cargando...';
        }

        const searchWrap = document.getElementById('snSearchWrap');
        if (searchWrap) {
            searchWrap.style.display = state.items.length > 5 ? '' : 'none';
        }

        const tabsEl = document.getElementById('snTabs');
        if (!tabsEl) return;

        const pool = getActiveItems();
        const counts = { todas: pool.length, criticas: 0 };
        pool.forEach(it => {
            if (it.prioridad === 'critica') counts.criticas++;
            counts[it.categoria] = (counts[it.categoria] || 0) + 1;
        });

        // Si la pestaña actual se quedó sin elementos, regresar a 'todas'
        if (state.tab !== 'todas' && !counts[state.tab]) {
            state.tab = 'todas';
        }

        const tabs = [
            { key: 'todas', label: 'Todas', cnt: counts.todas, cls: '' },
        ];
        if (counts.criticas > 0) {
            tabs.push({ key: 'criticas', label: 'Críticas', cnt: counts.criticas, cls: 'sn-tab-crit' });
        }
        Object.keys(CAT_LABELS).forEach(catKey => {
            if (counts[catKey] > 0) {
                tabs.push({ key: catKey, label: CAT_LABELS[catKey], cnt: counts[catKey], cls: '' });
            }
        });

        tabsEl.innerHTML = tabs.map(t => `
            <button type="button" class="sn-tab ${t.cls} ${state.tab === t.key ? 'active' : ''}" data-sn-tab="${t.key}">
                ${esc(t.label)} <span class="sn-tab-cnt">${t.cnt}</span>
            </button>
        `).join('');

        // Botón mostrar/ocultar vistas
        const hiddenCount = state.dismissed.size;
        const hiddenToggle = document.getElementById('snToggleHiddenBtn');
        if (hiddenToggle) {
            if (hiddenCount > 0) {
                hiddenToggle.style.display = '';
                hiddenToggle.textContent = state.showHidden
                    ? 'Ocultar vistas'
                    : `Ver ocultas (${hiddenCount})`;
            } else {
                hiddenToggle.style.display = 'none';
                state.showHidden = false;
            }
        }

        const markAllBtn = document.getElementById('snMarkAllBtn');
        if (markAllBtn) {
            markAllBtn.style.display = unread.length > 0 ? '' : 'none';
        }
    }

    function renderList() {
        const listEl = document.getElementById('snList');
        if (!listEl) return;

        if (!state.loadedOnce) {
            listEl.innerHTML = '<div class="sn-empty"><i class="bi bi-arrow-repeat sn-spin fs-4 d-block mb-2"></i>Cargando notificaciones...</div>';
            return;
        }

        const filtered = getFilteredItems();
        if (filtered.length === 0) {
            const hasHidden = state.dismissed.size > 0 && !state.showHidden;
            listEl.innerHTML = `
                <div class="sn-empty">
                    <i class="bi bi-check2-circle fs-2 text-success d-block mb-2"></i>
                    <strong>${hasHidden ? 'Todo revisado por ahora' : 'Sin notificaciones pendientes'}</strong>
                    <div class="small mt-1">${hasHidden ? 'Puedes consultar las notificaciones ocultas abajo.' : 'No hay alertas activas para tu rol en este momento.'}</div>
                </div>
            `;
            return;
        }

        listEl.innerHTML = filtered.map(it => {
            const isHidden = !it.noDescartable && state.dismissed.has(it.id);
            const isEmergencia = Boolean(it.emergencia);
            const color = esc(it.badgeColor || 'primary');
            const icon = esc(it.icono || 'bi-bell-fill');

            const mediaHtml = it.avatar
                ? `<img class="sn-avatar-img" src="${esc(it.avatar)}" alt="" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
                   <div class="sn-avatar-icon c-${color}" style="display:none;"><i class="bi ${icon}"></i></div>`
                : `<div class="sn-avatar-icon c-${color}"><i class="bi ${icon}"></i></div>`;

            const quickActionHtml = it.accionRapida
                ? `<div class="sn-item-actions">
                       <button type="button" class="sn-quick-btn" data-sn-quick-id="${esc(it.id)}">
                           <i class="bi bi-lightning-charge-fill"></i>${esc(it.accionRapida.label)}
                       </button>
                   </div>`
                : '';

            const dismissTitle = isHidden ? 'Restaurar notificación' : 'Marcar como vista en esta sesión';
            const dismissIcon = isHidden ? 'bi-arrow-counterclockwise' : 'bi-check2';
            const dismissBtnHtml = it.noDescartable
                ? ''
                : `<button type="button" class="sn-dismiss-btn" data-sn-toggle-dismiss="${esc(it.id)}" title="${dismissTitle}">
                       <i class="bi ${dismissIcon}"></i>
                   </button>`;

            return `
                <div class="sn-item prio-${esc(it.prioridad)} ${isEmergencia ? 'prio-emergencia' : ''} ${isHidden ? 'sn-is-hidden' : ''}" data-sn-id="${esc(it.id)}">
                    <div class="sn-media">${mediaHtml}</div>
                    <div class="sn-body">
                        <div class="sn-meta-top">
                            <span class="sn-tag c-${color}">${esc(it.etiqueta)}</span>
                            ${isEmergencia
                                ? '<span class="sn-prio-dot"><i class="bi bi-shield-exclamation me-1"></i>MÁXIMA PRIORIDAD</span>'
                                : (it.prioridad === 'critica' ? '<span class="sn-prio-dot"><i class="bi bi-exclamation-circle-fill me-1"></i>Prioritaria</span>' : '')}
                        </div>
                        <a href="${esc(it.url)}" class="sn-item-link">
                            <p class="sn-item-title">${esc(it.titulo)}</p>
                            <p class="sn-item-msg">${esc(it.mensaje)}</p>
                        </a>
                        ${quickActionHtml}
                    </div>
                    ${dismissBtnHtml}
                </div>
            `;
        }).join('');
    }

    function renderAll() {
        renderBadge();
        renderHeaderAndControls();
        renderList();
    }

    // -------------------------------------------------------------------------
    // Eventos y Ciclo de Vida
    // -------------------------------------------------------------------------
    function bindEvents() {
        const dropdown = document.getElementById('snDropdownPanel');
        if (!dropdown) return;

        // Evitar que clics internos en filtros/botones cierren el dropdown
        dropdown.addEventListener('click', (e) => {
            const tabBtn = e.target.closest('[data-sn-tab]');
            if (tabBtn) {
                e.stopPropagation();
                state.tab = tabBtn.dataset.snTab;
                renderHeaderAndControls();
                renderList();
                return;
            }

            const dismissBtn = e.target.closest('[data-sn-toggle-dismiss]');
            if (dismissBtn) {
                e.stopPropagation();
                const id = dismissBtn.dataset.snToggleDismiss;
                if (state.dismissed.has(id)) state.dismissed.delete(id);
                else state.dismissed.add(id);
                saveDismissed();
                renderAll();
                return;
            }

            const quickBtn = e.target.closest('[data-sn-quick-id]');
            if (quickBtn) {
                e.stopPropagation();
                const id = quickBtn.dataset.snQuickId;
                const item = state.items.find(i => i.id === id);
                if (item) runQuickAction(quickBtn, item);
                return;
            }
        });

        const searchInput = document.getElementById('snSearchInput');
        if (searchInput) {
            searchInput.addEventListener('input', () => {
                state.search = searchInput.value;
                renderList();
            });
            searchInput.addEventListener('click', e => e.stopPropagation());
        }

        const refreshBtn = document.getElementById('snRefreshBtn');
        if (refreshBtn) {
            refreshBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                fetchNotifications(true);
            });
        }

        const markAllBtn = document.getElementById('snMarkAllBtn');
        if (markAllBtn) {
            markAllBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                getFilteredItems().forEach(it => {
                    if (!it.noDescartable) state.dismissed.add(it.id);
                });
                saveDismissed();
                renderAll();
            });
        }

        const toggleHiddenBtn = document.getElementById('snToggleHiddenBtn');
        if (toggleHiddenBtn) {
            toggleHiddenBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                state.showHidden = !state.showHidden;
                renderAll();
            });
        }

        // Refrescar al abrir la campana si pasó algo de tiempo
        const bellBtn = document.getElementById('snBellBtn');
        if (bellBtn) {
            bellBtn.addEventListener('show.bs.dropdown', () => {
                fetchNotifications(false);
            });
        }

        // Sincronizar con actualizaciones hechas desde dashboard.php
        window.addEventListener('solara:dashboard-updated', () => {
            fetchNotifications(false);
        });
    }

    function startPolling() {
        if (pollTimer) clearInterval(pollTimer);
        pollTimer = setInterval(() => {
            if (document.visibilityState === 'hidden') return;
            fetchNotifications(false);
        }, REFRESH_MS);
    }

    function init() {
        if (!document.getElementById('snBellBtn')) return;
        loadDismissed();
        bindEvents();
        renderAll();
        fetchNotifications(false);
        startPolling();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})(window, document);
