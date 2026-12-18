<?php
/**
 * Recorrido «Preparar y emitir diplomas»: réplica de Programas → Cohortes → Emisión (PHP/Issuance.php)
 * con datos de ejemplo. Los textos de los botones y avisos son los del sistema.
 */

declare(strict_types=1);

$people = [
    1 => ['MARÍA JOSÉ PÉREZ RODRÍGUEZ', 'V-12.345.678', 'Aprobado', 'K7QM-4XPA-29', 1],
    2 => ['JOSÉ LUIS GÓMEZ ARIAS', 'V-20.111.222', 'Aprobado', 'R3TB-9HWC-51', 2],
    3 => ['ANA SOFÍA TORRES LUGO', 'V-18.765.432', 'Asistió', 'P8ZN-2LDE-74', 3],
];

$rows = '';
foreach ($people as $n => [$name, $doc, $outcome, $code, $line]) {
    $rows .= <<<HTML
        <tr>
            <td>{$name}<br><small class="text-muted">Participante</small></td>
            <td class="text-nowrap">{$doc}</td>
            <td>{$outcome}</td>
            <td id="t-r{$n}-state">
                <span class="text-muted st-prep">Por preparar</span>
                <span class="badge text-bg-primary st-ready" hidden>Listo para emitir</span>
                <span class="st-issued" hidden><span class="badge text-bg-success">Emitido</span> <code>{$code}</code><br>
                    <small class="text-muted">15/03/2026 · Libro 1, folio 1, renglón {$line}</small></span>
            </td>
            <td class="text-end text-nowrap">
                <span class="ac-ready" hidden><span class="tour-icon-btn" id="t-r{$n}-eye"><i class="bx bx-show"></i></span>
                    <span class="btn btn-sm btn-success">Emitir</span></span>
                <span class="ac-issued" hidden><span class="tour-icon-btn" id="t-r{$n}-pdf"><i class="bx bxs-file-pdf"></i></span>
                    <span class="btn btn-sm btn-outline-danger" id="t-r{$n}-revoke">Anular</span></span>
            </td>
        </tr>
HTML;
}

