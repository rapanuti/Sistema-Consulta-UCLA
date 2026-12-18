<?php
/** Abrir o cerrar un libro de registro. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/programs.php';

require_login();
$back = 'PHP/Registry_Books.php';
require_post_with_csrf($back);

$action = input('action');
if ($action === 'open') {
    $org = input('organization_id');
    if (!ctype_digit($org) || db_one("SELECT id FROM organizations WHERE id = ? AND status = 'active'", [$org]) === null || !can_write_organization((int) $org)) {
        flash('error', 'Seleccione una organización en la que tenga permiso.');
        redirect($back);
    }
    $folios = int_in_range(input('folios'), 1, 2000);
    $lines = int_in_range(input('lines_per_folio'), 1, 100);
    if ($folios === null || $lines === null) {
        flash('error', 'Indique de 1 a 2000 folios y de 1 a 100 renglones por folio.');
        redirect($back);
    }
    try {
        $number = with_transaction(function () use ($org, $folios, $lines): int {
            if (db_one('SELECT id FROM registry_books WHERE organization_id = ? AND closed_on IS NULL FOR UPDATE', [$org]) !== null) {
                throw new DomainException('La organización ya tiene un libro abierto: ciérrelo antes de abrir otro.');
            }
            $number = (int) db_one('SELECT COALESCE(MAX(book_number), 0) + 1 AS n FROM registry_books WHERE organization_id = ?', [$org])['n'];
            db_run(
                'INSERT INTO registry_books (organization_id, book_number, folios, lines_per_folio, opened_on, created_by) VALUES (?, ?, ?, ?, CURDATE(), ?)',
                [$org, $number, $folios, $lines, $_SESSION['Id_User']]
            );
            audit('create', 'registry_books', db()->insert_id, null, ['organization_id' => (int) $org, 'book_number' => $number, 'folios' => $folios, 'lines_per_folio' => $lines]);
            return $number;
        });
    } catch (DomainException $error) {
        flash('error', $error->getMessage());
        redirect($back);
    } catch (Throwable $error) {
        fail($error, 'No se pudo abrir el libro.', $back);
    }
    flash('success', "Libro $number abierto.");
    redirect($back);
}

if ($action === 'close') {
    $id = input('id');
    $book = ctype_digit($id) ? db_one('SELECT * FROM registry_books WHERE id = ? AND closed_on IS NULL', [$id]) : null;
    if ($book === null || !can_write_organization((int) $book['organization_id'])) {
        flash('error', 'El libro no existe, ya está cerrado o no tiene permiso.');
        redirect($back);
    }
    try {
        with_transaction(function () use ($book): void {
            db_run('UPDATE registry_books SET closed_on = CURDATE() WHERE id = ?', [$book['id']]);
            audit('close', 'registry_books', $book['id'], ['closed_on' => null], ['closed_on' => date('Y-m-d')]);
        });
    } catch (Throwable $error) {
        fail($error, 'No se pudo cerrar el libro.', $back);
    }
    flash('success', 'Libro ' . $book['book_number'] . ' cerrado.');
    redirect($back);
}

flash('error', 'Solicitud no válida.');
redirect($back);
