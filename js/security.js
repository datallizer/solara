/**
 * Protección CSRF automática para formularios POST, fetch() y jQuery $.ajax() en Solara.
 */
(function (window, document) {
    const token = window.SOLARA_CSRF_TOKEN || '';
    if (!token) return;

    function injectIntoForm(form) {
        if (!form || !form.tagName || form.tagName.toUpperCase() !== 'FORM') return;
        const method = (form.getAttribute('method') || 'GET').toUpperCase();
        if (method !== 'POST') return;

        let input = form.querySelector('input[name="csrf_token"]');
        if (!input) {
            input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'csrf_token';
            form.appendChild(input);
        }
        input.value = token;
    }

    function injectAllForms() {
        document.querySelectorAll('form').forEach(injectIntoForm);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', injectAllForms);
    } else {
        injectAllForms();
    }

    // Cubrir formularios dinámicos o creados en modales antes de enviarse
    document.addEventListener('submit', function (e) {
        injectIntoForm(e.target);
    }, true);

    // Adjuntar X-CSRF-Token automáticamente a peticiones fetch() hacia el mismo origen
    if (typeof window.fetch === 'function') {
        const originalFetch = window.fetch.bind(window);
        window.fetch = function (input, init) {
            const url = typeof input === 'string' ? input : (input && input.url ? input.url : '');
            const isSameOrigin = url === '' ||
                (!/^https?:\/\//i.test(url)) ||
                url.indexOf(window.location.origin) === 0;

            if (isSameOrigin) {
                init = init ? Object.assign({}, init) : {};
                const method = (init.method || 'GET').toUpperCase();
                if (method === 'POST' || method === 'PUT' || method === 'DELETE' || method === 'PATCH') {
                    const headers = new Headers(init.headers || {});
                    if (!headers.has('X-CSRF-Token')) {
                        headers.set('X-CSRF-Token', token);
                    }
                    init.headers = headers;
                }
            }
            return originalFetch(input, init);
        };
    }

    // Adjuntar X-CSRF-Token automáticamente a jQuery $.ajax() hacia el mismo origen
    if (window.jQuery && typeof window.jQuery.ajaxSetup === 'function') {
        window.jQuery.ajaxSetup({
            beforeSend: function (xhr, settings) {
                const url = settings.url || '';
                const isSameOrigin = url === '' ||
                    (!/^https?:\/\//i.test(url)) ||
                    url.indexOf(window.location.origin) === 0;
                if (isSameOrigin) {
                    xhr.setRequestHeader('X-CSRF-Token', token);
                }
            }
        });
    }
})(window, document);
