<?php
/**
 * Definición única de los datos académicos (catálogos).
 * Las páginas de registro y consulta y el procesador se generan a partir de aquí.
 *
 * Tipos de campo: text, email, date, select (opciones fijas), lookup (otra tabla).
 * 'upper' => true guarda el valor en mayúsculas (convención institucional para nombres).
 */

declare(strict_types=1);

const DOCUMENT_TYPES = [
    'V-' => 'V- Venezolano',
    'E-' => 'E- Extranjero',
    'P-' => 'P- Pasaporte',
    'J-' => 'J- Persona jurídica',
    'G-' => 'G- Entidad gubernamental',
];

const GENDERS = [
    'Female' => 'Femenino',
    'Male' => 'Masculino',
    'Other' => 'Otro',
];

function catalogs(): array
{
    return [
        'study_types' => [
            'label' => 'Tipos de estudio',
            'singular' => 'tipo de estudio',
            'table' => 'study_types',
            'pk' => 'Id_Study_Types',
            'fields' => [
                'Diminutive_Study' => ['label' => 'Siglas', 'type' => 'text', 'max' => 5, 'required' => true, 'upper' => true, 'list' => true],
                'Study_Type' => ['label' => 'Nombre', 'type' => 'text', 'max' => 60, 'required' => true, 'upper' => true, 'list' => true],
            ],
        ],
        'attached_units' => [
            'label' => 'Unidades adscritas',
            'singular' => 'unidad adscrita',
            'table' => 'attached_units',
            'pk' => 'Id_Units',
            'fields' => [
                'Diminutive_Unit' => ['label' => 'Siglas', 'type' => 'text', 'max' => 5, 'required' => true, 'upper' => true, 'list' => true],
                'Attached_Unit' => ['label' => 'Nombre', 'type' => 'text', 'max' => 150, 'required' => true, 'upper' => true, 'list' => true],
            ],
        ],
        'academy' => [
            'label' => 'Academias',
            'singular' => 'academia',
            'table' => 'academy',
            'pk' => 'Id_Academy',
            'fields' => [
                'Academy_Number' => ['label' => 'Número', 'type' => 'text', 'max' => 20, 'required' => true, 'upper' => true, 'list' => true],
                'Academy_Name' => ['label' => 'Nombre', 'type' => 'text', 'max' => 100, 'required' => true, 'upper' => true, 'list' => true],
            ],
        ],
        'unit_resources' => [
            'label' => 'Unidades generadoras de recursos',
            'singular' => 'unidad generadora de recursos',
            'table' => 'unit_resources',
            'pk' => 'Id_Resources',
            'fields' => [
                'Diminutive_Resource' => ['label' => 'Siglas', 'type' => 'text', 'max' => 5, 'required' => true, 'upper' => true, 'list' => true],
                'Resource_Name' => ['label' => 'Nombre', 'type' => 'text', 'max' => 60, 'required' => true, 'upper' => true, 'list' => true],
            ],
        ],
        'associates' => [
            'label' => 'Asociados',
            'singular' => 'asociado',
            'table' => 'associates',
            'pk' => 'Id_Associate',
            'fields' => [
                'Associate_Name' => ['label' => 'Nombre', 'type' => 'text', 'max' => 100, 'required' => true, 'upper' => true, 'list' => true],
                'Associate_Comment' => ['label' => 'Observación', 'type' => 'text', 'max' => 1000, 'required' => true, 'upper' => true, 'list' => true],
            ],
        ],
        'responsibles' => [
            'label' => 'Responsables',
            'singular' => 'responsable',
            'table' => 'responsibles',
            'pk' => 'Id_Responsible',
            'fields' => [
                'Document_Type' => ['label' => 'Tipo de documento', 'type' => 'select', 'options' => DOCUMENT_TYPES, 'required' => true],
                'Identification_Document' => ['label' => 'Documento de identidad', 'type' => 'text', 'max' => 10, 'required' => true, 'pattern' => '/^[0-9A-Za-z]{4,10}$/', 'pattern_msg' => 'solo letras y números (4 a 10)', 'list' => true],
                'Firts_Name' => ['label' => 'Primer nombre', 'type' => 'text', 'max' => 50, 'required' => true, 'upper' => true, 'list' => true],
                'Second_Name' => ['label' => 'Segundo nombre', 'type' => 'text', 'max' => 50, 'upper' => true],
                'First_LastName' => ['label' => 'Primer apellido', 'type' => 'text', 'max' => 50, 'required' => true, 'upper' => true, 'list' => true],
                'Second_LastName' => ['label' => 'Segundo apellido', 'type' => 'text', 'max' => 50, 'upper' => true],
                'Date_Birth' => ['label' => 'Fecha de nacimiento', 'type' => 'date', 'required' => true],
                'Gender' => ['label' => 'Género', 'type' => 'select', 'options' => GENDERS, 'required' => true],
                'Phone_Number' => ['label' => 'Teléfono', 'type' => 'text', 'max' => 13, 'required' => true, 'pattern' => '/^[0-9+\- ]{7,13}$/', 'pattern_msg' => 'solo números, espacios, + y -', 'list' => true],
                'Email' => ['label' => 'Correo electrónico', 'type' => 'email', 'max' => 100, 'required' => true],
                'Comment_Responsible' => ['label' => 'Observación', 'type' => 'text', 'max' => 1000, 'upper' => true],
            ],
        ],
        'responsible_associates' => [
            'label' => 'Responsables por asociado',
            'singular' => 'relación responsable–asociado',
            'table' => 'responsible_associates',
            'pk' => 'Id_RA',
            'fields' => [
                'Id_Associate' => ['label' => 'Asociado', 'type' => 'lookup', 'lookup' => 'associates', 'required' => true, 'list' => true],
                'Id_Responsible' => ['label' => 'Responsable', 'type' => 'lookup', 'lookup' => 'responsibles', 'required' => true, 'list' => true],
            ],
        ],
    ];
}

