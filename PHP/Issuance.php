<?php
/** Emisión de los diplomas de una cohorte: preparar, seguir el aval, emitir, descargar y anular. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/programs.php';
require_once __DIR__ . '/../includes/enrollments.php';
require_once __DIR__ . '/../includes/signers.php';
require_once __DIR__ . '/../includes/issuance.php';
require_once __DIR__ . '/../includes/help.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

$cohort = find_cohort((string) ($_GET['cohort'] ?? ''));
if ($cohort === null) {
    flash('error', 'La cohorte no existe o no tiene acceso a ella.');
    redirect('PHP/Programs.php');
}
$canWrite = can_write_organization((int) $cohort['organization_id']) && $cohort['status'] !== 'cancelled';
$template = cohort_template((int) $cohort['id']);
$blockers = issuance_blockers($cohort, $template);
$rows = issuance_rows((int) $cohort['id']);
$required = (int) ($cohort['endorsement_required'] ?? 0) === 1 && $cohort['endorsing_partner_id'] !== null;

$counts = ['ready' => 0, 'pending_endorsement' => 0, 'rejected' => 0, 'issued' => 0, 'to_prepare' => 0];
foreach ($rows as $r) {
    if ($r['certificate_status'] === 'issued') {
        $counts['issued']++;
    } elseif ($r['draft_status'] !== null) {
        $counts[$r['draft_status']] = ($counts[$r['draft_status']] ?? 0) + 1;
    } elseif (in_array($r['outcome'], CERTIFIABLE_OUTCOMES, true)) {
        $counts['to_prepare']++;
    }
}
$stale = 0;
foreach ($rows as $r) {
    if ($r['draft_id'] !== null && $template !== null && (int) $r['draft_template_id'] !== (int) $template['id']) {
        $stale++;
    }
}

page_start('Emisión · ' . $cohort['code'], 'programs', ['datatables' => true]);
?>
            <div class="container">
                <a href="<?= e(url('PHP/Cohorts.php?program=' . $cohort['program_id'])) ?>" class="btn btn-sm btn-link px-0 mb-2"><i class="bx bx-chevron-left"></i> Cohortes de <?= e($cohort['program_name']) ?></a>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h2 class="mb-0 me-auto">Emisión de diplomas</h2>
                    <?= help_button('emitir') ?>
                    <a class="btn btn-outline-secondary" href="<?= e(url('PHP/Enrollments.php?cohort=' . $cohort['id'])) ?>"><i class="bx bx-group"></i> Participantes</a>
                    <a class="btn btn-outline-secondary" href="<?= e(url('PHP/Template_Designer.php?cohort=' . $cohort['id'])) ?>"><i class="bx bx-palette"></i> Diseño</a>
                </div>
                <p class="text-muted mb-3">
                    <code><?= e($cohort['code']) ?></code> · <?= e($cohort['type_name']) ?> · <?= e($cohort['organization_name']) ?> ·
                    <?= $cohort['endorser_name'] ? 'Avala ' . e($cohort['endorser_name']) . ($required ? ' (aval obligatorio)' : ' (aval no obligatorio)') : 'Solo la UCLA: sin aval' ?>
                </p>

<?php foreach ($blockers as $b): ?>
                <div class="alert alert-warning py-2 mb-2"><i class="bx bx-error"></i> <?= e($b) ?>
<?php if (str_contains($b, 'dirección pública')): ?> <a href="<?= e(url('PHP/Settings.php')) ?>">Ir a Ajustes</a><?php elseif (str_contains($b, 'registro del estudio')): ?> <a href="<?= e(url('PHP/Cohorts.php?program=' . $cohort['program_id'])) ?>">Editar la cohorte</a><?php elseif (str_contains($b, 'libro')): ?> <a href="<?= e(url('PHP/Registry_Books.php')) ?>">Libros de registro</a><?php elseif (str_contains($b, 'diseño') || str_contains($b, 'firm')): ?> <a href="<?= e(url('PHP/Template_Designer.php?cohort=' . $cohort['id'])) ?>">Ir al diseño</a><?php endif; ?>
                </div>
<?php endforeach; ?>
<?php if ($stale > 0): ?>
                <div class="alert alert-info py-2 mb-2"><i class="bx bx-info-circle"></i> El diseño cambió después de preparar <?= $stale ?> diploma(s). Use «Preparar diplomas» para ponerlos al día<?= $required ? ' (volverán a pasar por el aval)' : '' ?>.</div>
<?php endif; ?>

                <div class="d-flex flex-wrap gap-2 align-items-center my-3">
                    <span class="badge text-bg-light border">Por preparar: <?= $counts['to_prepare'] ?></span>
<?php if ($required): ?>
                    <span class="badge text-bg-warning">Esperando aval: <?= $counts['pending_endorsement'] ?></span>
                    <span class="badge text-bg-danger">Rechazados: <?= $counts['rejected'] ?></span>
<?php endif; ?>
                    <span class="badge text-bg-primary">Listos: <?= $counts['ready'] ?></span>
                    <span class="badge text-bg-success">Emitidos: <?= $counts['issued'] ?></span>
<?php if ($canWrite && $template !== null): ?>
                    <form method="POST" action="<?= e(url('Configuration/Process_Issuance.php')) ?>" class="ms-auto d-flex gap-2">
                        <?= csrf_field() ?>
                        <input type="hidden" name="cohort_id" value="<?= (int) $cohort['id'] ?>">
                        <button type="submit" name="action" value="prepare" class="btn btn-outline-primary">Preparar diplomas</button>
<?php if (!$blockers && $counts['ready'] > 0): ?>
                        <button type="submit" name="action" value="issue_all" class="btn btn-success" data-confirm="¿Emitir los <?= $counts['ready'] ?> diplomas listos? Quedarán asentados en el libro de registro y no se podrán modificar, solo anular.">Emitir los listos (<?= $counts['ready'] ?>)</button>
<?php endif; ?>
                    </form>
<?php endif; ?>
                </div>

                <div class="table-responsive">
                    <table class="table table-striped align-middle data-table">
                        <thead>
                            <tr>
                                <th>Participante</th>
                                <th>Documento</th>
                                <th>Resultado</th>
                                <th>Diploma</th>
                                <th class="no-sort text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
<?php foreach ($rows as $r):
    $certifiable = in_array($r['outcome'], CERTIFIABLE_OUTCOMES, true); ?>
                            <tr>
                                <td><?= e($r['person_name']) ?><br><small class="text-muted"><?= e(PARTICIPATIONS[$r['participation']]) ?></small></td>
                                <td class="text-nowrap"><?= e($r['document_type'] . '-' . $r['document_number']) ?></td>
                                <td><?= e(OUTCOMES[$r['outcome']]) ?></td>
                                <td>
<?php if ($r['certificate_status'] === 'issued'): ?>
                                    <span class="badge text-bg-success">Emitido</span> <code><?= e($r['verification_code']) ?></code><br>
                                    <small class="text-muted"><?= e(date('d/m/Y', strtotime($r['issued_on']))) ?> · Libro <?= (int) $r['book_number'] ?>, folio <?= (int) $r['folio'] ?>, renglón <?= (int) $r['line'] ?></small>
<?php elseif ($r['draft_status'] !== null): ?>
                                    <span class="badge <?= ['pending_endorsement' => 'text-bg-warning', 'ready' => 'text-bg-primary', 'rejected' => 'text-bg-danger', 'draft' => 'text-bg-light border'][$r['draft_status']] ?>"><?= e(DRAFT_STATUSES[$r['draft_status']]) ?></span>
<?php if ($r['replaces_certificate_id']): ?><small class="text-muted"> · reemisión</small><?php endif; ?>
<?php if ($r['draft_status'] === 'rejected' && $r['last_reason']): ?><br><small class="text-danger">Motivo: <?= e($r['last_reason']) ?></small><?php endif; ?>
<?php elseif ($r['certificate_status'] === 'revoked'): ?>
                                    <span class="badge text-bg-secondary">Anulado</span> <code><?= e($r['verification_code']) ?></code><br><small class="text-muted"><?= e($r['revocation_reason']) ?></small>
<?php elseif ($certifiable): ?>
                                    <span class="text-muted">Por preparar</span>
<?php else: ?>
                                    <span class="text-muted">Sin derecho a diploma</span>
<?php endif; ?>
                                </td>
                                <td class="text-end text-nowrap">
<?php if ($r['draft_id'] !== null): ?>
                                    <a class="btn btn-sm edit-btn" title="Ver el diploma" href="<?= e(url('PHP/Diploma_Draft.php?draft=' . $r['draft_id'])) ?>" target="_blank" rel="noopener"><i class="bx bx-show"></i></a>
<?php if ($canWrite && !$blockers && $r['draft_status'] === 'ready'): ?>
                                    <form method="POST" action="<?= e(url('Configuration/Process_Issuance.php')) ?>" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="cohort_id" value="<?= (int) $cohort['id'] ?>">
                                        <input type="hidden" name="drafts[]" value="<?= (int) $r['draft_id'] ?>">
                                        <button type="submit" name="action" value="issue" class="btn btn-sm btn-success" data-confirm="¿Emitir el diploma de <?= e($r['person_name']) ?>?">Emitir</button>
                                    </form>
<?php endif; ?>
<?php endif; ?>
<?php if ($r['certificate_id'] !== null): ?>
                                    <a class="btn btn-sm edit-btn" title="Descargar PDF" href="<?= e(url('PHP/Certificate_File.php?id=' . $r['certificate_id'])) ?>"><i class="bx bxs-file-pdf"></i></a>
<?php endif; ?>
<?php if ($canWrite && $r['certificate_status'] === 'issued'): ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger" title="Anular" data-target="#modal_revoke" data-mode="edit"
                                        data-record="<?= e(json_encode(['certificate_id' => $r['certificate_id'], 'who' => $r['person_name'] . ' · ' . $r['verification_code']], JSON_UNESCAPED_UNICODE)) ?>">Anular</button>
<?php endif; ?>
                                </td>
                            </tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="small text-muted mt-2">Para reemitir un diploma anulado (por ejemplo, para corregir un nombre), corrija los datos y use «Preparar diplomas»: el nuevo diploma pasa por el aval si corresponde y queda enlazado al anulado.</p>
            </div>

<?php if ($canWrite): ?>
            <div class="modal fade" id="modal_revoke" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form class="modal-content" action="<?= e(url('Configuration/Process_Issuance.php')) ?>" method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="cohort_id" value="<?= (int) $cohort['id'] ?>">
                        <input type="hidden" name="certificate_id">
                        <div class="modal-header">
                            <h5 class="modal-title">Anular diploma</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            <input class="form-control-plaintext fw-semibold" name="who" readonly data-readonly>
                            <p class="small text-muted">La anulación no se puede deshacer. La verificación pública mostrará el diploma como anulado, con la fecha.</p>
                            <label class="form-label" for="revoke_reason">Motivo</label>
                            <textarea class="form-control" id="revoke_reason" name="reason" rows="3" minlength="<?= REVOCATION_MIN_CHARS ?>" maxlength="500" required></textarea>
                        </div>
                        <div class="modal-footer" data-edit-only>
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" name="action" value="revoke" class="btn btn-danger">Anular</button>
                        </div>
                    </form>
                </div>
            </div>
<?php endif; ?>
<?php
page_end();
