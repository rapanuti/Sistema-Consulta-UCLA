<?php
/** Alta, edición y baja de programas (administradores o emisores de la organización). */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/programs.php';

require_login();

$back = 'PHP/Programs.php';
require_post_with_csrf($back);

$id = input('id');
$action = match (input('action')) {
    'save' => $id === '' ? 'create' : 'edit',
    'delete' => 'delete',
    default => '',
};
if ($action === '' || ($action !== 'create' && !ctype_digit($id))) {
    flash('error', 'Solicitud no válida.');
    redirect($back);
}

$before = null;
if ($action !== 'create') {
    $before = find_program($id);
    if ($before === null) {
        flash('error', 'El programa no existe o ya fue dado de baja.');
        redirect($back);
    }
    if (!can_write_organization((int) $before['organization_id'])) {
        flash('error', 'No tiene permiso para modificar programas de esa organización.');
        redirect($back);
    }
}

if ($action === 'delete') {
    $open = db_one("SELECT COUNT(*) AS n FROM cohorts WHERE program_id = ? AND status IN ('planned','open')", [$id]);
    if ((int) $open['n'] > 0) {
        flash('error', 'El programa tiene cohortes planificadas o abiertas: ciérrelas o cancélelas antes de darlo de baja.');
        redirect($back);
    }
    try {
        with_transaction(function () use ($id, $before): void {
            db_run("UPDATE programs SET status = 'inactive', updated_by = ? WHERE id = ?", [$_SESSION['Id_User'], $id]);
            audit('deactivate', 'programs', $id, ['name' => $before['name'], 'status' => 'active'], ['status' => 'inactive']);
        });
    } catch (Throwable $error) {
        fail($error, 'No se pudo dar de baja el programa.', $back);
    }
    flash('success', 'Programa dado de baja: ' . $before['name'] . '. Sus cohortes y diplomas se conservan.');
    redirect($back);
}

[$v, $errors] = program_input();
if (!$errors && $before !== null && $v['organization_id'] !== (int) $before['organization_id'] && (int) db_one('SELECT COUNT(*) AS n FROM cohorts WHERE program_id = ?', [$id])['n'] > 0) {
    $errors[] = 'El programa ya tiene cohortes: no puede pasar a otra organización.';
}
if (!$errors && $before !== null && $before['code'] !== null && $v['code'] !== $before['code']
    && (int) db_one('SELECT COUNT(*) AS n FROM cohorts WHERE program_id = ? AND legacy_study_id IS NULL', [$id])['n'] > 0) {
    $errors[] = 'La sigla ya está en el código de sus cohortes: no se puede cambiar.';
}
if ($errors) {
    flash('error', implode(' ', $errors));
    redirect($back);
}

try {
    $programId = with_transaction(function () use ($action, $v, $id, $before): int {
        if ($action === 'create') {
            $row = $v + ['created_by' => $_SESSION['Id_User']];
            db_run(
                sprintf('INSERT INTO programs (%s) VALUES (%s)', implode(', ', array_map(fn ($c) => "`$c`", array_keys($row))), implode(', ', array_fill(0, count($row), '?'))),
                array_values($row)
            );
            $newId = (int) db()->insert_id;
            audit('create', 'programs', $newId, null, $v);
            return $newId;
        }
        db_run(
            'UPDATE programs SET ' . implode(', ', array_map(fn ($c) => "`$c` = ?", array_keys($v))) . ', updated_by = ? WHERE id = ?',
            [...array_values($v), $_SESSION['Id_User'], $id]
        );
        audit('update', 'programs', $id, array_intersect_key($before, $v), $v);
        return (int) $id;
    });
} catch (mysqli_sql_exception $error) {
    if ($error->getCode() === 1062) {
        flash('error', str_contains($error->getMessage(), 'uq_programs_code')
            ? 'Ya existe un programa con la sigla ' . $v['code'] . ' en esa organización.'
            : 'Ya existe un programa con ese nombre y tipo en esa organización.');
        redirect($back);
    }
    fail($error, 'No se pudo guardar el programa.', $back);
} catch (Throwable $error) {
    fail($error, 'No se pudo guardar el programa.', $back);
}

if ($action === 'create') {
    flash('success', 'Programa registrado: ' . $v['name'] . '. Ahora registre su primera cohorte.');
    redirect('PHP/Cohorts.php?program=' . $programId);
}
flash('success', 'Cambios guardados: ' . $v['name'] . '.');
redirect($back);
