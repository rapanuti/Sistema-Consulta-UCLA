<?php
/** Catálogos: organizaciones de la universidad, tipos de programa y unidades de recursos. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/partners.php';
require_once __DIR__ . '/../includes/master_data.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

$key = (string) ($_GET['c'] ?? 'organizations');
$catalog = master_catalog($key);
if ($catalog === null) {
    error_page(404);
}
$institutionId = main_institution_id();
$rows = $institutionId === null ? [] : master_rows($catalog, $institutionId);
$canEdit = is_institution_admin();
$parents = $key === 'organizations' ? array_column($rows, 'name', 'id') : [];
$blank = ['id' => ''] + array_fill_keys(array_keys($catalog['fields']), '');
if ($key === 'organizations') {
    $blank['kind'] = 'decanato';
}

/** Control del formulario para un campo del catálogo. */
function master_control(string $name, array $field, array $parents): string
{
    [$label, $type, $limit, $required] = $field;
    $id = 'catalog_' . $name;
    $req = $required ? ' required' : '';
    $control = match ($type) {
        'select' => '<select class="form-select" id="' . $id . '" name="' . $name . '"' . $req . '>'
            . implode('', array_map(fn ($k, $t) => '<option value="' . e($k) . '">' . e($t) . '</option>', array_keys($limit), $limit)) . '</select>',
        'parent' => '<select class="form-select" id="' . $id . '" name="' . $name . '"><option value="">— Ninguna —</option>'
            . implode('', array_map(fn ($k, $t) => '<option value="' . e((string) $k) . '">' . e($t) . '</option>', array_keys($parents), $parents)) . '</select>',
        'code' => '<input class="form-control text-uppercase" type="text" id="' . $id . '" name="' . $name . '" maxlength="' . $limit . '" pattern="[0-9A-Za-z]+"' . $req . '>',
        'email' => '<input class="form-control" type="email" id="' . $id . '" name="' . $name . '" maxlength="' . $limit . '"' . $req . '>',
        'digits' => '<input class="form-control" type="text" inputmode="numeric" pattern="[0-9]+" id="' . $id . '" name="' . $name . '" maxlength="' . $limit . '"' . $req . '>',
        default => '<input class="form-control" type="text" id="' . $id . '" name="' . $name . '" maxlength="' . $limit . '"' . $req . '>',
    };
    $help = match ($name) {
        'code' => '<div class="form-text">No se puede cambiar cuando ya tiene programas: está en sus códigos y registros.</div>',
        'linkedin_organization_id' => '<div class="form-text">Número de su página en LinkedIn; sirve para que el diploma agregado al perfil muestre el logo.</div>',
        default => '',
    };
    return '<label class="form-label" for="' . $id . '">' . e($label) . ($required ? '' : ' <span class="text-muted">(opcional)</span>') . '</label>' . $control . $help;
}

page_start('Catálogos', 'catalogs', ['datatables' => true]);
?>
            <div class="container">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <h2 class="mb-0 me-auto">Catálogos</h2>
<?php if ($canEdit): ?>
                    <button type="button" class="btn btn-primary" data-target="#modal_catalog" data-mode="create" data-record="<?= e(json_encode($blank)) ?>"<?= $institutionId === null ? ' disabled' : '' ?>>
                        <i class="bx bx-plus"></i> <?= e($catalog['new_label']) ?>
                    </button>
<?php endif; ?>
                </div>
                <div class="d-flex flex-wrap gap-2 mb-3" role="tablist" aria-label="Catálogos">
<?php foreach (MASTER_CATALOGS as $k => $c): ?>
                    <a class="btn btn-sm <?= $k === $key ? 'btn-primary' : 'btn-light' ?>" role="tab" aria-selected="<?= $k === $key ? 'true' : 'false' ?>" href="<?= e(url('PHP/Catalogs.php?c=' . $k)) ?>"><?= e($c['title']) ?></a>
<?php endforeach; ?>
                </div>
                <p class="text-muted"><?= e($catalog['intro']) ?></p>

                <div class="table-responsive">
                    <table class="table table-striped data-table">
                        <thead>
                            <tr>
                                <th>Código</th>
                                <th>Nombre</th>
<?php if ($key === 'organizations'): ?>
                                <th>Tipo</th>
                                <th>Depende de</th>
<?php elseif ($key === 'program_types'): ?>
                                <th>Título en el diploma</th>
<?php endif; ?>
                                <th><?= e($catalog['usage_label']) ?></th>
                                <th class="no-sort text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
<?php foreach ($rows as $row):
    $json = json_encode(array_intersect_key($row, $blank), JSON_UNESCAPED_UNICODE); ?>
                            <tr>
                                <td><code><?= e($row['code']) ?></code></td>
                                <td><?= e($row['name']) ?></td>
<?php if ($key === 'organizations'): ?>
                                <td><?= e(ORGANIZATION_KINDS[$row['kind']] ?? $row['kind']) ?></td>
                                <td><?= $row['parent_name'] !== null ? e($row['parent_name']) : '<span class="text-muted">—</span>' ?></td>
<?php elseif ($key === 'program_types'): ?>
                                <td><?= $row['certificate_title'] !== null ? e($row['certificate_title']) : '<span class="text-muted">Igual al nombre</span>' ?></td>
<?php endif; ?>
                                <td><?= (int) $row['usage'] ?></td>
                                <td class="text-end text-nowrap">
                                    <button type="button" class="btn btn-sm view-btn" title="Ver" data-target="#modal_catalog" data-mode="view" data-record="<?= e($json) ?>"><i class="bx bx-show-alt"></i></button>
<?php if ($canEdit): ?>
                                    <button type="button" class="btn btn-sm edit-btn" title="Editar" data-target="#modal_catalog" data-mode="edit" data-record="<?= e($json) ?>"><i class="bx bx-edit"></i></button>
<?php endif; ?>
                                </td>
                            </tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
<?php if (!$canEdit): ?>
                <p class="small text-muted">Solo los administradores de la UCLA modifican los catálogos.</p>
<?php endif; ?>
            </div>

            <div class="modal fade" id="modal_catalog" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <form class="modal-content" action="<?= e(url('Configuration/Process_Catalog.php')) ?>" method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="catalog" value="<?= e($key) ?>">
                        <input type="hidden" name="id">
                        <div class="modal-header">
                            <h5 class="modal-title" data-modal-title="<?= e($catalog['singular']) ?>" data-modal-new="<?= e($catalog['new_label']) ?>"><?= e(ucfirst($catalog['singular'])) ?></h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row g-3">
<?php foreach ($catalog['fields'] as $name => $field): ?>
                                <div class="<?= in_array($field[1], ['code', 'select', 'digits'], true) ? 'col-md-4' : ($name === 'name' ? 'col-md-8' : 'col-md-6') ?>"><?= master_control($name, $field, $parents) ?></div>
<?php endforeach; ?>
                            </div>
                        </div>
                        <div class="modal-footer" data-edit-only>
                            <button type="submit" name="action" value="delete" class="btn btn-danger me-auto" formnovalidate data-existing-only data-confirm="¿Dar de baja? Dejará de aparecer en las listas; lo ya registrado con este dato se conserva.">Dar de baja</button>
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" name="action" value="save" class="btn btn-primary">Guardar</button>
                        </div>
                    </form>
                </div>
            </div>
<?php
page_end();