$html = <<<HTML
<div class="tour-app">
    <div class="tour-app-header"><img src="{IMG}" alt="" class="tour-logo"> UCLA <span class="tour-user"><i class="bx bx-user-circle"></i> Secretaría del decanato</span></div>
    <nav class="tour-app-nav">
        <i class="bx bx-home-alt"></i><i class="bx bx-group"></i><i class="bx bx-certification is-active"></i><i class="bx bx-palette"></i><i class="bx bx-book"></i>
    </nav>
    <div class="tour-app-main">

        <div class="tour-window" data-screen="cohorts">
            <small class="text-primary">‹ Programas</small>
            <h3 class="mt-1">GESTIÓN DE PROYECTOS</h3>
            <p class="text-muted small mb-3">DIPLOMADO · DECANATO DE CIENCIAS Y TECNOLOGÍA · 120 horas</p>
            <table class="table table-striped align-middle">
                <thead><tr><th>Código</th><th>Cohorte</th><th>Fechas</th><th>Avala</th><th>Participantes</th><th>Estado</th><th class="text-end">Acciones</th></tr></thead>
                <tbody>
                    <tr>
                        <td><code>DIP-DCYT-GP-7-2026</code></td>
                        <td>7 · 2026<br><small class="text-muted">120 h · Presencial</small></td>
                        <td class="text-nowrap">10/01/2026 – 30/06/2026</td>
                        <td><span class="text-muted">Solo la UCLA</span></td>
                        <td>4 <i class="bx bx-group"></i></td>
                        <td><span class="badge text-bg-secondary">Cerrada</span></td>
                        <td class="text-end text-nowrap">
                            <span class="tour-icon-btn" id="t-go-issue" title="Emisión de diplomas"><i class="bx bx-certification"></i></span>
                            <span class="tour-icon-btn"><i class="bx bx-palette"></i></span>
                            <span class="tour-icon-btn"><i class="bx bx-edit"></i></span>
                        </td>
                    </tr>
                    <tr>
                        <td><code>DIP-DCYT-GP-6-2025</code></td>
                        <td>6 · 2025<br><small class="text-muted">120 h · Virtual</small></td>
                        <td class="text-nowrap">12/05/2025 – 28/11/2025</td>
                        <td><span class="text-muted">Solo la UCLA</span></td>
                        <td>18 <i class="bx bx-group"></i></td>
                        <td><span class="badge text-bg-secondary">Cerrada</span></td>
                        <td class="text-end text-nowrap"><span class="tour-icon-btn"><i class="bx bx-certification"></i></span>
                            <span class="tour-icon-btn"><i class="bx bx-palette"></i></span> <span class="tour-icon-btn"><i class="bx bx-edit"></i></span></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="tour-window" data-screen="issuance" hidden>
            <small class="text-primary">‹ Cohortes de GESTIÓN DE PROYECTOS</small>
            <div class="d-flex align-items-center gap-2 mt-1 mb-1">
                <h3 class="me-auto">Emisión de diplomas</h3>
                <span class="btn btn-sm btn-outline-secondary"><i class="bx bx-group"></i> Participantes</span>
                <span class="btn btn-sm btn-outline-secondary"><i class="bx bx-palette"></i> Diseño</span>
            </div>
            <p class="text-muted small mb-2" id="t-info"><code>DIP-DCYT-GP-7-2026</code> · Diplomado · Decanato de Ciencias y Tecnología · Solo la UCLA: sin aval</p>
            <div class="d-flex flex-wrap gap-2 align-items-center my-3">
                <span class="d-inline-flex gap-2" id="t-counts">
                    <span class="badge text-bg-light border">Por preparar: <span id="t-c-prep">3</span></span>
                    <span class="badge text-bg-primary">Listos: <span id="t-c-ready">0</span></span>
                    <span class="badge text-bg-success">Emitidos: <span id="t-c-issued">0</span></span>
                </span>
                <span class="ms-auto d-flex gap-2">
                    <span class="btn btn-outline-primary" id="t-prepare">Preparar diplomas</span>
                    <span class="btn btn-success" id="t-issue-all" hidden>Emitir los listos (3)</span>
                </span>
            </div>
            <table class="table table-striped align-middle">
                <thead><tr><th>Participante</th><th>Documento</th><th>Resultado</th><th>Diploma</th><th class="text-end">Acciones</th></tr></thead>
                <tbody>
                    {$rows}
                    <tr>
                        <td>LUIS ALBERTO MÉNDEZ SILVA<br><small class="text-muted">Participante</small></td>
                        <td class="text-nowrap">V-22.333.444</td>
                        <td>No aprobado</td>
                        <td id="t-r4-state"><span class="text-muted">Sin derecho a diploma</span></td>
                        <td></td>
                    </tr>
                </tbody>
            </table>
            <p class="small text-muted mt-2 mb-0">Para reemitir un diploma anulado, corrija los datos y use «Preparar diplomas».</p>

            <div class="tour-toast" id="t-toast-prep" hidden><strong>Listo</strong>3 diploma(s) preparados y 0 puestos al día. Ya se pueden emitir.</div>
            <div class="tour-toast" id="t-toast-issued" hidden><strong>Listo</strong>Emitidos 3 diploma(s), con su PDF y su código de verificación.</div>

            <div class="tour-backdrop" id="t-preview" hidden>
                <div class="d-flex flex-column align-items-end gap-2">
                    <span class="btn btn-sm btn-light" id="t-preview-close"><i class="bx bx-x"></i> Cerrar</span>
                    <div class="tour-diploma" id="t-preview-doc">
                        <div class="small">Universidad Centroccidental «Lisandro Alvarado»</div>
                        <div class="small text-muted">Decanato de Ciencias y Tecnología</div>
                        <div class="mt-2">otorga a</div>
                        <div class="tour-diploma-name">MARÍA JOSÉ PÉREZ RODRÍGUEZ</div>
                        <div class="small">V-12.345.678</div>
                        <div class="mt-2 small">el presente certificado por haber aprobado el Diplomado</div>
                        <div class="fw-bold">GESTIÓN DE PROYECTOS</div>
                        <div class="small">con una duración de 120 horas</div>
                        <div class="small text-muted mt-1">Código: [se asigna al emitir]</div>
                        <div class="tour-sign">Decano</div>
                        <div class="tour-qr"></div>
                    </div>
                </div>
            </div>

            <div class="tour-backdrop" id="t-confirm" hidden>
                <div class="tour-dialog">
                    <p>¿Emitir los 3 diplomas listos? Quedarán asentados en el libro de registro y no se podrán modificar, solo anular.</p>
                    <div class="d-flex justify-content-center gap-2">
                        <span class="btn btn-secondary">Cancelar</span>
                        <span class="btn btn-primary" id="t-confirm-yes">Confirmar</span>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>
