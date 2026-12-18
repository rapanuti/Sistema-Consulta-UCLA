<?php
/** Portal de aliadas: diplomas emitidos de las cohortes que avala. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

$roles = require_partner_user();
$ids = array_keys($roles);
$in = implode(',', array_fill(0, count($ids), '?'));
$rows = db_all(
    "SELECT ce.id, ce.verification_code, ce.issued_on, ce.status, ce.revocation_reason,
            CONCAT(p.last_name, ', ', p.first_name) AS person_name, p.document_type, p.document_number,
            c.code AS cohort_code, pr.name AS program_name
     FROM certificates ce
     JOIN enrollments e ON e.id = ce.enrollment_id
     JOIN persons p ON p.id = e.person_id
     JOIN cohorts c ON c.id = e.cohort_id
     JOIN programs pr ON pr.id = c.program_id
     WHERE c.endorsing_partner_id IN ($in)
     ORDER BY ce.issued_on DESC, ce.id DESC
     LIMIT 2000",
    $ids
);

page_start('Diplomas emitidos', 'partner_certificates', ['datatables' => true]);
?>
            <div class="container">
                <h2 class="mb-1">Diplomas emitidos</h2>
                <p class="text-muted mb-4">Diplomas de los cursos que su organización avala.</p>
                <div class="table-responsive">
                    <table class="table table-striped align-middle data-table">
                        <thead>
                            <tr>
                                <th>Participante</th>
                                <th>Programa</th>
                                <th>Código</th>
                                <th>Emitido</th>
                                <th>Estado</th>
                                <th class="no-sort text-end">PDF</th>
                            </tr>
                        </thead>
                        <tbody>
<?php foreach ($rows as $r): ?>
                            <tr>
                                <td><?= e($r['person_name']) ?><br><small class="text-muted"><?= e($r['document_type'] . '-' . $r['document_number']) ?></small></td>
                                <td><?= e($r['program_name']) ?><br><small class="text-muted"><code><?= e($r['cohort_code']) ?></code></small></td>
                                <td><code><?= e($r['verification_code']) ?></code></td>
                                <td data-order="<?= e($r['issued_on']) ?>"><?= e(date('d/m/Y', strtotime($r['issued_on']))) ?></td>
                                <td><?= $r['status'] === 'issued' ? '<span class="badge text-bg-success">Vigente</span>' : '<span class="badge text-bg-secondary" title="' . e((string) $r['revocation_reason']) . '">Anulado</span>' ?></td>
                                <td class="text-end"><a class="btn btn-sm edit-btn" title="Descargar PDF" href="<?= e(url('PHP/Certificate_File.php?id=' . $r['id'])) ?>"><i class="bx bxs-file-pdf"></i></a></td>
                            </tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
<?php
page_end();
