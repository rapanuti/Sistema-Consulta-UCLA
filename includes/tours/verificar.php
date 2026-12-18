<?php
/**
 * Recorrido «Verificar un diploma»: réplica de la parte pública (Verify.php y Search.php) con datos de
 * ejemplo. Los textos de botones y avisos son los del sistema.
 */

declare(strict_types=1);

$screens = <<<HTML
<div data-screen="verify">
    <div class="tour-public-card mx-auto" style="max-width:520px">
        <h4 class="mb-1">Verificar un diploma</h4>
        <p class="text-muted small">Escriba el código de verificación impreso en el diploma o escanee su código QR.</p>
        <div class="d-flex gap-2">
            <span class="tour-select flex-fill fs-5 py-2 text-center" id="t-v-code"><span class="text-muted">XXXX-XXXX-XX</span></span>
            <span class="btn btn-primary btn-lg" id="t-v-btn">Verificar</span>
        </div>
    </div>
    <div class="d-flex justify-content-center gap-4 mt-4 small text-muted" id="t-v-ways">
        <div class="text-center"><div class="tour-qrbox mx-auto mb-1" style="position:static;width:56px"></div>El QR del diploma abre su página</div>
        <div class="text-center"><div class="fs-4"><i class="bx bx-keyboard"></i></div>O se escribe el código</div>
    </div>
</div>

<div data-screen="result" hidden>
    <div class="d-flex gap-3">
        <div style="flex:1 1 0">
            <div class="tour-status is-valid mb-2" id="t-r-banner">
                <i class="bx bxs-badge-check" id="t-r-icon"></i>
                <div id="t-r-valid"><strong>Diploma válido.</strong> Fue emitido por la UCLA y no ha sido anulado.</div>
                <div id="t-r-revoked" hidden><strong>Diploma anulado</strong> el 20 de marzo de 2026. No tiene validez.<br><span class="text-decoration-underline">Ver el diploma que lo reemplaza</span></div>
            </div>
            <div class="tour-diploma tour-diploma-sm" id="t-r-diploma">
                <div class="small">Universidad Centroccidental «Lisandro Alvarado»</div>
                <div class="small text-muted">Decanato de Ciencias y Tecnología</div>
                <div class="mt-2 small">otorga a</div>
                <div class="tour-diploma-name">MARÍA JOSÉ PÉREZ RODRÍGUEZ</div>
                <div class="small">V-12.345.678</div>
                <div class="mt-2 small">el presente certificado por haber aprobado el Diplomado</div>
                <div class="fw-bold">GESTIÓN DE PROYECTOS</div>
                <div class="small">con una duración de 120 horas</div>
                <div class="tour-sign">Decano</div>
                <div class="tour-qr"></div>
            </div>
        </div>
        <div class="tour-public-card small" style="width:330px">
            <h5 class="mb-2">MARÍA JOSÉ PÉREZ RODRÍGUEZ</h5>
            <dl class="tour-facts mb-2" id="t-r-facts">
                <dt>Cédula</dt><dd>V-•••••678</dd>
                <dt>Diplomado</dt><dd>GESTIÓN DE PROYECTOS · 120 horas</dd>
                <dt>Organización</dt><dd>DECANATO DE CIENCIAS Y TECNOLOGÍA</dd>
                <dt>Emitido</dt><dd>15 de marzo de 2026</dd>
                <dt>Código de verificación</dt><dd><code>K7QM-4XPA-29</code></dd>
                <dt>Registro</dt><dd>Libro 1, folio 1, renglón 1</dd>
            </dl>
            <div class="d-grid gap-1" id="t-r-actions">
                <span class="btn btn-sm btn-primary"><i class="bx bxs-file-pdf"></i> Descargar PDF</span>
                <span class="btn btn-sm btn-outline-primary"><i class="bx bxl-linkedin-square"></i> Agregar a LinkedIn</span>
                <span class="btn btn-sm btn-light"><i class="bx bx-link"></i> Copiar enlace</span>
            </div>
        </div>
    </div>
</div>

