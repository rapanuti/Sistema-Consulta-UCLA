<?php
/**
 * Edita o desactiva un estudio.
 * La fecha de registro (`Date`) no se modifica al editar.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/studies.php';

require_login();

$back = 'PHP/Study_Information.php';
require_post_with_csrf($back);

$id = input('Id_Studies');
$action = input('action');

if (!ctype_digit($id) || !in_array($action, ['edit', 'delete'], true)) {
    flash('error', 'Solicitud no válida.');
    redirect($back);
}

$before = db_one("SELECT * FROM studies WHERE Id_Studies = ? AND Status = 'Active'", [$id]);
if ($before === null) {
    flash('error', 'El estudio no existe o ya fue eliminado.');
    redirect($back);
}

if ($action === 'delete') {
    try {
        with_transaction(function () use ($id, $before): void {
            db_run("UPDATE studies SET Status = 'Inactive' WHERE Id_Studies = ?", [$id]);
            audit('deactivate', 'studies', $id, $before, ['Status' => 'Inactive']);
        });
    } catch (Throwable $error) {
        fail($error, 'No se pudo eliminar el estudio.', $back);
    }
    flash('success', 'Estudio eliminado.');
    redirect($back);
}

[$v, $errors] = study_input();
if ($errors) {
    flash('error', implode(' ', $errors));
    redirect($back);
}

try {
    with_transaction(function () use ($v, $id, $before): void {
        db_run(
            "UPDATE studies SET Id_Study_Types = ?, Id_Units = ?, Cohort = ?, Year = ?, Id_Academy = ?,
                                Identification_Document = ?, Study_Name = ?, Id_RA = ?, Number_Hours = ?, Comment_Studies = ?
             WHERE Id_Studies = ?",
            [
                $v['Id_Study_Types'], $v['Id_Units'], $v['Cohort'], $v['Year'], $v['Id_Academy'],
                $v['Identification_Document'], $v['Study_Name'], $v['Id_RA'], $v['Number_Hours'], $v['Comment_Studies'],
                $id,
            ]
        );
        audit('update', 'studies', $id, array_intersect_key($before, $v), $v);
    });
} catch (Throwable $error) {
    fail($error, 'No se pudieron guardar los cambios del estudio.', $back);
}

flash('success', 'Cambios guardados: ' . $v['Study_Name'] . '.');
redirect($back);
