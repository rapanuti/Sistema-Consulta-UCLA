<?php
/** Panel principal: resumen de las organizaciones que el usuario puede ver y accesos directos. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

[$where, $params] = organization_filter('pr.organization_id');
$counts = db_one(
    "SELECT
        (SELECT COUNT(*) FROM programs pr WHERE pr.status = 'active' AND $where) AS programs,
        (SELECT COUNT(*) FROM cohorts c JOIN programs pr ON pr.id = c.program_id WHERE c.status = 'open' AND $where) AS open_cohorts,
        (SELECT COUNT(*) FROM certificate_drafts d JOIN enrollments e ON e.id = d.enrollment_id JOIN cohorts c ON c.id = e.cohort_id
            JOIN programs pr ON pr.id = c.program_id WHERE d.status = 'pending_endorsement' AND $where) AS pending,
        (SELECT COUNT(*) FROM certificate_drafts d JOIN enrollments e ON e.id = d.enrollment_id JOIN cohorts c ON c.id = e.cohort_id
            JOIN programs pr ON pr.id = c.program_id WHERE d.status = 'ready' AND $where) AS ready,
        (SELECT COUNT(*) FROM certificates ce JOIN enrollments e ON e.id = ce.enrollment_id JOIN cohorts c ON c.id = e.cohort_id
            JOIN programs pr ON pr.id = c.program_id WHERE ce.status = 'issued' AND $where) AS issued",
    [...$params, ...$params, ...$params, ...$params, ...$params]
) ?? [];

$tiles = [
    ['PHP/Programs.php', 'bx-certification', 'Programas y cohortes', 'Programas, cohortes, participantes y emisión de diplomas'],
    ['PHP/Templates.php', 'bx-palette', 'Plantillas de diploma', 'Diseños base de cada organización'],
    ['PHP/Registry_Books.php', 'bx-book', 'Libros de registro', 'Libro, folio y renglón de cada diploma'],
    ['PHP/Catalogs.php', 'bx-list-ul', 'Catálogos', 'Organizaciones, tipos de programa y unidades de recursos'],
    ['PHP/Partners.php', 'bx-buildings', 'Aliadas y coorganizadores', 'Organizaciones que avalan o coorganizan'],
    ['Verify.php', 'bx-badge-check', 'Verificar un diploma', 'La página pública de verificación'],
];

page_start('Panel principal', 'dashboard');
?>
            <div class="mac-welcome">
                <h1>Hola, <?= e($_SESSION['User_Name'] ?? '') ?></h1>
                <p class="lead">Programas, cohortes y diplomas verificables de la UCLA.</p>

                <div class="mac-stats">
                    <div><strong><?= (int) ($counts['programs'] ?? 0) ?></strong><span>Programas activos</span></div>
                    <div><strong><?= (int) ($counts['open_cohorts'] ?? 0) ?></strong><span>Cohortes abiertas</span></div>
                    <div><strong><?= (int) ($counts['pending'] ?? 0) ?></strong><span>Diplomas esperando aval</span></div>
                    <div><strong><?= (int) ($counts['ready'] ?? 0) ?></strong><span>Diplomas listos para emitir</span></div>
                    <div><strong><?= (int) ($counts['issued'] ?? 0) ?></strong><span>Diplomas vigentes</span></div>
                </div>

                <div class="mac-grid">
<?php foreach ($tiles as [$href, $icon, $title, $text]): ?>
                    <a class="mac-tile" href="<?= e(url($href)) ?>"<?= $href === 'Verify.php' ? ' target="_blank" rel="noopener"' : '' ?>>
                        <i class="bx <?= e($icon) ?>"></i>
                        <strong><?= e($title) ?></strong>
                        <span><?= e($text) ?></span>
                    </a>
<?php endforeach; ?>
                </div>
            </div>
<?php
page_end();
