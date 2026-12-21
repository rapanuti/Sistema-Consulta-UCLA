<?php
/** Alta y edición de usuarios (solo administradores de la UCLA). */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/users.php';

require_admin();

$back = 'PHP/Users.php';
require_post_with_csrf($back);

$id = input('id');
$creating = $id === '';
if (input('action') !== 'save' || (!$creating && !ctype_digit($id))) {
    flash('error', 'Solicitud no válida.');
    redirect($back);
}

$before = null;
if (!$creating) {
    $before = db_one('SELECT Id_User, User, User_Name, User_LastName, Email, Status FROM users WHERE Id_User = ?', [$id]);
    if ($before === null) {
        flash('error', 'El usuario no existe.');
        redirect($back);
    }
}

[$v, $errors, $newPassword] = user_input($creating);

if (!$errors && db_one('SELECT 1 AS x FROM users WHERE Email = ? AND Id_User <> ?', [$v['Email'], $creating ? 0 : $id]) !== null) {
    $errors[] = 'Ya existe un usuario con ese correo.';
}
if (!$errors && !$creating && $v['Status'] === 'Inactive' && $before['Status'] === 'Active') {
    if ((int) $id === (int) $_SESSION['Id_User']) {
        $errors[] = 'No puede desactivar su propio usuario.';
    } elseif (access_of((int) $id)['admin'] && institution_admin_count() <= 1) {
        $errors[] = 'Es el único administrador de la UCLA: asigne otro antes de desactivarlo.';
    }
}
if ($errors) {
    flash('error', implode(' ', $errors));
    redirect($back);
}

try {
    $newId = with_transaction(function () use ($creating, $v, $id, $before, $newPassword): int {
        if ($creating) {
            db_run(
                "INSERT INTO users (User, User_Name, User_LastName, Email, Password, Level, Date, Status)
                 VALUES (?, ?, ?, ?, ?, '2', CURDATE(), 'Active')",
                [$v['User'], $v['User_Name'], $v['User_LastName'], $v['Email'], password_hash((string) $newPassword, PASSWORD_DEFAULT)]
            );
            $newId = (int) db()->insert_id;
            audit('create', 'users', $newId, null, $v);
            return $newId;
        }
        $columns = array_keys($v);
        $params = array_values($v);
        $set = implode(', ', array_map(fn ($c) => "`$c` = ?", $columns));
        if ($newPassword !== null) {
            $set .= ', Password = ?';
            $params[] = password_hash($newPassword, PASSWORD_DEFAULT);
        }
        db_run("UPDATE users SET $set WHERE Id_User = ?", [...$params, $id]);
        if ($newPassword !== null) {
            // Una contraseña nueva anula los enlaces de recuperación pendientes.
            db_run('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL', [$id]);
        }
        audit('update', 'users', $id, array_intersect_key($before, $v), $v + ($newPassword !== null ? ['password_changed' => true] : []));
        return (int) $id;
    });
} catch (mysqli_sql_exception $error) {
    if ($error->getCode() === 1062) {
        flash('error', 'Ya existe el usuario «' . $v['User'] . '».');
        redirect($back);
    }
    fail($error, 'No se pudo guardar el usuario.', $back);
} catch (Throwable $error) {
    fail($error, 'No se pudo guardar el usuario.', $back);
}

if ($creating) {
    // Sin permisos no puede entrar: el siguiente paso es asignárselos.
    flash('success', 'Usuario creado: ' . $v['User'] . '. Asígnele permisos para que pueda entrar.');
    redirect('PHP/User_Permissions.php?id=' . $newId);
}
flash('success', 'Cambios guardados: ' . $v['User'] . '.');
redirect($back);
