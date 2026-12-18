<?php
/** Ayuda: recorridos animados por tarea (ver JS/tour.js). */

declare(strict_types=1);

/**
 * Recorridos disponibles. Cada uno tiene su réplica y sus pasos en includes/tours/<clave>.php.
 * 'who': quién hace esta tarea; 'screen': la pantalla del sistema donde se hace.
 */
const HELP_TOURS = [
    'participantes' => [
        'title' => 'Inscribir participantes',
        'summary' => 'Agregar a una persona, cargar a muchas con la planilla CSV y registrar los resultados al cerrar la cohorte.',
        'who' => 'Personal de la organización',
        'screen' => 'Programas y cohortes → Participantes',
    ],
    'disenar' => [
        'title' => 'Diseñar el diploma',
        'summary' => 'Fondo, textos con campos, firmas y QR: el diseño del diploma de una cohorte, con versiones.',
        'who' => 'Personal de la organización',
        'screen' => 'Programas y cohortes → Diseño',
    ],
    'emitir' => [
        'title' => 'Preparar y emitir diplomas',
        'summary' => 'Desde la cohorte: preparar los diplomas de quienes aprobaron, revisarlos y emitirlos con su código y su PDF.',
        'who' => 'Personal de la organización',
        'screen' => 'Programas y cohortes → Emisión',
    ],
];

/** El recorrido, con su réplica (HTML) y sus pasos; null si no existe. */
function help_tour(string $key): ?array
{
    if (!isset(HELP_TOURS[$key]) || !preg_match('/^[a-z_]+$/', $key)) {
        return null;
    }
    $tour = require __DIR__ . '/tours/' . $key . '.php';
    return HELP_TOURS[$key] + $tour + ['key' => $key];
}

/** Botón «¿Cómo se hace?» para una pantalla: abre su recorrido en otra pestaña. */
function help_button(string $key): string
{
    if (!isset(HELP_TOURS[$key])) {
        return '';
    }
    return '<a class="btn btn-outline-secondary" href="' . e(url('PHP/Help.php?t=' . $key)) . '" target="_blank" rel="noopener" title="Ver el recorrido animado de esta tarea">'
        . '<i class="bx bx-help-circle"></i> ¿Cómo se hace?</a>';
}

/** Marco de la réplica: encabezado, menú lateral (con «Programas» activo) y el contenido. */
function help_app(string $content): string
{
    $logo = e(url('Images/logo_UCLA.png'));
    return <<<HTML
<div class="tour-app">
    <div class="tour-app-header"><img src="{$logo}" alt="" class="tour-logo"> UCLA <span class="tour-user"><i class="bx bx-user-circle"></i> Secretaría del decanato</span></div>
    <nav class="tour-app-nav">
        <i class="bx bx-home-alt"></i><i class="bx bx-group"></i><i class="bx bx-certification is-active"></i><i class="bx bx-palette"></i><i class="bx bx-book"></i>
    </nav>
    <div class="tour-app-main">{$content}</div>
</div>
HTML;
}

/**
 * Réplica de las cohortes de un programa (PHP/Cohorts.php), punto de partida de los recorridos.
 * Botones de la primera cohorte: #t-go-people (participantes), #t-go-issue (emisión), #t-go-design (diseño).
 */
function help_cohorts_screen(int $participants = 4): string
{
    return <<<HTML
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
                <td><span class="text-primary" id="t-go-people">{$participants} <i class="bx bx-group"></i></span></td>
                <td><span class="badge text-bg-secondary">Cerrada</span></td>
                <td class="text-end text-nowrap">
                    <span class="tour-icon-btn" id="t-go-issue" title="Emisión de diplomas"><i class="bx bx-certification"></i></span>
                    <span class="tour-icon-btn" id="t-go-design" title="Diseño del diploma"><i class="bx bx-palette"></i></span>
                    <span class="tour-icon-btn"><i class="bx bx-edit"></i></span>
                </td>
            </tr>
            <tr>
                <td><code>DIP-DCYT-GP-6-2025</code></td>
                <td>6 · 2025<br><small class="text-muted">120 h · Virtual</small></td>
                <td class="text-nowrap">12/05/2025 – 28/11/2025</td>
                <td><span class="text-muted">Solo la UCLA</span></td>
                <td><span class="text-primary">18 <i class="bx bx-group"></i></span></td>
                <td><span class="badge text-bg-secondary">Cerrada</span></td>
                <td class="text-end text-nowrap"><span class="tour-icon-btn"><i class="bx bx-certification"></i></span>
                    <span class="tour-icon-btn"><i class="bx bx-palette"></i></span> <span class="tour-icon-btn"><i class="bx bx-edit"></i></span></td>
            </tr>
        </tbody>
    </table>
</div>
HTML;
}