HTML;

return [
    'html' => str_replace('{IMG}', e(url('Images/logo_UCLA.png')), $html),
    'steps' => [
        [
            'at' => '#t-go-issue', 'click' => true, 'do' => [['screen' => 'issuance']],
            'caption' => 'En «Programas y cohortes», abra el programa y, en la fila de la cohorte, pulse el botón de emisión (el del diploma).',
        ],
        [
            'at' => '#t-info',
            'caption' => 'Arriba se ve la cohorte y si una aliada debe avalarla. Si faltara algo para emitir —el diseño, una firma o el libro de registro—, aquí aparecería un aviso con el enlace para resolverlo.',
        ],
        [
            'at' => '#t-counts',
            'caption' => 'Los contadores resumen la cohorte: 3 participantes tienen derecho a diploma y todavía están «por preparar».',
        ],
        [
            'at' => '#t-r4-state',
            'caption' => 'Quien no aprobó ni asistió no recibe diploma: el sistema lo indica y no lo prepara.',
        ],
        [
            'at' => '#t-prepare', 'click' => true,
            'do' => [
                ['hide' => '.st-prep'], ['show' => '.st-ready'], ['show' => '.ac-ready'], ['show' => '#t-issue-all'],
                ['text' => ['#t-c-prep', '0']], ['text' => ['#t-c-ready', '3']], ['show' => '#t-toast-prep'],
            ],
            'caption' => 'Pulse «Preparar diplomas». El sistema arma el diploma de cada participante con el diseño de la cohorte.',
        ],
        [
            'at' => '#t-toast-prep',
            'caption' => 'Quedan listos para emitir. Si la cohorte tuviera una aliada con aval obligatorio, quedarían «Esperando aval» hasta que la aliada los apruebe en su portal.',
        ],
        [
            'at' => '#t-r1-eye', 'click' => true, 'do' => [['hide' => '#t-toast-prep'], ['show' => '#t-preview']],
            'caption' => 'Antes de emitir, revise cada diploma con el botón del ojo.',
        ],
        [
            'at' => '#t-preview-doc',
            'caption' => 'Compruebe el nombre, el documento, el programa, las horas y las firmas. El código de verificación y el registro se asignan al emitir.',
        ],
        [
            'at' => '#t-preview-close', 'click' => true, 'do' => [['hide' => '#t-preview']], 'hold' => 2600,
            'caption' => 'Cierre la vista para seguir.',
        ],
        [
            'at' => '#t-issue-all', 'click' => true, 'do' => [['show' => '#t-confirm']],
            'caption' => 'Cuando todo esté bien, pulse «Emitir los listos». También puede emitirlos uno por uno con su botón «Emitir».',
        ],
        [
            'at' => '#t-confirm-yes', 'click' => true,
            'do' => [
                ['hide' => '#t-confirm'], ['hide' => '.st-ready'], ['show' => '.st-issued'], ['hide' => '.ac-ready'], ['show' => '.ac-issued'],
                ['hide' => '#t-issue-all'], ['text' => ['#t-c-ready', '0']], ['text' => ['#t-c-issued', '3']], ['show' => '#t-toast-issued'],
            ],
            'caption' => 'El sistema pide confirmar, porque lo emitido queda asentado en el libro de registro y ya no se puede modificar: solo anular.',
        ],
        [
            'at' => '#t-toast-issued',
            'caption' => 'Listo: los 3 diplomas quedaron emitidos, cada uno con su PDF y su código de verificación.',
        ],
        [
            'at' => '#t-r1-state', 'do' => [['hide' => '#t-toast-issued']],
            'caption' => 'Cada diploma muestra su código, la fecha y su lugar en el libro de registro: libro, folio y renglón.',
        ],
        [
            'at' => '#t-r1-pdf', 'click' => true,
            'caption' => 'Descargue el PDF para entregarlo o enviarlo. Su código QR abre la página pública donde cualquiera comprueba que es auténtico.',
        ],
        [
            'at' => '#t-r1-revoke',
            'caption' => '¿Un error en un diploma emitido? Anúlelo con un motivo, corrija los datos del estudiante y vuelva a «Preparar diplomas»: el nuevo queda enlazado al anulado.',
        ],
    ],
];
