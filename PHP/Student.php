<?php
/** Ficha de un estudiante: sus datos, sus inscripciones y sus diplomas. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/students.php';
require_once __DIR__ . '/../includes/issuance.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

$person = find_student((string) ($_GET['id'] ?? ''));
if ($person === null) {
    flash('error', 'La persona no existe o no pertenece a sus organizaciones.');
    redirect('PHP/Students.php');
}
$id = (int) $person['id'];
$enrollments = student_enrollments($id);
$certificates = student_certificates($id);
$canEdit = can_edit_person($id);
$canChangeDocument = is_institution_admin();
$issued = count(array_filter($certificates, fn ($c) => $c['status'] === 'issued'));
$fecha = fn (?string $d): string => $d ? date('d/m/Y', strtotime($d)) : '—';
$record = json_encode(array_intersect_key($person, array_flip([
    'document_type', 'document_number', 'first_name', 'middle_name', 'last_name', 'second_last_name', 'email', 'phone', 'birth_date', 'gender', 'notes',
])), JSON_UNESCAPED_UNICODE);
$draftLabels = ['pending_endorsement' => 'Esperando aval', 'ready' => 'Listo para emitir', 'rejected' => 'Rechazado por la aliada', 'issued' => 'Emitido'];

page_start(full_name($person), 'students');
?>
            <div class="container">
                <a href="<?= e(url('PHP/Students.php')) ?>" class="btn btn-sm btn-link px-0 mb-2"><i class="bx bx-chevron-left"></i> Estudiantes</a>
                <div class="d-flex flex-wrap align-items-start gap-2 mb-3">
                    <div class="me-auto">
                        <h2 class="mb-0"><?= e(full_name($person)) ?></h2>
                        <div class="text-muted"><?= e(format_document($person['document_type'], $person['document_number'])) ?></div>
                    </div>
<?php if ($canEdit): ?>
                    <button type="button" class="btn btn-outline-primary" data-target="#modal_person" data-mode="edit" data-record="<?= e($record) ?>"><i class="bx bx-edit"></i> Corregir datos</button>
<?php endif; ?>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-lg-5">
                        <div class="card h-100">
                            <div class="card-body">
                                <h5 class="card-title">Datos</h5>
                                <dl class="row mb-0 small">
                                    <dt class="col-5">Correo</dt><dd class="col-7"><?= $person['email'] ? e($person['email']) : '—' ?></dd>
                                    <dt class="col-5">Teléfono</dt><dd class="col-7"><?= $person['phone'] ? e($person['phone']) : '—' ?></dd>
                                    <dt class="col-5">Nacimiento</dt><dd class="col-7"><?= e($fecha($person['birth_date'])) ?></dd>
                                    <dt class="col-5">Género</dt><dd class="col-7"><?= $person['gender'] ? e(GENDERS[$person['gender']]) : '—' ?></dd>
                                    <dt class="col-5">Registrado</dt><dd class="col-7"><?= e($fecha($person['created_at'])) ?></dd>
<?php if ($person['notes']): ?>
                                    <dt class="col-5">Notas</dt><dd class="col-7"><?= nl2br(e($person['notes'])) ?></dd>
<?php endif; ?>
                                </dl>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-7">
                        <div class="card h-100">
                            <div class="card-body d-flex flex-wrap gap-4 align-items-center">
                                <div><div class="fs-3 fw-semibold"><?= count($enrollments) ?></div><div class="small text-muted">Inscripciones</div></div>
                                <div><div class="fs-3 fw-semibold"><?= $issued ?></div><div class="small text-muted">Diplomas vigentes</div></div>
                                <div><div class="fs-3 fw-semibold"><?= count($certificates) - $issued ?></div><div class="small text-muted">Diplomas anulados</div></div>
                            </div>
                        </div>
                    </div>
                </div>

                <h4 class="h5">Inscripciones</h4>
<?php if (!$enrollments): ?>
                <p class="text-muted">No tiene inscripciones<?= is_institution_admin() ? '' : ' en sus organizaciones' ?>.</p>
<?php else: ?>
                <div class="table-responsive mb-4">
                    <table class="table table-striped align-middle">
                        <thead><tr><th>Programa</th><th>Cohorte</th><th>Participación</th><th>Resultado</th><th>Diploma</th></tr></thead>
                        <tbody>
<?php foreach ($enrollments as $en): ?>
                            <tr>
                                <td><?= e($en['program_name']) ?><br><small class="text-muted"><?= e($en['type_name']) ?> · <?= e($en['organization_name']) ?></small></td>
                                <td class="text-nowrap"><a href="<?= e(url('PHP/Enrollments.php?cohort=' . $en['cohort_id'])) ?>"><code><?= e($en['cohort_code']) ?></code></a><br><small class="text-muted">Cohorte <?= (int) $en['cohort_number'] ?> · <?= (int) $en['year'] ?></small></td>
                                <td><?= e(PARTICIPATIONS[$en['participation']] ?? $en['participation']) ?></td>
                                <td><?= e(OUTCOMES[$en['outcome']] ?? $en['outcome']) ?><?= $en['grade'] !== null ? '<br><small class="text-muted">Nota ' . e((string) (float) $en['grade']) . '</small>' : '' ?></td>
                                <td><?= $en['draft_status'] ? e($draftLabels[$en['draft_status']] ?? $en['draft_status']) : '<span class="text-muted">—</span>' ?></td>
                            </tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
<?php endif; ?>

                <h4 class="h5">Diplomas</h4>
<?php if (!$certificates): ?>
                <p class="text-muted">Aún no tiene diplomas emitidos.</p>
<?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped align-middle">
                        <thead><tr><th>Programa</th><th>Registro</th><th>Código</th><th>Emitido</th><th>Estado</th><th class="text-end"><span class="visually-hidden">Acciones</span></th></tr></thead>
                        <tbody>
<?php foreach ($certificates as $ce):
    $snap = json_decode((string) $ce['snapshot'], true)['data'] ?? []; ?>
                            <tr>
                                <td><?= e($ce['program_name']) ?><br><small class="text-muted">A nombre de <?= e((string) ($snap['nombre'] ?? '')) ?></small></td>
                                <td class="text-nowrap"><?= e($ce['registration_number']) ?></td>
                                <td><code><?= e($ce['verification_code']) ?></code></td>
                                <td class="text-nowrap"><?= e($fecha($ce['issued_on'])) ?></td>
                                <td><?= $ce['status'] === 'issued' ? '<span class="badge text-bg-success">Vigente</span>' : '<span class="badge text-bg-danger">Anulado</span><br><small class="text-muted">' . e((string) $ce['revocation_reason']) . '</small>' ?></td>
                                <td class="text-end text-nowrap">
                                    <a class="btn btn-sm view-btn" title="Página pública de verificación" href="<?= e(url('Verify.php?id=' . $ce['public_id'])) ?>" target="_blank" rel="noopener"><i class="bx bx-link-external"></i></a>
<?php if ($ce['pdf_path']): ?>
                                    <a class="btn btn-sm edit-btn" title="Descargar PDF" href="<?= e(url('PHP/Certificate_File.php?id=' . $ce['id'])) ?>"><i class="bx bxs-file-pdf"></i></a>
<?php endif; ?>
                                </td>
                            </tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
<?php endif; ?>
            </div>

<?php if ($canEdit): ?>
            <div class="modal fade" id="modal_person" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <form class="modal-content" action="<?= e(url('Configuration/Process_Person.php')) ?>" method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= $id ?>">
                        <div class="modal-header">
                            <h5 class="modal-title">Corregir datos</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
<?php if ($issued > 0): ?>
                            <div class="alert alert-warning small"><i class="bx bx-error"></i>
                                Tiene <?= $issued ?> diploma(s) vigente(s): <strong>no cambian</strong>, porque lo emitido no se modifica.
                                Si el error está impreso, anúlelo con motivo y vuelva a emitirlo después de corregir.
                            </div>
<?php endif; ?>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label" for="person_doc_type">Tipo de documento</label>
                                    <select class="form-select" id="person_doc_type" name="document_type" <?= $canChangeDocument ? '' : 'disabled data-readonly' ?>>
<?php foreach (DOCUMENT_TYPES as $key => $label): ?>
                                        <option value="<?= e($key) ?>"><?= e($label) ?></option>
<?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-8">
                                    <label class="form-label" for="person_doc_number">Número de documento</label>
                                    <input class="form-control" type="text" id="person_doc_number" name="document_number" maxlength="25" <?= $canChangeDocument ? 'required' : 'readonly data-readonly' ?>>
                                    <div class="form-text"><?= $canChangeDocument ? 'Corríjalo solo si se registró mal: es lo que identifica a la persona.' : 'Solo un administrador de la UCLA puede corregir el documento.' ?></div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="person_first">Primer nombre</label>
                                    <input class="form-control" type="text" id="person_first" name="first_name" maxlength="60" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="person_middle">Segundo nombre <span class="text-muted">(opc.)</span></label>
                                    <input class="form-control" type="text" id="person_middle" name="middle_name" maxlength="60">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="person_last">Primer apellido</label>
                                    <input class="form-control" type="text" id="person_last" name="last_name" maxlength="60" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="person_second_last">Segundo apellido <span class="text-muted">(opc.)</span></label>
                                    <input class="form-control" type="text" id="person_second_last" name="second_last_name" maxlength="60">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="person_email">Correo <span class="text-muted">(opc.)</span></label>
                                    <input class="form-control" type="email" id="person_email" name="email" maxlength="150">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="person_phone">Teléfono <span class="text-muted">(opc.)</span></label>
                                    <input class="form-control" type="tel" id="person_phone" name="phone" maxlength="20">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="person_birth">Fecha de nacimiento <span class="text-muted">(opc.)</span></label>
                                    <input class="form-control" type="date" id="person_birth" name="birth_date" max="<?= date('Y-m-d') ?>">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="person_gender">Género <span class="text-muted">(opc.)</span></label>
                                    <select class="form-select" id="person_gender" name="gender">
                                        <option value="">—</option>
<?php foreach (GENDERS as $key => $label): ?>
                                        <option value="<?= e($key) ?>"><?= e($label) ?></option>
<?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="person_notes">Notas <span class="text-muted">(opc.)</span></label>
                                    <textarea class="form-control" id="person_notes" name="notes" rows="2" maxlength="2000"></textarea>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" class="btn btn-primary">Guardar</button>
                        </div>
                    </form>
                </div>
            </div>
<?php endif; ?>
<?php
page_end();
