<?php
/** Acciones de emisión de una cohorte: preparar borradores, emitir y anular. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/programs.php';
require_once __DIR__ . '/../includes/enrollments.php';
require_once __DIR__ . '/../includes/signers.php';
require_once __DIR__ . '/../includes/issuance.php';

require_login();

$cohort = find_cohort(input('cohort_id'));
$back = 'PHP/Issuance.php?cohort=' . ($cohort['id'] ?? '');
require_post_with_csrf($cohort ? $back : 'PHP/Programs.php');
if ($cohort === null) {
    flash('error', 'La cohorte no existe.');
    redirect('PHP/Programs.php');
}
if (!can_write_organization((int) $cohort['organization_id']) || $cohort['status'] === 'cancelled') {
    flash('error', 'No puede emitir diplomas de esta cohorte.');
    redirect($back);
}
$template = cohort_template((int) $cohort['id']);

switch (input('action')) {
    case 'prepare':
        if ($template === null) {
            flash('error', 'Primero diseñe el diploma de la cohorte.');
            redirect($back);
        }
        try {
            $result = with_transaction(fn () => prepare_drafts($cohort, $template));
        } catch (Throwable $error) {
            fail($error, 'No se pudieron preparar los diplomas.', $back);
        }
        if ($result['created'] + $result['updated'] === 0) {
            flash('info', 'No había diplomas por preparar ni por poner al día.');
        } else {
            $required = (int) ($cohort['endorsement_required'] ?? 0) === 1;
            flash('success', sprintf(
                '%d diploma(s) preparados y %d puestos al día. %s',
                $result['created'],
                $result['updated'],
                $required ? 'Quedan esperando el aval de ' . $cohort['endorser_name'] . '.' : 'Ya se pueden emitir.'
            ));
        }
        redirect($back);

    case 'issue':
    case 'issue_all':
        $ids = null;
        if (input('action') === 'issue') {
            $posted = is_array($_POST['drafts'] ?? null) ? $_POST['drafts'] : [];
            $ids = array_values(array_unique(array_map('intval', array_filter($posted, fn ($v) => is_string($v) && ctype_digit($v)))));
        }
        $blockers = issuance_blockers($cohort, $template);
        if ($blockers) {
            flash('error', 'Aún no se puede emitir: ' . implode(' ', $blockers));
            redirect($back);
        }
        @set_time_limit(300);
        try {
            $result = issue_drafts($cohort, $template, $ids);
        } catch (DomainException $error) {
            flash('error', $error->getMessage());
            redirect($back);
        } catch (Throwable $error) {
            fail($error, 'No se pudo emitir. No se emitió ningún diploma.', $back);
        }
        $n = count($result['issued']);
        flash($n > 0 ? 'success' : 'info', $n > 0 ? "Emitidos $n diploma(s), con su PDF y su código de verificación." : 'No se emitió ningún diploma.');
        if ($result['skipped']) {
            flash('error', 'No se emitieron: ' . implode(' ', array_slice($result['skipped'], 0, 5)) . (count($result['skipped']) > 5 ? ' …' : ''));
        }
        redirect($back);

    case 'revoke':
        $reason = trim(preg_replace('/\s+/', ' ', input('reason')));
        if (mb_strlen($reason) < REVOCATION_MIN_CHARS || mb_strlen($reason) > 500) {
            flash('error', 'Escriba el motivo de la anulación (de ' . REVOCATION_MIN_CHARS . ' a 500 caracteres).');
            redirect($back);
        }
        $certificate = find_certificate_for_user(input('certificate_id'));
        $belongs = $certificate !== null && db_one('SELECT 1 AS x FROM enrollments WHERE id = ? AND cohort_id = ?', [$certificate['enrollment_id'], $cohort['id']]) !== null;
        if (!$belongs) {
            flash('error', 'El diploma no existe en esta cohorte.');
            redirect($back);
        }
        try {
            revoke_certificate($certificate, $reason);
        } catch (DomainException $error) {
            flash('error', $error->getMessage());
            redirect($back);
        } catch (Throwable $error) {
            fail($error, 'No se pudo anular el diploma.', $back);
        }
        flash('success', 'Diploma ' . $certificate['verification_code'] . ' anulado.');
        redirect($back);
}

flash('error', 'Solicitud no válida.');
redirect($back);
