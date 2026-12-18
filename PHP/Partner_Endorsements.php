<?php
/** Portal de aliadas: diplomas que esperan su aval, agrupados por cohorte. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/enrollments.php';
require_once __DIR__ . '/../includes/help.php';
require_once __DIR__ . '/../includes/layout.php';

$roles = require_partner_user();
$ids = array_keys($roles);
$in = implode(',', array_fill(0, count($ids), '?'));
$rows = db_all(
    "SELECT d.id, d.endorsing_partner_id, e.participation, e.outcome, p.document_type, p.document_number,
            CONCAT(p.last_name, ', ', p.first_name) AS person_name,
            c.id AS cohort_id, c.code, c.year, c.cohort_number, pr.name AS program_name, o.name AS organization_name, pa.name AS partner_name
     FROM certificate_drafts d
     JOIN enrollments e ON e.id = d.enrollment_id
     JOIN persons p ON p.id = e.person_id
     JOIN cohorts c ON c.id = e.cohort_id
     JOIN programs pr ON pr.id = c.program_id
     JOIN organizations o ON o.id = pr.organization_id
     JOIN partners pa ON pa.id = d.endorsing_partner_id
     WHERE d.status = 'pending_endorsement' AND d.endorsing_partner_id IN ($in)
     ORDER BY c.year DESC, c.code, p.last_name, p.first_name",
    $ids
);
$byCohort = [];
foreach ($rows as $r) {
    $byCohort[$r['cohort_id']][] = $r;
}

page_start('Diplomas por avalar', 'endorsements');
?>
            <div class="container">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h2 class="mb-0 me-auto">Diplomas por avalar</h2>
                    <?= help_button('avalar') ?>
                </div>
                <p class="text-muted mb-4">
                    Revise cada diploma (<i class="bx bx-show"></i>) y avale los que estén correctos. Si un dato está mal, recházelo indicando el motivo:
                    la UCLA lo corrige y se lo vuelve a enviar. Un diploma solo se emite con su aval.
                </p>
<?php if (!$byCohort): ?>
                <div class="alert alert-light border">No hay diplomas esperando su aval.</div>
<?php endif; ?>
<?php foreach ($byCohort as $cohortId => $items):
    $first = $items[0];
    $canEndorse = ($roles[(int) $first['endorsing_partner_id']] ?? '') === 'endorser'; ?>
                <form class="card mb-4" method="POST" action="<?= e(url('Configuration/Process_Endorsement.php')) ?>">
                    <?= csrf_field() ?>
                    <div class="card-body">
                        <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                            <div class="me-auto">
                                <h5 class="mb-0"><?= e($first['program_name']) ?></h5>
                                <small class="text-muted"><code><?= e($first['code']) ?></code> · <?= e($first['organization_name']) ?> · avala <?= e($first['partner_name']) ?></small>
                            </div>
                            <span class="badge text-bg-warning"><?= count($items) ?> por avalar</span>
                        </div>
                        <table class="table table-sm align-middle mb-3">
                            <thead>
                                <tr>
<?php if ($canEndorse): ?>
                                    <th style="width: 2rem"><input class="form-check-input" type="checkbox" checked aria-label="Seleccionar todos" onchange="this.closest('form').querySelectorAll('[name=&quot;drafts[]&quot;]').forEach(c => c.checked = this.checked)"></th>
<?php endif; ?>
                                    <th>Participante</th>
                                    <th>Documento</th>
                                    <th>Participación</th>
                                    <th class="text-end">Diploma</th>
                                </tr>
                            </thead>
                            <tbody>
<?php foreach ($items as $r): ?>
                                <tr>
<?php if ($canEndorse): ?>
                                    <td><input class="form-check-input" type="checkbox" name="drafts[]" value="<?= (int) $r['id'] ?>" checked aria-label="Seleccionar a <?= e($r['person_name']) ?>"></td>
<?php endif; ?>
                                    <td><?= e($r['person_name']) ?></td>
                                    <td class="text-nowrap"><?= e($r['document_type'] . '-' . $r['document_number']) ?></td>
                                    <td><?= e(PARTICIPATIONS[$r['participation']]) ?> · <?= e(OUTCOMES[$r['outcome']]) ?></td>
                                    <td class="text-end"><a class="btn btn-sm edit-btn" title="Ver el diploma" href="<?= e(url('PHP/Diploma_Draft.php?draft=' . $r['id'])) ?>" target="_blank" rel="noopener"><i class="bx bx-show"></i></a></td>
                                </tr>
<?php endforeach; ?>
                            </tbody>
                        </table>
<?php if ($canEndorse): ?>
                        <div class="row g-2 align-items-end">
                            <div class="col-md-7">
                                <label class="form-label small mb-0" for="reason_<?= (int) $cohortId ?>">Motivo del rechazo <span class="text-muted">(solo si rechaza)</span></label>
                                <input class="form-control form-control-sm" id="reason_<?= (int) $cohortId ?>" name="reason" maxlength="500" placeholder="Ej.: el segundo apellido está mal escrito">
                            </div>
                            <div class="col-md-5 d-flex gap-2 justify-content-md-end">
                                <button type="submit" name="action" value="reject" class="btn btn-outline-danger">Rechazar seleccionados</button>
                                <button type="submit" name="action" value="approve" class="btn btn-success" data-confirm="¿Avalar los diplomas seleccionados?">Avalar seleccionados</button>
                            </div>
                        </div>
<?php else: ?>
                        <p class="small text-muted mb-0">Su usuario puede consultar, pero no avalar.</p>
<?php endif; ?>
                    </div>
                </form>
<?php endforeach; ?>
            </div>
<?php
page_end();
