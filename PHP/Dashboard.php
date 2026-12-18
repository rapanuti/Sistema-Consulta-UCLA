<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

$counts = db_one(
    "SELECT
        (SELECT COUNT(*) FROM studies WHERE Status = 'Active') AS studies,
        (SELECT COUNT(*) FROM study_types WHERE Status = 'Active') AS study_types,
        (SELECT COUNT(*) FROM attached_units WHERE Status = 'Active') AS units,
        (SELECT COUNT(*) FROM responsibles WHERE Status = 'Active') AS responsibles"
) ?? [];

page_start('Panel principal', 'dashboard');
?>
            <div class="mac-welcome">
                <h1>Hola, <?= e($_SESSION['User_Name'] ?? '') ?></h1>
                <p class="lead">Gestión de estudios y datos académicos.</p>

                <div class="mac-stats">
                    <div><strong><?= (int) ($counts['studies'] ?? 0) ?></strong><span>Estudios activos</span></div>
                    <div><strong><?= (int) ($counts['study_types'] ?? 0) ?></strong><span>Tipos de estudio</span></div>
                    <div><strong><?= (int) ($counts['units'] ?? 0) ?></strong><span>Unidades adscritas</span></div>
                    <div><strong><?= (int) ($counts['responsibles'] ?? 0) ?></strong><span>Responsables</span></div>
                </div>

                <div class="mac-grid">
                    <a class="mac-tile" href="<?= e(url('PHP/Academic_Data.php')) ?>">
                        <i class="bx bx-folder-plus"></i>
                        <strong>Registrar datos académicos</strong>
                        <span>Tipos de estudio, unidades, academias y responsables</span>
                    </a>
                    <a class="mac-tile" href="<?= e(url('PHP/Academic_Consultation.php')) ?>">
                        <i class="bx bx-search-alt"></i>
                        <strong>Consultar datos académicos</strong>
                        <span>Ver, editar o eliminar registros</span>
                    </a>
                    <a class="mac-tile" href="<?= e(url('PHP/Register_Study.php')) ?>">
                        <i class="bx bx-book-add"></i>
                        <strong>Registrar estudio</strong>
                        <span>Cursos, diplomados y otros estudios</span>
                    </a>
                    <a class="mac-tile" href="<?= e(url('PHP/Study_Information.php')) ?>">
                        <i class="bx bx-list-ul"></i>
                        <strong>Consultar estudios</strong>
                        <span>Listado y detalle de los estudios</span>
                    </a>
                </div>
            </div>
<?php
page_end();
