<?php
/** Participantes de una cohorte. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/programs.php';
require_once __DIR__ . '/../includes/enrollments.php';
require_once __DIR__ . '/../includes/help.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

$cohort = find_cohort((string) ($_GET['cohort'] ?? ''));
if ($cohort === null) {
    flash('error', 'La cohorte no existe o no tiene acceso a ella.');
    redirect('PHP/Programs.php');
}
$canWrite = can_write_organization((int) $cohort['organization_id']) && $cohort['status'] !== 'cancelled';
$rows = enrollment_rows((int) $cohort['id']);
$counts = array_count_values(array_column($rows, 'outcome'));
$pending = $counts['pending'] ?? 0;

$blank = json_encode(['document_type' => 'V', 'document_number' => '', 'first_name' => '', 'last_name' => '', 'email' => '', 'participation' => 'participant', 'outcome' => 'pending']);

page_start('Participantes · ' . $cohort['code'], 'programs', ['datatables' => true]);
?>
            <div class="container">
                <a href="<?= e(url('PHP/Cohorts.php?program=' . $cohort['program_id'])) ?>" class="btn btn-sm btn-link px-0 mb-2"><i class="bx bx-chevron-left"></i> Cohortes de <?= e($cohort['program_name']) ?></a>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h2 class="mb-0 me-auto">Participantes</h2>
                    <?= help_button('participantes') ?>
<?php if ($canWrite): ?>
                    <a class="btn btn-outline-secondary" href="<?= e(url('PHP/Enrollment_Template.php')) ?>"><i class="bx bx-download"></i> Plantilla CSV</a>
                    <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modal_import"><i class="bx bx-upload"></i> Cargar planilla</button>
                    <button type="button" class="btn btn-primary" data-target="#modal_add" data-mode="create" data-record="<?= e($blank) ?>"><i class="bx bx-plus"></i> Agregar</button>
<?php endif; ?>
                </div>
                <p class="text-muted mb-3">
                    <code><?= e($cohort['code']) ?></code> · <?= e($cohort['type_name']) ?> · <?= e($cohort['organization_name']) ?>
                </p>

                <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
<?php foreach (OUTCOMES as $key => $label): ?>
                    <span class="badge text-bg-light border"><?= e($label) ?>: <?= (int) ($counts[$key] ?? 0) ?></span>
<?php endforeach; ?>
<?php if ($canWrite && $pending > 0): ?>
                    <form method="POST" action="<?= e(url('Configuration/Process_Enrollment.php')) ?>" class="ms-auto">
                        <?= csrf_field() ?>
                        <input type="hidden" name="cohort_id" value="<?= (int) $cohort['id'] ?>">
                        <button type="submit" name="action" value="approve_pending" class="btn btn-sm btn-success" data-confirm="¿Marcar como aprobados a los <?= $pending ?> participantes pendientes?">Aprobar pendientes (<?= $pending ?>)</button>
                    </form>
<?php endif; ?>
                </div>

                <div class="table-responsive">
                    <table class="table table-striped align-middle data-table">
                        <thead>
                            <tr>
                                <th>Participante</th>
                                <th>Documento</th>
                                <th>Participación</th>
                                <th>Resultado</th>
                                <th>Nota</th>
                                <th>Asistencia</th>
<?php if ($canWrite): ?>
                                <th class="no-sort text-end">Acciones</th>
<?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
<?php foreach ($rows as $row):
    $json = json_encode([
        'id' => $row['id'], 'outcome' => $row['outcome'], 'grade' => $row['grade'], 'attendance_percent' => $row['attendance_percent'],
        'completed_on' => $row['completed_on'], 'notes' => $row['notes'],
    ], JSON_UNESCAPED_UNICODE);
    $badge = ['pending' => 'text-bg-light border', 'approved' => 'text-bg-success', 'attended' => 'text-bg-info', 'not_approved' => 'text-bg-danger', 'withdrawn' => 'text-bg-secondary'][$row['outcome']]; ?>
                            <tr>
                                <td><?= e($row['last_name'] . ', ' . $row['first_name']) ?><?= $row['email'] ? '<br><small class="text-muted">' . e($row['email']) . '</small>' : '' ?></td>
                                <td class="text-nowrap"><?= e($row['document_type'] . '-' . $row['document_number']) ?></td>
                                <td><?= e(PARTICIPATIONS[$row['participation']]) ?></td>
                                <td><span class="badge <?= $badge ?>"><?= e(OUTCOMES[$row['outcome']]) ?></span></td>
                                <td><?= $row['grade'] !== null ? e(rtrim(rtrim($row['grade'], '0'), '.')) : '—' ?></td>
                                <td><?= $row['attendance_percent'] !== null ? e(rtrim(rtrim($row['attendance_percent'], '0'), '.')) . ' %' : '—' ?></td>
<?php if ($canWrite): ?>
                                <td class="text-end text-nowrap">
                                    <button type="button" class="btn btn-sm edit-btn" title="Resultado" data-target="#modal_result" data-mode="edit" data-record="<?= e($json) ?>"><i class="bx bx-edit"></i></button>
                                </td>
<?php endif; ?>
                            </tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

<?php if ($canWrite): ?>
            <div class="modal fade" id="modal_add" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <form class="modal-content" action="<?= e(url('Configuration/Process_Enrollment.php')) ?>" method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="cohort_id" value="<?= (int) $cohort['id'] ?>">
                        <div class="modal-header">
                            <h5 class="modal-title" data-modal-title="inscripción">Inscripción</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row g-3">
                                <div class="col-md-3">
                                    <label class="form-label" for="add_document_type">Documento</label>
                                    <select class="form-select" id="add_document_type" name="document_type" required>
                                        <option value="V">V</option><option value="E">E</option><option value="P">P</option>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="add_document_number">Número</label>
                                    <input class="form-control" type="text" id="add_document_number" name="document_number" maxlength="24" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="add_email">Correo <span class="text-muted">(opcional)</span></label>
                                    <input class="form-control" type="email" id="add_email" name="email" maxlength="150">
                                    <div class="form-text">Para enviarle el enlace de su diploma.</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="add_first_name">Nombres</label>
                                    <input class="form-control" type="text" id="add_first_name" name="first_name" maxlength="100" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="add_last_name">Apellidos</label>
                                    <input class="form-control" type="text" id="add_last_name" name="last_name" maxlength="100" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="add_participation">Participación</label>
                                    <select class="form-select" id="add_participation" name="participation">
<?php foreach (PARTICIPATIONS as $key => $label): ?>
                                        <option value="<?= e($key) ?>"><?= e($label) ?></option>
<?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="add_outcome">Resultado</label>
                                    <select class="form-select" id="add_outcome" name="outcome">
<?php foreach (OUTCOMES as $key => $label): ?>
                                        <option value="<?= e($key) ?>"><?= e($label) ?></option>
<?php endforeach; ?>
                                    </select>
                                </div>
                                <p class="form-text col-12 mb-0">Si el documento ya está registrado, se usa esa ficha y su nombre (el de diplomas anteriores).</p>
                            </div>
                        </div>
                        <div class="modal-footer" data-edit-only>
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" name="action" value="add" class="btn btn-primary">Agregar</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="modal fade" id="modal_result" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form class="modal-content" action="<?= e(url('Configuration/Process_Enrollment.php')) ?>" method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="cohort_id" value="<?= (int) $cohort['id'] ?>">
                        <input type="hidden" name="id">
                        <div class="modal-header">
                            <h5 class="modal-title" data-modal-title="resultado">Resultado</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label" for="result_outcome">Resultado</label>
                                    <select class="form-select" id="result_outcome" name="outcome" required>
<?php foreach (OUTCOMES as $key => $label): ?>
                                        <option value="<?= e($key) ?>"><?= e($label) ?></option>
<?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label" for="result_grade">Nota <span class="text-muted">(0–100)</span></label>
                                    <input class="form-control" type="number" id="result_grade" name="grade" min="0" max="100" step="0.01">
                                </div>
                                <div class="col-6">
                                    <label class="form-label" for="result_attendance">Asistencia (%)</label>
                                    <input class="form-control" type="number" id="result_attendance" name="attendance_percent" min="0" max="100" step="0.01">
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="result_completed">Fecha de culminación <span class="text-muted">(opcional)</span></label>
                                    <input class="form-control" type="date" id="result_completed" name="completed_on">
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="result_notes">Notas <span class="text-muted">(opcional)</span></label>
                                    <textarea class="form-control" id="result_notes" name="notes" rows="2" maxlength="2000"></textarea>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer" data-edit-only>
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" name="action" value="update" class="btn btn-primary">Guardar</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="modal fade" id="modal_import" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form class="modal-content" action="<?= e(url('Configuration/Process_Enrollment.php')) ?>" method="POST" enctype="multipart/form-data">
                        <?= csrf_field() ?>
                        <input type="hidden" name="cohort_id" value="<?= (int) $cohort['id'] ?>">
                        <div class="modal-header">
                            <h5 class="modal-title">Cargar planilla de participantes</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            <ol class="small ps-3">
                                <li>Descargue la <a href="<?= e(url('PHP/Enrollment_Template.php')) ?>">plantilla CSV</a> y ábrala con Excel o LibreOffice.</li>
                                <li>Complete una fila por participante. Obligatorio: número de documento, nombres y apellidos.</li>
                                <li>Guárdela como CSV y súbala aquí.</li>
                            </ol>
                            <input class="form-control" type="file" name="csv" accept=".csv,text/csv" required>
                            <div class="form-text">Hasta <?= CSV_MAX_ROWS ?> participantes. Si alguna fila tiene un error, no se importa nada y se indica qué corregir.</div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" name="action" value="import" class="btn btn-primary">Importar</button>
                        </div>
                    </form>
                </div>
            </div>
<?php endif; ?>
<?php
page_end();
