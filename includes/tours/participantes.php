<?php
/**
 * Recorrido «Inscribir participantes»: réplica de PHP/Enrollments.php con datos de ejemplo, incluida la
 * carga masiva con la planilla CSV. Los textos de botones, avisos y errores son los del sistema.
 */

declare(strict_types=1);

require_once __DIR__ . '/../enrollments.php';

$max = CSV_MAX_ROWS;

$imported = [
    2 => ['GÓMEZ ARIAS, JOSÉ LUIS', 'jose.gomez@example.com', 'V-20.111.222'],
    3 => ['TORRES LUGO, ANA SOFÍA', '', 'V-18.765.432'],
    4 => ['MÉNDEZ SILVA, LUIS ALBERTO', 'luis.mendez@example.com', 'V-22.333.444'],
    5 => ['ROJAS PIÑA, CARMEN ELENA', '', 'E-81.234.567'],
];
$rows = '';
foreach ($imported as $n => [$name, $mail, $doc]) {
    $mailHtml = $mail !== '' ? '<br><small class="text-muted">' . $mail . '</small>' : '';
    $rows .= <<<HTML
        <tr class="t-imported" hidden>
            <td>{$name}{$mailHtml}</td>
            <td class="text-nowrap">{$doc}</td>
            <td>Participante</td>
            <td><span class="badge text-bg-light border t-out-pending" id="t-r{$n}-out">Pendiente</span><span class="badge text-bg-success t-out-approved" hidden>Aprobado</span></td>
            <td id="t-r{$n}-grade">—</td>
            <td id="t-r{$n}-att">—</td>
            <td class="text-end"><span class="tour-icon-btn" id="t-r{$n}-edit"><i class="bx bx-edit"></i></span></td>
        </tr>
HTML;
}

$sheet = '';
$sheetRows = [
    ['V', '20111222', 'José Luis', 'Gómez Arias', 'jose.gomez@example.com', 'Participante', 'Pendiente'],
    ['V', '18765432', 'Ana Sofía', 'Torres Lugo', '', 'Participante', 'Pendiente'],
    ['V', '', 'Luis Alberto', 'Méndez Silva', 'luis.mendez@example.com', 'Participante', 'Pendiente'],
    ['E', '81234567', 'Carmen Elena', 'Rojas Piña', '', 'Participante', 'Pendiente'],
];
foreach ($sheetRows as $i => $r) {
    $sheet .= '<tr><th>' . ($i + 2) . '</th>';
    foreach ($r as $c => $value) {
        $sheet .= '<td' . ($i + 2 === 4 && $c === 1 ? ' class="is-error"' : '') . '>' . $value . '</td>';
    }
    $sheet .= '</tr>';
}

