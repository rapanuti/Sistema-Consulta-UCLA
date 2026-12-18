<?php
/**
 * Recorrido «Buscar y corregir un estudiante»: réplica de PHP/Students.php y PHP/Student.php con datos de
 * ejemplo. Los textos de botones y avisos son los del sistema.
 */

declare(strict_types=1);

$screens = <<<HTML
<div class="tour-window" data-screen="students">
    <h3 class="mb-1">Estudiantes</h3>
    <p class="text-muted small">Cada persona aparece una sola vez, con todas sus inscripciones y diplomas.</p>
    <div class="d-flex gap-2 mb-3">
        <span class="tour-select flex-fill py-2" id="t-s-q"><span class="text-muted">Cédula (V-12345678), nombre o correo</span></span>
        <span class="btn btn-primary" id="t-s-btn"><i class="bx bx-search"></i> Buscar</span>
    </div>
    <p class="small text-muted mb-2" id="t-s-recent">Modificados recientemente</p>
    <p class="small text-muted mb-2" id="t-s-found" hidden>1 resultado(s) para «V-12345678»</p>
    <table class="table table-striped align-middle">
        <thead><tr><th>Documento</th><th>Nombre</th><th>Correo</th><th class="text-center">Inscripciones</th><th class="text-center">Diplomas vigentes</th><th></th></tr></thead>
        <tbody>
            <tr id="t-s-row">
                <td class="text-nowrap">V-12.345.678</td>
                <td><span class="text-primary" id="t-s-name">PÉREZ RODRIGUEZ, MARÍA JOSÉ</span></td>
                <td>maria.perez@example.com</td>
                <td class="text-center">3</td>
                <td class="text-center">2</td>
                <td class="text-end"><span class="tour-icon-btn"><i class="bx bx-id-card"></i></span></td>
            </tr>
            <tr class="t-s-other"><td>V-20.111.222</td><td><span class="text-primary">GÓMEZ ARIAS, JOSÉ LUIS</span></td><td>jose.gomez@example.com</td><td class="text-center">1</td><td class="text-center">1</td><td class="text-end"><span class="tour-icon-btn"><i class="bx bx-id-card"></i></span></td></tr>
            <tr class="t-s-other"><td>V-18.765.432</td><td><span class="text-primary">TORRES LUGO, ANA SOFÍA</span></td><td><span class="text-muted">—</span></td><td class="text-center">2</td><td class="text-center">1</td><td class="text-end"><span class="tour-icon-btn"><i class="bx bx-id-card"></i></span></td></tr>
        </tbody>
    </table>
</div>

<div class="tour-window" data-screen="student" hidden>
    <small class="text-primary">‹ Estudiantes</small>
    <div class="d-flex align-items-start gap-2 mt-1 mb-2">
        <div class="me-auto">
            <h3 class="mb-0" id="t-st-title">MARÍA JOSÉ PÉREZ RODRIGUEZ</h3>
            <div class="text-muted small">V-12.345.678</div>
        </div>
        <span class="btn btn-sm btn-outline-primary" id="t-st-edit"><i class="bx bx-edit"></i> Corregir datos</span>
    </div>
    <div class="d-flex gap-3 mb-2" id="t-st-counts">
        <div class="tour-card flex-fill small">
            <div class="fw-semibold mb-1">Datos</div>
            Correo: maria.perez@example.com · Teléfono: 0414-555-0101
        </div>
        <div class="tour-card d-flex gap-4 align-items-center px-3">
            <div><div class="fs-5 fw-semibold">3</div><div class="small text-muted">Inscripciones</div></div>
            <div><div class="fs-5 fw-semibold">2</div><div class="small text-muted">Diplomas vigentes</div></div>
            <div><div class="fs-5 fw-semibold">0</div><div class="small text-muted">Diplomas anulados</div></div>
        </div>
    </div>
    <div class="fw-semibold small mt-2">Inscripciones</div>
    <table class="table table-sm table-striped align-middle mb-2" id="t-st-enr">
        <thead><tr><th>Programa</th><th>Cohorte</th><th>Resultado</th><th>Diploma</th></tr></thead>
        <tbody>
            <tr><td>GESTIÓN DE PROYECTOS <small class="text-muted">· Diplomado</small></td><td><code>DIP-DCYT-GP-7-2026</code></td><td>Aprobado</td><td>Emitido</td></tr>
            <tr><td>ESTADÍSTICA APLICADA <small class="text-muted">· Curso</small></td><td><code>CUR-DCYT-EA-2-2025</code></td><td>Aprobado</td><td>Emitido</td></tr>
            <tr><td>LIDERAZGO <small class="text-muted">· Taller</small></td><td><code>TAL-DAG-LI-1-2026</code></td><td>Pendiente</td><td>—</td></tr>
        </tbody>
    </table>
    <div class="fw-semibold small">Diplomas</div>
    <table class="table table-sm table-striped align-middle" id="t-st-certs">
        <thead><tr><th>Programa</th><th>Código</th><th>Emitido</th><th>Estado</th><th></th></tr></thead>
        <tbody>
            <tr><td>GESTIÓN DE PROYECTOS</td><td><code>K7QM-4XPA-29</code></td><td>15/03/2026</td><td><span class="badge text-bg-success">Vigente</span></td>
                <td class="text-end text-nowrap"><span class="tour-icon-btn"><i class="bx bx-link-external"></i></span> <span class="tour-icon-btn"><i class="bx bxs-file-pdf"></i></span></td></tr>
            <tr><td>ESTADÍSTICA APLICADA</td><td><code>M2PX-7RTA-08</code></td><td>02/12/2025</td><td><span class="badge text-bg-success">Vigente</span></td>
                <td class="text-end text-nowrap"><span class="tour-icon-btn"><i class="bx bx-link-external"></i></span> <span class="tour-icon-btn"><i class="bx bxs-file-pdf"></i></span></td></tr>
        </tbody>
    </table>

    <div class="tour-toast" id="t-st-toast" hidden><strong>Listo</strong>Datos guardados.</div>

    <div class="tour-backdrop" id="t-st-modal" hidden>
        <div class="tour-dialog text-start" style="width:540px">
            <h6 class="mb-2">Corregir datos</h6>
            <div class="alert alert-warning small py-2 mb-2" id="t-st-warn"><i class="bx bx-error"></i>
                Tiene 2 diploma(s) vigente(s): <strong>no cambian</strong>, porque lo emitido no se modifica.
                Si el error está impreso, anúlelo con motivo y vuelva a emitirlo después de corregir.</div>
            <div class="tour-panel">
                <div class="d-flex gap-2" id="t-st-doc">
                    <div><label class="small text-muted d-block">Documento</label><span class="tour-select text-muted">V</span></div>
                    <div class="flex-fill"><label class="small text-muted d-block">Número</label><span class="tour-select d-block text-muted">12345678</span></div>
                </div>
                <div class="small text-muted">Solo un administrador de la UCLA puede corregir el documento.</div>
                <div class="d-flex gap-2">
                    <div class="flex-fill"><label class="small text-muted d-block">Nombres</label><span class="tour-select d-block">María José</span></div>
                    <div class="flex-fill"><label class="small text-muted d-block">Apellidos</label><span class="tour-select d-block" id="t-st-last">Pérez Rodriguez</span></div>
                </div>
            </div>
            <div class="d-flex justify-content-end gap-2 mt-3">
                <span class="btn btn-secondary">Cancelar</span>
                <span class="btn btn-primary" id="t-st-save">Guardar</span>
            </div>
        </div>
    </div>
