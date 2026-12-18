<?php
/** Usuarios del sistema (solo administradores de la UCLA). */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/users.php';
require_once __DIR__ . '/../includes/layout.php';

require_admin();

try {
    $rows = user_rows();
} catch (Throwable $error) {
    error_log('[ucla] ' . $error->getMessage());
    flash('error', 'No se pudieron cargar los usuarios.');
    $rows = [];
}

$blankPasswords = ['Password' => '', 'Password_Confirm' => ''];
$blank = json_encode(['id' => '', 'User' => '', 'User_Name' => '', 'User_LastName' => '', 'Email' => '', 'Status' => 'Active'] + $blankPasswords);

page_start('Usuarios', 'users', ['datatables' => true]);
?>
            <div class="container">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <h2 class="mb-0 me-auto">Usuarios</h2>
                    <button type="button" class="btn btn-primary" data-target="#modal_user" data-mode="create" data-record="<?= e($blank) ?>">
                        <i class="bx bx-plus"></i> Nuevo usuario
                    </button>
                </div>
                <p class="text-muted">
                    Cada usuario entra solo con los permisos que se le asignen: en toda la UCLA, en una organización
                    o, si pertenece a una aliada, solo en esa aliada.
                </p>

                <div class="table-responsive">
                    <table class="table table-striped data-table">
                        <thead>
                            <tr>
                                <th>Usuario</th>
                                <th>Nombre</th>
                                <th>Correo</th>
                                <th>Acceso</th>
                                <th>Estado</th>
                                <th class="no-sort text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
<?php foreach ($rows as $row):
    $json = json_encode([
        'id' => $row['Id_User'], 'User' => $row['User'], 'User_Name' => $row['User_Name'],
        'User_LastName' => $row['User_LastName'], 'Email' => $row['Email'], 'Status' => $row['Status'],
    ] + $blankPasswords, JSON_UNESCAPED_UNICODE);
    if ((int) $row['permissions'] === 0) {
        $access = ['text-bg-warning', 'Sin permisos'];
    } elseif ((int) $row['is_admin'] > 0) {
        $access = ['text-bg-primary', 'Administrador'];
    } elseif ((int) $row['partner_permissions'] === (int) $row['permissions']) {
        $access = ['text-bg-info', 'Aliada'];
    } else {
        $access = ['text-bg-secondary', 'Personal UCLA'];
    } ?>
                            <tr>
                                <td><code><?= e($row['User']) ?></code></td>
                                <td><?= e(trim($row['User_Name'] . ' ' . $row['User_LastName'])) ?></td>
                                <td><?= e($row['Email']) ?></td>
                                <td><span class="badge <?= $access[0] ?>"><?= e($access[1]) ?></span></td>
                                <td><?= e(USER_STATUSES[$row['Status']] ?? $row['Status']) ?></td>
                                <td class="text-end text-nowrap">
                                    <a class="btn btn-sm view-btn" title="Permisos" href="<?= e(url('PHP/User_Permissions.php?id=' . $row['Id_User'])) ?>"><i class="bx bx-key"></i></a>
                                    <button type="button" class="btn btn-sm edit-btn" title="Editar" data-target="#modal_user" data-mode="edit" data-record="<?= e($json) ?>"><i class="bx bx-edit"></i></button>
                                </td>
                            </tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="modal fade" id="modal_user" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <form class="modal-content" action="<?= e(url('Configuration/Process_User.php')) ?>" method="POST" autocomplete="off">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id">
                        <div class="modal-header">
                            <h5 class="modal-title" data-modal-title="usuario">Usuario</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="user_User">Usuario</label>
                                    <input class="form-control" type="text" id="user_User" name="User" maxlength="50" pattern="[a-zA-Z0-9][a-zA-Z0-9._\-]{2,49}" required autocomplete="off">
                                    <div class="form-text">Para iniciar sesión: minúsculas, números, punto o guion.</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="user_Email">Correo</label>
                                    <input class="form-control" type="email" id="user_Email" name="Email" maxlength="150" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="user_User_Name">Nombre</label>
                                    <input class="form-control" type="text" id="user_User_Name" name="User_Name" maxlength="100" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="user_User_LastName">Apellido</label>
                                    <input class="form-control" type="text" id="user_User_LastName" name="User_LastName" maxlength="100" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="user_Password">Contraseña</label>
                                    <input class="form-control" type="password" id="user_Password" name="Password" minlength="<?= PASSWORD_MIN ?>" maxlength="200" autocomplete="new-password">
                                    <div class="form-text">Mínimo <?= PASSWORD_MIN ?> caracteres. Al editar, déjela en blanco para conservar la actual.</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="user_Password_Confirm">Repita la contraseña</label>
                                    <input class="form-control" type="password" id="user_Password_Confirm" name="Password_Confirm" minlength="<?= PASSWORD_MIN ?>" maxlength="200" autocomplete="new-password">
                                </div>
                                <div class="col-md-6" data-existing-only>
                                    <label class="form-label" for="user_Status">Estado</label>
                                    <select class="form-select" id="user_Status" name="Status">
<?php foreach (USER_STATUSES as $value => $label): ?>
                                        <option value="<?= e($value) ?>"><?= e($label) ?></option>
<?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer" data-edit-only>
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" name="action" value="save" class="btn btn-primary">Guardar</button>
                        </div>
                    </form>
                </div>
            </div>
<?php
page_end();
