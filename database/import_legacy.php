<?php
/**
 * Copia los datos de las tablas actuales al modelo nuevo (migración 002).
 *
 *   php database/import_legacy.php            importa lo que falte y confirma
 *   php database/import_legacy.php --dry-run  muestra el resultado sin guardar nada
 *   php database/import_legacy.php --refresh  además vuelve a copiar lo ya importado
 *
 * Se puede repetir: cada fila nueva guarda el id de origen (legacy_*) y no se duplica.
 * Las pantallas heredadas ya no existen y los datos se corrigen en el modelo nuevo, así que,
 * por defecto, lo ya importado NO se toca: --refresh lo pisaría con el dato heredado. El código de una cohorte se asigna una sola
 * vez y no se vuelve a calcular (es un identificador permanente).
 * Todo ocurre en una transacción: si algo falla, no queda nada a medias.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/bootstrap.php';

$dryRun = in_array('--dry-run', $argv, true);
$refresh = in_array('--refresh', $argv, true);
$report = [];
$warnings = [];

function count_up(string $entity, string $what): void
{
    global $report;
    $report[$entity][$what] = ($report[$entity][$what] ?? 0) + 1;
}

/** Busca por id de origen; actualiza si existe, inserta si no. Devuelve el id nuevo. */
function upsert_legacy(string $table, string $legacyColumn, int $legacyId, array $data, array $insertOnly = []): int
{
    global $refresh;
    $existing = db_one("SELECT id FROM `$table` WHERE `$legacyColumn` = ?", [$legacyId]);
    if ($existing !== null) {
        if (!$refresh) {
            count_up($table, 'ya importadas');
        } elseif ($data) {
            $set = implode(', ', array_map(fn ($c) => "`$c` = ?", array_keys($data)));
            $stmt = db_run("UPDATE `$table` SET $set WHERE id = ?", [...array_values($data), $existing['id']]);
            count_up($table, $stmt->affected_rows > 0 ? 'actualizadas' : 'sin cambios');
        }
        return (int) $existing['id'];
    }
    $row = $data + $insertOnly + [$legacyColumn => $legacyId];
    $columns = implode(', ', array_map(fn ($c) => "`$c`", array_keys($row)));
    $marks = implode(', ', array_fill(0, count($row), '?'));
    db_run("INSERT INTO `$table` ($columns) VALUES ($marks)", array_values($row));
    count_up($table, 'creadas');
    return (int) db()->insert_id;
}

/** Devuelve $value, o una variante con sufijo si ya lo usa otra fila (para claves únicas). */
function unique_value(string $table, string $column, string $value, int $max, string $suffix, array $scope = [], ?int $exceptId = null): string
{
    $where = "`$column` = ?";
    $params = [$value];
    foreach ($scope as $col => $val) {
        $where .= " AND `$col` = ?";
        $params[] = $val;
    }
    if ($exceptId !== null) {
        $where .= ' AND id <> ?';
        $params[] = $exceptId;
    }
    if (db_one("SELECT 1 AS x FROM `$table` WHERE $where", $params) === null) {
        return $value;
    }
    return mb_substr($value, 0, $max - mb_strlen($suffix)) . $suffix;
}

function legacy_status(string $status): string
{
    return $status === 'Active' ? 'active' : 'inactive';
}

function organization_kind(string $name): string
{
    $n = mb_strtoupper($name);
    return match (true) {
        str_starts_with($n, 'RECTORADO') => 'rectorado',
        str_starts_with($n, 'VICERRECTORADO'), str_starts_with($n, 'VIRRECTORADO') => 'vicerrectorado',
        str_starts_with($n, 'DECANATO') => 'decanato',
        str_starts_with($n, 'DIRECCION'), str_starts_with($n, 'DIRECCIÓN') => 'direccion',
        str_starts_with($n, 'COORDINACION'), str_starts_with($n, 'COORDINACIÓN') => 'coordinacion',
        default => 'otra',
    };
}