</div>
HTML;

$nav = [['', 'bx-home-alt', false], ['t-nav-students', 'bx-group', true], ['', 'bx-certification', false], ['', 'bx-palette', false], ['', 'bx-book', false]];

return [
    'html' => help_app($screens, 'Secretaría del decanato', $nav),
    'steps' => [
        [
            'at' => '#t-nav-students',
            'caption' => 'En «Estudiantes» está cada persona inscrita, una sola vez, con todas sus inscripciones y diplomas. Cada organización ve solo a quienes se inscribieron en sus cohortes.',
        ],
        [
            'at' => '#t-s-q', 'click' => true, 'do' => [['text' => ['#t-s-q', 'V-12345678']]],
            'caption' => 'Escriba la cédula, el nombre o el correo.',
        ],
        [
            'at' => '#t-s-btn', 'click' => true, 'do' => [['hide' => '.t-s-other'], ['hide' => '#t-s-recent'], ['show' => '#t-s-found']],
            'caption' => 'Pulse «Buscar».',
        ],
        [
            'at' => '#t-s-row',
            'caption' => 'El resultado dice cuántas inscripciones y diplomas vigentes tiene la persona.',
        ],
        [
            'at' => '#t-s-name', 'click' => true, 'do' => [['screen' => 'student']],
            'caption' => 'Pulse su nombre para abrir la ficha.',
        ],
        [
            'at' => '#t-st-counts',
            'caption' => 'La ficha reúne sus datos de contacto y el resumen de inscripciones y diplomas.',
        ],
        [
            'at' => '#t-st-enr',
            'caption' => 'En «Inscripciones» se ve cada programa que cursó, su resultado y en qué va su diploma.',
        ],
        [
            'at' => '#t-st-certs',
            'caption' => 'En «Diplomas», cada uno con su código y su fecha. Desde aquí se abre su página pública de verificación o se descarga el PDF.',
        ],
        [
            'at' => '#t-st-edit', 'click' => true, 'do' => [['show' => '#t-st-modal']],
            'caption' => '¿Un dato mal escrito? Aquí el segundo apellido no lleva su tilde. Pulse «Corregir datos».',
        ],
        [
            'at' => '#t-st-warn',
            'caption' => 'Atención: corregir la ficha no cambia los diplomas ya emitidos. Si el error está impreso, anule ese diploma con un motivo y vuelva a emitirlo después de corregir.',
        ],
        [
            'at' => '#t-st-doc',
            'caption' => 'El documento solo lo corrige un administrador de la UCLA: es lo que identifica a la persona.',
        ],
        [
            'at' => '#t-st-last', 'click' => true, 'do' => [['text' => ['#t-st-last', 'Pérez Rodríguez']]],
            'caption' => 'Corrija el dato…',
        ],
        [
            'at' => '#t-st-save', 'click' => true,
            'do' => [['hide' => '#t-st-modal'], ['show' => '#t-st-toast'], ['text' => ['#t-st-title', 'MARÍA JOSÉ PÉREZ RODRÍGUEZ']]],
            'caption' => '…y guarde. Si la persona tenía diplomas en preparación, use «Preparar diplomas» en su cohorte para ponerlos al día.',
        ],
    ],
];
