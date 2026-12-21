<?php
/** Pedido de enlace de recuperación: la respuesta no revela si la cuenta existe. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/password_reset.php';

$back = 'Forgot_Password.php';
require_post_with_csrf($back);

$login = is_string($_POST['login'] ?? null) ? $_POST['login'] : '';
try {
    $allowed = request_password_reset($login);
} catch (Throwable $error) {
    fail($error, 'No se pudo procesar el pedido. Intente de nuevo en unos minutos.', $back);
}
if (!$allowed) {
    flash('error', 'Hizo demasiados pedidos seguidos. Espere una hora y vuelva a intentarlo.');
    redirect($back);
}
$_SESSION['password_reset_sent'] = true;
redirect($back);
