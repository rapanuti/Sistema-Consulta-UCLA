<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (is_logged_in()) {
    redirect('PHP/Dashboard.php');
}

$flashes = take_flashes();
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inicio de sesión · UCLA</title>
    <link rel="stylesheet" href="<?= e(url('bootstrap/css/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/2.1.4/toastr.min.css">
    <link rel="stylesheet" href="<?= e(url('CSS/Login.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('CSS/macos-login.css')) ?>">
</head>

<body>
    <header>
        <img class="logo" src="<?= e(url('Images/logo_UCLA.png')) ?>" alt="Logo de la UCLA">
    </header>

    <div class="wrapper" id="wrapper">
        <div class="form-box login">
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

                <p class="forgot-password">¿Olvidó su contraseña? Solicítela al administrador del sistema.</p>
            </form>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/2.1.4/toastr.min.js"></script>
    <script src="<?= e(url('JS/app.js')) ?>"></script>
    <script>
        App.showFlashes(<?= json_encode($flashes, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>);
    </script>
</body>

</html>
