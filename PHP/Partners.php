<?php
/** Organizaciones aliadas (acreditadas, avalan) y coorganizadores de la UCLA. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/partners.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

$rows = [];
$institutionId = null;
try {
    $institutionId = main_institution_id();
    $rows = $institutionId === null ? [] : partner_rows($institutionId);
} catch (Throwable $error) {
    error_log('[ucla] ' . $error->getMessage());
    flash('error', 'No se pudieron cargar las organizaciones. ¿Se aplicaron las migraciones?');
}
if ($institutionId === null && !$rows) {
    flash('error', 'Falta la institución principal: ejecute la importación inicial (database/import_legacy.php).');
}

$canEdit = is_institution_admin();
$blank = json_encode([
    'id' => '', 'role' => 'aliada', 'code' => '', 'name' => '', 'kind' => 'academia', 'endorsement_required' => '1',
    'accredited_on' => '', 'accreditation_reference' => '', 'notes' => '',
]);

/** Etiqueta + control. */
function partner_field(string $name, string $label, string $control, bool $required = false): string
{
    return '<label class="form-label" for="partner_' . e($name) . '">' . e($label)
        . ($required ? '' : ' <span class="text-muted">(opcional)</span>') . '</label>' . $control;
}

function partner_select(string $name, array $options, bool $required = true): string
{
    $html = '<select class="form-select" id="partner_' . e($name) . '" name="' . e($name) . '"' . ($required ? ' required' : '') . '>';
    foreach ($options as $value => $text) {
        $html .= '<option value="' . e((string) $value) . '">' . e($text) . '</option>';
    }
    return $html . '</select>';
}

page_start('Organizaciones aliadas', 'partners', ['datatables' => true]);
?>
            <div class="container">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <h2 class="mb-0 me-auto">Organizaciones aliadas</h2>
<?php if ($canEdit): ?>
                    <button type="button" class="btn btn-primary" data-target="#modal_partner" data-mode="create" data-record="<?= e($blank) ?>"<?= $institutionId === null ? ' disabled' : '' ?>>
                        <i class="bx bx-plus"></i> Nueva organización
                    </button>
<?php endif; ?>
                </div>
                <p class="text-muted">
                    La UCLA es la institución principal de todo diploma. Las <strong>aliadas acreditadas</strong> tienen un código único,
                    dictan cursos y los avalan; los <strong>coorganizadores</strong> organizan junto con la UCLA y no avalan.
                </p>

                <div class="table-responsive">
                    <table class="table table-striped data-table">
                        <thead>
                            <tr>
                                <th>Código</th>
                                <th>Nombre</th>
                                <th>Papel</th>
                                <th>Tipo</th>
                                <th>Aval obligatorio</th>
                                <th>Cursos</th>
                                <th class="no-sort text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
<?php foreach ($rows as $row):
    $record = [
        'id' => $row['id'], 'role' => $row['role'], 'code' => $row['code'], 'name' => $row['name'], 'kind' => $row['kind'],
        'endorsement_required' => $row['endorsement_required'], 'accredited_on' => $row['accredited_on'],
        'accreditation_reference' => $row['accreditation_reference'], 'notes' => $row['notes'],
    ];
    $json = json_encode($record, JSON_UNESCAPED_UNICODE);
    $isAliada = $row['role'] === 'aliada'; ?>
                            <tr>
                                <td class="text-nowrap"><?= $isAliada ? '<code>' . e($row['code']) . '</code>' : '<span class="text-muted">—</span>' ?></td>
                                <td><?= e($row['name']) ?></td>
                                <td><span class="badge <?= $isAliada ? 'text-bg-primary' : 'text-bg-secondary' ?>"><?= $isAliada ? 'Aliada' : 'Coorganizador' ?></span></td>
                                <td><?= e(PARTNER_KINDS[$row['kind']] ?? $row['kind']) ?></td>
                                <td><?= $isAliada ? e(YES_NO[(string) $row['endorsement_required']]) : '<span class="text-muted">No avala</span>' ?></td>
                                <td><?= (int) $row['cohorts'] ?></td>
                                <td class="text-end text-nowrap">
                                    <button type="button" class="btn btn-sm view-btn" title="Ver" data-target="#modal_partner" data-mode="view" data-record="<?= e($json) ?>"><i class="bx bx-show-alt"></i></button>
<?php if ($canEdit): ?>
                                    <button type="button" class="btn btn-sm edit-btn" title="Editar" data-target="#modal_partner" data-mode="edit" data-record="<?= e($json) ?>"><i class="bx bx-edit"></i></button>
<?php endif; ?>
                                </td>
                            </tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="modal fade" id="modal_partner" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <form class="modal-content" action="<?= e(url('Configuration/Process_Partner.php')) ?>" method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id">
                        <div class="modal-header">
                            <h5 class="modal-title" data-modal-title="organización">Organización</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row g-3">
                                <div class="col-md-6"><?= partner_field('role', 'Papel', partner_select('role', PARTNER_ROLES), true) ?></div>
                                <div class="col-md-6"><?= partner_field('kind', 'Tipo', partner_select('kind', PARTNER_KINDS), true) ?></div>
                                <div class="col-md-8"><?= partner_field('name', 'Nombre', '<input class="form-control" type="text" id="partner_name" name="name" maxlength="150" required>', true) ?></div>
                                <div class="col-md-4" data-show-when="role=aliada">
                                    <?= partner_field('code', 'Código de acreditación', '<input class="form-control text-uppercase" type="text" id="partner_code" name="code" maxlength="20" pattern="[0-9A-Za-z][0-9A-Za-z\-]{0,19}" required>', true) ?>
                                    <div class="form-text">Forma parte del código de sus cursos.</div>
                                </div>
                                <div class="col-md-4" data-show-when="role=aliada"><?= partner_field('endorsement_required', 'Su aval es obligatorio', partner_select('endorsement_required', YES_NO), true) ?></div>
                                <div class="col-md-4" data-show-when="role=aliada"><?= partner_field('accredited_on', 'Acreditada desde', '<input class="form-control" type="date" id="partner_accredited_on" name="accredited_on" max="' . date('Y-m-d') . '">') ?></div>
                                <div class="col-md-4" data-show-when="role=aliada"><?= partner_field('accreditation_reference', 'Acta o resolución', '<input class="form-control" type="text" id="partner_accreditation_reference" name="accreditation_reference" maxlength="100">') ?></div>
                                <div class="col-12"><?= partner_field('notes', 'Notas', '<textarea class="form-control" id="partner_notes" name="notes" rows="2" maxlength="2000"></textarea>') ?></div>
                            </div>
                        </div>
                        <div class="modal-footer" data-edit-only>
                            <button type="submit" name="action" value="delete" class="btn btn-danger me-auto" formnovalidate data-existing-only data-confirm="¿Dar de baja esta organización? Dejará de aparecer en las listas; sus cursos y diplomas se conservan.">Dar de baja</button>
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" name="action" value="save" class="btn btn-primary">Guardar</button>
                        </div>
                    </form>
                </div>
            </div>
<?php
page_end();
