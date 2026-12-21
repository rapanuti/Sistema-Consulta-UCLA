<?php
/** Marco de las pantallas de acceso: inicio de sesión, recuperación y nueva contraseña. */

declare(strict_types=1);

function auth_page_start(string $title): void
{
    header('Referrer-Policy: no-referrer');
    ?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title) ?> · UCLA</title>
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
<?php
}

function auth_page_end(): void
{
    $flashes = take_flashes();
    ?>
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
<?php
}
