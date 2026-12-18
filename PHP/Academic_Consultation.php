<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/catalogs.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

$selected = $_GET['Consult_Data'] ?? '';
$selected = is_string($selected) && catalog($selected) ? $selected : '';

try {
    $rowsByCatalog = [];
    foreach (catalogs() as $key => $catalog) {
        $rowsByCatalog[$key] = catalog_rows($catalog);
    }
} catch (Throwable $error) {
    error_log('[ucla] ' . $error->getMessage());
    flash('error', 'No se pudieron cargar los datos.');
    $rowsByCatalog = array_fill_keys(array_keys(catalogs()), []);
}

page_start('Consultar datos académicos', 'academic_consultation', ['datatables' => true]);
?>
            <div class="container">
                <h2>Consultar datos académicos</h2>

                <div class="mb-4" style="max-width: 420px">
                    <label for="Consult_Data" class="form-label">¿Qué desea consultar?</label>
                    <select id="Consult_Data" name="Consult_Data" class="form-select" data-section-switch="#catalog-tables">
                        <option value="">Seleccione…</option>
<?php foreach (catalogs() as $key => $catalog): ?>
                        <option value="<?= e($key) ?>"<?= $key === $selected ? ' selected' : '' ?>><?= e($catalog['label']) ?> (<?= count($rowsByCatalog[$key]) ?>)</option>
<?php endforeach; ?>
                    </select>
                </div>

                <div id="catalog-tables">
<?php foreach (catalogs() as $key => $catalog):
    $listFields = array_filter($catalog['fields'], fn ($f) => !empty($f['list'])); ?>
                    <div data-section="<?= e($key) ?>" hidden>
                        <h3><?= e($catalog['label']) ?></h3>
                        <div class="table-responsive">
                            <table class="table table-striped data-table">
                                <thead>
                                    <tr>
<?php foreach ($listFields as $field): ?>
                                        <th><?= e($field['label']) ?></th>
<?php endforeach; ?>
                                        <th>Registrado</th>
                                        <th class="no-sort text-end">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
<?php foreach ($rowsByCatalog[$key] as $row):
    $record = ['id' => $row[$catalog['pk']]];
    foreach ($catalog['fields'] as $name => $field) {
        $record[$name] = $row[$name];
    }
    $json = json_encode($record, JSON_UNESCAPED_UNICODE); ?>
                                    <tr>
<?php foreach ($listFields as $name => $field): ?>
                                        <td><?= e(catalog_display($field, $name, $row)) ?></td>
<?php endforeach; ?>
                                        <td><?= e(date('d/m/Y', strtotime((string) $row['Date']))) ?></td>
                                        <td class="text-end text-nowrap">
                                            <button type="button" class="btn btn-sm view-btn" title="Ver" data-target="#modal_<?= e($key) ?>" data-mode="view" data-record="<?= e($json) ?>"><i class="bx bx-show-alt"></i></button>
                                            <button type="button" class="btn btn-sm edit-btn" title="Editar" data-target="#modal_<?= e($key) ?>" data-mode="edit" data-record="<?= e($json) ?>"><i class="bx bx-edit"></i></button>
                                        </td>
                                    </tr>
<?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
<?php endforeach; ?>
                </div>
            </div>

<?php foreach (catalogs() as $key => $catalog): ?>
            <div class="modal fade" id="modal_<?= e($key) ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <form class="modal-content" action="<?= e(url('Configuration/Process_Academic_Data.php')) ?>" method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="catalog" value="<?= e($key) ?>">
                        <input type="hidden" name="id">
                        <div class="modal-header">
                            <h5 class="modal-title" data-modal-title="<?= e($catalog['singular']) ?>"><?= e($catalog['singular']) ?></h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row g-3">
<?php foreach ($catalog['fields'] as $name => $field): ?>
                                <div class="col-md-6"><?= render_catalog_field($key, $name, $field, 'edit_' . $key) ?></div>
<?php endforeach; ?>
                            </div>
                        </div>
                        <div class="modal-footer" data-edit-only>
                            <button type="submit" name="action" value="delete" class="btn btn-danger me-auto" formnovalidate data-confirm="¿Eliminar este registro? Dejará de aparecer en las listas.">Eliminar</button>
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" name="action" value="edit" class="btn btn-primary" data-confirm="¿Guardar los cambios?">Guardar cambios</button>
                        </div>
                    </form>
                </div>
            </div>
<?php endforeach; ?>
<?php
page_end();
