<?php
/**
 * Firmantes: banco académico (autoridades de la UCLA) y banco de cada aliada.
 * Un firmante es una persona (tabla persons, única por documento) con un cargo.
 */

declare(strict_types=1);

const SIGNER_SOURCES = ['academic' => 'Académica (UCLA)', 'partner' => 'Aliada'];
const PERSON_DOCUMENT_TYPES = ['V' => 'V', 'E' => 'E', 'P' => 'P'];

function signer_rows(): array
{
    return db_all(
        "SELECT s.id, s.source, s.organization_id, s.partner_id, s.position_title, s.valid_from, s.valid_until,
                s.signature_path, s.status, p.document_type, p.document_number, p.first_name, p.last_name,
                o.name AS organization_name, pa.name AS partner_name, pa.code AS partner_code
         FROM signers s
         JOIN persons p ON p.id = s.person_id
         LEFT JOIN organizations o ON o.id = s.organization_id
         LEFT JOIN partners pa ON pa.id = s.partner_id
         WHERE s.status = 'active'
         ORDER BY s.source, pa.name, o.name, p.last_name"
    );
}

/** ¿La firma está vigente hoy? */
function signer_is_current(array $s): bool
{
    $today = date('Y-m-d');
    return ($s['valid_from'] === null || $s['valid_from'] <= $today) && ($s['valid_until'] === null || $s['valid_until'] >= $today);
}

function valid_date_or_null(string $value, string $label, array &$errors): ?string
{
    if ($value === '') {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if ($date === false || $date->format('Y-m-d') !== $value) {
        $errors[] = "La fecha «{$label}» no es válida.";
        return null;
    }
    return $value;
}

/**
 * Valida el formulario. En la edición no cambian la persona ni el banco.
 * @return array{0: array<string, mixed>, 1: array<string, string>, 2: list<string>} [firmante, persona, errores]
 */
function signer_input(bool $creating): array
{
    $errors = [];
    $v = [
        'position_title' => mb_strtoupper(input('position_title')),
    ];
    $v['valid_from'] = valid_date_or_null(input('valid_from'), 'vigente desde', $errors);
    $v['valid_until'] = valid_date_or_null(input('valid_until'), 'vigente hasta', $errors);
    if ($v['valid_from'] !== null && $v['valid_until'] !== null && $v['valid_until'] < $v['valid_from']) {
        $errors[] = 'La vigencia termina antes de empezar.';
    }
    if ($v['position_title'] === '' || mb_strlen($v['position_title']) > 150) {
        $errors[] = 'El cargo es obligatorio (hasta 150 caracteres), tal como saldrá en el diploma.';
    }

    $person = [];
    if ($creating) {
        $v['source'] = input('source');
        $v['organization_id'] = null;
        $v['partner_id'] = null;
        if ($v['source'] === 'academic') {
            $org = input('organization_id');
            if ($org !== '') {
                if (!ctype_digit($org) || db_one("SELECT 1 AS x FROM organizations WHERE id = ? AND status = 'active'", [$org]) === null) {
                    $errors[] = 'Seleccione una organización válida.';
                }
                $v['organization_id'] = (int) $org;
            }
        } elseif ($v['source'] === 'partner') {
            $partner = input('partner_id');
            if (!ctype_digit($partner) || db_one("SELECT 1 AS x FROM partners WHERE id = ? AND status = 'active' AND role = 'aliada'", [$partner]) === null) {
                $errors[] = 'Seleccione la aliada.';
            }
            $v['partner_id'] = (int) $partner;
        } else {
            $errors[] = 'Indique si la firma es académica o de una aliada.';
        }

        $person = [
            'document_type' => input('document_type'),
            'document_number' => strtoupper(preg_replace('/[^0-9A-Za-z]/', '', input('document_number'))),
            'first_name' => mb_strtoupper(input('first_name')),
            'last_name' => mb_strtoupper(input('last_name')),
        ];
        if (!isset(PERSON_DOCUMENT_TYPES[$person['document_type']]) || !preg_match('/^[0-9A-Z]{4,20}$/', $person['document_number'])) {
            $errors[] = 'El documento de identidad no es válido.';
        }
        if ($person['first_name'] === '' || $person['last_name'] === '' || mb_strlen($person['first_name']) > 100 || mb_strlen($person['last_name']) > 100) {
            $errors[] = 'Nombre y apellido son obligatorios.';
        }
    }
    return [$v, $person, $errors];
}

/** Busca la persona por documento o la crea. Devuelve [id, aviso o null]. */
function find_or_create_person(array $person): array
{
    $found = db_one(
        'SELECT id, first_name, last_name FROM persons WHERE document_type = ? AND document_number = ?',
        [$person['document_type'], $person['document_number']]
    );
    if ($found !== null) {
        $same = $found['first_name'] === $person['first_name'] && $found['last_name'] === $person['last_name'];
        return [(int) $found['id'], $same ? null : 'El documento ya estaba registrado como ' . $found['first_name'] . ' ' . $found['last_name'] . '; se usó esa ficha.'];
    }
    db_run(
        'INSERT INTO persons (document_type, document_number, first_name, last_name, created_by) VALUES (?, ?, ?, ?, ?)',
        [...array_values($person), $_SESSION['Id_User'] ?? null]
    );
    $id = (int) db()->insert_id;
    audit('create', 'persons', $id, null, $person);
    return [$id, null];
}
