<?php
/**
 * Pruebas del modelo de datos (fase 1) contra la base configurada (.env o variables DB_*).
 * Requiere haber corrido `php database/migrate.php` y `php database/import_legacy.php`.
 *
 *   php tests/db_test.php
 *
 * Las pruebas que escriben lo hacen en transacciones que se deshacen al final,
 * salvo la de permanencia del código, que restaura el dato que modifica.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}
require_once __DIR__ . '/../includes/bootstrap.php';

$pass = 0;
$fail = 0;

function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    $ok ? $pass++ : $fail++;
    printf("  %s %s%s\n", $ok ? "\033[32m✓\033[0m" : "\033[31m✗\033[0m", $name, $ok || $detail === '' ? '' : " ($detail)");
}

/** La sentencia debe fallar (restricción, clave única o trigger). */
function rejects(string $name, string $sql, array $params = [], string $expect = ''): void
{
    try {
        db_run($sql, $params);
        check($name, false, 'se aceptó');
    } catch (mysqli_sql_exception $e) {
        check($name, $expect === '' || str_contains($e->getMessage(), $expect), $e->getMessage());
    }
}

function value(string $sql, array $params = []): ?string
{
    $row = db_one($sql, $params);
    return $row === null ? null : (string) array_values($row)[0];
}

function import(): string
{
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../database/import_legacy.php') . ' 2>&1', $out, $code);
    if ($code !== 0) {
        throw new RuntimeException(implode("\n", $out));
    }
    return implode("\n", $out);
}

echo "Esquema\n";
$applied = array_column(db_all('SELECT migration FROM schema_migrations'), 'migration');
foreach (['001_users_password_hash.sql', '002_modelo_diplomas.sql', '003_vistas_sin_definer.sql', '004_aliadas_firmas_aval.sql', '005_rol_de_aliadas.sql', '006_usuarios_unicos.sql', '007_sigla_de_programa.sql', '008_reemision.sql'] as $m) {
    check("Migración $m aplicada", in_array($m, $applied, true));
}
check('Vistas heredadas sin DEFINER fijo', value("SELECT COUNT(*) FROM information_schema.views WHERE table_schema = DATABASE() AND security_type = 'DEFINER'") === '0');

echo "Importación\n";
// Trae lo que se haya cargado en las tablas heredadas desde la última importación
// (por ejemplo, por la prueba de humo), para comparar sobre datos al día.
import();
check('Una organización por unidad adscrita', value('SELECT COUNT(*) FROM organizations WHERE legacy_unit_id IS NOT NULL') === value('SELECT COUNT(*) FROM attached_units'));
check('Un tipo de programa por tipo de estudio', value('SELECT COUNT(*) FROM program_types WHERE legacy_study_type_id IS NOT NULL') === value('SELECT COUNT(*) FROM study_types'));
check('La sigla de programa solo admite mayúsculas y números', (function (): bool {
    try {
        db_run("UPDATE programs SET code = 'con espacio' WHERE id = (SELECT id FROM (SELECT MIN(id) AS id FROM programs) x)");
        return false;
    } catch (mysqli_sql_exception) {
        return true;
    }
})());
check('Una cohorte por estudio', value('SELECT COUNT(*) FROM cohorts WHERE legacy_study_id IS NOT NULL') === value('SELECT COUNT(*) FROM studies'));
check('Una aliada por asociado y por academia', value('SELECT COUNT(*) FROM partners WHERE legacy_associate_id IS NOT NULL OR legacy_academy_id IS NOT NULL') === value('SELECT (SELECT COUNT(*) FROM associates) + (SELECT COUNT(*) FROM academy)'));
check('La tabla academies se retiró (son aliadas)', value("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'academies'") === '0');
check('Los asociados son coorganizadores', value("SELECT COUNT(*) FROM partners WHERE legacy_associate_id IS NOT NULL AND role <> 'coorganizador'") === '0');
check('Cada academia es una aliada de tipo academia con código', value("SELECT COUNT(*) FROM academy a LEFT JOIN partners p ON p.legacy_academy_id = a.Id_Academy AND p.kind = 'academia' AND p.role = 'aliada' AND p.code IS NOT NULL WHERE p.id IS NULL") === '0');
check(
    'Cada cohorte apunta a la aliada de su academia',
    value('SELECT COUNT(*) FROM cohorts c JOIN studies s ON s.Id_Studies = c.legacy_study_id LEFT JOIN partners p ON p.legacy_academy_id = s.Id_Academy WHERE NOT (c.endorsing_partner_id <=> p.id)') === '0'
);
check(
    'Las cohortes conservan el código heredado',
    value("SELECT COUNT(*) FROM cohorts c JOIN study_consultation v ON v.Id_Studies = c.legacy_study_id WHERE v.Study_Code <> c.code AND c.code NOT LIKE CONCAT(v.Study_Code, '-L%')") === '0'
);
check(
    'Los decanatos se reconocen como tales',
    value("SELECT COUNT(*) FROM organizations WHERE name LIKE 'DECANATO%' AND kind <> 'decanato'") === '0'
);
check(
    'Las fechas de registro heredadas se conservan',
    value('SELECT COUNT(*) FROM organizations o JOIN attached_units u ON u.Id_Units = o.legacy_unit_id WHERE DATE(o.created_at) <> u.Date') === '0'
);
check('Los usuarios de nivel 1 son administradores', value("SELECT COUNT(*) FROM users u LEFT JOIN memberships m ON m.user_id = u.Id_User AND m.organization_id IS NULL AND m.role = 'admin' WHERE u.Level = '1' AND u.Status = 'Active' AND m.id IS NULL") === '0');

