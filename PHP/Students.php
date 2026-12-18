<?php
/** Estudiantes: búsqueda de personas por cédula, nombre o correo. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/students.php';
require_once __DIR__ . '/../includes/issuance.php';
require_once __DIR__ . '/../includes/help.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

// La búsqueda va por POST: la cédula no queda en la dirección, el historial ni los registros del servidor.
$q = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post_with_csrf('PHP/Students.php');
    $q = mb_substr(input('q'), 0, 100);
}
try {
    $rows = student_search($q);
} catch (Throwable $error) {
    error_log('[ucla] ' . $error->getMessage());
    flash('error', 'No se pudo hacer la búsqueda.');
    $rows = [];
}
$more = count($rows) > STUDENTS_LIMIT;
$rows = array_slice($rows, 0, STUDENTS_LIMIT);

page_start('Estudiantes', 'students');
?>
            <div class="container">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h2 class="mb-0 me-auto">Estudiantes</h2>
                    <?= help_button('estudiantes') ?>
                </div>
                <p class="text-muted">Cada persona aparece una sola vez, con todas sus inscripciones y diplomas<?= is_institution_admin() ? '' : ' en las cohortes de su organización' ?>.</p>

                <form class="d-flex gap-2 mb-3" method="POST" action="<?= e(url('PHP/Students.php')) ?>" role="search">
                    <?= csrf_field() ?>
                    <label class="visually-hidden" for="students_q">Buscar</label>
                    <input class="form-control" type="search" id="students_q" name="q" value="<?= e($q) ?>" maxlength="100" autocomplete="off" spellcheck="false" autofocus
                           placeholder="Cédula (V-12345678), nombre o correo">
                    <button class="btn btn-primary text-nowrap" type="submit"><i class="bx bx-search"></i> Buscar</button>
<?php if ($q !== ''): ?>
                    <a class="btn btn-outline-secondary" href="<?= e(url('PHP/Students.php')) ?>">Limpiar</a>
<?php endif; ?>
                </form>

<?php if ($q === ''): ?>
                <p class="small text-muted mb-2">Modificados recientemente<?= $rows ? '' : ': aún no hay personas registradas. Se agregan al inscribirlas en una cohorte.' ?></p>
<?php elseif (!$rows): ?>
                <div class="alert alert-light border">No hay personas que coincidan con «<?= e($q) ?>».</div>
<?php else: ?>
                <p class="small text-muted mb-2"><?= count($rows) ?><?= $more ? '+' : '' ?> resultado(s) para «<?= e($q) ?>»</p>
<?php endif; ?>

<?php if ($rows): ?>
                <div class="table-responsive">
                    <table class="table table-striped align-middle">
                        <thead>
                            <tr>
                                <th>Documento</th>
                                <th>Nombre</th>
                                <th>Correo</th>
                                <th class="text-center">Inscripciones</th>
                                <th class="text-center">Diplomas vigentes</th>
                                <th class="text-end"><span class="visually-hidden">Ficha</span></th>
                            </tr>
                        </thead>
                        <tbody>
<?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="text-nowrap"><?= e(format_document($r['document_type'], $r['document_number'])) ?></td>
                                <td><a href="<?= e(url('PHP/Student.php?id=' . $r['id'])) ?>"><?= e(full_name($r)) ?></a></td>
                                <td><?= $r['email'] ? e($r['email']) : '<span class="text-muted">—</span>' ?></td>
                                <td class="text-center"><?= (int) $r['enrollments'] ?></td>
                                <td class="text-center"><?= (int) $r['certificates'] ?></td>
                                <td class="text-end"><a class="btn btn-sm view-btn" title="Ver ficha" href="<?= e(url('PHP/Student.php?id=' . $r['id'])) ?>"><i class="bx bx-id-card"></i></a></td>
                            </tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
<?php if ($more): ?>
                <p class="small text-muted">Se muestran los primeros <?= STUDENTS_LIMIT ?>. Escriba más datos para acotar la búsqueda.</p>
<?php endif; ?>
<?php endif; ?>
            </div>
<?php
page_end();