function catalog(string $key): ?array
{
    return catalogs()[$key] ?? null;
}

/** Opciones [id => texto] de una tabla usada como referencia. */
function lookup_options(string $catalogKey): array
{
    return match ($catalogKey) {
        'associates' => array_column(
            db_all("SELECT Id_Associate AS id, Associate_Name AS name FROM associates WHERE Status = 'Active' ORDER BY Associate_Name"),
            'name',
            'id'
        ),
        'responsibles' => array_column(
            db_all("SELECT Id_Responsible AS id,
                           CONCAT_WS(' ', Firts_Name, NULLIF(Second_Name, ''), First_LastName, NULLIF(Second_LastName, '')) AS name
                    FROM responsibles WHERE Status = 'Active' ORDER BY First_LastName, Firts_Name"),
            'name',
            'id'
        ),
        default => [],
    };
}

/**
 * Lee y valida los campos de un catálogo desde $_POST.
 * @return array{0: array<string, string|null>, 1: array<int, string>} [valores, errores]
 */
function catalog_input(array $catalog): array
{
    $values = [];
    $errors = [];

    foreach ($catalog['fields'] as $name => $field) {
        $value = input($name);
        $label = $field['label'];

        if ($value === '') {
            if (!empty($field['required'])) {
                $errors[] = "«{$label}» es obligatorio.";
            }
            $values[$name] = null;
            continue;
        }

        if (!empty($field['upper'])) {
            $value = mb_strtoupper($value, 'UTF-8');
        }

        switch ($field['type']) {
            case 'email':
                $value = mb_strtolower($value, 'UTF-8');
                if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = "«{$label}» no es un correo válido.";
                }
                break;
            case 'date':
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                if (!$date || $date->format('Y-m-d') !== $value || $date > new DateTimeImmutable('today')) {
                    $errors[] = "«{$label}» no es una fecha válida.";
                }
                break;
            case 'select':
                if (!array_key_exists($value, $field['options'])) {
                    $errors[] = "«{$label}» tiene un valor no permitido.";
                }
                break;
            case 'lookup':
                if (!ctype_digit($value) || !array_key_exists((int) $value, lookup_options($field['lookup']))) {
                    $errors[] = "«{$label}» no existe o está inactivo.";
                }
                break;
        }

        if (isset($field['max']) && mb_strlen($value, 'UTF-8') > $field['max']) {
            $errors[] = "«{$label}» admite como máximo {$field['max']} caracteres.";
        }
        if (isset($field['pattern']) && !preg_match($field['pattern'], $value)) {
            $errors[] = "«{$label}»: {$field['pattern_msg']}.";
        }

        $values[$name] = $value;
    }

    return [$values, $errors];
}

/** Filas activas de un catálogo, con texto legible para los campos de referencia. */
function catalog_rows(array $catalog): array
{
    $rows = db_all("SELECT * FROM `{$catalog['table']}` WHERE Status = 'Active' ORDER BY `{$catalog['pk']}` DESC");

    foreach ($catalog['fields'] as $name => $field) {
        if ($field['type'] === 'lookup') {
            $options = lookup_options($field['lookup']);
            foreach ($rows as &$row) {
                $row[$name . '__text'] = $options[(int) $row[$name]] ?? '(inactivo)';
            }
            unset($row);
        }
    }
    return $rows;
}

/** Texto que se muestra en la tabla para un campo. */
function catalog_display(array $field, string $name, array $row): string
{
    return match ($field['type']) {
        'lookup' => (string) ($row[$name . '__text'] ?? ''),
        'select' => (string) ($field['options'][$row[$name]] ?? $row[$name]),
        default => (string) ($row[$name] ?? ''),
    };
}

/** Dibuja un campo de formulario Bootstrap para un catálogo. */
function render_catalog_field(string $catalogKey, string $name, array $field, string $idPrefix): string
{
    $id = e($idPrefix . '_' . $name);
    $required = !empty($field['required']) ? ' required' : '';
    $label = '<label class="form-label" for="' . $id . '">' . e($field['label'])
        . (!empty($field['required']) ? '' : ' <span class="text-muted">(opcional)</span>') . '</label>';

    if ($field['type'] === 'select' || $field['type'] === 'lookup') {
        $options = $field['type'] === 'select' ? $field['options'] : lookup_options($field['lookup']);
        $html = '<select class="form-select" id="' . $id . '" name="' . e($name) . '"' . $required . '>';
        $html .= '<option value="">Seleccione…</option>';
        foreach ($options as $value => $text) {
            $html .= '<option value="' . e($value) . '">' . e($text) . '</option>';
        }
        return $label . $html . '</select>';
    }

    $type = match ($field['type']) {
        'email' => 'email',
        'date' => 'date',
        default => 'text',
    };
    $max = isset($field['max']) && $field['type'] !== 'date' ? ' maxlength="' . (int) $field['max'] . '"' : '';
    return $label . '<input class="form-control" type="' . $type . '" id="' . $id . '" name="' . e($name) . '"' . $max . $required . '>';
}
