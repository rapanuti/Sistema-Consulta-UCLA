<?php
/** Ayuda: recorridos animados por tarea (ver JS/tour.js). */

declare(strict_types=1);

/**
 * Recorridos disponibles. Cada uno tiene su réplica y sus pasos en includes/tours/<clave>.php.
 * 'who': quién hace esta tarea; 'screen': la pantalla del sistema donde se hace;
 * 'partner': también la ven los usuarios de las aliadas (el resto es solo del personal).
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
    'avalar' => [
        'title' => 'Avalar diplomas (aliadas)',
        'summary' => 'Para la institución aliada: revisar los diplomas que la UCLA preparó, rechazar con motivo los que tengan errores y avalar los demás.',
        'who' => 'Usuario de la aliada',
        'partner' => true,
        'screen' => 'Diplomas por avalar',
    ],
    'estudiantes' => [
        'title' => 'Buscar y corregir un estudiante',
        'summary' => 'Encontrar a una persona por cédula, nombre o correo, ver su ficha con inscripciones y diplomas, y corregir sus datos.',
        'who' => 'Personal de la UCLA y de la organización',
        'screen' => 'Estudiantes',
    ],
    'verificar' => [
        'title' => 'Verificar un diploma',
        'summary' => 'La parte pública: comprobar un diploma con su código o su QR, y buscar todos los diplomas vigentes de una persona por su cédula.',
        'who' => 'Cualquier persona, sin usuario',
        'partner' => true,
        'screen' => 'Página pública',
    ],
];

/** Los recorridos que puede ver el usuario actual: el personal, todos; una aliada, solo los suyos. */
function help_tours(): array
{
    return is_staff() ? HELP_TOURS : array_filter(HELP_TOURS, fn ($t) => !empty($t['partner']));
}

/** El recorrido, con su réplica (HTML) y sus pasos; null si no existe o el usuario no puede verlo. */
function help_tour(string $key): ?array
{
    if (!isset(help_tours()[$key]) || !preg_match('/^[a-z_]+$/', $key)) {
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

/**
 * Marco de la réplica: encabezado, menú lateral y el contenido.
 * $nav: iconos del menú, [id, icono, activo]; por omisión, el del personal con «Programas» activo.
 */
function help_app(string $content, string $user = 'Secretaría del decanato', ?array $nav = null): string
{
    $logo = e(url('Images/logo_UCLA.png'));
    $nav ??= [['', 'bx-home-alt', false], ['', 'bx-group', false], ['', 'bx-certification', true], ['', 'bx-palette', false], ['', 'bx-book', false]];
    $icons = '';
    foreach ($nav as [$id, $icon, $active]) {
        $icons .= '<i class="bx ' . $icon . ($active ? ' is-active' : '') . '"' . ($id !== '' ? ' id="' . $id . '"' : '') . '></i>';
    }
    return <<<HTML
<div class="tour-app">
    <div class="tour-app-header"><img src="{$logo}" alt="" class="tour-logo"> UCLA <span class="tour-user"><i class="bx bx-user-circle"></i> {$user}</span></div>
    <nav class="tour-app-nav">{$icons}</nav>
    <div class="tour-app-main">{$content}</div>
</div>
HTML;
}

/** Marco de la parte pública (Verify.php, Search.php): encabezado con «Verificar código» y «Buscar por cédula». */
function help_public(string $content): string
{
    $logo = e(url('Images/logo_UCLA.png'));
    return <<<HTML
<div class="tour-public">
    <div class="tour-public-header">
        <img src="{$logo}" alt="" class="tour-logo">
        <div class="me-auto lh-sm"><strong>Universidad Centroccidental «Lisandro Alvarado»</strong><br><small class="text-muted">Verificación de diplomas</small></div>
        <span class="btn btn-sm btn-primary" id="t-nav-verify">Verificar código</span>
        <span class="btn btn-sm btn-light" id="t-nav-search">Buscar por cédula</span>
    </div>
    <div class="tour-public-main">{$content}</div>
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

/** El reproductor del recorrido (réplica, subtítulo y controles) y sus pasos en texto. Necesita CSS/tour.css y JS/tour.js. */
function help_player(array $tour): string
{
    ob_start();
    ?>
                <div class="tour" data-tour tabindex="0" aria-label="Recorrido animado: <?= e($tour['title']) ?>">
                    <div class="tour-frame">
                        <div class="tour-viewport">
                            <div class="tour-stage" aria-hidden="true">
                                <div class="tour-screens"><?= $tour['html'] ?></div>
                                <div class="tour-ring" hidden></div>
                                <div class="tour-cursor"><svg viewBox="0 0 24 24"><path d="M4 2l15 11.2-6.6 1 3.9 7.3-2.9 1.5-3.9-7.4L4 20.5z" fill="#fff" stroke="#1d1d1f" stroke-width="1.4" stroke-linejoin="round"/></svg></div>
                            </div>
                        </div>
                        <div class="tour-progress"><span></span></div>
                        <div class="tour-caption-bar">
                            <p class="tour-caption" aria-live="polite"></p>
                            <span class="tour-counter"></span>
                        </div>
                        <div class="tour-controls">
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-tour-prev aria-label="Paso anterior"><i class="bx bx-skip-previous"></i></button>
                            <button type="button" class="btn btn-sm btn-primary" data-tour-play aria-pressed="false"><i class="bx bx-play"></i> <span>Reproducir</span></button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-tour-next aria-label="Paso siguiente"><i class="bx bx-skip-next"></i></button>
                            <button type="button" class="btn btn-sm btn-link" data-tour-restart><i class="bx bx-revision"></i> Desde el principio</button>
                            <span class="tour-keys">Espacio: pausa · ← →: pasos</span>
                        </div>
                    </div>
                    <script type="application/json"><?= json_encode(['steps' => $tour['steps']], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
                </div>

                <details class="mt-3 tour-transcript">
                    <summary>Los pasos en texto</summary>
                    <ol class="mt-2">
<?php foreach ($tour['steps'] as $i => $step): ?>
                        <li><a href="#" data-tour-goto="<?= $i ?>"><?= e($step['caption']) ?></a></li>
<?php endforeach; ?>
                    </ol>
                </details>
<?php
    return (string) ob_get_clean();
}

/** El único recorrido abierto al público: cómo verificar un diploma y buscarlo por cédula. */
function help_public_tour(): array
{
    return HELP_TOURS['verificar'] + (require __DIR__ . '/tours/verificar.php') + ['key' => 'verificar'];
}
