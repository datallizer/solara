$(document).ready(function () {
    const dtLanguage = {
        url: "https://cdn.datatables.net/plug-ins/2.3.2/i18n/es-MX.json",
    };

    function initSolaraTable(selector) {
        const $table = $(selector);
        if (!$table.length || $.fn.DataTable.isDataTable($table)) {
            return;
        }

        // Evitar advertencia de DataTables 2.x si una tabla vacía trae una sola fila con colspan
        const $rows = $table.find("tbody tr");
        if ($rows.length === 1 && $rows.first().find("td[colspan]").length > 0) {
            $rows.first().remove();
        }

        let order = [[0, "desc"]];
        const rawOrder = $table.attr("data-dt-order");
        if (rawOrder) {
            try {
                const parsed = JSON.parse(rawOrder);
                if (Array.isArray(parsed)) {
                    order = parsed;
                }
            } catch (_) { }
        }

        let pageLength = 50;
        const rawLen = parseInt($table.attr("data-dt-length"), 10);
        if (!Number.isNaN(rawLen) && rawLen > 0) {
            pageLength = rawLen;
        }

        $table.DataTable({
            language: dtLanguage,
            order: order,
            pageLength: pageLength,
        });
    }

    initSolaraTable("#miTabla");
    initSolaraTable("#miTablaDos");
});
