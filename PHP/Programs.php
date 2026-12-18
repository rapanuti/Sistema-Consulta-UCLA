<?php
/** Programas: lo que cada organización ofrece (cursos, diplomados…). */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/programs.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

try {
    $rows = program_rows();
    [$where, $params] = organization_filter('id');
    $organizations = array_values(array_filter(
        db_all("SELECT id, name FROM organizations WHERE status = 'active' AND $where ORDER BY name", $params),
        fn ($o) => can_write_organization((int) $o['id'])
    ));
    $types = db_all("SELECT id, name FROM program_types WHERE status = 'active' ORDER BY name");
} catch (Throwable $error) {
    error_log('[ucla] ' . $error->getMessage());
    flash('error', 'No se pudieron cargar los programas.');
    $rows = $organizations = $types = [];
}
$canCreate = (bool) $organizations;

$blank = json_encode([
    'id' => '', 'organization_id' => (string) ($organizations[0]['id'] ?? ''), 'program_type_id' => (string) ($types[0]['id'] ?? ''),
    'code' => '', 'name' => '', 'total_hours' => '', 'description' => '', 'competencies' => '',
]);

page_start('Programas', 'programs', ['datatables' => true]);
?>
            <div class="container">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <h2 class="mb-0 me-auto">Programas</h2>
<?php if ($canCreate): ?>
                    <button type="button" class="btn btn-primary" data-target="#modal_program" data-mode="create" data-record="<?= e($blank) ?>">
                        <i class="bx bx-plus"></i> Nuevo programa
                    </button>
<?php endif; ?>
                </div>
                <p class="text-muted">
                    Un <strong>programa</strong> es lo que se ofrece (por ejemplo, un diplomado); cada vez que se dicta es una
                    <strong>cohorte</strong>, con su año, fechas, participantes y, si corresponde, la aliada que la avala.
                </p>

                <div class="table-responsive">
                    <table class="table table-striped align-middle data-table">
                        <thead>
                            <tr>
                                <th>Programa</th>
                                <th>Tipo</th>
                                <th>Organización</th>
                                <th>Horas</th>
                                <th>Cohortes</th>
                                <th class="no-sort text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
<?php foreach ($rows as $row):
    $canWrite = can_write_organization((int) $row['organization_id']);
    $json = json_encode([
        'id' => $row['id'], 'organization_id' => $row['organization_id'], 'program_type_id' => $row['program_type_id'],
        'code' => $row['code'], 'name' => $row['name'], 'total_hours' => $row['total_hours'], 'description' => $row['description'],
        'competencies' => $row['competencies'],
    ], JSON_UNESCAPED_UNICODE); ?>
                            <tr>
                                <td><a href="<?= e(url('PHP/Cohorts.php?program=' . $row['id'])) ?>"><?= e($row['name']) ?></a><br><?= $row['code'] !== null ? '<code>' . e($row['code']) . '</code>' : '<small class="text-warning">Sin sigla</small>' ?></td>
                                <td><?= e($row['type_name']) ?></td>
                                <td><?= e($row['organization_name']) ?></td>
                                <td><?= $row['total_hours'] !== null ? (int) $row['total_hours'] : '<span class="text-muted">—</span>' ?></td>
                                <td><?= (int) $row['cohorts'] ?></td>
                                <td class="text-end text-nowrap">
                                    <a class="btn btn-sm view-btn" title="Cohortes" href="<?= e(url('PHP/Cohorts.php?program=' . $row['id'])) ?>"><i class="bx bx-calendar"></i></a>
<?php if ($canWrite): ?>
                                    <button type="button" class="btn btn-sm edit-btn" title="Editar" data-target="#modal_program" data-mode="edit" data-record="<?= e($json) ?>"><i class="bx bx-edit"></i></button>
<?php endif; ?>
                                </td>
                            </tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

<?php if ($canCreate): ?>
            <div class="modal fade" id="modal_program" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <form class="modal-content" action="<?= e(url('Configuration/Process_Program.php')) ?>" method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id">
                        <div class="modal-header">
                            <h5 class="modal-title" data-modal-title="programa">Programa</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="program_organization">Organización</label>
                                    <select class="form-select" id="program_organization" name="organization_id" required>
<?php foreach ($organizations as $o): ?>
                                        <option value="<?= (int) $o['id'] ?>"><?= e($o['name']) ?></option>
<?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="program_type">Tipo</label>
                                    <select class="form-select" id="program_type" name="program_type_id" required>
<?php foreach ($types as $t): ?>
                                        <option value="<?= (int) $t['id'] ?>"><?= e($t['name']) ?></option>
<?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="program_code">Sigla</label>
                                    <input class="form-control text-uppercase" type="text" id="program_code" name="code" maxlength="12" pattern="[0-9A-Za-z]{2,12}" required>
                                    <div class="form-text">Va en el código de las cohortes.</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="program_name">Nombre</label>
                                    <input class="form-control" type="text" id="program_name" name="name" maxlength="200" required>
                                    <div class="form-text">Tal como saldrá en el diploma.</div>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="program_hours">Horas <span class="text-muted">(opcional)</span></label>
                                    <input class="form-control" type="number" id="program_hours" name="total_hours" min="1" max="10000">
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="program_description">Descripción <span class="text-muted">(opcional)</span></label>
                                    <textarea class="form-control" id="program_description" name="description" rows="2" maxlength="4000"></textarea>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="program_competencies">Competencias <span class="text-muted">(opcional)</span></label>
                                    <textarea class="form-control" id="program_competencies" name="competencies" rows="2" maxlength="4000" placeholder="Una por línea"></textarea>
                                    <div class="form-text">Se muestran en la página de verificación del diploma.</div>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer" data-edit-only>
                            <button type="submit" name="action" value="delete" class="btn btn-danger me-auto" formnovalidate data-existing-only data-confirm="¿Dar de baja este programa? Sus cohortes y diplomas se conservan.">Dar de baja</button>
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" name="action" value="save" class="btn btn-primary">Guardar</button>
                        </div>
                    </form>
                </div>
            </div>
<?php endif; ?>
<?php
page_end();
