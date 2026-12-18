<?php
/** Permisos de un usuario (solo administradores de la UCLA). */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

require_admin();

$id = $_GET['id'] ?? '';
$user = is_string($id) && ctype_digit($id)
    ? db_one('SELECT Id_User, User, User_Name, User_LastName, Email, Status FROM users WHERE Id_User = ?', [$id])
    : null;
if ($user === null) {
    flash('error', 'El usuario no existe.');
    redirect('PHP/Users.php');
}

$memberships = user_memberships((int) $user['Id_User']);
$organizations = db_all("SELECT id, name FROM organizations WHERE status = 'active' ORDER BY name");
$partners = db_all("SELECT id, name, code FROM partners WHERE status = 'active' AND role = 'aliada' ORDER BY name");
$hasPartner = (bool) array_filter($memberships, fn ($m) => $m['partner_id'] !== null);
$hasStaff = (bool) array_filter($memberships, fn ($m) => $m['partner_id'] === null);

page_start('Permisos de ' . $user['User'], 'users');
?>
            <div class="container">
                <a href="<?= e(url('PHP/Users.php')) ?>" class="btn btn-sm btn-link px-0 mb-2"><i class="bx bx-chevron-left"></i> Usuarios</a>
                <h2>Permisos de <?= e(trim($user['User_Name'] . ' ' . $user['User_LastName'])) ?></h2>
                <p class="text-muted mb-4">
                    <code><?= e($user['User']) ?></code> · <?= e($user['Email']) ?>
                    <?= $user['Status'] === 'Active' ? '' : ' · <span class="badge text-bg-warning">Inactivo</span>' ?>
                </p>

<?php if (!$memberships): ?>
                <div class="alert alert-warning">Este usuario no tiene permisos: no puede entrar al sistema hasta que se le asigne uno.</div>
<?php else: ?>
                <div class="table-responsive mb-4">
                    <table class="table align-middle">
                        <thead>
                            <tr><th>Alcance</th><th>Permiso</th><th class="text-end">Acciones</th></tr>
                        </thead>
                        <tbody>
<?php foreach ($memberships as $m): ?>
                            <tr>
                                <td><?= e(membership_scope_label($m)) ?></td>
                                <td><?= e(membership_role_label($m)) ?></td>
                                <td class="text-end">
                                    <form method="POST" action="<?= e(url('Configuration/Process_Membership.php')) ?>" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="user_id" value="<?= (int) $user['Id_User'] ?>">
                                        <input type="hidden" name="membership_id" value="<?= (int) $m['id'] ?>">
                                        <button type="submit" name="action" value="remove" class="btn btn-sm btn-outline-danger" data-confirm="¿Quitar este permiso?">Quitar</button>
                                    </form>
                                </td>
                            </tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
<?php endif; ?>

                <h3>Agregar permiso</h3>
                <form method="POST" action="<?= e(url('Configuration/Process_Membership.php')) ?>" class="row g-3 align-items-end" style="max-width: 860px">
                    <?= csrf_field() ?>
                    <input type="hidden" name="user_id" value="<?= (int) $user['Id_User'] ?>">
                    <div class="col-md-4">
                        <label class="form-label" for="scope">Alcance</label>
                        <select class="form-select" id="scope" name="scope" required>
                            <option value="institution"<?= $hasPartner ? ' disabled' : '' ?>>Toda la UCLA</option>
                            <option value="organization"<?= $hasPartner ? ' disabled' : '' ?>>Una organización de la UCLA</option>
                            <option value="partner"<?= $hasStaff ? ' disabled' : '' ?><?= $hasPartner ? ' selected' : '' ?>>Una organización aliada</option>
                        </select>
                    </div>
                    <div class="col-md-4" data-show-when="scope=organization">
                        <label class="form-label" for="organization_id">Organización</label>
                        <select class="form-select" id="organization_id" name="organization_id" required>
<?php foreach ($organizations as $o): ?>
                            <option value="<?= (int) $o['id'] ?>"><?= e($o['name']) ?></option>
<?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4" data-show-when="scope=partner">
                        <label class="form-label" for="partner_id">Aliada</label>
                        <select class="form-select" id="partner_id" name="partner_id" required>
<?php foreach ($partners as $p): ?>
                            <option value="<?= (int) $p['id'] ?>"><?= e($p['name'] . ' (' . $p['code'] . ')') ?></option>
<?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4" data-show-when="scope=institution">
                        <label class="form-label" for="role_institution">Permiso</label>
                        <select class="form-select" id="role_institution" name="role" required>
<?php foreach (STAFF_ROLES as $value => $label): ?>
                            <option value="<?= e($value) ?>"<?= $value === 'viewer' ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4" data-show-when="scope=organization">
                        <label class="form-label" for="role_organization">Permiso</label>
                        <select class="form-select" id="role_organization" name="role" required>
<?php foreach (STAFF_ROLES as $value => $label): ?>
                            <option value="<?= e($value) ?>"<?= $value === 'viewer' ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4" data-show-when="scope=partner">
                        <label class="form-label" for="role_partner">Permiso</label>
                        <select class="form-select" id="role_partner" name="role" required>
<?php foreach (PARTNER_USER_ROLES as $value => $label): ?>
                            <option value="<?= e($value) ?>"><?= e($label) ?></option>
<?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <button type="submit" name="action" value="add" class="btn btn-primary">Agregar permiso</button>
                    </div>
                    <p class="form-text col-12 mb-0">
                        Un usuario es del personal de la UCLA o de una aliada, no de ambos. Los usuarios de aliadas
                        no entran al panel de la universidad: avalan y consultan desde su portal.
                    </p>
                </form>
            </div>
<?php
page_end();
