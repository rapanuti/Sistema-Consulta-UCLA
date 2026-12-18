<?php
/** Registra un estudio. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/studies.php';

require_login();
require_post_with_csrf('PHP/Register_Study.php');

[$v, $errors] = study_input();
if ($errors) {
    $_SESSION['old_input'] = $v;
    flash('error', implode(' ', $errors));
    redirect('PHP/Register_Study.php');
}

try {
    with_transaction(function () use ($v): void {
        db_run(
            "INSERT INTO studies (Id_Study_Types, Id_Units, Cohort, Year, Id_Academy, Identification_Document,
                                  Study_Name, Id_RA, Number_Hours, Comment_Studies, Date, Status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURDATE(), 'Active')",
            [
                $v['Id_Study_Types'], $v['Id_Units'], $v['Cohort'], $v['Year'], $v['Id_Academy'],
                $v['Identification_Document'], $v['Study_Name'], $v['Id_RA'], $v['Number_Hours'], $v['Comment_Studies'],
            ]
        );
        audit('create', 'studies', db()->insert_id, null, $v);
    });
} catch (Throwable $error) {
    $_SESSION['old_input'] = $v;
    fail($error, 'No se pudo registrar el estudio.', 'PHP/Register_Study.php');
}

flash('success', 'Estudio registrado: ' . $v['Study_Name'] . '.');
redirect('PHP/Study_Information.php');
