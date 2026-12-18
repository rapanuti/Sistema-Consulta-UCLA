<?php
/**
 * Edita o desactiva un dato académico.
 * La fecha de registro (`Date`) no se modifica al editar: es la fecha de creación.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/catalogs.php';

require_login();

$key = input('catalog');
$back = 'PHP/Academic_Consultation.php' . ($key !== '' ? '?Consult_Data=' . rawurlencode($key) : '');
require_post_with_csrf($back);

$catalog = catalog($key);
$id = input('id');
$action = input('action');

if ($catalog === null || !ctype_digit($id) || !in_array($action, ['edit', 'delete'], true)) {
    flash('error', 'Solicitud no válida.');
    redirect('PHP/Academic_Consultation.php');
}

$before = db_one("SELECT * FROM `{$catalog['table']}` WHERE `{$catalog['pk']}` = ? AND Status = 'Active'", [$id]);
if ($before === null) {
    flash('error', 'El registro no existe o ya fue desactivado.');
    redirect($back);
}

if ($action === 'delete') {
    try {
        with_transaction(function () use ($catalog, $id, $before): void {
            db_run("UPDATE `{$catalog['table']}` SET Status = 'Inactive' WHERE `{$catalog['pk']}` = ?", [$id]);
            audit('deactivate', $catalog['table'], $id, $before, ['Status' => 'Inactive']);
        });
    } catch (Throwable $error) {
        fail($error, 'No se pudo eliminar el registro.', $back);
    }
    flash('success', ucfirst($catalog['singular']) . ': registro eliminado.');
    redirect($back);
}

[$values, $errors] = catalog_input($catalog);
if ($errors) {
    flash('error', implode(' ', $errors));
    redirect($back);
}

try {
    with_transaction(function () use ($catalog, $values, $id, $before): void {
        $assignments = implode(', ', array_map(fn ($c) => "`$c` = ?", array_keys($values)));
        db_run(
            "UPDATE `{$catalog['table']}` SET $assignments WHERE `{$catalog['pk']}` = ?",
            [...array_values($values), $id]
        );
        audit('update', $catalog['table'], $id, array_intersect_key($before, $values), $values);
    });
} catch (Throwable $error) {
    fail($error, 'No se pudieron guardar los cambios.', $back);
}

flash('success', ucfirst($catalog['singular']) . ': cambios guardados.');
redirect($back);
