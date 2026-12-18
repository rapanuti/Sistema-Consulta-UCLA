<?php
/**
 * Inicio de sesión.
 * Las contraseñas se verifican con password_verify. Si el usuario aún tiene
 * una contraseña MD5 antigua y es correcta, se reemplaza por un hash seguro.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/login_guard.php';

require_post_with_csrf('Login.php');

$user = input('User');
$password = $_POST['Password'] ?? '';
$password = is_string($password) ? $password : '';

if ($user === '' || $password === '') {
    flash('error', 'Complete usuario y contraseña.');
    redirect('Login.php');
}

// Pausa mínima contra intentos automatizados y bloqueo temporal tras varios fallos.
usleep(250000);
if (login_locked($user)) {
    audit('login_blocked', 'session', null, null, ['user' => mb_substr($user, 0, 50)]);
    flash('error', 'Demasiados intentos fallidos. Espere ' . intdiv(LOGIN_LOCK_SECONDS, 60) . ' minutos e intente de nuevo.');
    redirect('Login.php');
}

try {
    $row = db_one(
        "SELECT Id_User, User_Name, User_LastName, Email, Password, Level, must_change_password
         FROM users WHERE User = ? AND Status = 'Active'",
        [$user]
    );

    $valid = false;
    $needsUpgrade = false;
    if ($row !== null) {
        $stored = (string) $row['Password'];
        if (preg_match('/^[a-f0-9]{32}$/', $stored)) {
            // Contraseña heredada en MD5.
            $valid = hash_equals($stored, md5($password));
            $needsUpgrade = $valid;
        } else {
            $valid = password_verify($password, $stored);
            $needsUpgrade = $valid && password_needs_rehash($stored, PASSWORD_DEFAULT);
        }
    }

    if (!$valid) {
        login_record_failure($user);
        audit('login_failed', 'session', null, null, ['user' => mb_substr($user, 0, 50)], $row !== null ? (int) $row['Id_User'] : null);
        // Mismo mensaje si el usuario no existe o la contraseña falla: no revela qué usuarios existen.
        flash('error', 'Usuario o contraseña incorrectos.');
        redirect('Login.php');
    }

    if ($needsUpgrade) {
        db_run('UPDATE users SET Password = ? WHERE Id_User = ?', [password_hash($password, PASSWORD_DEFAULT), $row['Id_User']]);
        audit('password_rehash', 'users', $row['Id_User'], null, null, (int) $row['Id_User']);
    }
    login_clear($user);
    audit('login', 'session', null, null, null, (int) $row['Id_User']);
} catch (Throwable $error) {
    fail($error, 'No se pudo iniciar sesión. Intente de nuevo.', 'Login.php');
}

// El personal de la UCLA entra al panel; los usuarios de aliadas, a su portal.
$isStaff = access_of((int) $row['Id_User'])['staff'];
if (!$isStaff && !partner_roles((int) $row['Id_User'])) {
    audit('login_denied', 'session', null, null, ['reason' => 'sin permisos'], (int) $row['Id_User']);
    flash('error', 'Su usuario no tiene permisos asignados. Comuníquese con un administrador.');
    redirect('Login.php');
}

session_regenerate_id(true);
unset($_SESSION['csrf_token']);
$_SESSION['Id_User'] = (int) $row['Id_User'];
$_SESSION['last_activity'] = time();
$_SESSION['User_Name'] = $row['User_Name'];
$_SESSION['User_LastName'] = $row['User_LastName'];
$_SESSION['Email'] = $row['Email'];
$_SESSION['Level'] = $row['Level'];

if ((int) $row['must_change_password'] === 1) {
    $_SESSION['must_change_password'] = true;
    flash('warning', 'Antes de continuar, cambie su contraseña.');
    redirect('PHP/Change_Password.php');
}

flash('success', 'Bienvenido, ' . trim($row['User_Name'] . ' ' . $row['User_LastName']) . '.');
redirect($isStaff ? 'PHP/Dashboard.php' : 'PHP/Partner_Endorsements.php');
