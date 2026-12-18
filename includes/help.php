<?php
/** Ayuda: recorridos animados por tarea (ver JS/tour.js). */

declare(strict_types=1);

/**
 * Recorridos disponibles. Cada uno tiene su réplica y sus pasos en includes/tours/<clave>.php.
 * 'who': quién hace esta tarea; 'screen': la pantalla del sistema donde se hace.
 */
const HELP_TOURS = [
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
