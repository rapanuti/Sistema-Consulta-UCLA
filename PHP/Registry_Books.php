<?php
/** Libros de registro de diplomas: uno abierto por organización; cada diploma ocupa un folio y renglón. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

[$where, $params] = organization_filter('b.organization_id');
$rows = db_all(
    "SELECT b.*, o.name AS organization_name,
            (SELECT COUNT(*) FROM certificates c WHERE c.registry_book_id = b.id) AS used
     FROM registry_books b JOIN organizations o ON o.id = b.organization_id
     WHERE $where
     ORDER BY o.name, b.book_number DESC",
    $params
);
$orgs = array_values(array_filter(
    db_all("SELECT id, name FROM organizations WHERE status = 'active' ORDER BY name"),
    fn ($o) => can_write_organization((int) $o['id'])
));

page_start('Libros de registro', 'registry_books', ['datatables' => true]);
?>
            <div class="container">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h2 class="mb-0 me-auto">Libros de registro</h2>
<?php if ($orgs): ?>
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modal_book"><i class="bx bx-plus"></i> Abrir libro</button>
<?php endif; ?>
                </div>
                <p class="text-muted mb-4">Cada diploma emitido queda asentado en el libro abierto de su organización, con libro, folio y renglón. Cuando un libro se llena, se cierra y se abre el siguiente.</p>

                <div class="table-responsive">
                    <table class="table table-striped align-middle data-table">
                        <thead>
                            <tr>
                                <th>Organización</th>
                                <th>Libro</th>
                                <th>Capacidad</th>
                                <th>Asentados</th>
                                <th>Abierto</th>
                                <th>Estado</th>
                                <th class="no-sort text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
<?php foreach ($rows as $b):
    $capacity = (int) $b['folios'] * (int) $b['lines_per_folio']; ?>
                            <tr>
                                <td><?= e($b['organization_name']) ?></td>
                                <td><?= (int) $b['book_number'] ?></td>
                                <td><?= (int) $b['folios'] ?> folios × <?= (int) $b['lines_per_folio'] ?> renglones</td>
                                <td><?= (int) $b['used'] ?> <small class="text-muted">de <?= $capacity ?></small></td>
                                <td><?= e(date('d/m/Y', strtotime($b['opened_on']))) ?></td>
                                <td><?= $b['closed_on'] ? '<span class="badge text-bg-secondary">Cerrado el ' . e(date('d/m/Y', strtotime($b['closed_on']))) . '</span>' : '<span class="badge text-bg-success">Abierto</span>' ?></td>
                                <td class="text-end">
<?php if (!$b['closed_on'] && can_write_organization((int) $b['organization_id'])): ?>
                                    <form method="POST" action="<?= e(url('Configuration/Process_Registry_Book.php')) ?>" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                                        <button type="submit" name="action" value="close" class="btn btn-sm btn-outline-secondary" data-confirm="¿Cerrar el libro <?= (int) $b['book_number'] ?>? Los próximos diplomas necesitarán un libro nuevo.">Cerrar</button>
                                    </form>
<?php endif; ?>
                                </td>
                            </tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

<?php if ($orgs): ?>
            <div class="modal fade" id="modal_book" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form class="modal-content" action="<?= e(url('Configuration/Process_Registry_Book.php')) ?>" method="POST">
                        <?= csrf_field() ?>
                        <div class="modal-header">
                            <h5 class="modal-title">Abrir libro de registro</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label" for="book_org">Organización</label>
                                    <select class="form-select" id="book_org" name="organization_id" required>
<?php foreach ($orgs as $o): ?>
                                        <option value="<?= (int) $o['id'] ?>"><?= e($o['name']) ?></option>
<?php endforeach; ?>
                                    </select>
                                    <div class="form-text">El número de libro es el siguiente de la organización. Solo puede haber uno abierto.</div>
                                </div>
                                <div class="col-6">
                                    <label class="form-label" for="book_folios">Folios</label>
                                    <input class="form-control" type="number" id="book_folios" name="folios" min="1" max="2000" value="200" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label" for="book_lines">Renglones por folio</label>
                                    <input class="form-control" type="number" id="book_lines" name="lines_per_folio" min="1" max="100" value="20" required>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" name="action" value="open" class="btn btn-primary">Abrir</button>
                        </div>
                    </form>
                </div>
            </div>
<?php endif; ?>
<?php
page_end();
