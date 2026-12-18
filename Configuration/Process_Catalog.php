<?php
/** Alta, edición y baja lógica en los catálogos del modelo nuevo (solo administradores de la UCLA). */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/partners.php';
require_once __DIR__ . '/../includes/master_data.php';

require_admin();

$key = input('catalog');
$catalog = master_catalog($key);
$back = 'PHP/Catalogs.php?c=' . ($catalog !== null ? $key : 'organizations');
require_post_with_csrf($back);

$id = input('id');
$action = match (input('action')) {
    'save' => $id === '' ? 'create' : 'edit',
    'delete' => 'delete',
    default => '',
};
$institutionId = main_institution_id();
if ($catalog === null || $action === '' || ($action !== 'create' && !ctype_digit($id)) || $institutionId === null) {
    flash('error', 'Solicitud no válida.');
    redirect($back);
}
$table = $catalog['table'];

$before = null;
if ($action !== 'create') {
    $before = db_one("SELECT * FROM `$table` WHERE id = ? AND institution_id = ? AND status = 'active'", [$id, $institutionId]);
    if ($before === null) {
        flash('error', 'El registro no existe o ya fue dado de baja.');
        redirect($back);
    }
}

if ($action === 'delete') {
    if ($catalog['blocks_delete'] !== null) {
        $n = (int) db_one($catalog['blocks_delete'], [$id])['n'];
        if ($n > 0) {
            flash('error', "No se puede dar de baja: tiene $n {$catalog['blocks_delete_label']}.");
            redirect($back);
        }
    }
    try {
        with_transaction(function () use ($table, $id, $before): void {
            db_run("UPDATE `$table` SET status = 'inactive'" . ($table === 'organizations' ? ', updated_by = ?' : '') . ' WHERE id = ?',
                $table === 'organizations' ? [$_SESSION['Id_User'], $id] : [$id]);
            audit('deactivate', $table, $id, $before, ['status' => 'inactive']);
        });
    } catch (Throwable $error) {
        fail($error, 'No se pudo dar de baja.', $back);
    }
    flash('success', 'Dado de baja: ' . $before['name'] . '.');
    redirect($back);
}

[$v, $errors] = master_input($catalog, $institutionId, $before);
if (!$errors && $before !== null && $v['code'] !== $before['code'] && $catalog['locks_code'] !== null) {
    $n = (int) db_one($catalog['locks_code'], [$id])['n'];
    if ($n > 0) {
        $errors[] = "El código {$before['code']} no se puede cambiar: ya lo usan $n programa(s) en sus códigos y registros.";
    }
}
if ($errors) {
    flash('error', implode(' ', $errors));
    redirect($back);
}

try {
    with_transaction(function () use ($table, $action, $v, $id, $before, $institutionId): void {
        $tracksUser = $table === 'organizations';
        if ($action === 'create') {
            $row = $v + ['institution_id' => $institutionId] + ($tracksUser ? ['created_by' => $_SESSION['Id_User']] : []);
            db_run(
                sprintf('INSERT INTO `%s` (%s) VALUES (%s)', $table, implode(', ', array_map(fn ($c) => "`$c`", array_keys($row))), implode(', ', array_fill(0, count($row), '?'))),
                array_values($row)
            );
            audit('create', $table, db()->insert_id, null, $v);
            return;
        }
        $sets = array_map(fn ($c) => "`$c` = ?", array_keys($v));
        $params = array_values($v);
        if ($tracksUser) {
            $sets[] = 'updated_by = ?';
            $params[] = $_SESSION['Id_User'];
        }
        db_run("UPDATE `$table` SET " . implode(', ', $sets) . ' WHERE id = ?', [...$params, $id]);
        audit('update', $table, $id, array_intersect_key($before, $v), $v);
    });
} catch (mysqli_sql_exception $error) {
    if ($error->getCode() === 1062) {
        flash('error', 'Ya existe un registro con el código ' . $v['code'] . '.');
        redirect($back);
    }
    fail($error, 'No se pudo guardar.', $back);
} catch (Throwable $error) {
    fail($error, 'No se pudo guardar.', $back);
}

flash('success', ($action === 'create' ? 'Registrado: ' : 'Cambios guardados: ') . $v['name'] . '.');
redirect($back);