$counts = fn () => value("SELECT CONCAT_WS('/', (SELECT COUNT(*) FROM organizations), (SELECT COUNT(*) FROM persons), (SELECT COUNT(*) FROM programs), (SELECT COUNT(*) FROM cohorts), (SELECT COUNT(*) FROM partner_contacts))");
$before = $counts();
import();
check('Repetir la importación no duplica', $counts() === $before, "$before → " . $counts());

// Lo corregido en el modelo nuevo no se pisa al repetir la importación (salvo con --refresh).
$imported = db_one('SELECT id, name FROM organizations WHERE legacy_unit_id IS NOT NULL ORDER BY id LIMIT 1');
if ($imported !== null) {
    db_run('UPDATE organizations SET name = ? WHERE id = ?', ['ZZ CORREGIDA', $imported['id']]);
    try {
        import();
        check('Repetir la importación no pisa lo corregido', value('SELECT name FROM organizations WHERE id = ?', [$imported['id']]) === 'ZZ CORREGIDA');
    } finally {
        db_run('UPDATE organizations SET name = ? WHERE id = ?', [$imported['name'], $imported['id']]);
    }
}

// Permanencia: si cambia un dato que forma parte del código heredado, el código no cambia.
$study = db_one('SELECT s.Id_Studies, s.Id_Academy, a.Academy_Number FROM studies s JOIN academy a ON a.Id_Academy = s.Id_Academy ORDER BY s.Id_Studies LIMIT 1');
if ($study !== null) {
    $codeBefore = value('SELECT code FROM cohorts WHERE legacy_study_id = ?', [$study['Id_Studies']]);
    db_run('UPDATE academy SET Academy_Number = ? WHERE Id_Academy = ?', ['ZZ-TMP', $study['Id_Academy']]);
    try {
        import();
        check('El código de la cohorte no cambia al editar el origen', value('SELECT code FROM cohorts WHERE legacy_study_id = ?', [$study['Id_Studies']]) === $codeBefore, (string) $codeBefore);
    } finally {
        db_run('UPDATE academy SET Academy_Number = ? WHERE Id_Academy = ?', [$study['Academy_Number'], $study['Id_Academy']]);
        import();
    }
}

