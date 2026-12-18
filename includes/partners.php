<?php
/**
 * Organizaciones aliadas y coorganizadores (tabla partners del modelo nuevo).
 */

declare(strict_types=1);

const PARTNER_ROLES = [
    'aliada' => 'Aliada acreditada (dicta y avala)',
    'coorganizador' => 'Coorganizador',
];

const PARTNER_KINDS = [
    'academia' => 'Academia',
    'fundacion' => 'Fundación',
    'asociacion' => 'Asociación',
    'empresa' => 'Empresa',
    'otra' => 'Otra',
];

const YES_NO = ['1' => 'Sí', '0' => 'No'];

/** Institución principal (UCLA). Null si aún no se corrió la importación. */
function main_institution_id(): ?int
{
    $row = db_one("SELECT id FROM institutions WHERE short_name = 'UCLA'");
    return $row === null ? null : (int) $row['id'];
}

/** Lista para la pantalla, con cuántas cohortes avala o coorganiza cada una. */
function partner_rows(int $institutionId): array
{
    return db_all(
        "SELECT p.id, p.code, p.role, p.name, p.kind, p.endorsement_required, p.accredited_on,
                p.accreditation_reference, p.notes, p.status, p.created_at,
                (SELECT COUNT(*) FROM cohorts c WHERE c.endorsing_partner_id = p.id OR c.partner_id = p.id) AS cohorts
         FROM partners p
         WHERE p.institution_id = ? AND p.status = 'active'
         ORDER BY p.role, p.name",
        [$institutionId]
    );
}

/**
 * Lee y valida el formulario.
 * @return array{0: array<string, mixed>, 1: list<string>}
 */
function partner_input(): array
{
    $errors = [];
    $v = [
        'role' => input('role'),
        'code' => strtoupper(input('code')),
        'name' => mb_strtoupper(input('name')),
        'kind' => input('kind'),
        'endorsement_required' => input('endorsement_required'),
        'accredited_on' => input('accredited_on'),
        'accreditation_reference' => input('accreditation_reference'),
        'notes' => input('notes'),
    ];

    if (!isset(PARTNER_ROLES[$v['role']])) {
        $errors[] = 'Indique si es aliada acreditada o coorganizador.';
    }
    if ($v['name'] === '' || mb_strlen($v['name']) > 150) {
        $errors[] = 'El nombre es obligatorio (hasta 150 caracteres).';
    }
    if (!isset(PARTNER_KINDS[$v['kind']])) {
        $errors[] = 'Seleccione el tipo de organización.';
    }

    if ($v['role'] === 'aliada') {
        if (!preg_match('/^[0-9A-Z][0-9A-Z-]{0,19}$/', $v['code'])) {
            $errors[] = 'El código de la aliada es obligatorio: letras, números y guiones, hasta 20 caracteres.';
        }
        if (!isset(YES_NO[$v['endorsement_required']])) {
            $errors[] = 'Indique si su aval es obligatorio para emitir.';
        }
    } else {
        // Un coorganizador no avala ni lleva código de acreditación.
        $v['code'] = null;
        $v['endorsement_required'] = '0';
        $v['accredited_on'] = '';
        $v['accreditation_reference'] = '';
    }

    if ($v['accredited_on'] !== '') {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $v['accredited_on']);
        if ($date === false || $date->format('Y-m-d') !== $v['accredited_on'] || $date > new DateTimeImmutable('today')) {
            $errors[] = 'La fecha de acreditación no es válida.';
        }
    }
    if (mb_strlen($v['accreditation_reference']) > 100) {
        $errors[] = 'La referencia de acreditación admite hasta 100 caracteres.';
    }
    if (mb_strlen($v['notes']) > 2000) {
        $errors[] = 'Las notas admiten hasta 2000 caracteres.';
    }

    $v['endorsement_required'] = (int) $v['endorsement_required'];
    foreach (['accredited_on', 'accreditation_reference', 'notes'] as $optional) {
        if ($v[$optional] === '') {
            $v[$optional] = null;
        }
    }
    return [$v, $errors];
}
