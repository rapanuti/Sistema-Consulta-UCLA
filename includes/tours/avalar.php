<?php
/**
 * Recorrido «Avalar diplomas (aliadas)»: réplica del portal de la aliada (PHP/Partner_Endorsements.php)
 * con datos de ejemplo. Los textos de botones y avisos son los del sistema.
 */

declare(strict_types=1);

$people = [
    1 => ['PÉREZ RODRÍGUEZ, MARÍA JOSÉ', 'V-12.345.678'],
    2 => ['GÓMEZ ARÍAS, JOSÉ LUIS', 'V-20.111.222'],
    3 => ['TORRES LUGO, ANA SOFÍA', 'V-18.765.432'],
];
$rows = '';
foreach ($people as $n => [$name, $doc]) {
    $rows .= <<<HTML
        <tr id="t-p{$n}">
            <td><span class="tour-check is-checked" id="t-p{$n}-check"></span></td>
            <td>{$name}</td>
            <td class="text-nowrap">{$doc}</td>
            <td>Participante · Aprobado</td>
            <td class="text-end"><span class="tour-icon-btn" id="t-p{$n}-eye"><i class="bx bx-show"></i></span></td>
        </tr>
HTML;
}

$portal = <<<HTML
<div class="tour-window" data-screen="partner">
    <h3 class="mb-1">Diplomas por avalar</h3>
    <p class="text-muted small mb-3">Revise cada diploma (<i class="bx bx-show"></i>) y avale los que estén correctos. Si un dato está mal, recházelo indicando el motivo:
        la UCLA lo corrige y se lo vuelve a enviar. Un diploma solo se emite con su aval.</p>
    <div class="alert alert-light border small" id="t-p-empty" hidden>No hay diplomas esperando su aval.</div>
    <div class="tour-card p-3" id="t-p-card">
        <div class="d-flex align-items-start gap-2 mb-2" id="t-p-head">
            <div class="me-auto">
                <div class="fw-bold">GESTIÓN DE PROYECTOS</div>
                <small class="text-muted"><code>DIP-DCYT-GP-7-2026</code> · DECANATO DE CIENCIAS Y TECNOLOGÍA · avala ACADEMIA DE EJEMPLO</small>
            </div>
            <span class="badge text-bg-warning"><span id="t-p-count">3</span> por avalar</span>
        </div>
        <table class="table table-sm align-middle mb-3">
            <thead><tr><th style="width:2rem"><span class="tour-check is-checked" id="t-p-all"></span></th><th>Participante</th><th>Documento</th><th>Participación</th><th class="text-end">Diploma</th></tr></thead>
            <tbody>{$rows}</tbody>
        </table>
        <div class="d-flex gap-2 align-items-end">
            <div class="flex-fill">
                <label class="small text-muted d-block">Motivo del rechazo (solo si rechaza)</label>
                <span class="tour-select d-block" id="t-p-reason"><span class="text-muted">Ej.: el segundo apellido está mal escrito</span></span>
            </div>
            <span class="btn btn-sm btn-outline-danger" id="t-p-reject">Rechazar seleccionados</span>
            <span class="btn btn-sm btn-success" id="t-p-approve">Avalar seleccionados</span>
        </div>
    </div>

    <div class="tour-toast" id="t-toast-reject" hidden><strong>Listo</strong>Rechazados 1 diploma(s). La UCLA verá el motivo.</div>
    <div class="tour-toast" id="t-toast-approve" hidden><strong>Listo</strong>Avalados 2 diploma(s). La UCLA ya puede emitirlos.</div>

    <div class="tour-backdrop" id="t-preview" hidden>
        <div class="d-flex flex-column align-items-end gap-2">
            <span class="btn btn-sm btn-light" id="t-preview-close"><i class="bx bx-x"></i> Cerrar</span>
            <div class="tour-diploma" id="t-preview-doc">
                <div class="small">Universidad Centroccidental «Lisandro Alvarado»</div>
                <div class="small text-muted">Decanato de Ciencias y Tecnología · con el aval de Academia de Ejemplo</div>
                <div class="mt-2">otorga a</div>
                <div class="tour-diploma-name">JOSÉ LUIS GÓMEZ ARÍAS</div>
                <div class="small">V-20.111.222</div>
                <div class="mt-2 small">el presente certificado por haber aprobado el Diplomado</div>
                <div class="fw-bold">GESTIÓN DE PROYECTOS</div>
                <div class="small">con una duración de 120 horas</div>
                <div class="tour-sign">Decano</div>
                <div class="tour-qr"></div>
            </div>
        </div>
    </div>

    <div class="tour-backdrop" id="t-confirm" hidden>
        <div class="tour-dialog">
            <p>¿Avalar los diplomas seleccionados?</p>
            <div class="d-flex justify-content-center gap-2">
                <span class="btn btn-secondary">Cancelar</span>
                <span class="btn btn-primary" id="t-confirm-yes">Confirmar</span>
            </div>
        </div>
    </div>