<div data-screen="search" hidden>
    <div class="tour-public-card mx-auto" style="max-width:640px">
        <h4 class="mb-1">Buscar diplomas por cédula</h4>
        <p class="text-muted small">Escriba la cédula completa. Se muestran solo los diplomas vigentes emitidos en este sistema.</p>
        <div class="d-flex gap-2">
            <span class="tour-select fs-6 py-2">V</span>
            <span class="tour-select flex-fill fs-6 py-2" id="t-q-number"><span class="text-muted">Ej.: 12345678</span></span>
            <span class="btn btn-primary" id="t-q-btn">Buscar</span>
        </div>
        <div id="t-q-results" hidden>
            <hr>
            <p class="mb-2"><strong>MARÍA JOSÉ PÉREZ RODRÍGUEZ</strong> · V-•••••678</p>
            <div class="tour-list">
                <div class="tour-list-item"><i class="bx bxs-badge-check text-success fs-3"></i><span class="me-auto"><strong>Diplomado «GESTIÓN DE PROYECTOS»</strong><br><small class="text-muted">DECANATO DE CIENCIAS Y TECNOLOGÍA · 15 de marzo de 2026</small></span><i class="bx bx-chevron-right"></i></div>
                <div class="tour-list-item"><i class="bx bxs-badge-check text-success fs-3"></i><span class="me-auto"><strong>Curso «ESTADÍSTICA APLICADA»</strong><br><small class="text-muted">DECANATO DE CIENCIAS Y TECNOLOGÍA · 2 de diciembre de 2025</small></span><i class="bx bx-chevron-right"></i></div>
            </div>
        </div>
    </div>
</div>
HTML;

return [
    'html' => help_public($screens),
    'steps' => [
        [
            'at' => '#t-v-ways',
            'caption' => 'Cualquier persona —una empresa, otra universidad— puede comprobar un diploma sin usuario ni clave: escaneando su código QR o escribiendo su código.',
        ],
        [
            'at' => '#t-v-code', 'click' => true, 'do' => [['text' => ['#t-v-code', 'K7QM-4XPA-29']]],
            'caption' => 'En «Verificar código», escriba el código de verificación impreso en el diploma.',
        ],
        [
            'at' => '#t-v-btn', 'click' => true, 'do' => [['screen' => 'result']],
            'caption' => 'Pulse «Verificar».',
        ],
        [
            'at' => '#t-r-banner',
            'caption' => '«Diploma válido» significa que lo emitió la UCLA y no ha sido anulado. Debajo se ve el diploma tal como se emitió.',
        ],
        [
            'at' => '#t-r-facts',
            'caption' => 'Al lado están los datos registrados: programa, organización, fecha, código y lugar en el libro. La cédula se muestra oculta en parte, para proteger a la persona.',
        ],
        [
            'at' => '#t-r-actions',
            'caption' => 'El titular puede descargar su PDF, agregarlo a su perfil de LinkedIn o copiar el enlace para compartirlo.',
        ],
        [
            'at' => '#t-r-banner',
            'do' => [['remove' => ['#t-r-banner', 'is-valid']], ['add' => ['#t-r-banner', 'is-revoked']], ['remove' => ['#t-r-icon', 'bxs-badge-check']], ['add' => ['#t-r-icon', 'bxs-x-circle']], ['hide' => '#t-r-valid'], ['show' => '#t-r-revoked'], ['add' => ['#t-r-diploma', 'is-revoked']], ['hide' => '#t-r-actions']],
            'caption' => 'Si el diploma fue anulado, la página lo dice con la fecha, lo marca como anulado y enlaza al diploma que lo reemplaza, si existe.',
        ],
        [
            'at' => '#t-nav-search', 'click' => true,
            'do' => [['screen' => 'search'], ['remove' => ['#t-nav-verify', 'btn-primary']], ['add' => ['#t-nav-verify', 'btn-light']], ['remove' => ['#t-nav-search', 'btn-light']], ['add' => ['#t-nav-search', 'btn-primary']]],
            'caption' => 'En «Buscar por cédula» se encuentran todos los diplomas vigentes de una persona.',
        ],
        [
            'at' => '#t-q-number', 'click' => true, 'do' => [['text' => ['#t-q-number', '12345678']]],
            'caption' => 'Elija el tipo de documento y escriba la cédula completa.',
        ],
        [
            'at' => '#t-q-btn', 'click' => true, 'do' => [['show' => '#t-q-results']],
            'caption' => 'Pulse «Buscar».',
        ],
        [
            'at' => '#t-q-results',
            'caption' => 'Aparecen todos sus diplomas vigentes, del más reciente al más antiguo. Cada uno abre su página de verificación.',
        ],
    ],
];
