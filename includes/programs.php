<?php
/**
 * Programas (lo que se ofrece) y cohortes (cada vez que se dicta).
 * El código de una cohorte se genera al crearla y no cambia nunca: va impreso en los diplomas.
 */

declare(strict_types=1);

const COHORT_STATUSES = ['planned' => 'Planificada', 'open' => 'Abierta', 'closed' => 'Cerrada', 'cancelled' => 'Cancelada'];
const COHORT_MODALITIES = ['presencial' => 'Presencial', 'virtual' => 'Virtual', 'mixta' => 'Mixta'];

function program_rows(): array
{
    [$where, $params] = organization_filter('p.organization_id');
    return db_all(
        "SELECT p.id, p.organization_id, p.program_type_id, p.code, p.name, p.total_hours, p.description, p.competencies,
                o.name AS organization_name, o.code AS organization_code, t.name AS type_name, t.code AS type_code,
                (SELECT COUNT(*) FROM cohorts c WHERE c.program_id = p.id) AS cohorts
         FROM programs p
         JOIN organizations o ON o.id = p.organization_id
         JOIN program_types t ON t.id = p.program_type_id
         WHERE p.status = 'active' AND $where
         ORDER BY o.name, t.name, p.name",
        $params
    );
}

/** Programa visible para el usuario, con su organización y tipo. */
function find_program(string $id): ?array
{
    if (!ctype_digit($id)) {
        return null;
    }
    [$where, $params] = organization_filter('p.organization_id');
    return db_one(
        "SELECT p.*, o.name AS organization_name, o.code AS organization_code, t.name AS type_name, t.code AS type_code
         FROM programs p
         JOIN organizations o ON o.id = p.organization_id
         JOIN program_types t ON t.id = p.program_type_id
         WHERE p.id = ? AND p.status = 'active' AND $where",
        [$id, ...$params]
    );
}

function int_in_range(string $value, int $min, int $max): ?int
{
    return preg_match('/^\d{1,6}$/', $value) && (int) $value >= $min && (int) $value <= $max ? (int) $value : null;
}

/** @return array{0: array<string, mixed>, 1: list<string>} */
function program_input(): array
{
    $errors = [];
    $v = [
        'organization_id' => input('organization_id'),
        'program_type_id' => input('program_type_id'),
        'code' => strtoupper(input('code')),
        'name' => mb_strtoupper(input('name')),
        'total_hours' => input('total_hours'),
        'description' => input('description'),
        'competencies' => input('competencies'),
    ];
    if (!ctype_digit($v['organization_id']) || db_one("SELECT 1 AS x FROM organizations WHERE id = ? AND status = 'active'", [$v['organization_id']]) === null) {
        $errors[] = 'Seleccione la organización.';
    } elseif (!can_write_organization((int) $v['organization_id'])) {
        $errors[] = 'No tiene permiso para registrar programas en esa organización.';
    }
    if (!ctype_digit($v['program_type_id']) || db_one("SELECT 1 AS x FROM program_types WHERE id = ? AND status = 'active'", [$v['program_type_id']]) === null) {
        $errors[] = 'Seleccione el tipo de programa.';
    }
    if (!preg_match('/^[0-9A-Z]{2,12}$/', $v['code'])) {
        $errors[] = 'La sigla es obligatoria: de 2 a 12 letras o números, sin espacios (va en el código de las cohortes).';
    }
    if ($v['name'] === '' || mb_strlen($v['name']) > 200) {
        $errors[] = 'El nombre es obligatorio (hasta 200 caracteres), tal como saldrá en el diploma.';
    }
    if ($v['total_hours'] === '') {
        $v['total_hours'] = null;
    } elseif (($v['total_hours'] = int_in_range($v['total_hours'], 1, 10000)) === null) {
        $errors[] = 'Las horas deben ser un número entre 1 y 10000.';
    }
    foreach (['description' => 'La descripción', 'competencies' => 'Las competencias'] as $field => $label) {
        if (mb_strlen($v[$field]) > 4000) {
            $errors[] = "$label admiten hasta 4000 caracteres.";
        }
        $v[$field] = $v[$field] === '' ? null : $v[$field];
    }
    $v['organization_id'] = (int) $v['organization_id'];
    $v['program_type_id'] = (int) $v['program_type_id'];
    return [$v, $errors];
}

function cohort_rows(int $programId): array
{
    return db_all(
        "SELECT c.*, ep.name AS endorser_name, ep.code AS endorser_code, cp.name AS coorganizer_name,
                fu.name AS funding_name,
                (SELECT COUNT(*) FROM enrollments e WHERE e.cohort_id = c.id) AS enrollments
         FROM cohorts c
         LEFT JOIN partners ep ON ep.id = c.endorsing_partner_id
         LEFT JOIN partners cp ON cp.id = c.partner_id
         LEFT JOIN funding_units fu ON fu.id = c.funding_unit_id
         WHERE c.program_id = ?
         ORDER BY c.year DESC, c.cohort_number DESC",
        [$programId]
    );
}