</div>
HTML;

$nav = [['t-nav-pending', 'bx-check-shield', true], ['t-nav-issued', 'bx-certification', false]];

return [
    'html' => help_app($portal, 'Academia de Ejemplo', $nav),
    'steps' => [
        [
            'at' => '#t-nav-pending',
            'caption' => 'La aliada entra con su propio usuario. Cuando la UCLA prepara los diplomas de una cohorte que ella avala, aparecen en «Diplomas por avalar».',
        ],
        [
            'at' => '#t-p-head',
            'caption' => 'Los diplomas están agrupados por cohorte: el programa, su código y la dependencia de la UCLA que lo ofrece.',
        ],
        [
            'at' => '#t-p2-eye', 'click' => true, 'do' => [['show' => '#t-preview']],
            'caption' => 'Revise cada diploma con el botón del ojo.',
        ],
        [
            'at' => '#t-preview-doc',
            'caption' => 'Compruebe el nombre, el documento, el programa y las horas. Aquí el segundo apellido está mal escrito: es «Arias», sin tilde.',
        ],
        [
            'at' => '#t-preview-close', 'click' => true, 'do' => [['hide' => '#t-preview']], 'hold' => 2600,
            'caption' => 'Cierre la vista.',
        ],
        [
            'at' => '#t-p-all', 'click' => true, 'do' => [['remove' => ['.tour-check', 'is-checked']]],
            'caption' => 'Para rechazar solo ese diploma, quite primero la marca de todos…',
        ],
        [
            'at' => '#t-p2-check', 'click' => true, 'do' => [['add' => ['#t-p2-check', 'is-checked']]], 'hold' => 2800,
            'caption' => '…y marque únicamente el que tiene el error.',
        ],
        [
            'at' => '#t-p-reason', 'do' => [['text' => ['#t-p-reason', 'El segundo apellido es Arias, sin tilde.']]],
            'caption' => 'Escriba el motivo del rechazo. Es obligatorio: la UCLA lo necesita para saber qué corregir.',
        ],
        [
            'at' => '#t-p-reject', 'click' => true,
            'do' => [
                ['hide' => '#t-p2'], ['text' => ['#t-p-count', '2']], ['add' => ['.tour-check', 'is-checked']], ['show' => '#t-toast-reject'],
                ['text' => ['#t-p-reason', 'Ej.: el segundo apellido está mal escrito']], ['add' => ['#t-p-reason', 'text-muted']],
            ],
            'caption' => 'Pulse «Rechazar seleccionados». La UCLA ve el motivo en su pantalla de emisión, corrige el dato y le vuelve a enviar el diploma.',
        ],
        [
            'at' => '#t-p-approve', 'click' => true, 'do' => [['hide' => '#t-toast-reject'], ['show' => '#t-confirm']],
            'caption' => 'Los demás están bien y siguen marcados: pulse «Avalar seleccionados».',
        ],
        [
            'at' => '#t-confirm-yes', 'click' => true,
            'do' => [['hide' => '#t-confirm'], ['hide' => '#t-p-card'], ['show' => '#t-p-empty'], ['show' => '#t-toast-approve']],
            'caption' => 'Confirme. Listo: la UCLA ya puede emitir esos diplomas.',
        ],
        [
            'at' => '#t-nav-issued', 'do' => [['hide' => '#t-toast-approve']],
            'caption' => 'En «Diplomas emitidos» la aliada consulta los diplomas que ya se emitieron con su aval.',
        ],
    ],
];
