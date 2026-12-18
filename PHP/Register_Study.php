<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/studies.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

$options = study_options();
$old = $_SESSION['old_input'] ?? [];
unset($_SESSION['old_input']);

/** Valor previo de un campo (si el envío anterior falló). */
$old_value = fn (string $name): string => e($old[$name] ?? '');

page_start('Registrar estudio', 'register_study');
?>
            <div class="container">
                <h2>Registrar estudio</h2>

                <form action="<?= e(url('Configuration/Register_Study.php')) ?>" method="POST" data-old='<?= e(json_encode($old, JSON_UNESCAPED_UNICODE)) ?>'>
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label" for="new_Study_Name">Nombre del estudio</label>
                            <input class="form-control" type="text" id="new_Study_Name" name="Study_Name" maxlength="60" required value="<?= $old_value('Study_Name') ?>">
                        </div>
                        <div class="col-md-4"><?= render_study_select('Id_Study_Types', 'Tipo de estudio', $options['Id_Study_Types'], 'new') ?></div>

                        <div class="col-md-6"><?= render_study_select('Id_Units', 'Unidad adscrita', $options['Id_Units'], 'new') ?></div>
                        <div class="col-md-6"><?= render_study_select('Id_Academy', 'Academia', $options['Id_Academy'], 'new') ?></div>

                        <div class="col-md-6"><?= render_study_select('Id_RA', 'Responsable asociado', $options['Id_RA'], 'new') ?></div>
                        <div class="col-md-6">
                            <label class="form-label" for="new_Identification_Document">Número de identificación</label>
                            <input class="form-control" type="text" id="new_Identification_Document" name="Identification_Document" maxlength="10" pattern="[0-9A-Za-z\-]{1,10}" required value="<?= $old_value('Identification_Document') ?>">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label" for="new_Cohort">Cohorte</label>
                            <input class="form-control" type="number" id="new_Cohort" name="Cohort" min="1" max="9999" required value="<?= $old_value('Cohort') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="new_Year">Año</label>
                            <input class="form-control" type="number" id="new_Year" name="Year" min="1962" max="<?= (int) date('Y') + 1 ?>" required value="<?= $old_value('Year') ?: e(date('Y')) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="new_Number_Hours">Número de horas</label>
                            <input class="form-control" type="number" id="new_Number_Hours" name="Number_Hours" min="1" max="10000" required value="<?= $old_value('Number_Hours') ?>">
                        </div>

                        <div class="col-12">
                            <label class="form-label" for="new_Comment_Studies">Observación <span class="text-muted">(opcional)</span></label>
                            <input class="form-control" type="text" id="new_Comment_Studies" name="Comment_Studies" maxlength="1000" value="<?= $old_value('Comment_Studies') ?>">
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary" data-confirm="¿Registrar este estudio?">Guardar</button>
                    </div>
                </form>
            </div>
            <script>
                // Restaura las listas desplegables si el envío anterior tuvo errores.
                document.addEventListener('DOMContentLoaded', function () {
                    const form = document.querySelector('form[data-old]');
                    const old = JSON.parse(form.dataset.old || '{}');
                    Object.keys(old).forEach(function (name) {
                        const field = form.elements[name];
                        if (field && field.tagName === 'SELECT') field.value = old[name];
                    });
                });
            </script>
<?php
page_end();
