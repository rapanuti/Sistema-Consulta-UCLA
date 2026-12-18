<?php
/**
 * Participantes de una cohorte: agregar uno, editar resultado, aprobar pendientes en bloque
 * e importar una planilla CSV (todo o nada).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/programs.php';
require_once __DIR__ . '/../includes/enrollments.php';

require_login();

$cohort = find_cohort(input('cohort_id'));
$back = 'PHP/Enrollments.php?cohort=' . ($cohort['id'] ?? '');
require_post_with_csrf($cohort ? $back : 'PHP/Programs.php');
if ($cohort === null) {
    flash('error', 'La cohorte no existe.');
    redirect('PHP/Programs.php');
}
if (!can_write_organization((int) $cohort['organization_id'])) {
    flash('error', 'No tiene permiso para modificar participantes de esa organización.');
    redirect($back);
}
if ($cohort['status'] === 'cancelled') {
    flash('error', 'La cohorte está cancelada: no admite cambios.');
    redirect($back);
}
$cohortId = (int) $cohort['id'];
$action = input('action');

switch ($action) {
    case 'add':
        [$v, $errors] = participant_input($_POST);
        if ($errors) {
            flash('error', 'No se agregó: ' . implode(', ', $errors) . '.');
            redirect($back);
        }
        try {
            [$result, $notice] = with_transaction(fn () => enroll_participant($cohortId, $v));
        } catch (Throwable $error) {
            fail($error, 'No se pudo agregar al participante.', $back);
        }
        if ($notice !== null) {
            flash('info', $notice);
        }
        flash($result === 'existing' ? 'error' : 'success', $result === 'existing'
            ? 'Esa persona ya está inscrita en la cohorte con esa participación.'
            : 'Participante agregado: ' . $v['first_name'] . ' ' . $v['last_name'] . '.');
        redirect($back);

    case 'update':
        $id = input('id');
        $before = ctype_digit($id) ? db_one('SELECT * FROM enrollments WHERE id = ? AND cohort_id = ?', [$id, $cohortId]) : null;
        if ($before === null) {
            flash('error', 'La inscripción no existe.');
            redirect($back);
        }
        $errors = [];
        $v = ['outcome' => input('outcome')];
        if (!isset(OUTCOMES[$v['outcome']])) {
            $errors[] = 'Seleccione un resultado válido.';
        }
        foreach (['grade' => [0, 100, 'La nota'], 'attendance_percent' => [0, 100, 'La asistencia']] as $field => [$min, $max, $label]) {
            $raw = str_replace(',', '.', input($field));
            if ($raw === '') {
                $v[$field] = null;
            } elseif (!is_numeric($raw) || (float) $raw < $min || (float) $raw > $max) {
                $errors[] = "$label debe estar entre $min y $max.";
            } else {
                $v[$field] = round((float) $raw, 2);
            }
        }
        $v['completed_on'] = valid_date_or_null(input('completed_on'), 'culminación', $errors);
        $v['notes'] = input('notes') ?: null;
        if (db_one("SELECT 1 AS x FROM certificate_drafts WHERE enrollment_id = ? AND status IN ('ready','issued')", [$id]) !== null
            && !in_array($v['outcome'], CERTIFIABLE_OUTCOMES, true)) {
            $errors[] = 'Ya tiene un diploma listo o emitido: para cambiar el resultado, anule primero el diploma.';
        }
        if ($errors) {
            flash('error', implode(' ', $errors));
            redirect($back);
        }
        try {
            with_transaction(function () use ($v, $id, $before): void {
                db_run(
                    'UPDATE enrollments SET ' . implode(', ', array_map(fn ($c) => "`$c` = ?", array_keys($v))) . ', updated_by = ? WHERE id = ?',
                    [...array_values($v), $_SESSION['Id_User'], $id]
                );
                audit('update', 'enrollments', $id, array_intersect_key($before, $v), $v);
            });
        } catch (Throwable $error) {
            fail($error, 'No se pudo guardar el resultado.', $back);
        }
        flash('success', 'Resultado guardado.');
        redirect($back);

    case 'approve_pending':
        try {
            $count = with_transaction(function () use ($cohortId, $cohort): int {
                $ids = array_column(db_all("SELECT id FROM enrollments WHERE cohort_id = ? AND outcome = 'pending'", [$cohortId]), 'id');
                if ($ids) {
                    db_run(
                        "UPDATE enrollments SET outcome = 'approved', completed_on = COALESCE(completed_on, ?), updated_by = ?
                         WHERE cohort_id = ? AND outcome = 'pending'",
                        [$cohort['ends_on'] ?? date('Y-m-d'), $_SESSION['Id_User'], $cohortId]
                    );
                    audit('bulk_approve', 'cohorts', $cohortId, null, ['enrollment_ids' => array_map('intval', $ids)]);
                }
                return count($ids);
            });
        } catch (Throwable $error) {
            fail($error, 'No se pudieron aprobar los participantes.', $back);
        }
        flash('success', $count ? "Aprobados $count participantes pendientes." : 'No había participantes pendientes.');
        redirect($back);

    case 'import':
        $file = $_FILES['csv'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            flash('error', 'Seleccione la planilla (CSV).');
            redirect($back);
        }
        if ($file['size'] > CSV_MAX_BYTES) {
            flash('error', 'La planilla supera 1 MB.');
            redirect($back);
        }
        [$rows, $errors] = read_participants_csv((string) $file['tmp_name']);
        $valid = [];
        $seen = [];
        foreach ($rows as $row) {
            [$v, $rowErrors] = participant_input($row['data']);
            $key = $v['document_type'] . $v['document_number'] . '|' . $v['participation'];
            if (!$rowErrors && isset($seen[$key])) {
                $rowErrors[] = 'repite el documento de la fila ' . $seen[$key];
            }
            if ($rowErrors) {
                $errors[] = 'Fila ' . $row['line'] . ': ' . implode(', ', $rowErrors) . '.';
            } else {
                $seen[$key] = $row['line'];
                $valid[] = $v;
            }
        }
        if ($errors) {
            $shown = array_slice($errors, 0, 8);
            if (count($errors) > 8) {
                $shown[] = '…y ' . (count($errors) - 8) . ' errores más.';
            }
            flash('error', 'No se importó nada. Corrija la planilla: ' . implode(' ', $shown));
            redirect($back);
        }
        $summary = ['created' => 0, 'enrolled' => 0, 'existing' => 0];
        $notices = [];
        try {
            with_transaction(function () use ($valid, $cohortId, $file, &$summary, &$notices): void {
                foreach ($valid as $v) {
                    [$result, $notice] = enroll_participant($cohortId, $v);
                    $summary[$result]++;
                    if ($notice !== null) {
                        $notices[] = $notice;
                    }
                }
                audit('import', 'enrollments', $cohortId, null, ['file' => mb_substr((string) $file['name'], 0, 100), 'rows' => count($valid)] + $summary);
            });
        } catch (Throwable $error) {
            fail($error, 'No se pudo importar la planilla. No se guardó nada.', $back);
        }
        flash('success', sprintf(
            'Planilla importada: %d inscritos (%d personas nuevas)%s.',
            $summary['created'] + $summary['enrolled'],
            $summary['created'],
            $summary['existing'] ? ', ' . $summary['existing'] . ' ya estaban inscritos' : ''
        ));
        if ($notices) {
            flash('info', count($notices) . ' documento(s) ya estaban registrados con otro nombre; se conservó el registrado. Ej.: ' . $notices[0]);
        }
        redirect($back);

    default:
        flash('error', 'Solicitud no válida.');
        redirect($back);
}