echo "Reglas del modelo\n";
$db = db();
$db->begin_transaction();
try {
    $institution = (int) value("SELECT id FROM institutions WHERE short_name = 'UCLA'");
    $org = (int) value('SELECT id FROM organizations ORDER BY id LIMIT 1');
    $type = (int) value('SELECT id FROM program_types ORDER BY id LIMIT 1');

    db_run("INSERT INTO persons (document_type, document_number, first_name, last_name) VALUES ('V', '99000001', 'PRUEBA', 'UNO')");
    $person = (int) $db->insert_id;
    rejects('Documento de identidad repetido', "INSERT INTO persons (document_type, document_number, first_name, last_name) VALUES ('V', '99000001', 'OTRA', 'PERSONA')", [], 'Duplicate');
    rejects('Documento con formato inválido', "INSERT INTO persons (document_type, document_number, first_name, last_name) VALUES ('V', 'ab', 'X', 'Y')", [], 'ck_persons_document');

    db_run('INSERT INTO programs (organization_id, program_type_id, name) VALUES (?, ?, ?)', [$org, $type, 'PROGRAMA DE PRUEBA ZZ']);
    $program = (int) $db->insert_id;
    db_run("INSERT INTO cohorts (program_id, code, cohort_number, year, hours) VALUES (?, 'ZZ-TEST-1', 1, 2026, 20)", [$program]);
    $cohort = (int) $db->insert_id;
    rejects('Cohorte repetida (programa, año, número)', "INSERT INTO cohorts (program_id, code, cohort_number, year, hours) VALUES (?, 'ZZ-TEST-2', 1, 2026, 20)", [$program], 'Duplicate');
    rejects('Código de cohorte repetido', "INSERT INTO cohorts (program_id, code, cohort_number, year, hours) VALUES (?, 'ZZ-TEST-1', 2, 2026, 20)", [$program], 'Duplicate');
    rejects('Fin antes del inicio', "INSERT INTO cohorts (program_id, code, cohort_number, year, hours, starts_on, ends_on) VALUES (?, 'ZZ-TEST-3', 3, 2026, 20, '2026-05-01', '2026-04-01')", [$program], 'ck_cohorts_dates');

    db_run('INSERT INTO enrollments (cohort_id, person_id, outcome) VALUES (?, ?, ?)', [$cohort, $person, 'approved']);
    $enrollment = (int) $db->insert_id;
    rejects('Asistencia mayor a 100 %', 'UPDATE enrollments SET attendance_percent = 120 WHERE id = ?', [$enrollment], 'ck_enrollments_attendance');

    rejects('Plantilla con diseño que no es JSON', "INSERT INTO certificate_templates (organization_id, name, layout) VALUES (?, 'ZZ', 'no es json')", [$org], 'ck_templates_layout');
    db_run("INSERT INTO certificate_templates (organization_id, name, layout) VALUES (?, 'ZZ', '{\"size\":\"letter\"}')", [$org]);
    $template = (int) $db->insert_id;
    // Cerrado, para no chocar con el libro abierto que la organización pueda tener (todo se revierte al final).
    db_run("INSERT INTO registry_books (organization_id, book_number, opened_on, closed_on) VALUES (?, 999, CURDATE(), CURDATE())", [$org]);
    $book = (int) $db->insert_id;

    $insertCertificate = "INSERT INTO certificates (public_id, verification_code, registration_number, enrollment_id, template_id,
                              registry_book_id, folio, line, issued_on, snapshot, issued_by)
                          VALUES (UUID(), ?, ?, ?, ?, ?, ?, ?, CURDATE(), '{\"name\":\"PRUEBA UNO\"}', 1)";
    db_run($insertCertificate, ['ZZTEST01', 'ZZ-REG-1', $enrollment, $template, $book, 1, 1]);
    $certificate = (int) $db->insert_id;
    rejects('Mismo libro, folio y renglón', $insertCertificate, ['ZZTEST02', 'ZZ-REG-2', $enrollment, $template, $book, 1, 1], 'Duplicate');
    rejects('Certificado: no se cambia lo que dice', "UPDATE certificates SET snapshot = '{\"name\":\"OTRO\"}' WHERE id = ?", [$certificate], 'no se modifica');
    rejects('Certificado: no se cambia el registro', 'UPDATE certificates SET folio = 2 WHERE id = ?', [$certificate], 'no se modifica');
    rejects('Certificado: anular exige motivo', "UPDATE certificates SET status = 'revoked', revoked_at = NOW() WHERE id = ?", [$certificate], 'ck_certificates_revocation');

    db_run("UPDATE certificates SET pdf_path = 'zz.pdf', pdf_sha256 = ? WHERE id = ?", [hash('sha256', 'zz'), $certificate]);
    check('Certificado: el PDF se adjunta una vez', value('SELECT pdf_path FROM certificates WHERE id = ?', [$certificate]) === 'zz.pdf');
    rejects('Certificado: el PDF no se reemplaza', "UPDATE certificates SET pdf_path = 'otro.pdf' WHERE id = ?", [$certificate], 'no se reemplaza');

    db_run("UPDATE certificates SET status = 'revoked', revoked_at = NOW(), revoked_by = 1, revocation_reason = 'Prueba' WHERE id = ?", [$certificate]);
    check('Certificado: se puede anular con motivo', value('SELECT status FROM certificates WHERE id = ?', [$certificate]) === 'revoked');
    rejects('Certificado: no se reactiva', "UPDATE certificates SET status = 'issued', revoked_at = NULL, revocation_reason = NULL WHERE id = ?", [$certificate], 'no se reactiva');
    rejects('Certificado: no se borra', 'DELETE FROM certificates WHERE id = ?', [$certificate], 'no se borran');

    echo "Aliadas, permisos, firmas y plantillas\n";
    $user = (int) value('SELECT MIN(Id_User) FROM users');
    rejects('Código de aliada con formato inválido', "INSERT INTO partners (institution_id, code, name) VALUES (?, 'zz x', 'ZZ ALIADA MALA')", [$institution], 'ck_partners_code');
    db_run("INSERT INTO partners (institution_id, code, name, kind, endorsement_required) VALUES (?, 'ZZ9001', 'ZZ ACADEMIA DE PRUEBA', 'academia', 1)", [$institution]);
    $partner = (int) $db->insert_id;
    rejects('Aliada sin código', "INSERT INTO partners (institution_id, role, name) VALUES (?, 'aliada', 'ZZ SIN CODIGO')", [$institution], 'ck_partners_role');
    rejects('Código de aliada repetido', "INSERT INTO partners (institution_id, code, name) VALUES (?, 'ZZ9001', 'ZZ OTRA')", [$institution], 'Duplicate');
    db_run("INSERT INTO partners (institution_id, code, name, endorsement_required) VALUES (?, 'ZZ9002', 'ZZ ALIADA SIN AVAL', 0)", [$institution]);
    $partnerFree = (int) $db->insert_id;

    db_run("INSERT INTO memberships (user_id, partner_id, role) VALUES (?, ?, 'endorser')", [$user, $partner]);
    check('Usuario de aliada con rol de aval', true);
    rejects('Rol de aval sin aliada', "INSERT INTO memberships (user_id, organization_id, role) VALUES (?, ?, 'endorser')", [$user, $org], 'ck_memberships_scope');
    rejects('Usuario de aliada no puede ser administrador', "INSERT INTO memberships (user_id, partner_id, role) VALUES (?, ?, 'admin')", [$user, $partnerFree], 'ck_memberships_scope');
    rejects('Permiso de aliada repetido', "INSERT INTO memberships (user_id, partner_id, role) VALUES (?, ?, 'viewer')", [$user, $partner], 'Duplicate');

    db_run("INSERT INTO signers (source, organization_id, person_id, position_title) VALUES ('academic', ?, ?, 'DECANO')", [$org, $person]);
    db_run("INSERT INTO signers (source, partner_id, person_id, position_title) VALUES ('partner', ?, ?, 'DIRECTOR')", [$partner, $person]);
    check('Firmante académico y firmante de aliada por separado', true);
    rejects('Firmante de aliada sin aliada', "INSERT INTO signers (source, person_id, position_title) VALUES ('partner', ?, 'X')", [$person], 'ck_signers_source');
    rejects('Firmante académico atado a una aliada', "INSERT INTO signers (source, partner_id, person_id, position_title) VALUES ('academic', ?, ?, 'Y')", [$partner, $person], 'ck_signers_source');

    db_run("INSERT INTO certificate_templates (organization_id, cohort_id, base_template_id, name, layout) VALUES (?, ?, ?, 'ZZ CURSO', '{}')", [$org, $cohort, $template]);
    $cohortTemplate = (int) $db->insert_id;
    rejects('Plantilla: una versión no se edita', "UPDATE certificate_templates SET layout = '{\"size\":\"a4\"}' WHERE id = ?", [$cohortTemplate], 'no se modifica');
    db_run('UPDATE certificate_templates SET is_active = 0 WHERE id = ?', [$cohortTemplate]);
    check('Plantilla: se puede desactivar', value('SELECT is_active FROM certificate_templates WHERE id = ?', [$cohortTemplate]) === '0');

    echo "Aval antes de emitir\n";
    db_run("INSERT INTO persons (document_type, document_number, first_name, last_name) VALUES ('V', '99000002', 'PRUEBA', 'DOS')");
    db_run("INSERT INTO enrollments (cohort_id, person_id, outcome) VALUES (?, ?, 'approved')", [$cohort, (int) $db->insert_id]);
    $enrollment2 = (int) $db->insert_id;

    rejects('Aval exigido sin aliada', 'INSERT INTO certificate_drafts (enrollment_id, template_id, endorsement_required) VALUES (?, ?, 1)', [$enrollment2, $cohortTemplate], 'ck_drafts_endorser');
    db_run('INSERT INTO certificate_drafts (enrollment_id, template_id, endorsing_partner_id, endorsement_required) VALUES (?, ?, ?, 1)', [$enrollment, $cohortTemplate, $partner]);
    $draft = (int) $db->insert_id;
    rejects('Sin aval no queda listo', "UPDATE certificate_drafts SET status = 'ready' WHERE id = ?", [$draft], 'requiere el aval');
    rejects('Aval antes de pedirlo', "INSERT INTO certificate_endorsements (draft_id, partner_id, user_id, decision) VALUES (?, ?, ?, 'approved')", [$draft, $partner, $user], 'no está esperando');
    db_run("UPDATE certificate_drafts SET status = 'pending_endorsement' WHERE id = ?", [$draft]);
    rejects('Otra aliada no puede avalar', "INSERT INTO certificate_endorsements (draft_id, partner_id, user_id, decision) VALUES (?, ?, ?, 'approved')", [$draft, $partnerFree, $user], 'Solo la aliada');
    rejects('Rechazo sin motivo', "INSERT INTO certificate_endorsements (draft_id, partner_id, user_id, decision) VALUES (?, ?, ?, 'rejected')", [$draft, $partner, $user], 'ck_endorsements_reason');
    db_run("INSERT INTO certificate_endorsements (draft_id, partner_id, user_id, decision, reason) VALUES (?, ?, ?, 'rejected', 'Nombre mal escrito')", [$draft, $partner, $user]);
    $rejection = (int) $db->insert_id;
    rejects('Rechazado no queda listo', "UPDATE certificate_drafts SET status = 'ready' WHERE id = ?", [$draft], 'requiere el aval');
    db_run("INSERT INTO certificate_endorsements (draft_id, partner_id, user_id, decision) VALUES (?, ?, ?, 'approved')", [$draft, $partner, $user]);
    db_run("UPDATE certificate_drafts SET status = 'ready' WHERE id = ?", [$draft]);
    check('Con aval aprobado queda listo', value('SELECT status FROM certificate_drafts WHERE id = ?', [$draft]) === 'ready');
    rejects('Un aval no se modifica', "UPDATE certificate_endorsements SET decision = 'approved' WHERE id = ?", [$rejection], 'no se modifica');
    rejects('Un aval no se borra', 'DELETE FROM certificate_endorsements WHERE id = ?', [$rejection], 'no se borra');
    rejects('No se quita la exigencia de aval', 'UPDATE certificate_drafts SET endorsement_required = 0 WHERE id = ?', [$draft], 'no se cambian');
    rejects('Emitido exige el certificado', "UPDATE certificate_drafts SET status = 'issued' WHERE id = ?", [$draft], 'ck_drafts_issued');
    db_run("UPDATE certificate_drafts SET status = 'issued', certificate_id = ? WHERE id = ?", [$certificate, $draft]);
    rejects('Un borrador emitido ya no cambia', "UPDATE certificate_drafts SET status = 'cancelled', certificate_id = NULL WHERE id = ?", [$draft], 'ya no cambia');

    db_run('INSERT INTO certificate_drafts (enrollment_id, template_id, endorsing_partner_id, endorsement_required) VALUES (?, ?, ?, 0)', [$enrollment2, $cohortTemplate, $partnerFree]);
    $freeDraft = (int) $db->insert_id;
    rejects('Si no requiere aval, no se pide', "UPDATE certificate_drafts SET status = 'pending_endorsement' WHERE id = ?", [$freeDraft], 'no requiere aval');
    db_run("UPDATE certificate_drafts SET status = 'ready' WHERE id = ?", [$freeDraft]);
    check('Sin exigencia de aval queda listo directamente', value('SELECT status FROM certificate_drafts WHERE id = ?', [$freeDraft]) === 'ready');
    rejects('Solo un borrador abierto por inscripción', 'INSERT INTO certificate_drafts (enrollment_id, template_id, endorsing_partner_id, endorsement_required) VALUES (?, ?, ?, 0)', [$enrollment2, $cohortTemplate, $partnerFree], 'uq_drafts_open');
    db_run('INSERT INTO certificate_drafts (enrollment_id, template_id, endorsing_partner_id, endorsement_required, replaces_certificate_id) VALUES (?, ?, ?, 1, ?)', [$enrollment, $cohortTemplate, $partner, $certificate]);
    check('Reemisión: borrador nuevo junto al emitido, enlazado al certificado', value('SELECT COUNT(*) FROM certificate_drafts WHERE enrollment_id = ?', [$enrollment]) === '2');
    db_run('INSERT INTO registry_books (organization_id, book_number, opened_on) SELECT ?, 1000, CURDATE() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM registry_books WHERE organization_id = ? AND closed_on IS NULL)', [$org, $org]);
    rejects('Solo un libro abierto por organización', 'INSERT INTO registry_books (organization_id, book_number, opened_on) VALUES (?, 1001, CURDATE())', [$org], 'uq_registry_books_open');

    echo "Bitácora\n";
    audit('test', 'db_test', 1);
    $auditId = (int) value('SELECT MAX(id) FROM audit_log');
    rejects('Bitácora: no se modifica', "UPDATE audit_log SET action = 'x' WHERE id = ?", [$auditId], 'no se modifica');
    rejects('Bitácora: no se borra', 'DELETE FROM audit_log WHERE id = ?', [$auditId], 'no se borra');

    rejects('Nombre de usuario repetido', "INSERT INTO users (User, User_Name, User_LastName, Email, Password, Level, Date, Status) SELECT User, 'X', 'Y', 'z@example.test', 'x', '2', CURDATE(), 'Active' FROM users LIMIT 1", [], 'Duplicate');
    rejects('Permiso repetido para la institución', "INSERT INTO memberships (user_id, organization_id, role) SELECT user_id, NULL, 'viewer' FROM memberships WHERE organization_id IS NULL LIMIT 1", [], 'Duplicate');
} finally {
    $db->rollback();
}

echo "\nResultado: $pass correctas, $fail fallidas\n";
exit($fail === 0 ? 0 : 1);
