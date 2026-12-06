/**
 * Solara Dashboard Interactivo de Proyectos
 * Gestiona filtrado en vivo, KPIs, alertas accionables, actualización AJAX sin recarga
 * y modales interactivos de etapas y edición rápida.
 */
(function (window, document) {
    'use strict';

    const API_URL = 'ajax/dashboard_proyectos.php';
    const REFRESH_INTERVAL_MS = 30000;

    const state = {
        proyectos: [],
        resumen: {},
        catalogoEtapas: {},
        rol: 0,
        esAdminOGerencia: false,
        timestamp: '',
        filter: 'todos',      // todos | alertas | mios | construccion | vencidos
        search: '',
        sort: 'prioridad',    // prioridad | alertas | tiempo | avance
        view: 'detallada',    // detallada | compacta
        autoRefresh: true,
        isFetching: false,
        isSaving: false,
        selectedStageId: null,
        selectedStageValue: null,
        suggestedStageValue: null,
        deepLinkHandled: false,
        actionCenterCollapsed: false,
    };

    let refreshTimer = null;
    let modalEtapasInstance = null;
    let modalRapidoInstance = null;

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

    function formatDateMX(iso) {
        if (!iso || iso === '0000-00-00') return 'Sin fecha';
        const parts = iso.split('-');
        if (parts.length !== 3) return iso;
        return parts[2] + '/' + parts[1] + '/' + parts[0];
    }

    function getInitials(name) {
        if (!name) return '?';
        const parts = name.trim().split(/\s+/);
        return ((parts[0] ? parts[0][0] : '') + (parts[1] ? parts[1][0] : '')).toUpperCase() || '?';
    }

    function getPriorityClass(p) {
        if (p <= 10) return 'sd-priority-high';
        if (p <= 20) return 'sd-priority-med';
        return 'sd-priority-low';
    }

    function getCardSeverity(p) {
        if (p.etapa === 21 && p.estadoTiempo !== 'vencido') return 'severity-done';
        if (!p.etapaValida || p.estadoTiempo === 'vencido') return 'severity-danger';
        if (p.alertas.some(a => a.severidad === 'warning')) return 'severity-warning';
        if (p.alertas.some(a => a.severidad === 'info')) return 'severity-info';
        return '';
    }

    function findProyecto(id) {
        return state.proyectos.find(p => Number(p.id) === Number(id)) || null;
    }

    function showToast(title, icon) {
        if (typeof Swal === 'undefined') return;
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: icon || 'success',
            title: title,
            showConfirmButton: false,
            timer: 3000,
            timerProgressBar: true,
        });
    }

    function showError(msg) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                icon: 'error',
                title: 'No se pudo actualizar',
                text: msg || 'Ocurrió un error al comunicarse con el servidor.',
                confirmButtonText: 'Entendido',
            });
        } else {
            alert(msg || 'Error al comunicarse con el servidor.');
        }
    }

    function isAnyModalOpen() {
        return document.querySelectorAll('.modal.show').length > 0;
    }

    // -------------------------------------------------------------------------
    // Comunicación con el backend (GET / POST)
    // -------------------------------------------------------------------------
    async function fetchDashboard(silent) {
        if (state.isFetching) return;
        state.isFetching = true;

        const btnRefresh = document.getElementById('sdBtnRefresh');
        if (btnRefresh && !silent) {
            btnRefresh.disabled = true;
            btnRefresh.querySelector('i')?.classList.add('sd-spin');
        }

        try {
            const resp = await fetch(API_URL, {
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                cache: 'no-store',
            });
            if (resp.status === 401) {
                window.location.href = 'login.php';
                return;
            }
            const data = await resp.json();
            if (data && data.ok) {
                applyServerData(data);
                if (!silent) {
                    showToast('Dashboard actualizado', 'info');
                }
            }
        } catch (err) {
            if (!silent) {
                showError('No se pudo refrescar la información.');
            }
        } finally {
            state.isFetching = false;
            if (btnRefresh) {
                btnRefresh.disabled = false;
                btnRefresh.querySelector('i')?.classList.remove('sd-spin');
            }
        }
    }

    async function postAction(payload) {
        if (state.isSaving) return null;
        state.isSaving = true;

        try {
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

            if (resp.status === 401) {
                window.location.href = 'login.php';
                return null;
            }

            const data = await resp.json();
            if (!resp.ok || !data || !data.ok) {
                showError((data && data.error) || 'No se pudo completar la operación.');
                return null;
            }

            applyServerData(data);
            showToast(data.message || 'Actualizado correctamente', 'success');
            window.dispatchEvent(new CustomEvent('solara:dashboard-updated'));
            return data;
        } catch (err) {
            showError('Error de red al guardar los cambios.');
            return null;
        } finally {
            state.isSaving = false;
        }
    }

    function applyServerData(data) {
        if (Array.isArray(data.proyectos)) state.proyectos = data.proyectos;
        if (data.resumen) state.resumen = data.resumen;
        if (data.catalogoEtapas) state.catalogoEtapas = data.catalogoEtapas;
        if (typeof data.rol !== 'undefined') state.rol = Number(data.rol);
        if (typeof data.esAdminOGerencia !== 'undefined') state.esAdminOGerencia = Boolean(data.esAdminOGerencia);
        if (data.timestamp) state.timestamp = data.timestamp;

        renderAll();
    }

    // -------------------------------------------------------------------------
    // Filtrado y Ordenamiento
    // -------------------------------------------------------------------------
    function getFilteredProjects() {
        const q = state.search.trim().toLowerCase();

        let list = state.proyectos.filter(p => {
            if (state.filter === 'alertas' && p.alertas.length === 0) return false;
            if (state.filter === 'mios' && !p.esMiProyecto) return false;
            if (state.filter === 'construccion' && p.etapa !== 13) return false;
            if (state.filter === 'vencidos' && p.estadoTiempo !== 'vencido' && p.estadoTiempo !== 'por_vencer') return false;

            if (q !== '') {
                const hayNombre = p.nombre.toLowerCase().includes(q);
                const hayCliente = p.cliente.toLowerCase().includes(q);
                const hayEtapa = p.etapaNombre.toLowerCase().includes(q);
                const hayEncargado = p.encargados.some(e => e.nombre.toLowerCase().includes(q));
                if (!hayNombre && !hayCliente && !hayEtapa && !hayEncargado) return false;
            }
            return true;
        });

        list.sort((a, b) => {
            if (state.sort === 'alertas') {
                if (b.urgenciaScore !== a.urgenciaScore) return b.urgenciaScore - a.urgenciaScore;
                return a.prioridad - b.prioridad;
            }
            if (state.sort === 'tiempo') {
                const scoreA = a.estadoTiempo === 'vencido' ? -a.diasAtraso - 1 : (a.estadoTiempo === 'sin_fecha' ? 99999 : a.diasRestantes);
                const scoreB = b.estadoTiempo === 'vencido' ? -b.diasAtraso - 1 : (b.estadoTiempo === 'sin_fecha' ? 99999 : b.diasRestantes);
                if (scoreA !== scoreB) return scoreA - scoreB;
                return a.prioridad - b.prioridad;
            }
            if (state.sort === 'avance') {
                if (b.progresoEtapa !== a.progresoEtapa) return b.progresoEtapa - a.progresoEtapa;
                return a.prioridad - b.prioridad;
            }
            // prioridad (default)
            if (a.prioridad !== b.prioridad) return a.prioridad - b.prioridad;
            return b.id - a.id;
        });

        return list;
    }

    // -------------------------------------------------------------------------
    // Renderizado Principal
    // -------------------------------------------------------------------------
    function renderAll() {
        renderTimestamp();
        renderKpis();
        renderFilterCounts();
        renderActionCenter();
        renderProjectsList();
    }

    function renderTimestamp() {
        const el = document.getElementById('sdLastUpdated');
        if (el) {
            el.textContent = state.timestamp ? ('Actualizado ' + state.timestamp) : 'Sincronizado';
        }
        const dot = document.getElementById('sdLiveDot');
        if (dot) {
            dot.classList.toggle('paused', !state.autoRefresh);
        }
    }

    function renderKpis() {
        const r = state.resumen || {};
        const setVal = (id, val) => {
            const el = document.getElementById(id);
            if (el) el.textContent = Number(val || 0);
        };

        setVal('sdKpiTotal', r.total);
        setVal('sdKpiAlertas', r.con_alertas);
        setVal('sdKpiConstruccion', r.en_construccion);
        setVal('sdKpiVencidos', (r.vencidos || 0) + (r.por_vencer || 0));

        const hintVenc = document.getElementById('sdKpiVencidosHint');
        if (hintVenc) {
            hintVenc.textContent = (r.vencidos || 0) + ' vencidos · ' + (r.por_vencer || 0) + ' por vencer';
        }

        document.querySelectorAll('.sd-kpi[data-filter]').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.filter === state.filter);
        });
    }

    function renderFilterCounts() {
        const r = state.resumen || {};
        const map = {
            todos: r.total || 0,
            alertas: r.con_alertas || 0,
            mios: r.mis_proyectos || 0,
            construccion: r.en_construccion || 0,
            vencidos: (r.vencidos || 0) + (r.por_vencer || 0),
        };

        document.querySelectorAll('.sd-pill-btn[data-filter]').forEach(btn => {
            const f = btn.dataset.filter;
            btn.classList.toggle('active', f === state.filter);
            const cnt = btn.querySelector('.sd-pill-count');
            if (cnt && typeof map[f] !== 'undefined') {
                cnt.textContent = map[f];
            }
            if (f === 'mios') {
                btn.style.display = (r.mis_proyectos > 0) ? '' : 'none';
            }
        });
    }

    function renderActionCenter() {
        const container = document.getElementById('sdActionCenter');
        if (!container) return;

        // Recopilar alertas de etapa prioritarias en proyectos que el usuario puede editar
        const actionable = [];
        state.proyectos.forEach(p => {
            if (!p.puedeEditar) return;
            p.alertas.forEach(al => {
                if (al.tipo === 'subir_construccion' || al.tipo === 'subir_pruebas' || al.tipo === 'sin_etapa') {
                    actionable.push({ proyecto: p, alerta: al });
                }
            });
        });

        if (actionable.length === 0) {
            container.style.display = 'none';
            container.innerHTML = '';
            return;
        }

        container.style.display = '';
        const itemsHtml = actionable.map(item => {
            const p = item.proyecto;
            const al = item.alerta;
            let actionBtn = '';
            if (al.accion_tipo === 'set_etapa') {
                actionBtn = `<button type="button" class="btn btn-sm btn-warning fw-semibold text-dark" data-sd-quick-stage="${p.id}" data-sd-target-stage="${al.etapa_sugerida}">
                    <i class="bi bi-lightning-charge-fill me-1"></i>${esc(al.accion_label)}
                </button>`;
            } else {
                actionBtn = `<button type="button" class="btn btn-sm btn-danger fw-semibold" data-sd-open-stages="${p.id}" data-sd-suggest="${al.etapa_sugerida || ''}">
                    <i class="bi bi-sliders me-1"></i>${esc(al.accion_label)}
                </button>`;
            }

            return `<div class="sd-action-item">
                <div>
                    <a href="#proyecto-card-${p.id}" class="fw-bold text-dark text-decoration-underline me-1" data-sd-scroll-card="${p.id}">${esc(p.nombre)}</a>
                    <span class="text-muted">— ${esc(al.mensaje)}</span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    ${actionBtn}
                </div>
            </div>`;
        }).join('');

        container.innerHTML = `
            <div class="sd-action-center-header">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-bell-fill text-warning fs-5"></i>
                    <div>
                        <strong class="text-dark">Acciones rápidas sugeridas (${actionable.length})</strong>
                        <span class="text-muted small d-none d-sm-inline ms-2">Actualiza la etapa en un clic según el avance real en taller</span>
                    </div>
                </div>
                <button type="button" class="btn btn-sm btn-outline-dark" id="sdToggleActionCenter">
                    ${state.actionCenterCollapsed ? '<i class="bi bi-chevron-down me-1"></i>Mostrar' : '<i class="bi bi-chevron-up me-1"></i>Ocultar'}
                </button>
            </div>
            <div class="sd-action-list" style="${state.actionCenterCollapsed ? 'display:none;' : ''}">
                ${itemsHtml}
            </div>
        `;
    }

    function renderStageSegments(p) {
        const suggestedStage = (p.alertas.find(a => a.etapa_sugerida && a.accion_tipo === 'set_etapa') || {}).etapa_sugerida || null;
        let html = '<div class="sd-stage-segments">';
        for (let val = 6; val <= 21; val++) {
            const info = state.catalogoEtapas[val] || { orden: val - 5, nombre: 'Etapa ' + (val - 5), fase: '' };
            const classes = ['sd-stage-seg'];
            if (p.etapaValida && val < p.etapa) classes.push('completed');
            else if (p.etapaValida && val === p.etapa) classes.push('current');
            if (suggestedStage && Number(suggestedStage) === val) classes.push('suggested');
            if (p.puedeEditar) classes.push('clickable');

            const title = `Etapa ${info.orden}/16: ${info.nombre}${p.puedeEditar ? ' (clic para cambiar)' : ''}`;
            const dataAttrs = p.puedeEditar ? `data-sd-open-stages="${p.id}" data-sd-suggest="${val}"` : '';
            html += `<button type="button" class="${classes.join(' ')}" title="${esc(title)}" ${dataAttrs} ${p.puedeEditar ? '' : 'disabled'}></button>`;
        }
        html += '</div>';
        return html;
    }

    function renderTallerBox(p) {
        const t = p.taller;
        if (!t || !t.mostrar) return '';

        const pctPlanos = t.planosTotal > 0 ? Math.round((t.planosFinalizados / t.planosTotal) * 100) : (p.etapa === 13 ? 100 : 0);
        const pctDiag = t.diagramasTotal > 0 ? Math.round((t.diagramasFinalizados / t.diagramasTotal) * 100) : (p.etapa === 13 ? 100 : 0);

        return `
            <div class="sd-taller-box">
                <div class="d-flex align-items-center justify-content-between mb-2 flex-wrap gap-2">
                    <span class="small fw-bold text-secondary text-uppercase">
                        <i class="bi bi-tools me-1"></i>Avance de taller (Subtareas)
                    </span>
                    <div class="d-flex gap-2 small">
                        <a href="maquinados.php" class="text-primary fw-semibold"><i class="bi bi-gear me-1"></i>Maquinados</a>
                        <span class="text-muted">·</span>
                        <a href="ensamble.php" class="text-primary fw-semibold"><i class="bi bi-cpu me-1"></i>Ensambles</a>
                    </div>
                </div>
                <div class="sd-taller-grid">
                    <div class="sd-taller-item ${t.planosCompletos ? 'done' : ''}">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="fw-semibold">
                                <i class="bi ${t.planosCompletos ? 'bi-check-circle-fill text-success' : 'bi-circle text-secondary'} me-1"></i>
                                Planos finalizados
                            </span>
                            <span class="fw-bold">${t.planosFinalizados} / ${t.planosTotal}</span>
                        </div>
                        <div class="sd-progress-track mb-1" style="height:6px;">
                            <div class="sd-progress-fill ${t.planosCompletos ? 'green' : 'blue'}" style="width:${pctPlanos}%;"></div>
                        </div>
                        <div class="text-muted" style="font-size:0.75rem;">
                            Piezas maquinadas: <strong>${t.piezasMaquinadas}</strong> de ${t.piezasMaquinadosTotal}
                        </div>
                    </div>
                    <div class="sd-taller-item ${t.diagramasCompletos ? 'done' : ''}">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="fw-semibold">
                                <i class="bi ${t.diagramasCompletos ? 'bi-check-circle-fill text-success' : 'bi-circle text-secondary'} me-1"></i>
                                Diagramas / Ensambles
                            </span>
                            <span class="fw-bold">${t.diagramasFinalizados} / ${t.diagramasTotal}</span>
                        </div>
                        <div class="sd-progress-track mb-1" style="height:6px;">
                            <div class="sd-progress-fill ${t.diagramasCompletos ? 'green' : 'blue'}" style="width:${pctDiag}%;"></div>
                        </div>
                        <div class="text-muted" style="font-size:0.75rem;">
                            Piezas ensambladas: <strong>${t.piezasEnsambladas}</strong> de ${t.piezasEnsambleTotal}
                        </div>
                    </div>
                </div>
            </div>
        `;
    }

    function renderAlertStrips(p) {
        if (!p.alertas || p.alertas.length === 0) return '';

        const strips = p.alertas.map(al => {
            let btnHtml = '';
            if (p.puedeEditar) {
                if (al.accion_tipo === 'set_etapa') {
                    const btnStyle = al.severidad === 'info' ? 'btn-info text-white' : 'btn-warning text-dark';
                    btnHtml = `<button type="button" class="btn btn-sm ${btnStyle} fw-semibold py-0 px-2" data-sd-quick-stage="${p.id}" data-sd-target-stage="${al.etapa_sugerida}">
                        <i class="bi bi-check2-circle me-1"></i>${esc(al.accion_label)}
                    </button>`;
                } else if (al.accion_tipo === 'abrir_etapas') {
                    btnHtml = `<button type="button" class="btn btn-sm btn-danger fw-semibold py-0 px-2" data-sd-open-stages="${p.id}" data-sd-suggest="${al.etapa_sugerida || 6}">
                        <i class="bi bi-sliders me-1"></i>${esc(al.accion_label)}
                    </button>`;
                } else if (al.accion_tipo === 'editar_fecha') {
                    btnHtml = `<button type="button" class="btn btn-sm btn-outline-danger fw-semibold py-0 px-2 bg-white" data-sd-open-edit="${p.id}" data-sd-focus="fechafin">
                        <i class="bi bi-calendar-event me-1"></i>${esc(al.accion_label)}
                    </button>`;
                }
            }

            const icon = al.severidad === 'danger'
                ? 'bi-exclamation-octagon-fill'
                : (al.severidad === 'info' ? 'bi-arrow-up-circle-fill' : 'bi-exclamation-triangle-fill');

            return `<div class="sd-alert-strip ${esc(al.severidad)}">
                <div>
                    <i class="bi ${icon} me-1"></i>
                    <strong>${esc(al.titulo)}:</strong> ${esc(al.mensaje)}
                </div>
                ${btnHtml}
            </div>`;
        }).join('');

        return `<div class="sd-alerts-stack">${strips}</div>`;
    }

    function renderTeamPanel(p) {
        if (!p.encargados || p.encargados.length === 0) {
            return `<div class="sd-team-panel">
                <div class="sd-team-title">Encargado(s) de proyecto</div>
                <p class="small text-muted mb-0">Sin encargado asignado</p>
            </div>`;
        }

        const membersHtml = p.encargados.map(m => {
            const avatarHtml = m.medio
                ? `<img class="sd-avatar" src="${esc(m.medio)}" alt="${esc(m.nombreCorto)}" onerror="this.style.display='none';this.nextElementSibling.style.display='inline-flex';"><span class="sd-avatar-fallback" style="display:none;">${esc(getInitials(m.nombre))}</span>`
                : `<span class="sd-avatar-fallback">${esc(getInitials(m.nombre))}</span>`;

            return `<div class="sd-member">
                ${avatarHtml}
                <div class="sd-member-info">
                    <p class="sd-member-name" title="${esc(m.nombre)}">${esc(m.nombre)}</p>
                    <span class="sd-member-role">${esc(m.rolLabel)}</span>
                </div>
            </div>`;
        }).join('');

        return `<div class="sd-team-panel">
            <div class="sd-team-title">Encargado(s) de proyecto</div>
            <div class="sd-team-list">${membersHtml}</div>
        </div>`;
    }

    function renderProjectCard(p) {
        const sev = getCardSeverity(p);

        // Estado de tiempo
        let timeBadgeHtml = '';
        let timeBarClass = 'blue';
        if (p.estadoTiempo === 'vencido') {
            timeBarClass = 'red';
            timeBadgeHtml = `<span class="badge text-bg-danger"><i class="bi bi-exclamation-triangle-fill me-1"></i>Vencido hace ${p.diasAtraso} ${p.diasAtraso === 1 ? 'día' : 'días'}</span>`;
        } else if (p.estadoTiempo === 'por_vencer') {
            timeBarClass = 'amber';
            timeBadgeHtml = `<span class="badge text-bg-warning text-dark"><i class="bi bi-clock-fill me-1"></i>${p.diasRestantes === 0 ? 'Vence hoy' : ('Quedan ' + p.diasRestantes + ' días')}</span>`;
        } else if (p.estadoTiempo === 'en_tiempo') {
            timeBarClass = 'blue';
            timeBadgeHtml = `<span class="badge text-bg-light border text-dark">${p.diasRestantes} días restantes</span>`;
        } else {
            timeBadgeHtml = `<span class="badge text-bg-secondary">Sin fechas</span>`;
        }

        // Botones de acción por permisos
        let actionsHtml = '';
        if (p.puedeEditar) {
            const nextBtn = p.siguienteEtapa
                ? `<button type="button" class="btn btn-sm btn-outline-primary" data-sd-next-stage="${p.id}" title="Avanzar a Etapa ${p.siguienteEtapa.orden}/16: ${esc(p.siguienteEtapa.nombre)}">
                        <i class="bi bi-skip-forward-fill me-1"></i>+1 Etapa
                   </button>`
                : '';

            actionsHtml = `
                <div class="sd-card-actions">
                    ${nextBtn}
                    <button type="button" class="btn btn-sm btn-dark" data-sd-open-stages="${p.id}">
                        <i class="bi bi-list-check me-1"></i>Etapas
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-sd-open-edit="${p.id}" title="Editar fecha, prioridad, etapa o detalles">
                        <i class="bi bi-pencil-square me-1"></i>Actualizar
                    </button>
                </div>
            `;
        }

        const etapaLabelHtml = p.etapaValida
            ? `<strong>${esc(p.etapaNombre)}</strong> <span class="text-muted small">(Etapa ${p.etapaOrden} de 16 · ${esc(p.etapaFase)})</span>`
            : `<strong class="text-danger">Sin etapa asignada</strong> <span class="text-muted small">(requiere selección)</span>`;

        const detallesHtml = (p.detalles && state.view === 'detallada')
            ? `<div class="sd-details-box"><strong class="small text-secondary d-block mb-1"><i class="bi bi-card-text me-1"></i>Notas / Detalles</strong>${esc(p.detalles)}</div>`
            : '';

        return `
            <article class="sd-card ${sev}" id="proyecto-card-${p.id}" data-project-id="${p.id}">
                <div class="sd-card-top">
                    <div class="sd-card-title-group">
                        <div class="sd-card-title-row">
                            <span class="sd-priority-badge ${getPriorityClass(p.prioridad)}" title="Prioridad nivel ${p.prioridad}">P${p.prioridad}</span>
                            <h4 class="sd-project-name">${esc(p.nombre)}</h4>
                            ${p.esMiProyecto ? '<span class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary border border-primary-subtle">Asignado a ti</span>' : ''}
                        </div>
                        <div class="sd-meta-row">
                            <span><i class="bi bi-building me-1 text-secondary"></i><strong>Cliente:</strong> ${esc(p.cliente || 'N/A')}</span>
                            <span><i class="bi bi-calendar-range me-1 text-secondary"></i>${formatDateMX(p.fechainicio)} → ${formatDateMX(p.fechafin)}</span>
                        </div>
                    </div>
                    ${actionsHtml}
                </div>

                ${renderAlertStrips(p)}

                <div class="sd-card-body-grid">
                    <div>
                        <!-- Barra 1: Tiempo -->
                        <div class="sd-metric-block">
                            <div class="sd-metric-header">
                                <span><i class="bi bi-calendar-week text-secondary me-1"></i><strong>Tiempo transcurrido</strong> (${p.progresoTiempo}%)</span>
                                ${timeBadgeHtml}
                            </div>
                            <div class="sd-progress-track">
                                <div class="sd-progress-fill ${timeBarClass}" style="width: ${p.progresoTiempo}%;"></div>
                            </div>
                        </div>

                        <!-- Barra 2: Etapas (1 a 16) -->
                        <div class="sd-metric-block">
                            <div class="sd-metric-header">
                                <span><i class="bi bi-check2-circle text-secondary me-1"></i>${etapaLabelHtml}</span>
                                <span class="fw-bold small ${p.etapa === 21 ? 'text-success' : 'text-primary'}">${p.progresoEtapa}%</span>
                            </div>
                            ${renderStageSegments(p)}
                        </div>

                        ${renderTallerBox(p)}
                        ${detallesHtml}
                    </div>

                    ${renderTeamPanel(p)}
                </div>
            </article>
        `;
    }

    function renderProjectsList() {
        const listEl = document.getElementById('sdProjectsList');
        const counterEl = document.getElementById('sdVisibleCount');
        if (!listEl) return;

        listEl.classList.toggle('compact-mode', state.view === 'compacta');

        const filtered = getFilteredProjects();
        if (counterEl) {
            counterEl.textContent = `Mostrando ${filtered.length} de ${state.proyectos.length} proyectos activos`;
        }

        if (filtered.length === 0) {
            listEl.innerHTML = `
                <div class="sd-empty">
                    <i class="bi bi-inbox fs-1 d-block mb-2 text-secondary"></i>
                    <h5 class="fw-bold text-dark">No hay proyectos con estos filtros</h5>
                    <p class="mb-3 small">Intenta limpiar la búsqueda o seleccionar otro filtro para ver todos los proyectos activos.</p>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="sdResetFilters">Mostrar todos los proyectos</button>
                </div>
            `;
            return;
        }

        listEl.innerHTML = filtered.map(renderProjectCard).join('');
    }

    // -------------------------------------------------------------------------
    // Modal Interactivo de Etapas (16 pasos clickeables)
    // -------------------------------------------------------------------------
    function openStagesModal(proyectoId, suggestedStage, bannerMsg) {
        const p = findProyecto(proyectoId);
        if (!p) return;

        if (!p.puedeEditar) {
            showError('No tienes permisos para cambiar la etapa de este proyecto.');
            return;
        }

        state.selectedStageId = p.id;
        const autoSuggested = suggestedStage
            ? Number(suggestedStage)
            : ((p.alertas.find(a => a.etapa_sugerida) || {}).etapa_sugerida || null);
        state.suggestedStageValue = autoSuggested;
        state.selectedStageValue = autoSuggested || (p.etapaValida ? p.etapa : 6);

        document.getElementById('sdStageModalTitle').textContent = p.nombre;
        document.getElementById('sdStageModalSubtitle').textContent =
            `Cliente: ${p.cliente || 'N/A'} · Etapa actual: ${p.etapaValida ? (p.etapaNombre + ' (' + p.etapaOrden + '/16)') : 'Sin asignar'}`;

        const bannerEl = document.getElementById('sdStageModalBanner');
        const effectiveMsg = bannerMsg || (
            autoSuggested && state.catalogoEtapas[autoSuggested] && Number(autoSuggested) !== Number(p.etapa)
                ? `Sugerencia del sistema: actualizar a "${state.catalogoEtapas[autoSuggested].nombre}".`
                : ''
        );
        if (effectiveMsg) {
            bannerEl.style.display = '';
            bannerEl.innerHTML = `<i class="bi bi-lightbulb-fill me-2"></i>${esc(effectiveMsg)}`;
        } else {
            bannerEl.style.display = 'none';
            bannerEl.innerHTML = '';
        }

        renderStageModalOptions(p);

        const modalEl = document.getElementById('sdModalEtapas');
        if (!modalEtapasInstance) {
            modalEtapasInstance = new bootstrap.Modal(modalEl);
        }
        modalEtapasInstance.show();
    }

    function renderStageModalOptions(p) {
        const ejecGrid = document.getElementById('sdStageGridEjecucion');
        const valGrid = document.getElementById('sdStageGridValidacion');
        if (!ejecGrid || !valGrid) return;

        let htmlEjec = '';
        let htmlVal = '';

        for (let val = 6; val <= 21; val++) {
            const info = state.catalogoEtapas[val];
            if (!info) continue;

            const classes = ['sd-step-option'];
            if (p.etapaValida && val < p.etapa) classes.push('is-passed');
            if (p.etapaValida && val === p.etapa) classes.push('is-current');
            if (Number(state.selectedStageValue) === val) classes.push('is-selected');
            if (Number(state.suggestedStageValue) === val && Number(state.suggestedStageValue) !== Number(p.etapa)) {
                classes.push('is-suggested');
            }

            const badges = [];
            if (p.etapaValida && val === p.etapa) {
                badges.push('<span class="badge text-bg-primary ms-auto">Actual</span>');
            }
            if (Number(state.suggestedStageValue) === val && Number(state.suggestedStageValue) !== Number(p.etapa)) {
                badges.push('<span class="badge text-bg-warning text-dark ms-auto">Sugerida</span>');
            }

            const btn = `
                <button type="button" class="${classes.join(' ')}" data-sd-pick-stage="${val}">
                    <span class="sd-step-num">${info.orden}</span>
                    <span class="flex-grow-1">${esc(info.nombre)}</span>
                    ${badges.join('')}
                </button>
            `;

            if (val <= 18) htmlEjec += btn;
            else htmlVal += btn;
        }

        ejecGrid.innerHTML = htmlEjec;
        valGrid.innerHTML = htmlVal;
    }

    async function confirmStageModalSave() {
        if (!state.selectedStageId || !state.selectedStageValue) return;
        const btn = document.getElementById('sdBtnSaveStage');
        if (btn) btn.disabled = true;

        const res = await postAction({
            action: 'update_etapa',
            id: state.selectedStageId,
            etapa: Number(state.selectedStageValue),
        });

        if (btn) btn.disabled = false;
        if (res && modalEtapasInstance) {
            modalEtapasInstance.hide();
            highlightCard(state.selectedStageId);
        }
    }

    // -------------------------------------------------------------------------
    // Modal de Edición Rápida (Fechas, Prioridad, Etapa, Detalles, Archivar)
    // -------------------------------------------------------------------------
    function openQuickEditModal(proyectoId, focusField) {
        const p = findProyecto(proyectoId);
        if (!p || !p.puedeEditar) return;

        document.getElementById('sdEditId').value = p.id;
        document.getElementById('sdEditModalTitle').textContent = p.nombre;
        document.getElementById('sdEditModalCliente').textContent = 'Cliente: ' + (p.cliente || 'N/A');
        document.getElementById('sdEditFechaInicio').value = p.fechainicio || '';
        document.getElementById('sdEditFechaFin').value = p.fechafin || '';
        document.getElementById('sdEditPrioridad').value = p.prioridad || 1;
        document.getElementById('sdEditEtapa').value = p.etapaValida ? String(p.etapa) : '6';
        document.getElementById('sdEditDetalles').value = p.detalles || '';

        const fullLink = document.getElementById('sdEditFullLink');
        if (fullLink) fullLink.href = 'editarproyecto.php?id=' + p.id;

        const btnArchivar = document.getElementById('sdBtnArchivar');
        if (btnArchivar) {
            btnArchivar.style.display = p.puedeArchivar ? '' : 'none';
            btnArchivar.dataset.projectId = p.id;
        }

        const modalEl = document.getElementById('sdModalRapido');
        if (!modalRapidoInstance) {
            modalRapidoInstance = new bootstrap.Modal(modalEl);
        }
        modalRapidoInstance.show();

        if (focusField === 'fechafin') {
            modalEl.addEventListener('shown.bs.modal', function onShown() {
                modalEl.removeEventListener('shown.bs.modal', onShown);
                const input = document.getElementById('sdEditFechaFin');
                if (input) {
                    input.focus();
                    input.classList.add('border-warning', 'border-2');
                    setTimeout(() => input.classList.remove('border-warning', 'border-2'), 2500);
                }
            });
        }
    }

    async function handleQuickEditSubmit(e) {
        e.preventDefault();
        const id = Number(document.getElementById('sdEditId').value);
        const btn = document.getElementById('sdBtnSaveRapido');
        if (btn) btn.disabled = true;

        const res = await postAction({
            action: 'update_rapido',
            id: id,
            etapa: Number(document.getElementById('sdEditEtapa').value),
            prioridad: Number(document.getElementById('sdEditPrioridad').value),
            fechainicio: document.getElementById('sdEditFechaInicio').value,
            fechafin: document.getElementById('sdEditFechaFin').value,
            detalles: document.getElementById('sdEditDetalles').value,
        });

        if (btn) btn.disabled = false;
        if (res && modalRapidoInstance) {
            modalRapidoInstance.hide();
            highlightCard(id);
        }
    }

    function addDaysToEditFechaFin(days) {
        const input = document.getElementById('sdEditFechaFin');
        if (!input) return;
        const base = new Date();
        // Si la fecha actual del campo es futura, sumar desde ella; si ya venció, sumar desde hoy
        if (input.value && /^\d{4}-\d{2}-\d{2}$/.test(input.value)) {
            const parsed = new Date(input.value + 'T00:00:00');
            if (!isNaN(parsed.getTime()) && parsed > base) {
                base.setTime(parsed.getTime());
            }
        }
        base.setDate(base.getDate() + days);
        const yyyy = base.getFullYear();
        const mm = String(base.getMonth() + 1).padStart(2, '0');
        const dd = String(base.getDate()).padStart(2, '0');
        input.value = `${yyyy}-${mm}-${dd}`;
    }

    async function handleArchivarProyecto(proyectoId) {
        const p = findProyecto(proyectoId);
        if (!p || !p.puedeArchivar) return;

        const conf = await Swal.fire({
            title: '¿Archivar proyecto?',
            html: `<strong>${esc(p.nombre)}</strong> pasará a <em>Proyectos finalizados</em> y dejará de mostrarse en el Dashboard activo.`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc2626',
            confirmButtonText: 'Sí, archivar',
            cancelButtonText: 'Cancelar',
        });

        if (!conf.isConfirmed) return;

        const res = await postAction({ action: 'archivar', id: p.id });
        if (res && modalRapidoInstance) {
            modalRapidoInstance.hide();
        }
    }

    // -------------------------------------------------------------------------
    // Acciones 1-clic (+1 Etapa y Alertas de Etapa)
    // -------------------------------------------------------------------------
    async function handleQuickStageUpdate(proyectoId, targetStage, confirmFirst) {
        const p = findProyecto(proyectoId);
        const info = state.catalogoEtapas[targetStage];
        if (!p || !info) return;

        if (confirmFirst && typeof Swal !== 'undefined') {
            const conf = await Swal.fire({
                title: 'Avanzar etapa',
                html: `<p class="mb-1"><strong>${esc(p.nombre)}</strong></p>
                       <p class="small text-muted mb-0">Pasará a: <strong>Etapa ${info.orden}/16 — ${esc(info.nombre)}</strong></p>`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Sí, actualizar',
                cancelButtonText: 'Cancelar',
            });
            if (!conf.isConfirmed) return;
        }

        const res = await postAction({
            action: 'update_etapa',
            id: p.id,
            etapa: Number(targetStage),
        });
        if (res) {
            highlightCard(p.id);
        }
    }

    function highlightCard(proyectoId) {
        const el = document.getElementById('proyecto-card-' + proyectoId);
        if (!el) return;
        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        el.classList.remove('sd-highlight');
        void el.offsetWidth;
        el.classList.add('sd-highlight');
    }

    // -------------------------------------------------------------------------
    // Deep-link desde notificaciones de sidenav (?proyecto_id= / ?internas_id=)
    // -------------------------------------------------------------------------
    function handleDeepLinkIfNeeded() {
        if (state.deepLinkHandled) return;
        const dl = window.SOLARA_DASHBOARD_DEEPLINK;
        if (!dl) return;
        state.deepLinkHandled = true;

        if (dl.filter) {
            state.filter = dl.filter;
            renderAll();
            return;
        }
        if (!dl.id) return;

        const p = findProyecto(dl.id);
        if (!p) return;

        highlightCard(p.id);
        if (dl.openStages && p.puedeEditar) {
            openStagesModal(p.id, dl.etapa, dl.mensaje || null);
        } else if (dl.mensaje) {
            showToast(dl.mensaje, 'info');
        }
    }

    // -------------------------------------------------------------------------
    // Auto-actualización inteligente (pausa en segundo plano o modal abierto)
    // -------------------------------------------------------------------------
    function startAutoRefresh() {
        if (refreshTimer) clearInterval(refreshTimer);
        refreshTimer = setInterval(() => {
            if (!state.autoRefresh) return;
            if (document.visibilityState === 'hidden') return;
            if (isAnyModalOpen()) return;
            fetchDashboard(true);
        }, REFRESH_INTERVAL_MS);
    }

    // -------------------------------------------------------------------------
    // Eventos y Arranque
    // -------------------------------------------------------------------------
    function bindEvents() {
        // KPIs y Pills de filtro
        document.addEventListener('click', (e) => {
            const kpiBtn = e.target.closest('.sd-kpi[data-filter]');
            if (kpiBtn) {
                state.filter = kpiBtn.dataset.filter;
                renderAll();
                return;
            }

            const pillBtn = e.target.closest('.sd-pill-btn[data-filter]');
            if (pillBtn) {
                state.filter = pillBtn.dataset.filter;
                renderAll();
                return;
            }

            const resetBtn = e.target.closest('#sdResetFilters');
            if (resetBtn) {
                state.filter = 'todos';
                state.search = '';
                const searchInput = document.getElementById('sdSearchInput');
                if (searchInput) searchInput.value = '';
                renderAll();
                return;
            }

            const toggleAC = e.target.closest('#sdToggleActionCenter');
            if (toggleAC) {
                state.actionCenterCollapsed = !state.actionCenterCollapsed;
                renderActionCenter();
                return;
            }

            const scrollLink = e.target.closest('[data-sd-scroll-card]');
            if (scrollLink) {
                e.preventDefault();
                highlightCard(scrollLink.dataset.sdScrollCard);
                return;
            }

            // 1-clic actualizar etapa sugerida por alerta
            const quickStageBtn = e.target.closest('[data-sd-quick-stage]');
            if (quickStageBtn) {
                const pid = Number(quickStageBtn.dataset.sdQuickStage);
                const target = Number(quickStageBtn.dataset.sdTargetStage);
                handleQuickStageUpdate(pid, target, false);
                return;
            }

            // +1 Siguiente etapa (con confirmación ligera)
            const nextBtn = e.target.closest('[data-sd-next-stage]');
            if (nextBtn) {
                const p = findProyecto(nextBtn.dataset.sdNextStage);
                if (p && p.siguienteEtapa) {
                    handleQuickStageUpdate(p.id, p.siguienteEtapa.valor, true);
                }
                return;
            }

            // Abrir modal de etapas (botón Etapas o segmento de la barra)
            const openStagesBtn = e.target.closest('[data-sd-open-stages]');
            if (openStagesBtn) {
                const pid = Number(openStagesBtn.dataset.sdOpenStages);
                const suggest = openStagesBtn.dataset.sdSuggest ? Number(openStagesBtn.dataset.sdSuggest) : null;
                openStagesModal(pid, suggest, null);
                return;
            }

            // Seleccionar etapa dentro del modal stepper
            const pickStageBtn = e.target.closest('[data-sd-pick-stage]');
            if (pickStageBtn) {
                state.selectedStageValue = Number(pickStageBtn.dataset.sdPickStage);
                const p = findProyecto(state.selectedStageId);
                if (p) renderStageModalOptions(p);
                return;
            }

            // Abrir modal de edición rápida
            const openEditBtn = e.target.closest('[data-sd-open-edit]');
            if (openEditBtn) {
                openQuickEditModal(Number(openEditBtn.dataset.sdOpenEdit), openEditBtn.dataset.sdFocus || null);
                return;
            }

            // Botones rápidos de +7 / +15 / +30 días
            const addDaysBtn = e.target.closest('[data-sd-add-days]');
            if (addDaysBtn) {
                addDaysToEditFechaFin(Number(addDaysBtn.dataset.sdAddDays));
                return;
            }

            // Archivar proyecto
            const archBtn = e.target.closest('#sdBtnArchivar');
            if (archBtn && archBtn.dataset.projectId) {
                handleArchivarProyecto(Number(archBtn.dataset.projectId));
                return;
            }
        });

        // Búsqueda instantánea
        const searchInput = document.getElementById('sdSearchInput');
        if (searchInput) {
            searchInput.addEventListener('input', () => {
                state.search = searchInput.value;
                renderProjectsList();
            });
        }

        // Ordenamiento
        const sortSelect = document.getElementById('sdSortSelect');
        if (sortSelect) {
            sortSelect.addEventListener('change', () => {
                state.sort = sortSelect.value;
                renderProjectsList();
            });
        }

        // Vista detallada / compacta
        document.querySelectorAll('[data-sd-view]').forEach(btn => {
            btn.addEventListener('click', () => {
                state.view = btn.dataset.sdView;
                document.querySelectorAll('[data-sd-view]').forEach(b => {
                    b.classList.toggle('active', b.dataset.sdView === state.view);
                });
                renderProjectsList();
            });
        });

        // Refrescar manual
        const btnRefresh = document.getElementById('sdBtnRefresh');
        if (btnRefresh) {
            btnRefresh.addEventListener('click', () => fetchDashboard(false));
        }

        // Toggle auto-actualización
        const toggleAuto = document.getElementById('sdToggleAuto');
        if (toggleAuto) {
            toggleAuto.addEventListener('change', () => {
                state.autoRefresh = toggleAuto.checked;
                renderTimestamp();
            });
        }

        // Guardar etapa desde modal stepper
        const btnSaveStage = document.getElementById('sdBtnSaveStage');
        if (btnSaveStage) {
            btnSaveStage.addEventListener('click', confirmStageModalSave);
        }

        // Guardar edición rápida
        const formRapido = document.getElementById('sdFormRapido');
        if (formRapido) {
            formRapido.addEventListener('submit', handleQuickEditSubmit);
        }

        // Sincronizar cuando se actualiza un proyecto desde el Centro de Notificaciones
        window.addEventListener('solara:project-updated', (e) => {
            if (e.detail && Array.isArray(e.detail.proyectos)) {
                applyServerData(e.detail);
            } else {
                fetchDashboard(true);
            }
        });
    }

    function init() {
        bindEvents();

        if (window.SOLARA_DASHBOARD_INIT) {
            applyServerData(window.SOLARA_DASHBOARD_INIT);
        } else {
            fetchDashboard(true);
        }

        handleDeepLinkIfNeeded();
        startAutoRefresh();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})(window, document);