function optional_fk(string $value, string $sql, string $message, array &$errors): ?int
{
    if ($value === '') {
        return null;
    }
    if (!ctype_digit($value) || db_one($sql, [$value]) === null) {
        $errors[] = $message;
        return null;
    }
    return (int) $value;
}

/** @return array{0: array<string, mixed>, 1: list<string>} */
function cohort_input(bool $creating): array
{
    $errors = [];
    $v = [];
    $v['cohort_number'] = int_in_range(input('cohort_number'), 1, 9999);
    $v['year'] = int_in_range(input('year'), 1962, (int) date('Y') + 2);
    $v['hours'] = int_in_range(input('hours'), 1, 10000);
    if ($v['cohort_number'] === null) {
        $errors[] = 'El número de cohorte debe estar entre 1 y 9999.';
    }
    if ($v['year'] === null) {
        $errors[] = 'El año debe estar entre 1962 y ' . ((int) date('Y') + 2) . '.';
    }
    if ($v['hours'] === null) {
        $errors[] = 'Las horas deben ser un número entre 1 y 10000.';
    }
    $v['period_label'] = input('period_label') ?: null;
    if ($v['period_label'] !== null && mb_strlen($v['period_label']) > 20) {
        $errors[] = 'El período admite hasta 20 caracteres.';
    }
    $v['study_registration_number'] = mb_strtoupper(trim(preg_replace('/\s+/', ' ', input('study_registration_number')))) ?: null;
    if ($v['study_registration_number'] !== null && !preg_match('#^[0-9A-ZÑ][0-9A-ZÑ ./-]{0,29}$#u', $v['study_registration_number'])) {
        $errors[] = 'El N.º de registro del estudio admite hasta 30 letras, números, espacios, puntos, guiones y barras.';
    }
    $v['starts_on'] = valid_date_or_null(input('starts_on'), 'inicio', $errors);
    $v['ends_on'] = valid_date_or_null(input('ends_on'), 'fin', $errors);
    if ($v['starts_on'] !== null && $v['ends_on'] !== null && $v['ends_on'] < $v['starts_on']) {
        $errors[] = 'La cohorte termina antes de empezar.';
    }
    $v['modality'] = input('modality') ?: null;
    if ($v['modality'] !== null && !isset(COHORT_MODALITIES[$v['modality']])) {
        $errors[] = 'Seleccione una modalidad válida.';
    }
    $v['endorsing_partner_id'] = optional_fk(input('endorsing_partner_id'), "SELECT 1 AS x FROM partners WHERE id = ? AND status = 'active' AND role = 'aliada'", 'La aliada que avala no es válida.', $errors);
    $v['partner_id'] = optional_fk(input('partner_id'), "SELECT 1 AS x FROM partners WHERE id = ? AND status = 'active'", 'El coorganizador no es válido.', $errors);
    $v['funding_unit_id'] = optional_fk(input('funding_unit_id'), "SELECT 1 AS x FROM funding_units WHERE id = ? AND status = 'active'", 'La unidad de recursos no es válida.', $errors);
    if ($v['endorsing_partner_id'] !== null && $v['endorsing_partner_id'] === $v['partner_id']) {
        $errors[] = 'La misma organización no puede ser a la vez la aliada que avala y el coorganizador.';
    }
    $v['notes'] = input('notes') ?: null;
    if ($v['notes'] !== null && mb_strlen($v['notes']) > 2000) {
        $errors[] = 'Las notas admiten hasta 2000 caracteres.';
    }
    if (!$creating) {
        $v['status'] = input('status');
        if (!isset(COHORT_STATUSES[$v['status']])) {
            $errors[] = 'Seleccione el estado.';
        }
    }
    return [$v, $errors];
}

/** Código permanente: TIPO-ORG-SIGLA-COHORTE-AÑO[-ALIADA], único (con sufijo si choca). */
function new_cohort_code(array $program, int $number, int $year, ?int $endorsingPartnerId): string
{
    $parts = [$program['type_code'], $program['organization_code'], $program['code'], $number, $year];
    if ($endorsingPartnerId !== null) {
        $parts[] = db_one('SELECT code FROM partners WHERE id = ?', [$endorsingPartnerId])['code'];
    }
    $base = mb_strtoupper(mb_substr(implode('-', $parts), 0, 76));
    $code = $base;
    for ($n = 2; db_one('SELECT 1 AS x FROM cohorts WHERE code = ?', [$code]) !== null; $n++) {
        $code = $base . '-' . $n;
    }
    return $code;
}
