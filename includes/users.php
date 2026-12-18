<?php
/** Cuentas de usuario (tabla users heredada; los permisos están en memberships). */

declare(strict_types=1);

const PASSWORD_MIN = 10;
const USER_STATUSES = ['Active' => 'Activo', 'Inactive' => 'Inactivo'];

/** Contraseñas que nunca se aceptan, aunque tengan el largo mínimo. */
const WEAK_PASSWORDS = ['1234567890', '0123456789', 'contrasena', 'contraseña', 'password123', 'qwertyuiop', 'administrador', 'ucla123456', 'ucla12345678'];

/**
 * Reglas de una contraseña nueva elegida por su dueño.
 * @return list<string> errores
 */
function new_password_errors(string $password, string $confirm, string $user): array
{
    $errors = [];
    $lower = mb_strtolower($password);
    if (mb_strlen($password) < PASSWORD_MIN || mb_strlen($password) > 200) {
        $errors[] = 'La contraseña debe tener al menos ' . PASSWORD_MIN . ' caracteres.';
    } elseif (in_array($lower, WEAK_PASSWORDS, true) || count(array_unique(mb_str_split($password))) < 4) {
        $errors[] = 'Esa contraseña es demasiado fácil de adivinar.';
    } elseif ($user !== '' && str_contains($lower, mb_strtolower($user))) {
        $errors[] = 'La contraseña no puede contener el nombre de usuario.';
    }
    if ($password !== $confirm) {
        $errors[] = 'La confirmación no coincide con la contraseña.';
    }
    return $errors;
}

/** ¿Es esta la contraseña guardada? Admite el MD5 heredado. */
function password_matches(string $password, string $stored): bool
{
    return preg_match('/^[a-f0-9]{32}$/', $stored) ? hash_equals($stored, md5($password)) : password_verify($password, $stored);
}

function user_rows(): array
{
    return db_all(
        "SELECT u.Id_User, u.User, u.User_Name, u.User_LastName, u.Email, u.Status, u.Date,
                (SELECT COUNT(*) FROM memberships m WHERE m.user_id = u.Id_User) AS permissions,
                (SELECT COUNT(*) FROM memberships m WHERE m.user_id = u.Id_User AND m.partner_id IS NOT NULL) AS partner_permissions,
                (SELECT COUNT(*) FROM memberships m WHERE m.user_id = u.Id_User AND m.partner_id IS NULL
                    AND m.organization_id IS NULL AND m.role = 'admin') AS is_admin
         FROM users u
         ORDER BY u.Status, u.User"
    );
}

/**
 * @param bool $creating en el alta la contraseña es obligatoria
 * @return array{0: array<string, string>, 1: list<string>, 2: ?string} datos, errores, contraseña nueva
 */
function user_input(bool $creating): array
{
    $errors = [];
    $v = [
        'User' => mb_strtolower(input('User')),
        'User_Name' => mb_strtoupper(input('User_Name')),
        'User_LastName' => mb_strtoupper(input('User_LastName')),
        'Email' => mb_strtolower(input('Email')),
    ];
    if (!$creating) {
        $v['Status'] = input('Status');
    }

    if (!preg_match('/^[a-z0-9][a-z0-9._-]{2,49}$/', $v['User'])) {
        $errors[] = 'El usuario debe tener de 3 a 50 caracteres: letras minúsculas, números, punto, guion o guion bajo.';
    }
    if ($v['User_Name'] === '' || mb_strlen($v['User_Name']) > 100) {
        $errors[] = 'El nombre es obligatorio (hasta 100 caracteres).';
    }
    if ($v['User_LastName'] === '' || mb_strlen($v['User_LastName']) > 100) {
        $errors[] = 'El apellido es obligatorio (hasta 100 caracteres).';
    }
    if (!filter_var($v['Email'], FILTER_VALIDATE_EMAIL) || mb_strlen($v['Email']) > 150) {
        $errors[] = 'El correo no es válido.';
    }
    if (!$creating && !isset(USER_STATUSES[$v['Status']])) {
        $errors[] = 'Seleccione el estado.';
    }

    $password = $_POST['Password'] ?? '';
    $confirm = $_POST['Password_Confirm'] ?? '';
    $password = is_string($password) ? $password : '';
    $confirm = is_string($confirm) ? $confirm : '';
    $newPassword = null;
    if ($creating || $password !== '' || $confirm !== '') {
        if (mb_strlen($password) < PASSWORD_MIN || mb_strlen($password) > 200) {
            $errors[] = 'La contraseña debe tener al menos ' . PASSWORD_MIN . ' caracteres.';
        } elseif ($password !== $confirm) {
            $errors[] = 'Las contraseñas no coinciden.';
        } else {
            $newPassword = $password;
        }
    }
    return [$v, $errors, $newPassword];
}
