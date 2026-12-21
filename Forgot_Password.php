<?php
/** Pedir un enlace para elegir una contraseña nueva. */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/auth_page.php';
require_once __DIR__ . '/includes/password_reset.php';

if (is_logged_in()) {
    redirect('PHP/Change_Password.php');
}

$sent = !empty($_SESSION['password_reset_sent']);
unset($_SESSION['password_reset_sent']);

auth_page_start('Recuperar la contraseña');
?>
<?php if ($sent): ?>
            <h1>Revise su correo</h1>
            <p class="small">Si los datos corresponden a un usuario activo con correo registrado, le enviamos un enlace para elegir una contraseña nueva.
                Vence en <?= RESET_TTL_MINUTES ?> minutos y sirve una sola vez.</p>
            <p class="small text-muted">¿No llega? Revise la carpeta de correo no deseado. Si su usuario no tiene correo, pida a un administrador de la UCLA que le asigne una contraseña.</p>
            <a class="btn-login d-flex align-items-center justify-content-center text-white text-decoration-none" href="<?= e(url('Login.php')) ?>">Volver al inicio de sesión</a>
<?php elseif (!password_reset_available()): ?>
            <h1>Recuperar la contraseña</h1>
            <p class="small">La recuperación por correo todavía no está activada en este sistema.
                Pida a un administrador de la UCLA que le asigne una contraseña nueva.</p>
            <a class="btn-login d-flex align-items-center justify-content-center text-white text-decoration-none" href="<?= e(url('Login.php')) ?>">Volver al inicio de sesión</a>
<?php else: ?>
            <form action="<?= e(url('Configuration/Process_Forgot.php')) ?>" method="POST">
                <?= csrf_field() ?>
                <h1>Recuperar la contraseña</h1>
                <p class="small">Escriba su usuario o su correo. Le enviaremos un enlace para elegir una contraseña nueva.</p>
                <div class="input-box">
                    <img src="<?= e(url('Images/icon-user.png')) ?>" class="icon" alt="">
                    <input type="text" id="login" name="login" placeholder=" " autocomplete="username" maxlength="150" required autofocus>
                    <label class="label" for="login">Usuario o correo</label>
                </div>
                <button type="submit" class="btn-login">Enviar enlace</button>
                <a class="forgot-password" href="<?= e(url('Login.php')) ?>">Volver al inicio de sesión</a>
            </form>
<?php endif; ?>
<?php
auth_page_end();
