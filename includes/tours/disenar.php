<?php
/**
 * Recorrido «Diseñar el diploma»: réplica del diseñador de una cohorte (PHP/Template_Designer.php?cohort=)
 * con datos de ejemplo. Los textos de botones, avisos y propiedades son los del sistema.
 */

declare(strict_types=1);

$fields = '';
foreach (['nombre', 'documento', 'motivo', 'tipo', 'programa', 'horas', 'cohorte', 'lugar_fecha', 'codigo_verificacion'] as $f) {
    $fields .= '<span class="tour-chip"' . ($f === 'programa' ? ' id="t-p-chip"' : '') . '>{' . $f . '}</span>';
}

$designer = <<<HTML
<div class="tour-window tour-designer" data-screen="designer" hidden>
    <small class="text-primary">‹ Cohortes de GESTIÓN DE PROYECTOS</small>
    <div class="d-flex align-items-center gap-2 mt-1">
        <h3 class="me-auto">Diploma de DIP-DCYT-GP-7-2026</h3>
        <span id="t-d-version" class="d-inline-flex gap-2 align-items-center" hidden>
            <span class="badge text-bg-light border">Versión 1</span>
            <span class="btn btn-sm btn-outline-secondary"><i class="bx bx-show"></i> Vista previa</span>
        </span>
    </div>
    <p class="text-muted small mb-2" id="t-d-note">Los datos del programa y la cohorte son reales; los del participante son de ejemplo.</p>

    <div class="tour-designer-body">
        <div>
            <div class="tour-page" id="t-page">
                <div class="tour-bg"></div>
                <div class="tour-el" id="t-el-logo" style="left:5%;top:6%;width:9%"><img src="{LOGO}" alt="" style="width:100%"></div>
                <div class="tour-el tour-t" style="left:16%;top:7%;width:68%;font-size:9.5px;font-weight:700">UNIVERSIDAD CENTROCCIDENTAL «LISANDRO ALVARADO»</div>
                <div class="tour-el tour-t" style="left:18%;top:13%;width:64%;font-size:9px">DECANATO DE CIENCIAS Y TECNOLOGÍA</div>
                <div class="tour-el tour-t" style="left:18%;top:24%;width:64%;font-size:10px;font-style:italic">otorga el presente certificado a</div>
                <div class="tour-el tour-t tour-name" id="t-el-name" style="left:10%;top:31%;width:80%">MARÍA JOSÉ PÉREZ RODRÍGUEZ</div>
                <div class="tour-el tour-t" style="left:18%;top:41%;width:64%;font-size:9.5px">V-12.345.678</div>
                <div class="tour-el tour-t" id="t-el-reason" style="left:12%;top:48%;width:76%;font-size:9.5px">por haber aprobado el Diplomado</div>
                <div class="tour-el tour-t" id="t-el-program" style="left:12%;top:54%;width:76%;font-size:13px;font-weight:700">GESTIÓN DE PROYECTOS</div>
                <div class="tour-el tour-t" style="left:12%;top:61%;width:76%;font-size:9px">con una duración de 120 horas · Cohorte 7 · 2026</div>
                <div class="tour-el tour-t" style="left:12%;top:67%;width:76%;font-size:8.5px">Barquisimeto, 18 de diciembre de 2026</div>
                <div class="tour-el tour-sig" id="t-el-sig1" style="left:14%;top:79%;width:30%"><span id="t-sig1-name">Casilla 1</span></div>
                <div class="tour-el tour-sig" id="t-el-sig2" style="left:52%;top:79%;width:30%" hidden><span id="t-sig2-name">Casilla 2</span></div>
                <div class="tour-el tour-qrbox" id="t-el-qr" style="left:85%;top:76%;width:10%"></div>
                <div class="tour-el tour-t" style="left:62%;top:92%;width:36%;font-size:7px;text-align:right">Código: K7QM-4XPA-29</div>
            </div>
        </div>

        <div class="tour-panel">
            <div class="tour-card" id="t-d-page">
                <h6>Página</h6>
                <div class="d-flex gap-2">
                    <div class="flex-fill"><label>Tamaño</label><span class="tour-select">Carta</span></div>
                    <div class="flex-fill"><label>Orientación</label><span class="tour-select">Horizontal</span></div>
                </div>
                <label class="mt-1">Fondo <span class="text-muted">(PNG o JPG, hasta 5 MB)</span></label>
                <span class="tour-file" id="t-d-bg"><span class="tour-file-btn">Elegir archivo</span> <span id="t-d-bg-name">Ninguno</span></span>
            </div>
            <div class="tour-card" id="t-d-add">
                <h6>Agregar</h6>
                <div class="d-flex flex-wrap gap-1">
                    <span class="btn btn-sm btn-outline-primary"><i class="bx bx-text"></i> Texto</span>
                    <span class="btn btn-sm btn-outline-primary" id="t-add-sig"><i class="bx bx-pen"></i> Firma</span>
                    <span class="btn btn-sm btn-outline-primary"><i class="bx bx-image"></i> Logo</span>
                    <span class="btn btn-sm btn-outline-primary"><i class="bx bx-qr"></i> QR</span>
                </div>
            </div>
            <div class="tour-card" id="t-props">
                <h6>Propiedades</h6>
                <p class="text-muted mb-0" id="t-props-empty">Seleccione un elemento del diploma.</p>
                <div id="t-props-text" hidden>
                    <label>Texto</label>
                    <div class="tour-textarea" id="t-p-text">{nombre}</div>
                    <div class="d-flex flex-wrap gap-1 mt-1" id="t-p-chips">{$fields}</div>
                    <div class="d-flex gap-2 mt-2" id="t-p-style">
                        <div><label>Tamaño (pt)</label><span class="tour-select" id="t-p-size">20</span></div>
                        <div><label>Alineación</label><span class="tour-select">Centro</span></div>
                        <div><label>Grosor</label><span class="tour-select">Negrita</span></div>
                        <div><label>Color</label><span class="tour-color"></span></div>
                    </div>
                </div>
            </div>
            <div class="tour-card" id="t-signers">
                <h6>Quién firma</h6>
                <label>Casilla 1</label>
                <span class="tour-select d-block" id="t-s1">— Sin asignar —</span>
                <div id="t-s2-box" hidden>
                    <label class="mt-1">Casilla 2</label>
                    <span class="tour-select d-block" id="t-s2">— Sin asignar —</span>
                </div>
            </div>
            <span class="btn btn-primary w-100" id="t-d-save">Guardar diseño</span>
        </div>
    </div>

    <div class="tour-toast" id="t-d-toast" hidden><strong>Listo</strong>Diseño guardado (versión 1).</div>
