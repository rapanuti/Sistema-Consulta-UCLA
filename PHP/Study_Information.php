<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/studies.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

try {
    $studies = db_all(
        "SELECT Id_Studies, Study_Code, Study_Name, Cohort, Year, Identification_Document, Number_Hours,
                Comment_Studies, Id_Study_Types, Study_Type, Id_Units, Attached_Unit, Id_Academy, Academy_Name,
                Id_RA, Associate, Date
         FROM study_consultation ORDER BY Id_Studies DESC"
    );
    $options = study_options();
} catch (Throwable $error) {
    error_log('[ucla] ' . $error->getMessage());
    flash('error', 'No se pudieron cargar los estudios.');
    $studies = [];
    $options = array_fill_keys(['Id_Study_Types', 'Id_Units', 'Id_Academy', 'Id_RA'], []);
}

page_start('Consultar estudios', 'study_information', ['datatables' => true]);
?>
            <div class="container">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h2>Consultar estudios</h2>
                    <a class="btn btn-primary" href="<?= e(url('PHP/Register_Study.php')) ?>"><i class="bx bx-plus"></i> Nuevo estudio</a>
                </div>

                <div class="table-responsive mt-3">
                    <table class="table table-striped data-table">
                        <thead>
                            <tr>
                                <th>Código</th>
                                <th>Nombre</th>
                                <th>Tipo</th>
                                <th>Año</th>
                                <th>Horas</th>
                                <th class="no-sort text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
<?php foreach ($studies as $row):
    $json = json_encode([
        'Id_Studies' => $row['Id_Studies'],
        'Study_Code' => $row['Study_Code'],
        'Study_Name' => $row['Study_Name'],
        'Id_Study_Types' => $row['Id_Study_Types'],
        'Id_Units' => $row['Id_Units'],
        'Id_Academy' => $row['Id_Academy'],
        'Id_RA' => $row['Id_RA'],
        'Identification_Document' => $row['Identification_Document'],
        'Cohort' => $row['Cohort'],
        'Year' => $row['Year'],
        'Number_Hours' => $row['Number_Hours'],
        'Comment_Studies' => $row['Comment_Studies'],
        'Date' => $row['Date'],
    ], JSON_UNESCAPED_UNICODE); ?>
                            <tr>
                                <td class="font-monospace small"><?= e($row['Study_Code']) ?></td>
                                <td><?= e($row['Study_Name']) ?></td>
                                <td><?= e($row['Study_Type']) ?></td>
                                <td><?= e($row['Year']) ?></td>
                                <td><?= e($row['Number_Hours']) ?></td>
                                <td class="text-end text-nowrap">
                                    <button type="button" class="btn btn-sm view-btn" title="Ver" data-target="#studyModal" data-mode="view" data-record="<?= e($json) ?>"><i class="bx bx-show-alt"></i></button>
                                    <button type="button" class="btn btn-sm edit-btn" title="Editar" data-target="#studyModal" data-mode="edit" data-record="<?= e($json) ?>"><i class="bx bx-edit"></i></button>
                                </td>
                            </tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="modal fade" id="studyModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <form class="modal-content" action="<?= e(url('Configuration/Process_Study.php')) ?>" method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="Id_Studies">
                        <div class="modal-header">
                            <h5 class="modal-title" data-modal-title="estudio">Estudio</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row g-3">
                                <div class="col-md-8">
                                    <label class="form-label" for="edit_Study_Code">Código de estudio</label>
                                    <input class="form-control font-monospace" type="text" id="edit_Study_Code" name="Study_Code" data-readonly>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="edit_Date">Fecha de registro</label>
                                    <input class="form-control" type="date" id="edit_Date" name="Date" data-readonly>
                                </div>
                                <div class="col-md-8">
                                    <label class="form-label" for="edit_Study_Name">Nombre del estudio</label>
                                    <input class="form-control" type="text" id="edit_Study_Name" name="Study_Name" maxlength="60" required>
                                </div>
                                <div class="col-md-4"><?= render_study_select('Id_Study_Types', 'Tipo de estudio', $options['Id_Study_Types'], 'edit') ?></div>
                                <div class="col-md-6"><?= render_study_select('Id_Units', 'Unidad adscrita', $options['Id_Units'], 'edit') ?></div>
                                <div class="col-md-6"><?= render_study_select('Id_Academy', 'Academia', $options['Id_Academy'], 'edit') ?></div>
                                <div class="col-md-6"><?= render_study_select('Id_RA', 'Responsable asociado', $options['Id_RA'], 'edit') ?></div>
                                <div class="col-md-6">
                                    <label class="form-label" for="edit_Identification_Document">Número de identificación</label>
                                    <input class="form-control" type="text" id="edit_Identification_Document" name="Identification_Document" maxlength="10" pattern="[0-9A-Za-z\-]{1,10}" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="edit_Cohort">Cohorte</label>
                                    <input class="form-control" type="number" id="edit_Cohort" name="Cohort" min="1" max="9999" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="edit_Year">Año</label>
                                    <input class="form-control" type="number" id="edit_Year" name="Year" min="1962" max="<?= (int) date('Y') + 1 ?>" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label" for="edit_Number_Hours">Número de horas</label>
                                    <input class="form-control" type="number" id="edit_Number_Hours" name="Number_Hours" min="1" max="10000" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="edit_Comment_Studies">Observación</label>
                                    <input class="form-control" type="text" id="edit_Comment_Studies" name="Comment_Studies" maxlength="1000">
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer" data-edit-only>
                            <button type="submit" name="action" value="delete" class="btn btn-danger me-auto" formnovalidate data-confirm="¿Eliminar este estudio? Dejará de aparecer en la consulta.">Eliminar</button>
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" name="action" value="edit" class="btn btn-primary" data-confirm="¿Guardar los cambios del estudio?">Guardar cambios</button>
                        </div>
                    </form>
                </div>
            </div>
<?php
page_end();
