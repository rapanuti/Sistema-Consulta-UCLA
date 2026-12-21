<?php
/** Guarda la contraseña elegida con un enlace de recuperación. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/password_reset.php';
require_once __DIR__ . '/../includes/login_guard.php';

$field = fn (string $name): string => is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
$token = $field('token');
$back = 'Reset_Password.php?token=' . (preg_match('/^[a-f0-9]{64}$/', $token) ? $token : '');
require_post_with_csrf($back);

$reset = find_password_reset($token);
try {
    $errors = complete_password_reset($token, $field('new_password'), $field('confirm_password'));
} catch (Throwable $error) {
    fail($error, 'No se pudo guardar la contraseña.', $back);
}
if ($errors) {
    flash('error', implode(' ', $errors));
    redirect($back);
}
// Quien recuperó su cuenta no debe seguir bloqueado por los intentos fallidos que la hicieron necesaria.
login_clear((string) $reset['User']);
flash('success', 'Contraseña guardada. Ya puede iniciar sesión con ella.');
redirect('Login.php');
