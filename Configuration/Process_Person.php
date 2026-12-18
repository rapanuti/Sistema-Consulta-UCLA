<?php
/** Corrige los datos de una persona (estudiante). */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/students.php';

require_login();
$id = input('id');
$back = ctype_digit($id) ? 'PHP/Student.php?id=' . $id : 'PHP/Students.php';
require_post_with_csrf($back);

$before = find_student($id);
if ($before === null || !can_edit_person((int) $before['id'])) {
    flash('error', 'No tiene permiso para corregir los datos de esta persona.');
    redirect($back);
}

[$v, $errors] = person_input($before, is_institution_admin());
if ($errors) {
    flash('error', implode(' ', $errors));
    redirect($back);
}
$changed = array_filter($v, fn ($value, $key) => (string) $before[$key] !== (string) $value, ARRAY_FILTER_USE_BOTH);
if (!$changed) {
    flash('info', 'No hubo cambios.');
    redirect($back);
}

try {
    with_transaction(function () use ($before, $changed): void {
        db_run(
            'UPDATE persons SET ' . implode(', ', array_map(fn ($c) => "`$c` = ?", array_keys($changed))) . ', updated_by = ? WHERE id = ?',
            [...array_values($changed), $_SESSION['Id_User'], $before['id']]
        );
        audit('update', 'persons', $before['id'], array_intersect_key($before, $changed), $changed);
    });
} catch (Throwable $error) {
    fail($error, 'No se pudieron guardar los datos.', $back);
}

// Lo que dice el diploma salió de estos datos: los borradores abiertos deben prepararse de nuevo.
$printed = ['document_type', 'document_number', 'first_name', 'middle_name', 'last_name', 'second_last_name'];
$open = array_intersect_key($changed, array_flip($printed))
    ? (int) db_one("SELECT COUNT(*) AS n FROM certificate_drafts d JOIN enrollments e ON e.id = d.enrollment_id
                    WHERE e.person_id = ? AND d.status IN ('pending_endorsement','ready','rejected')", [$before['id']])['n']
    : 0;
flash('success', 'Datos guardados.' . ($open > 0
    ? " Tenía $open diploma(s) en preparación: use «Preparar diplomas» en su cohorte para ponerlos al día (si la aliada exige aval, volverán a ella)."
    : ''));
redirect($back);