$people = <<<HTML
<div class="tour-window" data-screen="people" hidden>
    <small class="text-primary">‹ Cohortes de GESTIÓN DE PROYECTOS</small>
    <div class="d-flex align-items-center gap-2 mt-1 mb-1">
        <h3 class="me-auto">Participantes</h3>
        <span class="btn btn-sm btn-outline-secondary" id="t-csv"><i class="bx bx-download"></i> Plantilla CSV</span>
        <span class="btn btn-sm btn-outline-primary" id="t-import"><i class="bx bx-upload"></i> Cargar planilla</span>
        <span class="btn btn-sm btn-primary" id="t-add"><i class="bx bx-plus"></i> Agregar</span>
    </div>
    <p class="text-muted small mb-2"><code>DIP-DCYT-GP-7-2026</code> · Diplomado · Decanato de Ciencias y Tecnología</p>
    <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
        <span class="d-inline-flex gap-2" id="t-outcomes">
            <span class="badge text-bg-light border">Pendiente: <span id="t-n-pending">0</span></span>
            <span class="badge text-bg-light border">Aprobado: <span id="t-n-approved">0</span></span>
            <span class="badge text-bg-light border">Asistió: 0</span>
            <span class="badge text-bg-light border">No aprobado: 0</span>
            <span class="badge text-bg-light border">Retirado: 0</span>
        </span>
        <span class="btn btn-sm btn-success ms-auto" id="t-approve" hidden>Aprobar pendientes (<span id="t-n-approve">4</span>)</span>
    </div>
    <table class="table table-striped align-middle">
        <thead><tr><th>Participante</th><th>Documento</th><th>Participación</th><th>Resultado</th><th>Nota</th><th>Asistencia</th><th class="text-end">Acciones</th></tr></thead>
        <tbody>
            <tr id="t-empty"><td colspan="7" class="text-center text-muted">Todavía no hay participantes.</td></tr>
            <tr id="t-r1" hidden>
                <td>PÉREZ RODRÍGUEZ, MARÍA JOSÉ<br><small class="text-muted">maria.perez@example.com</small></td>
                <td class="text-nowrap">V-12.345.678</td>
                <td>Participante</td>
                <td><span class="badge text-bg-light border t-out-pending">Pendiente</span><span class="badge text-bg-success t-out-approved" hidden>Aprobado</span></td>
                <td>—</td><td>—</td>
                <td class="text-end"><span class="tour-icon-btn"><i class="bx bx-edit"></i></span></td>
            </tr>
            {$rows}
        </tbody>
    </table>
    <p class="small text-muted mb-0" id="t-total" hidden>Mostrando 1 a 5 de 26 participantes</p>

    <div class="tour-toast" id="t-toast-add" hidden><strong>Listo</strong>Participante agregado: MARÍA JOSÉ PÉREZ RODRÍGUEZ.</div>
    <div class="tour-toast is-error" id="t-toast-error" hidden><strong>Error</strong>No se importó nada. Corrija la planilla: Fila 4: documento no válido.</div>
    <div class="tour-toast" id="t-toast-import" hidden><strong>Listo</strong>Planilla importada: 25 inscritos (25 personas nuevas).</div>
    <div class="tour-toast" id="t-toast-result" hidden><strong>Listo</strong>Resultado guardado.</div>
    <div class="tour-toast" id="t-toast-approve" hidden><strong>Listo</strong>Aprobados 25 participantes pendientes.</div>

    <div class="tour-backdrop" id="t-m-add" hidden>
        <div class="tour-dialog text-start" style="width:520px">
            <h6 class="mb-3">Agregar inscripción</h6>
            <div class="tour-panel">
                <div class="d-flex gap-2">
                    <div><label class="small text-muted d-block">Documento</label><span class="tour-select">V</span></div>
                    <div class="flex-fill"><label class="small text-muted d-block">Número</label><span class="tour-select d-block" id="t-a-doc">&nbsp;</span></div>
                    <div class="flex-fill"><label class="small text-muted d-block">Correo (opcional)</label><span class="tour-select d-block" id="t-a-mail">&nbsp;</span></div>
                </div>
                <div class="d-flex gap-2">
                    <div class="flex-fill"><label class="small text-muted d-block">Nombres</label><span class="tour-select d-block" id="t-a-first">&nbsp;</span></div>
                    <div class="flex-fill"><label class="small text-muted d-block">Apellidos</label><span class="tour-select d-block" id="t-a-last">&nbsp;</span></div>
                </div>
                <div class="d-flex gap-2">
                    <div class="flex-fill"><label class="small text-muted d-block">Participación</label><span class="tour-select d-block">Participante</span></div>
                    <div class="flex-fill"><label class="small text-muted d-block">Resultado</label><span class="tour-select d-block">Pendiente</span></div>
                </div>
                <p class="small text-muted mb-0">Si el documento ya está registrado, se usa esa ficha y su nombre (el de diplomas anteriores).</p>
            </div>
            <div class="d-flex justify-content-end gap-2 mt-3">
                <span class="btn btn-secondary">Cancelar</span>
                <span class="btn btn-primary" id="t-a-submit">Agregar</span>
            </div>
        </div>
    </div>

    <div class="tour-backdrop" id="t-m-sheet" hidden>
        <div class="tour-sheet" id="t-sheet">
            <div class="tour-sheet-bar"><i class="bx bx-spreadsheet"></i> plantilla_participantes.csv — Excel o LibreOffice</div>
            <table>
                <tr><th></th><th>A</th><th>B</th><th>C</th><th>D</th><th>E</th><th>F</th><th>G</th></tr>
                <tr><th>1</th><td><b>tipo_documento</b></td><td><b>numero_documento</b></td><td><b>nombres</b></td><td><b>apellidos</b></td><td><b>correo</b></td><td><b>participacion</b></td><td><b>resultado</b></td></tr>
                {$sheet}
            </table>
        </div>
    </div>

    <div class="tour-backdrop" id="t-m-import" hidden>
        <div class="tour-dialog text-start" style="width:440px">
            <h6>Cargar planilla de participantes</h6>
            <ol class="small ps-3 mb-2">
                <li>Descargue la plantilla CSV y ábrala con Excel o LibreOffice.</li>
                <li>Complete una fila por participante. Obligatorio: número de documento, nombres y apellidos.</li>
                <li>Guárdela como CSV y súbala aquí.</li>
            </ol>
            <span class="tour-file d-block"><span class="tour-file-btn">Elegir archivo</span> <span id="t-i-file">participantes_cohorte7.csv</span></span>
            <p class="small text-muted mt-1 mb-0">Hasta {$max} participantes. Si alguna fila tiene un error, no se importa nada y se indica qué corregir.</p>
            <div class="d-flex justify-content-end gap-2 mt-3">
                <span class="btn btn-secondary">Cancelar</span>
                <span class="btn btn-primary" id="t-i-submit">Importar</span>
            </div>
        </div>
    </div>

    <div class="tour-backdrop" id="t-m-result" hidden>
        <div class="tour-dialog text-start" style="width:360px">
            <h6 class="mb-3">Resultado</h6>
            <div class="tour-panel">
                <div><label class="small text-muted d-block">Resultado</label><span class="tour-select d-block" id="t-res-out">Aprobado</span></div>
                <div class="d-flex gap-2">
                    <div class="flex-fill"><label class="small text-muted d-block">Nota (0–100)</label><span class="tour-select d-block">92</span></div>
                    <div class="flex-fill"><label class="small text-muted d-block">Asistencia (%)</label><span class="tour-select d-block">95</span></div>
                </div>
            </div>
            <div class="d-flex justify-content-end gap-2 mt-3">
                <span class="btn btn-secondary">Cancelar</span>
                <span class="btn btn-primary" id="t-res-save">Guardar</span>
            </div>
        </div>
    </div>

    <div class="tour-backdrop" id="t-m-confirm" hidden>
        <div class="tour-dialog">
            <p>¿Marcar como aprobados a los 25 participantes pendientes?</p>
            <div class="d-flex justify-content-center gap-2">
                <span class="btn btn-secondary">Cancelar</span>
                <span class="btn btn-primary" id="t-confirm-yes">Confirmar</span>
            </div>
        </div>
    </div>
