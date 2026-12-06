<!-- Modal compartido para captura biométrica de huella (3 escaneos con confirmación por paso) -->
<div class="modal fade" id="modalHuellaBiometrica" tabindex="-1" aria-labelledby="modalHuellaLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title" id="modalHuellaLabel">
                    <i class="bi bi-fingerprint me-2"></i>Registro biométrico de huella
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body text-center">
                <p class="mb-2">Usuario: <strong id="bioModalUserName">-</strong></p>

                <div id="bioStatusAlert" class="alert alert-secondary mb-3" role="alert">
                    Conectando con el lector biométrico...
                </div>

                <div class="d-flex justify-content-center align-items-center mb-3" style="min-height: 220px;">
                    <div id="bioPreviewPlaceholder" class="border rounded d-flex flex-column justify-content-center align-items-center bg-light text-muted" style="width: 190px; height: 210px;">
                        <i class="bi bi-fingerprint" style="font-size: 4rem;"></i>
                        <small class="mt-2">Esperando dedo...</small>
                    </div>
                    <img id="bioPreviewImg" src="" alt="Vista previa de huella" class="d-none border border-2 border-primary rounded bg-white p-1 shadow-sm" style="max-width: 190px; max-height: 210px; object-fit: contain;">
                </div>

                <!-- Confirmación visual paso a paso -->
                <div id="bioConfirmActions" class="d-none border rounded p-3 mb-3 bg-light">
                    <p class="fw-semibold mb-2 text-dark">
                        <i class="bi bi-eye me-1"></i>¿La huella se ve clara y nítida?
                    </p>
                    <div class="d-flex justify-content-center gap-2 flex-wrap">
                        <button type="button" id="bioBtnRetryStep" class="btn btn-outline-warning text-dark fw-semibold">
                            <i class="bi bi-arrow-counterclockwise me-1"></i>Repetir esta captura
                        </button>
                        <button type="button" id="bioBtnAcceptStep" class="btn btn-success fw-semibold">
                            <i class="bi bi-check-lg me-1"></i>Aceptar captura
                        </button>
                    </div>
                </div>

                <div class="mb-2">
                    <small id="bioStepText" class="text-muted fw-semibold">Capturas confirmadas: 0 de 3</small>
                </div>
                <div class="progress" style="height: 22px;">
                    <div id="bioProgressBar" class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 0%;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100">0 / 3</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
            </div>
        </div>
    </div>
</div>