</div>
HTML;

return [
    'html' => help_app(help_cohorts_screen() . str_replace('{LOGO}', e(url('Images/logo_UCLA.png')), $designer)),
    'steps' => [
        [
            'at' => '#t-go-design', 'click' => true, 'do' => [['screen' => 'designer']],
            'caption' => 'En «Programas y cohortes», abra el programa y, en la fila de la cohorte, pulse el botón de diseño (la paleta).',
        ],
        [
            'at' => '#t-d-note',
            'caption' => 'Cada cohorte tiene su propio diseño. Si aún no lo tiene, el sistema parte de una plantilla base. Los datos del programa son los reales; los del participante, de ejemplo.',
        ],
        [
            'at' => '#t-d-bg', 'click' => true, 'do' => [['add' => ['#t-page', 'has-bg']], ['text' => ['#t-d-bg-name', 'diploma-ucla.png']]],
            'caption' => 'En «Página», elija el tamaño y la orientación. Si la UCLA tiene un diploma con su marco y sus sellos, súbalo como «Fondo»: el sistema escribe los datos encima.',
        ],
        [
            'at' => '#t-el-name', 'click' => true,
            'do' => [['add' => ['#t-el-name', 'is-selected']], ['hide' => '#t-props-empty'], ['show' => '#t-props-text']],
            'caption' => 'Pulse un elemento del diploma para seleccionarlo: sus propiedades aparecen a la derecha.',
        ],
        [
            'at' => '#t-p-text',
            'caption' => 'Un texto mezcla palabras fijas y campos entre llaves, como {nombre}. Al emitir, cada campo se reemplaza con los datos de cada participante.',
        ],
        [
            'at' => '#t-p-chips',
            'caption' => 'Para agregar un campo, pulse su botón: se inserta donde esté el cursor. Al pasar el ratón sobre un botón se ve qué dato trae.',
        ],
        [
            'at' => '#t-p-style', 'do' => [['add' => ['#t-el-name', 'is-bigger']], ['text' => ['#t-p-size', '24']]],
            'caption' => 'Ajuste el tamaño, la alineación, la letra, el grosor y el color. El cambio se ve al instante en el diploma.',
        ],
        [
            'at' => '#t-el-qr', 'click' => true,
            'do' => [['remove' => ['#t-el-name', 'is-selected']], ['add' => ['#t-el-qr', 'is-selected']], ['add' => ['#t-el-qr', 'is-moved']], ['hide' => '#t-props-text'], ['show' => '#t-props-empty']],
            'caption' => 'Arrastre cualquier elemento para ubicarlo. Con un elemento seleccionado, las flechas del teclado lo mueven 0,5 mm (con Mayús, 5 mm).',
        ],
        [
            'at' => '#t-add-sig', 'click' => true,
            'do' => [['remove' => ['#t-el-qr', 'is-selected']], ['show' => '#t-el-sig2'], ['show' => '#t-s2-box']],
            'caption' => 'Con «Agregar» se suman textos, firmas, logos o el QR. Aquí agregamos una segunda casilla de firma.',
        ],
        [
            'at' => '#t-signers', 'click' => true,
            'do' => [
                ['text' => ['#t-s1', 'Dr. Pedro Linares · Decano']], ['text' => ['#t-s2', 'MSc. Carla Ruiz · Coordinadora']],
                ['text' => ['#t-sig1-name', 'Dr. Pedro Linares · Decano']], ['text' => ['#t-sig2-name', 'MSc. Carla Ruiz · Coordinadora']],
            ],
            'caption' => 'En «Quién firma», asigne una persona a cada casilla. Solo aparecen los firmantes vigentes de la organización, de toda la universidad y, si avala, de la aliada.',
        ],
        [
            'at' => '#t-d-save',
            'caption' => 'Todo diploma debe mostrar {nombre}, {programa}, {codigo_verificacion} y el código QR. Si falta alguno, el sistema lo avisa antes de guardar.',
        ],
        [
            'at' => '#t-d-save', 'click' => true,
            'do' => [['show' => '#t-d-toast'], ['show' => '#t-d-version'], ['text' => ['#t-d-save', 'Guardar como versión 2']]],
            'caption' => 'Pulse «Guardar diseño».',
        ],
        [
            'at' => '#t-d-version', 'do' => [['hide' => '#t-d-toast']],
            'caption' => 'Cada cambio guardado es una versión nueva: los diplomas ya emitidos conservan el diseño con el que se emitieron. «Vista previa» muestra el PDF con datos de ejemplo.',
        ],
    ],
];
