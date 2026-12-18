<?php
/** Estudiantes: las personas registradas, sus inscripciones y sus diplomas, vistas por persona. */

declare(strict_types=1);

require_once __DIR__ . '/enrollments.php';

const DOCUMENT_TYPES = ['V' => 'V · Venezolano', 'E' => 'E · Extranjero', 'P' => 'P · Pasaporte'];
const GENDERS = ['F' => 'Femenino', 'M' => 'Masculino', 'O' => 'Otro'];
const STUDENTS_LIMIT = 100;

/**
 * Condición SQL para que el usuario vea a la persona como estudiante: alguien inscrito en una cohorte
 * (los firmantes también son personas, pero no estudiantes). La institución ve a todos; una
 * organización, a quienes se inscribieron en sus cohortes.
 * @return array{0: string, 1: list<int>}
 */
function person_visibility(string $personColumn = 'per.id'): array
{
    [$where, $params] = organization_filter('pr.organization_id');
    if ($where === '1 = 1') {
        return ["EXISTS (SELECT 1 FROM enrollments ev WHERE ev.person_id = $personColumn)", []];
    }
    return ["EXISTS (SELECT 1 FROM enrollments ev JOIN cohorts cv ON cv.id = ev.cohort_id JOIN programs pr ON pr.id = cv.program_id
                     WHERE ev.person_id = $personColumn AND $where)", $params];
}

function full_name(array $p): string
{
    return trim(preg_replace('/\s+/', ' ', implode(' ', [$p['first_name'], $p['middle_name'] ?? '', $p['last_name'], $p['second_last_name'] ?? ''])));
}

/**
 * Busca por documento (con o sin letra y puntos), correo o partes del nombre en cualquier orden.
 * Sin texto, las personas modificadas más recientemente.
 * @return list<array<string, mixed>>
 */
