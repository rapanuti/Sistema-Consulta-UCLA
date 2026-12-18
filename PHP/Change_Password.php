<?php
/** Cambio de la propia contraseña. Obligatorio al entrar con la clave inicial o una heredada. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/users.php';
require_once __DIR__ . '/../includes/layout.php';

if (!is_logged_in()) {
    flash('error', 'Debe iniciar sesión para acceder.');
    redirect('Login.php');
}
$forced = !empty($_SESSION['must_change_password']);
$account = db_one('SELECT User FROM users WHERE Id_User = ?', [$_SESSION['Id_User']]);

page_start('Cambiar contraseña', 'password');
?>
            <div class="container" style="max-width: 560px">
                <h2 class="mb-1">Cambiar contraseña</h2>
                <p class="text-muted mb-4">Usuario <strong><?= e($account['User'] ?? '') ?></strong></p>

<?php if ($forced): ?>
                <div class="alert alert-warning"><i class="bx bx-lock-alt"></i>
                    <strong>Debe cambiar su contraseña antes de continuar.</strong>
                    La que tiene es la inicial del sistema o una anterior que ya no se considera segura.
                </div>
<?php endif; ?>

                <div class="card">
                    <div class="card-body">
                        <form method="POST" action="<?= e(url('Configuration/Process_Password.php')) ?>" autocomplete="off">
                            <?= csrf_field() ?>
                            <input type="text" name="username" value="<?= e($account['User'] ?? '') ?>" autocomplete="username" hidden>
                            <div class="mb-3">
                                <label class="form-label" for="current_password">Contraseña actual</label>
                                <input class="form-control" type="password" id="current_password" name="current_password" required autocomplete="current-password">
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="new_password">Contraseña nueva</label>
                                <input class="form-control" type="password" id="new_password" name="new_password" required minlength="<?= PASSWORD_MIN ?>" maxlength="200" autocomplete="new-password">
                                <div class="form-text">Al menos <?= PASSWORD_MIN ?> caracteres, sin su nombre de usuario. Una frase corta es más fácil de recordar y más segura.</div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="confirm_password">Repita la contraseña nueva</label>
                                <input class="form-control" type="password" id="confirm_password" name="confirm_password" required minlength="<?= PASSWORD_MIN ?>" maxlength="200" autocomplete="new-password">
                            </div>
                            <button class="btn btn-primary" type="submit">Guardar contraseña</button>
<?php if (!$forced): ?>
                            <a class="btn btn-link" href="<?= e(url(is_staff() ? 'PHP/Dashboard.php' : 'PHP/Partner_Endorsements.php')) ?>">Cancelar</a>
<?php endif; ?>
                        </form>
                    </div>
                </div>
            </div>
<?php
page_end();
