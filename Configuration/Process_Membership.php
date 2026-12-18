<?php
/** Agrega o quita permisos de un usuario (solo administradores de la UCLA). */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

require_admin();

$userId = input('user_id');
$back = 'PHP/User_Permissions.php' . (ctype_digit($userId) ? '?id=' . $userId : '');
require_post_with_csrf($back);

$action = input('action');
$user = ctype_digit($userId) ? db_one('SELECT Id_User, User FROM users WHERE Id_User = ?', [$userId]) : null;
if ($user === null || !in_array($action, ['add', 'remove'], true)) {
    flash('error', 'Solicitud no válida.');
    redirect('PHP/Users.php');
}
$userId = (int) $userId;
$memberships = user_memberships($userId);

if ($action === 'remove') {
    $membershipId = input('membership_id');
    $target = null;
    foreach ($memberships as $m) {
        if ((string) $m['id'] === $membershipId) {
            $target = $m;
        }
    }
    if ($target === null) {
        flash('error', 'El permiso no existe.');
        redirect($back);
    }
    $isInstitutionAdmin = $target['partner_id'] === null && $target['organization_id'] === null && $target['role'] === 'admin';
    if ($isInstitutionAdmin && $userId === (int) $_SESSION['Id_User']) {
        flash('error', 'No puede quitarse a sí mismo el permiso de administrador.');
        redirect($back);
    }
    if ($isInstitutionAdmin && institution_admin_count() <= 1) {
        flash('error', 'Es el único administrador de la UCLA: asigne otro antes de quitar este permiso.');
        redirect($back);
    }
    try {
        with_transaction(function () use ($target, $userId): void {
            db_run('DELETE FROM memberships WHERE id = ?', [$target['id']]);
            sync_legacy_level($userId);
            audit('revoke_permission', 'memberships', $target['id'], $target, null);
        });
    } catch (Throwable $error) {
        fail($error, 'No se pudo quitar el permiso.', $back);
    }
    flash('success', 'Permiso quitado: ' . membership_scope_label($target) . '.');
    redirect($back);
}

// Agregar
$scope = input('scope');
$role = input('role');
$organizationId = null;
$partnerId = null;
$errors = [];
$hasPartner = (bool) array_filter($memberships, fn ($m) => $m['partner_id'] !== null);
$hasStaff = (bool) array_filter($memberships, fn ($m) => $m['partner_id'] === null);

switch ($scope) {
    case 'institution':
    case 'organization':
        if (!isset(STAFF_ROLES[$role])) {
            $errors[] = 'Seleccione un permiso válido.';
        }
        if ($hasPartner) {
            $errors[] = 'Este usuario pertenece a una aliada: no puede tener permisos del personal de la UCLA.';
        }
        if ($scope === 'organization') {
            $organizationId = input('organization_id');
            if (!ctype_digit($organizationId) || db_one("SELECT 1 AS x FROM organizations WHERE id = ? AND status = 'active'", [$organizationId]) === null) {
                $errors[] = 'Seleccione una organización.';
            }
        }
        break;
    case 'partner':
        if (!isset(PARTNER_USER_ROLES[$role])) {
            $errors[] = 'Seleccione un permiso válido.';
        }
        if ($hasStaff) {
            $errors[] = 'Este usuario es del personal de la UCLA: no puede pertenecer además a una aliada.';
        }
        $partnerId = input('partner_id');
        if (!ctype_digit($partnerId) || db_one("SELECT 1 AS x FROM partners WHERE id = ? AND status = 'active' AND role = 'aliada'", [$partnerId]) === null) {
            $errors[] = 'Seleccione una aliada acreditada.';
        }
        break;
    default:
        $errors[] = 'Seleccione el alcance del permiso.';
}
if ($errors) {
    flash('error', implode(' ', $errors));
    redirect($back);
}

$row = ['user_id' => $userId, 'organization_id' => $organizationId, 'partner_id' => $partnerId, 'role' => $role];
try {
    with_transaction(function () use ($row, $userId): void {
        db_run(
            'INSERT INTO memberships (user_id, organization_id, partner_id, role, created_by) VALUES (?, ?, ?, ?, ?)',
            [...array_values($row), $_SESSION['Id_User']]
        );
        audit('grant_permission', 'memberships', db()->insert_id, null, $row);
        sync_legacy_level($userId);
    });
} catch (mysqli_sql_exception $error) {
    if ($error->getCode() === 1062) {
        flash('error', 'El usuario ya tiene un permiso en ese alcance: quítelo primero si quiere cambiarlo.');
        redirect($back);
    }
    fail($error, 'No se pudo agregar el permiso.', $back);
} catch (Throwable $error) {
    fail($error, 'No se pudo agregar el permiso.', $back);
}

flash('success', 'Permiso agregado.');
redirect($back);