function existing_id(string $table, int $id, string $column = 'id'): ?int
{
    $row = db_one("SELECT id FROM `$table` WHERE `$column` = ?", [$id]);
    return $row === null ? null : (int) $row['id'];
}

/** Persona a partir de una fila heredada (responsibles o student). */
function import_person(array $r, string $legacyColumn, int $legacyId, string $first, string $middle, string $comment): ?int
{
    global $warnings;
    $type = rtrim((string) $r['Document_Type'], '-');
    $number = strtoupper(preg_replace('/[^0-9A-Za-z]/', '', (string) $r['Identification_Document']));
    if (!preg_match('/^[0-9A-Z]{4,20}$/', $number) || !in_array($type, ['V', 'E', 'P', 'J', 'G'], true)) {
        $warnings[] = "$legacyColumn=$legacyId: documento «{$r['Document_Type']}{$r['Identification_Document']}» no válido; no se importó.";
        return null;
    }

    $data = [
        'first_name' => $r[$first],
        'middle_name' => ($r[$middle] ?? '') !== '' ? $r[$middle] : null,
        'last_name' => $r['First_LastName'],
        'second_last_name' => ($r['Second_LastName'] ?? '') !== '' ? $r['Second_LastName'] : null,
        'birth_date' => $r['Date_Birth'] ?: null,
        'gender' => ['Female' => 'F', 'Male' => 'M', 'Other' => 'O'][$r['Gender']] ?? null,
        'email' => $r['Email'] !== '' ? mb_strtolower($r['Email']) : null,
        'phone' => $r['Phone_Number'] ?: null,
        'notes' => ($r[$comment] ?? '') !== '' ? $r[$comment] : null,
    ];

    // Misma persona registrada desde otra tabla o fila: se reutiliza la ficha.
    $byLegacy = db_one("SELECT id FROM persons WHERE `$legacyColumn` = ?", [$legacyId]);
    $byDocument = db_one('SELECT id, ' . $legacyColumn . ' AS legacy FROM persons WHERE document_type = ? AND document_number = ?', [$type, $number]);
    if ($byLegacy === null && $byDocument !== null) {
        if ($byDocument['legacy'] === null) {
            db_run("UPDATE persons SET `$legacyColumn` = ? WHERE id = ?", [$legacyId, $byDocument['id']]);
        } else {
            $warnings[] = "$legacyColumn=$legacyId: mismo documento que la persona {$byDocument['id']}; se unificaron.";
        }
        count_up('persons', 'unificadas');
        return (int) $byDocument['id'];
    }

    return upsert_legacy('persons', $legacyColumn, $legacyId, $data, [
        'document_type' => $type,
        'document_number' => $number,
        'created_at' => $r['Date'] . ' 00:00:00',
    ]);
}

$db = db();
$db->begin_transaction();