function student_search(string $q): array
{
    [$visible, $params] = person_visibility();
    [$orgWhere, $orgParams] = organization_filter('pr.organization_id');
    $where = [$visible];
    $q = trim(preg_replace('/\s+/', ' ', $q));
    if ($q !== '') {
        $digits = preg_replace('/[^0-9A-Z]/', '', strtoupper(preg_replace('/^\s*[VEPvep][\s\-.]*(?=\d)/', '', $q)));
        if (str_contains($q, '@')) {
            $where[] = 'per.email LIKE ?';
            $params[] = '%' . mb_strtolower($q) . '%';
        } elseif ($digits !== '' && preg_match('/^[VEPvep]?[\s\-.]*[0-9][0-9.\s]*$/', $q)) {
            $where[] = 'per.document_number LIKE ?';
            $params[] = $digits . '%';
        } else {
            foreach (array_slice(explode(' ', $q), 0, 6) as $word) {
                $where[] = "CONCAT_WS(' ', per.first_name, per.middle_name, per.last_name, per.second_last_name) LIKE ?";
                $params[] = '%' . mb_strtoupper(addcslashes($word, '%_\\')) . '%';
            }
        }
    }
    return db_all(
        'SELECT per.*,
                (SELECT COUNT(*) FROM enrollments e JOIN cohorts c ON c.id = e.cohort_id JOIN programs pr ON pr.id = c.program_id
                 WHERE e.person_id = per.id AND ' . $orgWhere . ') AS enrollments,
                (SELECT COUNT(*) FROM certificates ce JOIN enrollments e ON e.id = ce.enrollment_id JOIN cohorts c ON c.id = e.cohort_id
                 JOIN programs pr ON pr.id = c.program_id
                 WHERE e.person_id = per.id AND ce.status = \'issued\' AND ' . $orgWhere . ') AS certificates
         FROM persons per
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY ' . ($q === '' ? 'per.updated_at DESC, per.id DESC' : 'per.last_name, per.first_name') . '
         LIMIT ' . (STUDENTS_LIMIT + 1),
        [...$orgParams, ...$orgParams, ...$params]
    );
}

/** Persona visible para el usuario, o null. */
function find_student(string $id): ?array
{
    if (!ctype_digit($id)) {
        return null;
    }
    [$visible, $params] = person_visibility();
    return db_one("SELECT per.* FROM persons per WHERE per.id = ? AND $visible", [$id, ...$params]);
}

/** Inscripciones de la persona en las organizaciones que el usuario ve. */
function student_enrollments(int $personId): array
{
    [$where, $params] = organization_filter('pr.organization_id');
    return db_all(
        "SELECT e.id, e.participation, e.outcome, e.grade, e.completed_on, c.id AS cohort_id, c.code AS cohort_code, c.cohort_number, c.year,
                c.status AS cohort_status, pr.name AS program_name, pr.organization_id, o.name AS organization_name, t.name AS type_name,
                (SELECT d.status FROM certificate_drafts d WHERE d.enrollment_id = e.id ORDER BY d.id DESC LIMIT 1) AS draft_status
         FROM enrollments e
         JOIN cohorts c ON c.id = e.cohort_id
         JOIN programs pr ON pr.id = c.program_id
         JOIN organizations o ON o.id = pr.organization_id
         JOIN program_types t ON t.id = pr.program_type_id
         WHERE e.person_id = ? AND $where
         ORDER BY c.year DESC, c.id DESC",
        [$personId, ...$params]
    );
}

/** Diplomas de la persona (vigentes y anulados) en las organizaciones que el usuario ve. */
function student_certificates(int $personId): array
{
    [$where, $params] = organization_filter('pr.organization_id');
    return db_all(
        "SELECT ce.id, ce.public_id, ce.verification_code, ce.registration_number, ce.status, ce.issued_on, ce.revocation_reason,
                ce.pdf_path, ce.snapshot, c.code AS cohort_code, pr.name AS program_name
         FROM certificates ce
         JOIN enrollments e ON e.id = ce.enrollment_id
         JOIN cohorts c ON c.id = e.cohort_id
         JOIN programs pr ON pr.id = c.program_id
         WHERE e.person_id = ? AND $where
         ORDER BY ce.issued_on DESC, ce.id DESC",
        [$personId, ...$params]
    );
}

/** ¿Puede el usuario corregir los datos de la persona? La institución, o quien escribe en una organización donde está inscrita. */
function can_edit_person(int $personId): bool
{
    if (is_institution_admin()) {
        return true;
    }
    foreach (db_all(
        'SELECT DISTINCT pr.organization_id FROM enrollments e JOIN cohorts c ON c.id = e.cohort_id JOIN programs pr ON pr.id = c.program_id WHERE e.person_id = ?',
        [$personId]
    ) as $r) {
        if (can_write_organization((int) $r['organization_id'])) {
            return true;
        }
    }
    return false;
}

/**
 * Datos corregidos de una persona. El documento solo lo cambia la institución.
 * @return array{0: array<string, mixed>, 1: list<string>}
 */
function person_input(array $before, bool $canChangeDocument): array
{
    $errors = [];
    $clean = fn (string $name): string => mb_strtoupper(trim(preg_replace('/\s+/', ' ', input($name))));
    $v = [
        'first_name' => $clean('first_name'),
        'middle_name' => $clean('middle_name') ?: null,
        'last_name' => $clean('last_name'),
        'second_last_name' => $clean('second_last_name') ?: null,
        'email' => mb_strtolower(trim(input('email'))) ?: null,
        'phone' => trim(preg_replace('/\s+/', ' ', input('phone'))) ?: null,
        'birth_date' => input('birth_date') ?: null,
        'gender' => input('gender') ?: null,
        'notes' => trim(input('notes')) ?: null,
    ];
    foreach (['first_name' => 'El primer nombre', 'last_name' => 'El primer apellido'] as $field => $label) {
        if ($v[$field] === '' || mb_strlen($v[$field]) > 60) {
            $errors[] = "$label es obligatorio (hasta 60 caracteres).";
        }
    }
    // Solo se revisan los nombres que cambian: los registrados antes se conservan como estén.
    foreach (['first_name', 'middle_name', 'last_name', 'second_last_name'] as $field) {
        if ($v[$field] !== null && $v[$field] !== '' && $v[$field] !== $before[$field] && !preg_match("/^[\\p{L}][\\p{L}\\p{M} '.\\-]{0,59}$/u", $v[$field])) {
            $errors[] = 'Los nombres y apellidos solo admiten letras, espacios, apóstrofos, puntos y guiones (hasta 60).';
            break;
        }
    }
    if ($v['email'] !== null && (!filter_var($v['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($v['email']) > 150)) {
        $errors[] = 'El correo no es válido.';
    }
    if ($v['phone'] !== null && !preg_match('/^\+?[0-9 ()\-]{7,20}$/', $v['phone'])) {
        $errors[] = 'El teléfono solo admite números, espacios, paréntesis y guiones (7 a 20).';
    }
    if ($v['birth_date'] !== null) {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $v['birth_date']);
        if ($date === false || $date->format('Y-m-d') !== $v['birth_date'] || $date > new DateTimeImmutable('today') || (int) $date->format('Y') < 1900) {
            $errors[] = 'La fecha de nacimiento no es válida.';
        }
    }
    if ($v['gender'] !== null && !isset(GENDERS[$v['gender']])) {
        $errors[] = 'Seleccione un género válido.';
    }
    if ($v['notes'] !== null && mb_strlen($v['notes']) > 2000) {
        $errors[] = 'Las notas admiten hasta 2000 caracteres.';
    }
    if ($canChangeDocument) {
        $document = parse_document(input('document_type'), input('document_number'));
        if ($document === null) {
            $errors[] = 'El documento no es válido.';
        } elseif ($document !== [$before['document_type'], $before['document_number']]) {
            $taken = db_one('SELECT id FROM persons WHERE document_type = ? AND document_number = ? AND id <> ?', [$document[0], $document[1], $before['id']]);
            if ($taken !== null) {
                $errors[] = 'Ya hay otra persona registrada con el documento ' . $document[0] . '-' . $document[1] . '.';
            }
            [$v['document_type'], $v['document_number']] = $document;
        }
    }
    return [$v, $errors];
}
