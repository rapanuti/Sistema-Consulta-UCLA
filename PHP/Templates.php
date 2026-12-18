<?php
/** Plantillas base de diploma: de toda la universidad y de cada organización. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/diploma.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

[$where, $params] = organization_filter('t.organization_id');
$rows = db_all(
    "SELECT t.id, t.organization_id, t.name, t.version, t.orientation, t.page_size, t.created_at,
            o.name AS organization_name,
            (SELECT COUNT(DISTINCT c.cohort_id) FROM certificate_templates c
              WHERE c.cohort_id IS NOT NULL AND c.is_active = 1 AND c.base_template_id IN
                (SELECT v.id FROM certificate_templates v WHERE v.cohort_id IS NULL AND v.organization_id <=> t.organization_id AND v.name = t.name)) AS cohorts
     FROM certificate_templates t
     LEFT JOIN organizations o ON o.id = t.organization_id
     WHERE t.cohort_id IS NULL AND t.is_active = 1 AND (t.organization_id IS NULL OR $where)
     ORDER BY t.organization_id IS NOT NULL, o.name, t.name",
    $params
);
$canCreate = is_institution_admin() || db_one("SELECT 1 AS x FROM memberships WHERE user_id = ? AND partner_id IS NULL AND role IN ('admin','issuer')", [$_SESSION['Id_User']]) !== null;

page_start('Plantillas de diploma', 'templates', ['datatables' => true]);
?>
            <div class="container">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h2 class="mb-0 me-auto">Plantillas de diploma</h2>
<?php if ($canCreate): ?>
                    <a class="btn btn-primary" href="<?= e(url('PHP/Template_Designer.php?new=1')) ?>"><i class="bx bx-plus"></i> Nueva plantilla base</a>
<?php endif; ?>
                </div>
                <p class="text-muted mb-4">
                    Una <strong>plantilla base</strong> es el punto de partida: fondo, logos, textos y casillas de firma.
                    Cada cohorte parte de una y ajusta su propio diseño (en <em>Programas y cohortes</em>, botón <i class="bx bx-palette"></i>).
                    Las institucionales sirven a todas las organizaciones.
                </p>

                <div class="table-responsive">
                    <table class="table table-striped align-middle data-table">
                        <thead>
                            <tr>
                                <th>Plantilla</th>
                                <th>Organización</th>
                                <th>Página</th>
                                <th>Versión</th>
                                <th>Cohortes</th>
                                <th class="no-sort text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
<?php foreach ($rows as $row): ?>
                            <tr>
                                <td><?= e($row['name']) ?></td>
                                <td><?= $row['organization_name'] ? e($row['organization_name']) : '<span class="badge text-bg-primary">Toda la universidad</span>' ?></td>
                                <td><?= e(PAGE_SIZES[$row['page_size']][0] . ' · ' . ORIENTATIONS[$row['orientation']]) ?></td>
                                <td><?= (int) $row['version'] ?><br><small class="text-muted"><?= e(date('d/m/Y', strtotime($row['created_at']))) ?></small></td>
                                <td><?= (int) $row['cohorts'] ?></td>
                                <td class="text-end text-nowrap">
                                    <a class="btn btn-sm edit-btn" title="Vista previa" href="<?= e(url('PHP/Template_Preview.php?template=' . $row['id'])) ?>" target="_blank" rel="noopener"><i class="bx bx-show"></i></a>
                                    <a class="btn btn-sm edit-btn" title="Diseñar" href="<?= e(url('PHP/Template_Designer.php?template=' . $row['id'])) ?>"><i class="bx bx-palette"></i></a>
                                </td>
                            </tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
<?php
page_end();
