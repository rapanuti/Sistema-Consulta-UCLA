<?php
/** Firmantes: banco académico (UCLA) y banco de cada aliada. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/signers.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

$canEdit = is_institution_admin();
try {
    $rows = signer_rows();
    $organizations = db_all("SELECT id, name FROM organizations WHERE status = 'active' ORDER BY name");
    $partners = db_all("SELECT id, name, code FROM partners WHERE status = 'active' AND role = 'aliada' ORDER BY name");
} catch (Throwable $error) {
    error_log('[ucla] ' . $error->getMessage());
    flash('error', 'No se pudieron cargar los firmantes.');
    $rows = $organizations = $partners = [];
}

$bank = $_GET['bank'] ?? 'academic';
$bank = isset(SIGNER_SOURCES[$bank]) ? $bank : 'academic';

$blank = json_encode([
    'id' => '', 'source' => $bank, 'organization_id' => '', 'partner_id' => (string) ($partners[0]['id'] ?? ''),
    'document_type' => 'V', 'document_number' => '', 'first_name' => '', 'last_name' => '',
    'position_title' => '', 'valid_from' => '', 'valid_until' => '',
]);

page_start('Firmantes', 'signers', ['datatables' => true]);
?>
            <div class="container">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <h2 class="mb-0 me-auto">Firmantes</h2>
<?php if ($canEdit): ?>
                    <button type="button" class="btn btn-primary" data-target="#modal_signer" data-mode="create" data-record="<?= e($blank) ?>">
                        <i class="bx bx-plus"></i> Nuevo firmante
                    </button>
<?php endif; ?>
                </div>
                <p class="text-muted">
                    Dos bancos separados: las firmas <strong>académicas</strong> (autoridades de la UCLA) y las de cada
                    <strong>aliada</strong>. En el diseño de cada diploma se eligen y se ubican donde haga falta.
                </p>

                <div class="btn-group mb-3" role="group" aria-label="Banco de firmas">
<?php foreach (SIGNER_SOURCES as $key => $label):
    $count = count(array_filter($rows, fn ($r) => $r['source'] === $key)); ?>
                    <a class="btn <?= $key === $bank ? 'btn-primary' : 'btn-outline-primary' ?>" href="<?= e(url('PHP/Signers.php?bank=' . $key)) ?>"<?= $key === $bank ? ' aria-current="page"' : '' ?>><?= e($label) ?> <span class="badge text-bg-light"><?= $count ?></span></a>
<?php endforeach; ?>
                </div>

                <div class="table-responsive">
                    <table class="table table-striped align-middle data-table">
                        <thead>
                            <tr>
                                <th class="no-sort">Firma</th>
                                <th>Nombre</th>
                                <th>Cargo</th>
                                <th><?= $bank === 'academic' ? 'Organización' : 'Aliada' ?></th>
                                <th>Vigencia</th>
<?php if ($canEdit): ?>
                                <th class="no-sort text-end">Acciones</th>
<?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
<?php foreach ($rows as $row):
    if ($row['source'] !== $bank) {
        continue;
    }
    $json = json_encode([
        'id' => $row['id'], 'position_title' => $row['position_title'],
        'valid_from' => $row['valid_from'], 'valid_until' => $row['valid_until'],
    ], JSON_UNESCAPED_UNICODE);
    $scope = $row['source'] === 'partner'
        ? $row['partner_name'] . ' (' . $row['partner_code'] . ')'
        : ($row['organization_name'] ?? 'Toda la UCLA');
    $validity = ($row['valid_from'] ? date('d/m/Y', strtotime($row['valid_from'])) : '…') . ' – ' . ($row['valid_until'] ? date('d/m/Y', strtotime($row['valid_until'])) : '…'); ?>
                            <tr>
                                <td>
<?php if ($row['signature_path']): ?>
                                    <img src="<?= e(url('PHP/File.php?signer=' . $row['id'])) ?>" alt="Firma" class="signature-thumb" loading="lazy">
<?php else: ?>
                                    <span class="text-muted">Sin imagen</span>
<?php endif; ?>
                                </td>
                                <td><?= e($row['first_name'] . ' ' . $row['last_name']) ?><br><small class="text-muted"><?= e($row['document_type'] . '-' . $row['document_number']) ?></small></td>
                                <td><?= e($row['position_title']) ?></td>
                                <td><?= e($scope) ?></td>
                                <td>
                                    <?= e($validity) ?>
                                    <?= signer_is_current($row) ? '' : '<br><span class="badge text-bg-warning">No vigente</span>' ?>
                                </td>
<?php if ($canEdit): ?>
                                <td class="text-end text-nowrap">
                                    <button type="button" class="btn btn-sm edit-btn" title="Editar" data-target="#modal_signer_edit" data-mode="edit" data-record="<?= e($json) ?>"><i class="bx bx-edit"></i></button>
                                </td>
<?php endif; ?>
                            </tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

<?php if ($canEdit): ?>
            <div class="modal fade" id="modal_signer" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <form class="modal-content" action="<?= e(url('Configuration/Process_Signer.php')) ?>" method="POST" enctype="multipart/form-data">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id">
                        <div class="modal-header">
                            <h5 class="modal-title" data-modal-title="firmante">Firmante</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="signer_source">Banco de firmas</label>
                                    <select class="form-select" id="signer_source" name="source" required>
<?php foreach (SIGNER_SOURCES as $key => $label): ?>
                                        <option value="<?= e($key) ?>"><?= e($label) ?></option>
<?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6" data-show-when="source=academic">
                                    <label class="form-label" for="signer_organization">Organización <span class="text-muted">(opcional)</span></label>
                                    <select class="form-select" id="signer_organization" name="organization_id">
                                        <option value="">Toda la UCLA (rector, secretario…)</option>
<?php foreach ($organizations as $o): ?>
                                        <option value="<?= (int) $o['id'] ?>"><?= e($o['name']) ?></option>
<?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6" data-show-when="source=partner">
                                    <label class="form-label" for="signer_partner">Aliada</label>
                                    <select class="form-select" id="signer_partner" name="partner_id" required>
<?php foreach ($partners as $p): ?>
                                        <option value="<?= (int) $p['id'] ?>"><?= e($p['name'] . ' (' . $p['code'] . ')') ?></option>
<?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="signer_document_type">Documento</label>
                                    <select class="form-select" id="signer_document_type" name="document_type" required>
<?php foreach (PERSON_DOCUMENT_TYPES as $key => $label): ?>
                                        <option value="<?= e($key) ?>"><?= e($label) ?></option>
<?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="signer_document_number">Número</label>
                                    <input class="form-control" type="text" id="signer_document_number" name="document_number" maxlength="20" pattern="[0-9A-Za-z.\-]{4,24}" required>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="signer_first_name">Nombre</label>
                                    <input class="form-control" type="text" id="signer_first_name" name="first_name" maxlength="100" required>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="signer_last_name">Apellido</label>
                                    <input class="form-control" type="text" id="signer_last_name" name="last_name" maxlength="100" required>
                                </div>
<?php $commonFields = function (string $prefix): void { ?>
                                <div class="col-md-6">
                                    <label class="form-label" for="<?= $prefix ?>_position_title">Cargo</label>
                                    <input class="form-control" type="text" id="<?= $prefix ?>_position_title" name="position_title" maxlength="150" required>
                                    <div class="form-text">Tal como saldrá debajo de la firma.</div>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="<?= $prefix ?>_valid_from">Vigente desde <span class="text-muted">(opcional)</span></label>
                                    <input class="form-control" type="date" id="<?= $prefix ?>_valid_from" name="valid_from">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="<?= $prefix ?>_valid_until">Hasta <span class="text-muted">(opcional)</span></label>
                                    <input class="form-control" type="date" id="<?= $prefix ?>_valid_until" name="valid_until">
                                </div>
<?php }; $commonFields('signer'); ?>
                                <div class="col-12">
                                    <label class="form-label" for="signer_signature">Imagen de la firma</label>
                                    <input class="form-control" type="file" id="signer_signature" name="signature" accept="image/png,image/jpeg" required>
                                    <div class="form-text">PNG o JPG, hasta 2 MB. Mejor en PNG con fondo transparente.</div>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer" data-edit-only>
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" name="action" value="save" class="btn btn-primary">Guardar</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="modal fade" id="modal_signer_edit" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <form class="modal-content" action="<?= e(url('Configuration/Process_Signer.php')) ?>" method="POST" enctype="multipart/form-data">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id">
                        <div class="modal-header">
                            <h5 class="modal-title" data-modal-title="firmante">Firmante</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            <p class="text-muted">La persona y el banco no cambian: si cambia la autoridad, registre un firmante nuevo y dé de baja este.</p>
                            <div class="row g-3">
<?php $commonFields('signer_edit'); ?>
                                <div class="col-12">
                                    <label class="form-label" for="signer_edit_signature">Reemplazar la imagen <span class="text-muted">(opcional)</span></label>
                                    <input class="form-control" type="file" id="signer_edit_signature" name="signature" accept="image/png,image/jpeg">
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer" data-edit-only>
                            <button type="submit" name="action" value="delete" class="btn btn-danger me-auto" formnovalidate data-confirm="¿Dar de baja este firmante? Los diplomas ya emitidos conservan su firma.">Dar de baja</button>
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" name="action" value="save" class="btn btn-primary">Guardar</button>
                        </div>
                    </form>
                </div>
            </div>
<?php endif; ?>
<?php
page_end();