try {
    // 1. Institución
    $institution = db_one("SELECT id FROM institutions WHERE short_name = 'UCLA'");
    if ($institution === null) {
        db_run("INSERT INTO institutions (short_name, name, website) VALUES ('UCLA', 'Universidad Centroccidental Lisandro Alvarado', 'https://www.ucla.edu.ve')");
        $institutionId = (int) $db->insert_id;
        count_up('institutions', 'creadas');
    } else {
        $institutionId = (int) $institution['id'];
    }

    // 2. Organizaciones (attached_units)
    $orgByUnit = [];
    foreach (db_all('SELECT * FROM attached_units ORDER BY Id_Units') as $u) {
        $current = existing_id('organizations', (int) $u['Id_Units'], 'legacy_unit_id');
        $code = unique_value('organizations', 'code', $u['Diminutive_Unit'], 10, '-' . $u['Id_Units'], ['institution_id' => $institutionId], $current);
        $orgByUnit[$u['Id_Units']] = upsert_legacy('organizations', 'legacy_unit_id', (int) $u['Id_Units'], [
            'code' => $code,
            'name' => $u['Attached_Unit'],
            'kind' => organization_kind($u['Attached_Unit']),
            'status' => legacy_status($u['Status']),
        ], ['institution_id' => $institutionId, 'created_at' => $u['Date'] . ' 00:00:00']);
    }

    // 3. Tipos de programa (study_types)
    $typeByStudyType = [];
    foreach (db_all('SELECT * FROM study_types ORDER BY Id_Study_Types') as $t) {
        $current = existing_id('program_types', (int) $t['Id_Study_Types'], 'legacy_study_type_id');
        $code = unique_value('program_types', 'code', $t['Diminutive_Study'], 10, '-' . $t['Id_Study_Types'], ['institution_id' => $institutionId], $current);
        $typeByStudyType[$t['Id_Study_Types']] = upsert_legacy('program_types', 'legacy_study_type_id', (int) $t['Id_Study_Types'], [
            'code' => $code,
            'name' => $t['Study_Type'],
            'status' => legacy_status($t['Status']),
        ], ['institution_id' => $institutionId, 'created_at' => $t['Date'] . ' 00:00:00']);
    }

    // 4. Aliados (associates)
    $partnerByAssociate = [];
    foreach (db_all('SELECT * FROM associates ORDER BY Id_Associate') as $a) {
        $current = existing_id('partners', (int) $a['Id_Associate'], 'legacy_associate_id');
        $name = unique_value('partners', 'name', $a['Associate_Name'], 150, ' (' . $a['Id_Associate'] . ')', ['institution_id' => $institutionId], $current);
        $partnerByAssociate[$a['Id_Associate']] = upsert_legacy('partners', 'legacy_associate_id', (int) $a['Id_Associate'], [
            'name' => $name,
            'notes' => $a['Associate_Comment'] !== '' ? $a['Associate_Comment'] : null,
            'status' => legacy_status($a['Status']),
        ], ['institution_id' => $institutionId, 'created_at' => $a['Date'] . ' 00:00:00']);
    }

    // 5. Personas (responsibles y student)
    $personByResponsible = [];
    foreach (db_all('SELECT * FROM responsibles ORDER BY Id_Responsible') as $r) {
        $personByResponsible[$r['Id_Responsible']] = import_person($r, 'legacy_responsible_id', (int) $r['Id_Responsible'], 'Firts_Name', 'Second_Name', 'Comment_Responsible');
    }
    $personByStudent = [];
    foreach (db_all('SELECT * FROM student ORDER BY Id_Student') as $s) {
        $personByStudent[$s['Id_Student']] = import_person($s, 'legacy_student_id', (int) $s['Id_Student'], 'First_Name', 'Second_Name', 'Comment');
    }

    // 6. Representantes de aliados (responsible_associates)
    $contactByRa = [];
    $partnerByRa = [];
    foreach (db_all('SELECT * FROM responsible_associates ORDER BY Id_RA') as $ra) {
        $partner = $partnerByAssociate[$ra['Id_Associate']] ?? null;
        $person = $personByResponsible[$ra['Id_Responsible']] ?? null;
        if ($partner === null || $person === null) {
            $warnings[] = "responsible_associates={$ra['Id_RA']}: falta el aliado o la persona; no se importó.";
            continue;
        }
        $duplicate = db_one('SELECT id, legacy_ra_id FROM partner_contacts WHERE partner_id = ? AND person_id = ?', [$partner, $person]);
        if ($duplicate !== null && (int) $duplicate['legacy_ra_id'] !== (int) $ra['Id_RA']) {
            $contactByRa[$ra['Id_RA']] = (int) $duplicate['id'];
            $partnerByRa[$ra['Id_RA']] = $partner;
            count_up('partner_contacts', 'unificadas');
            continue;
        }
        $contactByRa[$ra['Id_RA']] = upsert_legacy('partner_contacts', 'legacy_ra_id', (int) $ra['Id_RA'], [
            'status' => legacy_status($ra['Status']),
        ], ['partner_id' => $partner, 'person_id' => $person, 'created_at' => $ra['Date'] . ' 00:00:00']);
        $partnerByRa[$ra['Id_RA']] = $partner;
    }

    // 7. Academias = organizaciones aliadas acreditadas (su número es su código único),
    //    y unidades de recursos
    $academyById = [];
    foreach (db_all('SELECT * FROM academy ORDER BY Id_Academy') as $a) {
        $current = existing_id('partners', (int) $a['Id_Academy'], 'legacy_academy_id');
        $rawCode = strtoupper(preg_replace('/[^0-9A-Za-z-]/', '', (string) $a['Academy_Number']));
        if ($rawCode === '' || !preg_match('/^[0-9A-Z]/', $rawCode)) {
            $rawCode = 'A' . $a['Id_Academy'];
            $warnings[] = "academy={$a['Id_Academy']}: número «{$a['Academy_Number']}» no sirve como código; se usó {$rawCode}.";
        }
        $code = unique_value('partners', 'code', mb_substr($rawCode, 0, 20), 20, '-' . $a['Id_Academy'], ['institution_id' => $institutionId], $current);
        $name = unique_value('partners', 'name', $a['Academy_Name'], 150, ' (' . $code . ')', ['institution_id' => $institutionId], $current);
        $academyById[$a['Id_Academy']] = upsert_legacy('partners', 'legacy_academy_id', (int) $a['Id_Academy'], [
            'code' => $code,
            'name' => $name,
            'status' => legacy_status($a['Status']),
        ], ['institution_id' => $institutionId, 'role' => 'aliada', 'kind' => 'academia', 'created_at' => $a['Date'] . ' 00:00:00']);
    }
    foreach (db_all('SELECT * FROM unit_resources ORDER BY Id_Resources') as $f) {
        $current = existing_id('funding_units', (int) $f['Id_Resources'], 'legacy_resource_id');
        $code = unique_value('funding_units', 'code', $f['Diminutive_Resource'], 10, '-' . $f['Id_Resources'], ['institution_id' => $institutionId], $current);
        upsert_legacy('funding_units', 'legacy_resource_id', (int) $f['Id_Resources'], [
            'code' => $code,
            'name' => $f['Resource_Name'],
            'status' => legacy_status($f['Status']),
        ], ['institution_id' => $institutionId, 'created_at' => $f['Date'] . ' 00:00:00']);
    }

    // 8. Programas y cohortes (studies). Cada fila de studies es una cohorte; los programas
    //    se agrupan por organización + tipo + nombre.
    $studies = db_all(
        'SELECT s.*, st.Diminutive_Study, au.Diminutive_Unit, a.Academy_Number
         FROM studies s
         JOIN study_types st ON st.Id_Study_Types = s.Id_Study_Types
         JOIN attached_units au ON au.Id_Units = s.Id_Units
         JOIN academy a ON a.Id_Academy = s.Id_Academy
         ORDER BY s.Id_Studies'
    );
    foreach ($studies as $s) {
        $org = $orgByUnit[$s['Id_Units']];
        $type = $typeByStudyType[$s['Id_Study_Types']];

        $program = db_one('SELECT id FROM programs WHERE organization_id = ? AND program_type_id = ? AND name = ?', [$org, $type, $s['Study_Name']]);
        if ($program === null) {
            db_run(
                'INSERT INTO programs (organization_id, program_type_id, name, total_hours, status, created_at) VALUES (?, ?, ?, ?, ?, ?)',
                [$org, $type, $s['Study_Name'], $s['Number_Hours'], 'active', $s['Date'] . ' 00:00:00']
            );
            $programId = (int) $db->insert_id;
            count_up('programs', 'creadas');
        } else {
            $programId = (int) $program['id'];
        }

        $data = [
            'program_id' => $programId,
            'cohort_number' => $s['Cohort'],
            'year' => $s['Year'],
            'hours' => $s['Number_Hours'],
            'endorsing_partner_id' => $academyById[$s['Id_Academy']] ?? null,
            'partner_id' => $partnerByRa[$s['Id_RA']] ?? null,
            'partner_contact_id' => $contactByRa[$s['Id_RA']] ?? null,
            'study_registration_number' => $s['Identification_Document'] !== '' ? $s['Identification_Document'] : null,
            'notes' => $s['Comment_Studies'] !== '' ? $s['Comment_Studies'] : null,
            'status' => $s['Status'] === 'Active' ? 'open' : 'cancelled',
        ];

        $clash = db_one(
            'SELECT id, legacy_study_id FROM cohorts WHERE program_id = ? AND year = ? AND cohort_number = ? AND NOT (legacy_study_id <=> ?)',
            [$programId, $s['Year'], $s['Cohort'], $s['Id_Studies']]
        );
        if ($clash !== null) {
            throw new RuntimeException(
                "studies={$s['Id_Studies']} repite programa, año y cohorte de studies={$clash['legacy_study_id']} "
                . "(«{$s['Study_Name']}», {$s['Year']}, cohorte {$s['Cohort']}). Corrija el dato de origen y vuelva a importar."
            );
        }

        // El código heredado se calcula solo al crear la cohorte y no se vuelve a tocar.
        $legacyCode = implode('-', [$s['Diminutive_Study'], $s['Diminutive_Unit'], $s['Cohort'], $s['Year'], $s['Academy_Number'], $s['Identification_Document']]);
        $code = unique_value('cohorts', 'code', $legacyCode, 80, '-L' . $s['Id_Studies']);

        upsert_legacy('cohorts', 'legacy_study_id', (int) $s['Id_Studies'], $data, [
            'code' => $code,
            'created_at' => $s['Date'] . ' 00:00:00',
        ]);
    }

    // 9. Inscripciones (student_studies)
    foreach (db_all('SELECT * FROM student_studies ORDER BY Id_Student_Studies') as $ss) {
        $person = $personByStudent[$ss['Id_Student']] ?? null;
        $cohort = existing_id('cohorts', (int) $ss['Id_Studies'], 'legacy_study_id');
        if ($person === null || $cohort === null) {
            $warnings[] = "student_studies={$ss['Id_Student_Studies']}: falta la persona o la cohorte; no se importó.";
            continue;
        }
        $notes = trim("Registro heredado: libro {$ss['Book']}, folio {$ss['Folio']}, renglón {$ss['Line']}. " . $ss['Comment_SS']);
        upsert_legacy('enrollments', 'legacy_student_studies_id', (int) $ss['Id_Student_Studies'], [
            'notes' => $notes,
        ], ['cohort_id' => $cohort, 'person_id' => $person, 'created_at' => $ss['Date'] . ' 00:00:00']);
    }

    // 10. Permisos: nivel 1 = administrador de toda la institución; nivel 2 = consulta.
    foreach (db_all("SELECT Id_User, Level FROM users WHERE Status = 'Active'") as $u) {
        if (db_one('SELECT 1 AS x FROM memberships WHERE user_id = ? AND organization_id IS NULL AND partner_id IS NULL', [$u['Id_User']]) === null) {
            db_run('INSERT INTO memberships (user_id, organization_id, role) VALUES (?, NULL, ?)', [$u['Id_User'], $u['Level'] === '1' ? 'admin' : 'viewer']);
            count_up('memberships', 'creadas');
        }
    }

    audit('import', 'legacy_data', null, null, ['dry_run' => $dryRun, 'report' => $report, 'warnings' => $warnings]);

    if ($dryRun) {
        $db->rollback();
    } else {
        $db->commit();
    }
} catch (Throwable $error) {
    $db->rollback();
    fwrite(STDERR, "Importación cancelada, no se guardó nada.\n" . $error->getMessage() . "\n");
    exit(1);
}

echo $dryRun ? "Simulación (no se guardó nada)\n" : "Importación completada\n";
ksort($report);
foreach ($report as $table => $counts) {
    $parts = [];
    foreach ($counts as $what => $n) {
        $parts[] = "$n $what";
    }
    printf("  %-18s %s\n", $table, implode(', ', $parts));
}
if ($warnings) {
    echo "Avisos:\n";
    foreach ($warnings as $w) {
        echo "  - $w\n";
    }
}
