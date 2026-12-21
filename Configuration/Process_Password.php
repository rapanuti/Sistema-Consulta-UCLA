<?php
/** Guarda la nueva contraseña del usuario que inició sesión. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/users.php';
require_once __DIR__ . '/../includes/login_guard.php';

$back = 'PHP/Change_Password.php';
if (!is_logged_in()) {
    flash('error', 'Debe iniciar sesión para acceder.');
    redirect('Login.php');
}
require_post_with_csrf($back);

$id = (int) $_SESSION['Id_User'];
$row = db_one("SELECT User, Password FROM users WHERE Id_User = ? AND Status = 'Active'", [$id]);
if ($row === null) {
    $_SESSION = [];
    session_regenerate_id(true);
    redirect('Login.php');
}

$field = fn (string $name): string => is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
$current = $field('current_password');
$new = $field('new_password');

// La contraseña actual se adivina igual que en el inicio de sesión: comparte el bloqueo.
if (login_locked($row['User'])) {
    audit('login_blocked', 'session', null, null, ['user' => $row['User'], 'where' => 'password_change'], $id);
    $_SESSION = [];
    session_regenerate_id(true);
    flash('error', 'Demasiados intentos fallidos. Espere ' . intdiv(LOGIN_LOCK_SECONDS, 60) . ' minutos e inicie sesión de nuevo.');
    redirect('Login.php');
}
if (!password_matches($current, (string) $row['Password'])) {
    login_record_failure($row['User']);
    audit('password_change_failed', 'users', $id, null, ['reason' => 'contraseña actual incorrecta'], $id);
    flash('error', 'La contraseña actual no es correcta.');
    redirect($back);
}
$errors = new_password_errors($new, $field('confirm_password'), (string) $row['User']);
if (!$errors && password_matches($new, (string) $row['Password'])) {
    $errors[] = 'La contraseña nueva debe ser distinta de la actual.';
}
if ($errors) {
    flash('error', implode(' ', $errors));
    redirect($back);
}

try {
    with_transaction(function () use ($id, $new): void {
        db_run('UPDATE users SET Password = ?, must_change_password = 0 WHERE Id_User = ?', [password_hash($new, PASSWORD_DEFAULT), $id]);
        db_run('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL', [$id]);
        audit('password_change', 'users', $id, null, ['password_changed' => true], $id);
    });
} catch (Throwable $e) {
    fail($e, 'No se pudo cambiar la contraseña.', $back);
}

login_clear($row['User']);
unset($_SESSION['must_change_password']);
session_regenerate_id(true);
flash('success', 'Contraseña cambiada.');
redirect(is_staff() ? 'PHP/Dashboard.php' : 'PHP/Partner_Endorsements.php');
