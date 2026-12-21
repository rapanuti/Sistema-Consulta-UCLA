<?php
/** Elegir una contraseña nueva con el enlace recibido por correo. */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/auth_page.php';
require_once __DIR__ . '/includes/password_reset.php';

$token = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
$reset = find_password_reset($token);

auth_page_start('Nueva contraseña');
?>
<?php if ($reset === null): ?>
            <h1>Enlace no válido</h1>
            <p class="small">El enlace venció, ya se usó o se pidió otro más reciente. Pida uno nuevo.</p>
            <a class="btn-login d-flex align-items-center justify-content-center text-white text-decoration-none" href="<?= e(url('Forgot_Password.php')) ?>">Pedir otro enlace</a>
<?php else: ?>
            <form action="<?= e(url('Configuration/Process_Reset.php')) ?>" method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <input type="text" name="username" value="<?= e($reset['User']) ?>" autocomplete="username" hidden>
                <h1>Nueva contraseña</h1>
                <p class="small">Usuario <strong><?= e($reset['User']) ?></strong>. Al menos <?= PASSWORD_MIN ?> caracteres, que no contengan el nombre de usuario.</p>
                <div class="input-box">
                    <img src="<?= e(url('Images/icon-padlock.png')) ?>" class="icon" alt="">
                    <input type="password" id="new_password" name="new_password" placeholder=" " autocomplete="new-password" minlength="<?= PASSWORD_MIN ?>" required autofocus>
                    <label class="label" for="new_password">Contraseña nueva</label>
                </div>
                <div class="input-box">
                    <img src="<?= e(url('Images/icon-padlock.png')) ?>" class="icon" alt="">
                    <input type="password" id="confirm_password" name="confirm_password" placeholder=" " autocomplete="new-password" minlength="<?= PASSWORD_MIN ?>" required>
                    <label class="label" for="confirm_password">Repítala</label>
                </div>
                <button type="submit" class="btn-login">Guardar contraseña</button>
            </form>
<?php endif; ?>
<?php
auth_page_end();