</div>
HTML;

return [
    'html' => help_app(help_cohorts_screen(0) . $people),
    'steps' => [
        [
            'at' => '#t-go-people', 'click' => true, 'do' => [['screen' => 'people']],
            'caption' => 'En «Programas y cohortes», abra el programa y, en la fila de la cohorte, pulse el número de participantes.',
        ],
        [
            'at' => '#t-add', 'click' => true, 'do' => [['show' => '#t-m-add']],
            'caption' => 'Para inscribir a una sola persona, pulse «Agregar».',
        ],
        [
            'at' => '#t-a-doc',
            'do' => [
                ['text' => ['#t-a-doc', '12345678']], ['text' => ['#t-a-mail', 'maria.perez@example.com']],
                ['text' => ['#t-a-first', 'María José']], ['text' => ['#t-a-last', 'Pérez Rodríguez']],
            ],
            'caption' => 'Escriba el documento, los nombres y los apellidos. El correo es opcional: sirve para enviarle el enlace de su diploma. Si la cédula ya está registrada, se usa esa ficha.',
        ],
        [
            'at' => '#t-a-submit', 'click' => true, 'hold' => 3400,
            'do' => [['hide' => '#t-m-add'], ['hide' => '#t-empty'], ['show' => '#t-r1'], ['show' => '#t-toast-add'], ['text' => ['#t-n-pending', '1']]],
            'caption' => 'Pulse «Agregar»: la persona queda inscrita con resultado «Pendiente».',
        ],
        [
            'at' => '#t-csv', 'click' => true, 'do' => [['hide' => '#t-toast-add'], ['show' => '#t-m-sheet']],
            'caption' => 'Para inscribir a muchas personas de una vez, descargue la «Plantilla CSV».',
        ],
        [
            'at' => '#t-sheet',
            'caption' => 'Ábrala con Excel o LibreOffice y complete una fila por participante: documento, nombres, apellidos y, si quiere, correo, participación y resultado. Guárdela como CSV.',
        ],
        [
            'at' => '#t-import', 'click' => true, 'do' => [['hide' => '#t-m-sheet'], ['show' => '#t-m-import']],
            'caption' => 'De vuelta en el sistema, pulse «Cargar planilla» y elija el archivo.',
        ],
        [
            'at' => '#t-i-submit', 'click' => true, 'do' => [['hide' => '#t-m-import'], ['show' => '#t-toast-error']],
            'caption' => 'Pulse «Importar». Si una fila tiene un error, no se importa nada y el sistema dice en qué fila y qué corregir: nunca queda una carga a medias.',
        ],
        [
            'at' => '#t-import', 'click' => true,
            'do' => [['hide' => '#t-toast-error'], ['text' => ['#t-i-file', 'participantes_cohorte7 (corregida).csv']], ['show' => '#t-m-import']],
            'caption' => 'Aquí a la fila 4 le faltaba la cédula. Corrija la planilla y vuelva a cargarla.',
        ],
        [
            'at' => '#t-i-submit', 'click' => true,
            'do' => [
                ['hide' => '#t-m-import'], ['show' => '.t-imported'], ['show' => '#t-total'], ['show' => '#t-toast-import'],
                ['text' => ['#t-n-pending', '26']], ['show' => '#t-approve'], ['text' => ['#t-n-approve', '26']],
            ],
            'caption' => 'Listo: 25 inscritos más. Quien ya estaba registrado conserva su ficha y su nombre.',
        ],
        [
            'at' => '#t-r2-edit', 'click' => true, 'do' => [['hide' => '#t-toast-import'], ['show' => '#t-m-result']],
            'caption' => 'Al terminar la cohorte, registre el resultado de cada persona con el botón de editar.',
        ],
        [
            'at' => '#t-res-out',
            'caption' => 'Elija aprobado, asistió, no aprobado o retirado y, si las tiene, la nota y la asistencia.',
        ],
        [
            'at' => '#t-res-save', 'click' => true,
            'do' => [
                ['hide' => '#t-m-result'], ['hide' => '#t-r2-out'], ['show' => '#t-r2-out + .t-out-approved'], ['text' => ['#t-r2-grade', '92']], ['text' => ['#t-r2-att', '95 %']],
                ['show' => '#t-toast-result'], ['text' => ['#t-n-pending', '25']], ['text' => ['#t-n-approved', '1']], ['text' => ['#t-n-approve', '25']],
            ],
            'caption' => 'Pulse «Guardar».',
        ],
        [
            'at' => '#t-approve', 'click' => true, 'do' => [['hide' => '#t-toast-result'], ['show' => '#t-m-confirm']],
            'caption' => 'Si casi todos aprobaron, «Aprobar pendientes» los marca de una vez. Después corrija, uno por uno, a quien no aprobó.',
        ],
        [
            'at' => '#t-confirm-yes', 'click' => true,
            'do' => [
                ['hide' => '#t-m-confirm'], ['hide' => '.t-out-pending'], ['show' => '.t-out-approved'], ['hide' => '#t-approve'],
                ['text' => ['#t-n-pending', '0']], ['text' => ['#t-n-approved', '26']], ['show' => '#t-toast-approve'],
            ],
            'caption' => 'Confirme.',
        ],
        [
            'at' => '#t-outcomes', 'do' => [['hide' => '#t-toast-approve']],
            'caption' => 'Solo quienes aprobaron o asistieron reciben diploma. Con los resultados listos, siga con el diseño del diploma y la emisión.',
        ],
    ],
];
