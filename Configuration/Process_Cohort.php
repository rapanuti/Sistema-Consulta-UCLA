<?php
/** Alta y edición de cohortes. El código se asigna al crearla y no cambia. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/programs.php';

require_login();

$program = find_program(input('program_id'));
$back = 'PHP/Cohorts.php?program=' . ($program['id'] ?? '');
require_post_with_csrf($program ? $back : 'PHP/Programs.php');
if ($program === null) {
    flash('error', 'El programa no existe.');
    redirect('PHP/Programs.php');
}
if (!can_write_organization((int) $program['organization_id'])) {
    flash('error', 'No tiene permiso para modificar cohortes de esa organización.');
    redirect($back);
}

$id = input('id');
$creating = $id === '';
if ($creating && ($program['code'] ?? null) === null) {
    flash('error', 'Asigne una sigla al programa (en Programas → Editar) antes de registrar cohortes: va en el código de cada una.');
    redirect($back);
}
if (input('action') !== 'save' || (!$creating && !ctype_digit($id))) {
    flash('error', 'Solicitud no válida.');
    redirect($back);
}
$before = null;
if (!$creating) {
    $before = db_one('SELECT * FROM cohorts WHERE id = ? AND program_id = ?', [$id, $program['id']]);
    if ($before === null) {
        flash('error', 'La cohorte no existe.');
        redirect($back);
    }
}

[$v, $errors] = cohort_input($creating);

// Cada estudio tiene su propio número de registro (los heredados repetidos se toleran mientras no cambien).
if (!$errors && $v['study_registration_number'] !== null && ($before['study_registration_number'] ?? null) !== $v['study_registration_number']) {
    $taken = db_one('SELECT code FROM cohorts WHERE study_registration_number = ? AND id <> ?', [$v['study_registration_number'], (int) $id]);
    if ($taken !== null) {
        $errors[] = 'El N.º de registro ' . $v['study_registration_number'] . ' ya lo tiene la cohorte ' . $taken['code'] . '.';
    }
}

// La aliada que avala no cambia si ya hay diplomas en preparación o emitidos para la cohorte.
if (!$errors && $before !== null && !((int) $before['endorsing_partner_id'] === (int) $v['endorsing_partner_id'])) {
    $drafts = db_one('SELECT COUNT(*) AS n FROM certificate_drafts d JOIN enrollments e ON e.id = d.enrollment_id WHERE e.cohort_id = ?', [$id]);
    if ((int) $drafts['n'] > 0) {
        $errors[] = 'La cohorte ya tiene diplomas en preparación o emitidos: no se puede cambiar la aliada que avala.';
    }
}
if ($errors) {
    flash('error', implode(' ', $errors));
    redirect($back);
}

try {
    $code = with_transaction(function () use ($creating, $v, $id, $before, $program): string {
        if ($creating) {
            $row = $v + [
                'program_id' => (int) $program['id'],
                'code' => new_cohort_code($program, $v['cohort_number'], $v['year'], $v['endorsing_partner_id']),
                'status' => 'open',
                'created_by' => $_SESSION['Id_User'],
            ];
            db_run(
                sprintf('INSERT INTO cohorts (%s) VALUES (%s)', implode(', ', array_map(fn ($c) => "`$c`", array_keys($row))), implode(', ', array_fill(0, count($row), '?'))),
                array_values($row)
            );
            audit('create', 'cohorts', db()->insert_id, null, $row);
            return $row['code'];
        }
        db_run(
            'UPDATE cohorts SET ' . implode(', ', array_map(fn ($c) => "`$c` = ?", array_keys($v))) . ', updated_by = ? WHERE id = ?',
            [...array_values($v), $_SESSION['Id_User'], $id]
        );
        audit('update', 'cohorts', $id, array_intersect_key($before, $v), $v);
        return $before['code'];
    });
} catch (mysqli_sql_exception $error) {
    if ($error->getCode() === 1062) {
        flash('error', 'Ya existe la cohorte ' . $v['cohort_number'] . ' del año ' . $v['year'] . ' en este programa.');
        redirect($back);
    }
    fail($error, 'No se pudo guardar la cohorte.', $back);
} catch (Throwable $error) {
    fail($error, 'No se pudo guardar la cohorte.', $back);
}

flash('success', ($creating ? 'Cohorte registrada con el código ' : 'Cambios guardados en ') . $code . '.');
redirect($back);
