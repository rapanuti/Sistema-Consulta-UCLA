<?php
/**
 * Inscripciones: participación de una persona en una cohorte y su resultado.
 * La persona es única por documento (tabla persons): si ya existe, se reutiliza.
 */

declare(strict_types=1);

const PARTICIPATIONS = [
    'participant' => 'Participante',
    'speaker' => 'Ponente',
    'facilitator' => 'Facilitador',
    'organizer' => 'Organizador',
];

const OUTCOMES = [
    'pending' => 'Pendiente',
    'approved' => 'Aprobado',
    'attended' => 'Asistió',
    'not_approved' => 'No aprobado',
    'withdrawn' => 'Retirado',
];

/** Resultados que dan derecho a diploma. */
const CERTIFIABLE_OUTCOMES = ['approved', 'attended'];

const CSV_MAX_ROWS = 2000;
const CSV_MAX_BYTES = 1024 * 1024;

/** Cohorte visible para el usuario, con su programa y organización. */
function find_cohort(string $id): ?array
{
    if (!ctype_digit($id)) {
        return null;
    }
    [$where, $params] = organization_filter('p.organization_id');
    return db_one(
        "SELECT c.*, p.name AS program_name, p.organization_id, o.name AS organization_name, t.name AS type_name, t.certificate_title AS type_title,
                o.code AS organization_code, pa.name AS endorser_name, pa.endorsement_required
         FROM cohorts c
         LEFT JOIN partners pa ON pa.id = c.endorsing_partner_id
         JOIN programs p ON p.id = c.program_id
         JOIN organizations o ON o.id = p.organization_id
         JOIN program_types t ON t.id = p.program_type_id
         WHERE c.id = ? AND $where",
        [$id, ...$params]
    );
}

function enrollment_rows(int $cohortId): array
{
    return db_all(
        "SELECT e.*, p.document_type, p.document_number, p.first_name, p.last_name, p.email,
                (SELECT COUNT(*) FROM certificate_drafts d WHERE d.enrollment_id = e.id) AS has_draft
         FROM enrollments e
         JOIN persons p ON p.id = e.person_id
         WHERE e.cohort_id = ?
         ORDER BY p.last_name, p.first_name",
        [$cohortId]
    );
}

/** Normaliza un documento: «V-12.345.678» → ['V', '12345678']. Null si no es válido. */
function parse_document(string $type, string $number): ?array
{
    // Si el número ya trae la letra («V-123…»), manda la del número.
    $raw = strtoupper(preg_match('/^\s*[VEPvep]/', $number) ? trim($number) : trim($type . $number));
    if (preg_match('/^([VEP])[\s\-.]*([0-9A-Z.\-\s]+)$/', $raw, $m)) {
        $type = $m[1];
        $number = preg_replace('/[^0-9A-Z]/', '', $m[2]);
    } else {
        return null;
    }
    return preg_match('/^[0-9A-Z]{4,20}$/', $number) ? [$type, $number] : null;
}

/**
 * Valida un participante (formulario o fila de planilla).
 * @param array<string, string> $in claves: document_type, document_number, first_name, last_name, email, participation, outcome
 * @return array{0: array<string, mixed>, 1: list<string>}
 */
