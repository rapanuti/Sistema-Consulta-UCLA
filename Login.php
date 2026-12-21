<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/auth_page.php';

if (is_logged_in()) {
    redirect('PHP/Dashboard.php');
}

auth_page_start('Inicio de sesión');
?>
            <form action="<?= e(url('Configuration/Login.php')) ?>" method="POST">
                <?= csrf_field() ?>
                <h1>Inicio de sesión</h1>
                <div class="input-box">
                    <img src="<?= e(url('Images/icon-user.png')) ?>" class="icon" alt="">
                    <input type="text" id="User" name="User" placeholder=" " autocomplete="username" required>
                    <label class="label" for="User">Usuario</label>
                </div>
                <div class="input-box">
                    <img src="<?= e(url('Images/icon-padlock.png')) ?>" class="icon" alt="">
                    <input type="password" id="Password" name="Password" placeholder=" " autocomplete="current-password" required>
                    <label class="label" for="Password">Contraseña</label>
                </div>
                <button type="submit" class="btn-login">Iniciar sesión</button>
                <a class="forgot-password" href="<?= e(url('Forgot_Password.php')) ?>">¿Olvidó su contraseña?</a>
            </form>
<?php
auth_page_end();
