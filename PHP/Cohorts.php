<?php
/** Cohortes de un programa: cada vez que se dicta. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/programs.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

$program = find_program((string) ($_GET['program'] ?? ''));
if ($program === null) {
    flash('error', 'El programa no existe o no tiene acceso a él.');
    redirect('PHP/Programs.php');
}
$canWrite = can_write_organization((int) $program['organization_id']);

$rows = cohort_rows((int) $program['id']);
$allies = db_all("SELECT id, name, code, endorsement_required FROM partners WHERE status = 'active' AND role = 'aliada' ORDER BY name");
$partners = db_all("SELECT id, name FROM partners WHERE status = 'active' ORDER BY name");
$funding = db_all("SELECT id, name FROM funding_units WHERE status = 'active' ORDER BY name");

$blank = json_encode([
    'id' => '', 'cohort_number' => (string) ((int) max(array_column($rows, 'cohort_number') ?: [0]) + 1), 'year' => date('Y'),
    'period_label' => '', 'study_registration_number' => '', 'starts_on' => '', 'ends_on' => '', 'modality' => '', 'hours' => (string) ($program['total_hours'] ?? ''),
    'endorsing_partner_id' => '', 'partner_id' => '', 'funding_unit_id' => '', 'notes' => '', 'status' => 'open',
]);

function date_es(?string $date): string
{
    return $date ? date('d/m/Y', strtotime($date)) : '…';
}

page_start('Cohortes · ' . $program['name'], 'programs', ['datatables' => true]);
?>
            <div class="container">
                <a href="<?= e(url('PHP/Programs.php')) ?>" class="btn btn-sm btn-link px-0 mb-2"><i class="bx bx-chevron-left"></i> Programas</a>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h2 class="mb-0 me-auto"><?= e($program['name']) ?></h2>
<?php if ($canWrite): ?>
                    <button type="button" class="btn btn-primary" data-target="#modal_cohort" data-mode="create" data-record="<?= e($blank) ?>">
                        <i class="bx bx-plus"></i> Nueva cohorte
                    </button>
<?php endif; ?>
                </div>
                <p class="text-muted mb-4"><?= e($program['type_name']) ?> · <?= e($program['organization_name']) ?><?= $program['total_hours'] ? ' · ' . (int) $program['total_hours'] . ' horas' : '' ?></p>

                <div class="table-responsive">
                    <table class="table table-striped align-middle data-table">
                        <thead>
                            <tr>
                                <th>Código</th>
                                <th>Cohorte</th>
                                <th>Fechas</th>
                                <th>Avala</th>
                                <th>Participantes</th>
                                <th>Estado</th>
<?php if ($canWrite): ?>
                                <th class="no-sort text-end">Acciones</th>
<?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
<?php foreach ($rows as $row):
    $record = array_intersect_key($row, array_flip(['id', 'cohort_number', 'year', 'period_label', 'study_registration_number', 'starts_on', 'ends_on', 'modality', 'hours', 'endorsing_partner_id', 'partner_id', 'funding_unit_id', 'notes', 'status']));
    $record['code'] = $row['code'];
    $json = json_encode($record, JSON_UNESCAPED_UNICODE);
    $badge = ['planned' => 'text-bg-light', 'open' => 'text-bg-success', 'closed' => 'text-bg-secondary', 'cancelled' => 'text-bg-danger'][$row['status']]; ?>
                            <tr>
                                <td class="text-nowrap"><code><?= e($row['code']) ?></code></td>
                                <td><?= (int) $row['cohort_number'] ?> · <?= (int) $row['year'] ?><?= $row['period_label'] ? ' (' . e($row['period_label']) . ')' : '' ?><br><small class="text-muted"><?= (int) $row['hours'] ?> h<?= $row['modality'] ? ' · ' . e(COHORT_MODALITIES[$row['modality']]) : '' ?></small><?= $row['study_registration_number'] ? '<br><small class="text-muted text-nowrap" title="N.º de registro del estudio">Reg. ' . e($row['study_registration_number']) . '</small>' : '' ?></td>
                                <td class="text-nowrap"><?= e(date_es($row['starts_on'])) ?> – <?= e(date_es($row['ends_on'])) ?></td>
                                <td><?= $row['endorser_name'] ? e($row['endorser_name']) : '<span class="text-muted">Solo la UCLA</span>' ?><?= $row['coorganizer_name'] ? '<br><small class="text-muted">Con ' . e($row['coorganizer_name']) . '</small>' : '' ?></td>
                                <td><a href="<?= e(url('PHP/Enrollments.php?cohort=' . $row['id'])) ?>"><?= (int) $row['enrollments'] ?> <i class="bx bx-group"></i></a></td>
                                <td><span class="badge <?= $badge ?>"><?= e(COHORT_STATUSES[$row['status']]) ?></span></td>
<?php if ($canWrite): ?>
                                <td class="text-end text-nowrap">
                                    <a class="btn btn-sm edit-btn" title="Emisión de diplomas" href="<?= e(url('PHP/Issuance.php?cohort=' . $row['id'])) ?>"><i class="bx bx-certification"></i></a>
                                    <a class="btn btn-sm edit-btn" title="Diseño del diploma" href="<?= e(url('PHP/Template_Designer.php?cohort=' . $row['id'])) ?>"><i class="bx bx-palette"></i></a>
                                    <button type="button" class="btn btn-sm edit-btn" title="Editar" data-target="#modal_cohort" data-mode="edit" data-record="<?= e($json) ?>"><i class="bx bx-edit"></i></button>
                                </td>
<?php endif; ?>
                            </tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

<?php if ($canWrite): ?>
            <div class="modal fade" id="modal_cohort" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <form class="modal-content" action="<?= e(url('Configuration/Process_Cohort.php')) ?>" method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id">
                        <input type="hidden" name="program_id" value="<?= (int) $program['id'] ?>">
                        <div class="modal-header">
                            <h5 class="modal-title" data-modal-title="cohorte">Cohorte</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row g-3">
                                <div class="col-12" data-existing-only>
                                    <label class="form-label" for="cohort_code">Código</label>
                                    <input class="form-control" type="text" id="cohort_code" name="code" readonly data-readonly>
                                    <div class="form-text">Permanente: va impreso en los diplomas y no cambia.</div>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="cohort_number">N.º de cohorte</label>
                                    <input class="form-control" type="number" id="cohort_number" name="cohort_number" min="1" max="9999" required>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="cohort_year">Año</label>
                                    <input class="form-control" type="number" id="cohort_year" name="year" min="1962" max="<?= (int) date('Y') + 2 ?>" required>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="cohort_period">Período <span class="text-muted">(opc.)</span></label>
                                    <input class="form-control" type="text" id="cohort_period" name="period_label" maxlength="20" placeholder="2026-I">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="cohort_hours">Horas</label>
                                    <input class="form-control" type="number" id="cohort_hours" name="hours" min="1" max="10000" required>
                                </div>
                                <div class="col-md-12">
                                    <label class="form-label" for="cohort_registration">N.º de registro del estudio <span class="text-muted">(opc.)</span></label>
                                    <input class="form-control" type="text" id="cohort_registration" name="study_registration_number" maxlength="30" autocomplete="off" spellcheck="false">
                                    <div class="form-text">El número con que está registrado este estudio. Se puede imprimir en el diploma con <code>{registro_estudio}</code> y se muestra al verificarlo.</div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="cohort_starts">Inicio <span class="text-muted">(opc.)</span></label>
                                    <input class="form-control" type="date" id="cohort_starts" name="starts_on">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="cohort_ends">Fin <span class="text-muted">(opc.)</span></label>
                                    <input class="form-control" type="date" id="cohort_ends" name="ends_on">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="cohort_modality">Modalidad <span class="text-muted">(opc.)</span></label>
                                    <select class="form-select" id="cohort_modality" name="modality">
                                        <option value="">—</option>
<?php foreach (COHORT_MODALITIES as $key => $label): ?>
                                        <option value="<?= e($key) ?>"><?= e($label) ?></option>
<?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="cohort_endorser">Aliada que avala</label>
                                    <select class="form-select" id="cohort_endorser" name="endorsing_partner_id">
                                        <option value="">Solo la UCLA (sin aliada)</option>
<?php foreach ($allies as $a): ?>
                                        <option value="<?= (int) $a['id'] ?>"><?= e($a['name'] . ' (' . $a['code'] . ')' . ($a['endorsement_required'] ? ' · exige aval' : '')) ?></option>
<?php endforeach; ?>
                                    </select>
                                    <div class="form-text">Su código se agrega al código de la cohorte.</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="cohort_partner">Coorganizador <span class="text-muted">(opc.)</span></label>
                                    <select class="form-select" id="cohort_partner" name="partner_id">
                                        <option value="">—</option>
<?php foreach ($partners as $p): ?>
                                        <option value="<?= (int) $p['id'] ?>"><?= e($p['name']) ?></option>
<?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="cohort_funding">Unidad de recursos <span class="text-muted">(opc.)</span></label>
                                    <select class="form-select" id="cohort_funding" name="funding_unit_id">
                                        <option value="">—</option>
<?php foreach ($funding as $f): ?>
                                        <option value="<?= (int) $f['id'] ?>"><?= e($f['name']) ?></option>
<?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6" data-existing-only>
                                    <label class="form-label" for="cohort_status">Estado</label>
                                    <select class="form-select" id="cohort_status" name="status">
<?php foreach (COHORT_STATUSES as $key => $label): ?>
                                        <option value="<?= e($key) ?>"><?= e($label) ?></option>
<?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="cohort_notes">Notas <span class="text-muted">(opcional)</span></label>
                                    <textarea class="form-control" id="cohort_notes" name="notes" rows="2" maxlength="2000"></textarea>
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
<?php endif; ?>
<?php
page_end();