function participant_input(array $in): array
{
    $errors = [];
    $document = parse_document($in['document_type'] ?? '', $in['document_number'] ?? '');
    if ($document === null) {
        $errors[] = 'documento no válido';
    }
    $v = [
        'document_type' => $document[0] ?? '',
        'document_number' => $document[1] ?? '',
        'first_name' => mb_strtoupper(trim(preg_replace('/\s+/', ' ', $in['first_name'] ?? ''))),
        'last_name' => mb_strtoupper(trim(preg_replace('/\s+/', ' ', $in['last_name'] ?? ''))),
        'email' => mb_strtolower(trim($in['email'] ?? '')),
        'participation' => trim($in['participation'] ?? '') ?: 'participant',
        'outcome' => trim($in['outcome'] ?? '') ?: 'pending',
    ];
    if ($v['first_name'] === '' || mb_strlen($v['first_name']) > 100) {
        $errors[] = 'nombres obligatorios (hasta 100 caracteres)';
    }
    if ($v['last_name'] === '' || mb_strlen($v['last_name']) > 100) {
        $errors[] = 'apellidos obligatorios (hasta 100 caracteres)';
    }
    if ($v['email'] !== '' && (!filter_var($v['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($v['email']) > 150)) {
        $errors[] = 'correo no válido';
    }
    // En la planilla se aceptan los nombres en español.
    $v['participation'] = array_search(mb_strtolower($v['participation']), array_map('mb_strtolower', PARTICIPATIONS), true) ?: $v['participation'];
    $v['outcome'] = array_search(mb_strtolower($v['outcome']), array_map('mb_strtolower', OUTCOMES), true) ?: $v['outcome'];
    if (!isset(PARTICIPATIONS[$v['participation']])) {
        $errors[] = 'participación no válida';
    }
    if (!isset(OUTCOMES[$v['outcome']])) {
        $errors[] = 'resultado no válido';
    }
    $v['email'] = $v['email'] === '' ? null : $v['email'];
    return [$v, $errors];
}

/**
 * Inscribe a la persona (creándola si no existe). Devuelve 'created', 'existing' (ya inscrita)
 * o 'enrolled', y un aviso si el nombre registrado difiere.
 * @return array{0: string, 1: ?string}
 */
function enroll_participant(int $cohortId, array $v): array
{
    $notice = null;
    $person = db_one('SELECT id, first_name, last_name, email FROM persons WHERE document_type = ? AND document_number = ?', [$v['document_type'], $v['document_number']]);
    if ($person === null) {
        db_run(
            'INSERT INTO persons (document_type, document_number, first_name, last_name, email, created_by) VALUES (?, ?, ?, ?, ?, ?)',
            [$v['document_type'], $v['document_number'], $v['first_name'], $v['last_name'], $v['email'], $_SESSION['Id_User'] ?? null]
        );
        $personId = (int) db()->insert_id;
        audit('create', 'persons', $personId, null, array_intersect_key($v, array_flip(['document_type', 'document_number', 'first_name', 'last_name', 'email'])));
    } else {
        $personId = (int) $person['id'];
        if ($person['first_name'] !== $v['first_name'] || $person['last_name'] !== $v['last_name']) {
            $notice = "{$v['document_type']}-{$v['document_number']} ya estaba registrado como {$person['first_name']} {$person['last_name']}; se conservó ese nombre.";
        }
        if ($person['email'] === null && $v['email'] !== null) {
            db_run('UPDATE persons SET email = ?, updated_by = ? WHERE id = ?', [$v['email'], $_SESSION['Id_User'] ?? null, $personId]);
        }
    }

    $exists = db_one('SELECT id FROM enrollments WHERE cohort_id = ? AND person_id = ? AND participation = ?', [$cohortId, $personId, $v['participation']]);
    if ($exists !== null) {
        return ['existing', $notice];
    }
    db_run(
        'INSERT INTO enrollments (cohort_id, person_id, participation, outcome, created_by) VALUES (?, ?, ?, ?, ?)',
        [$cohortId, $personId, $v['participation'], $v['outcome'], $_SESSION['Id_User'] ?? null]
    );
    audit('create', 'enrollments', db()->insert_id, null, ['cohort_id' => $cohortId, 'person_id' => $personId, 'participation' => $v['participation'], 'outcome' => $v['outcome']]);
    return [$person === null ? 'created' : 'enrolled', $notice];
}

/**
 * Lee la planilla CSV subida. Acepta separador «,» o «;», UTF-8 (con o sin BOM) o Latin-1.
 * Columnas por nombre: tipo_documento, numero_documento (o documento), nombres, apellidos,
 * correo, participacion, resultado.
 * @return array{0: list<array{line: int, data: array<string, string>}>, 1: list<string>} [filas, errores]
 */
function read_participants_csv(string $path): array
{
    $content = (string) file_get_contents($path);
    if (str_starts_with($content, "\xEF\xBB\xBF")) {
        $content = substr($content, 3);
    }
    if (!mb_check_encoding($content, 'UTF-8')) {
        $content = mb_convert_encoding($content, 'UTF-8', 'ISO-8859-1');
    }
    $content = str_replace(["\r\n", "\r"], "\n", $content);
    $firstLine = strtok($content, "\n") ?: '';
    $separator = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

    $handle = fopen('php://memory', 'r+');
    fwrite($handle, $content);
    rewind($handle);

    $aliases = [
        'tipo_documento' => 'document_type', 'tipo' => 'document_type',
        'numero_documento' => 'document_number', 'documento' => 'document_number', 'cedula' => 'document_number',
        'nombres' => 'first_name', 'nombre' => 'first_name',
        'apellidos' => 'last_name', 'apellido' => 'last_name',
        'correo' => 'email', 'email' => 'email',
        'participacion' => 'participation', 'resultado' => 'outcome',
    ];
    $header = fgetcsv($handle, 0, $separator, '"', '');
    if (!$header) {
        return [[], ['La planilla está vacía.']];
    }
    $columns = [];
    foreach ($header as $i => $name) {
        $key = strtolower(strtr(trim((string) $name), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', ' ' => '_', 'º' => '', '°' => '']));
        $key = str_replace(['n_documento', 'nro_documento', 'numero_de_documento'], 'numero_documento', $key);
        if (isset($aliases[$key])) {
            $columns[$i] = $aliases[$key];
        }
    }
    $missing = array_diff(['document_number', 'first_name', 'last_name'], $columns);
    if ($missing) {
        return [[], ['Faltan columnas en el encabezado: se necesitan al menos numero_documento, nombres y apellidos. Descargue la plantilla.']];
    }

    $rows = [];
    $line = 1;
    while (($fields = fgetcsv($handle, 0, $separator, '"', '')) !== false) {
        $line++;
        if (count(array_filter($fields, fn ($f) => trim((string) $f) !== '')) === 0) {
            continue;
        }
        $data = [];
        foreach ($columns as $i => $key) {
            $data[$key] = trim((string) ($fields[$i] ?? ''));
        }
        $data['document_type'] ??= '';
        if ($data['document_type'] === '' && !preg_match('/^[VEPvep]/', $data['document_number'])) {
            $data['document_type'] = 'V';
        }
        $rows[] = ['line' => $line, 'data' => $data];
        if (count($rows) > CSV_MAX_ROWS) {
            return [[], ['La planilla supera ' . CSV_MAX_ROWS . ' participantes: divídala en varias.']];
        }
    }
    fclose($handle);
    return [$rows, $rows ? [] : ['La planilla no tiene participantes.']];
}
