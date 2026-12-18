<?php
/** Alta, edición y baja lógica de organizaciones aliadas y coorganizadores. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/partners.php';

require_login();

$back = 'PHP/Partners.php';
require_post_with_csrf($back);

$id = input('id');
// "save" crea si el formulario no trae id y edita si lo trae.
$action = match (input('action')) {
    'save' => $id === '' ? 'create' : 'edit',
    'delete' => 'delete',
    default => '',
};
if ($action === '' || ($action !== 'create' && !ctype_digit($id))) {
    flash('error', 'Solicitud no válida.');
    redirect($back);
}

$institutionId = main_institution_id();
if ($institutionId === null) {
    flash('error', 'Falta la institución principal: ejecute la importación inicial (database/import_legacy.php).');
    redirect($back);
}

$before = null;
if ($action !== 'create') {
    $before = db_one("SELECT * FROM partners WHERE id = ? AND institution_id = ? AND status = 'active'", [$id, $institutionId]);
    if ($before === null) {
        flash('error', 'La organización no existe o ya fue dada de baja.');
        redirect($back);
    }
}

if ($action === 'delete') {
    try {
        with_transaction(function () use ($id, $before): void {
            db_run("UPDATE partners SET status = 'inactive', updated_by = ? WHERE id = ?", [$_SESSION['Id_User'], $id]);
            audit('deactivate', 'partners', $id, $before, ['status' => 'inactive']);
        });
    } catch (Throwable $error) {
        fail($error, 'No se pudo dar de baja la organización.', $back);
    }
    flash('success', 'Organización dada de baja: ' . $before['name'] . '.');
    redirect($back);
}

[$v, $errors] = partner_input();
if (!$errors && $before !== null && $before['role'] === 'aliada' && $v['role'] === 'coorganizador') {
    $endorsed = db_one('SELECT COUNT(*) AS n FROM cohorts WHERE endorsing_partner_id = ?', [$id]);
    if ((int) $endorsed['n'] > 0) {
        $errors[] = 'Esta aliada avala ' . $endorsed['n'] . ' curso(s): no puede pasar a coorganizador.';
    }
}
if ($errors) {
    flash('error', implode(' ', $errors));
    redirect($back);
}

try {
    with_transaction(function () use ($action, $v, $id, $before, $institutionId): void {
        $columns = array_keys($v);
        if ($action === 'create') {
            $row = $v + ['institution_id' => $institutionId, 'created_by' => $_SESSION['Id_User']];
            db_run(
                sprintf(
                    'INSERT INTO partners (%s) VALUES (%s)',
                    implode(', ', array_map(fn ($c) => "`$c`", array_keys($row))),
                    implode(', ', array_fill(0, count($row), '?'))
                ),
                array_values($row)
            );
            audit('create', 'partners', db()->insert_id, null, $v);
            return;
        }
        db_run(
            'UPDATE partners SET ' . implode(', ', array_map(fn ($c) => "`$c` = ?", $columns)) . ', updated_by = ? WHERE id = ?',
            [...array_values($v), $_SESSION['Id_User'], $id]
        );
        audit('update', 'partners', $id, array_intersect_key($before, $v), $v);
    });
} catch (mysqli_sql_exception $error) {
    if ($error->getCode() === 1062) {
        $field = str_contains($error->getMessage(), 'uq_partners_code') ? 'el código ' . $v['code'] : 'el nombre ' . $v['name'];
        flash('error', 'Ya existe una organización con ' . $field . '.');
        redirect($back);
    }
    fail($error, 'No se pudo guardar la organización.', $back);
} catch (Throwable $error) {
    fail($error, 'No se pudo guardar la organización.', $back);
}

flash('success', ($action === 'create' ? 'Organización registrada: ' : 'Cambios guardados: ') . $v['name'] . '.');
redirect($back);
