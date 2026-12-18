<?php
/** Validación y opciones compartidas por el registro y la edición de estudios. */

declare(strict_types=1);

/** Opciones de las listas desplegables del estudio: [campo => [id => texto]]. */
function study_options(): array
{
    return [
        'Id_Study_Types' => array_column(db_all("SELECT Id_Study_Types AS id, Study_Type AS name FROM study_types WHERE Status = 'Active' ORDER BY Study_Type"), 'name', 'id'),
        'Id_Units' => array_column(db_all("SELECT Id_Units AS id, Attached_Unit AS name FROM attached_units WHERE Status = 'Active' ORDER BY Attached_Unit"), 'name', 'id'),
        'Id_Academy' => array_column(db_all("SELECT Id_Academy AS id, CONCAT(Academy_Number, ' · ', Academy_Name) AS name FROM academy WHERE Status = 'Active' ORDER BY Academy_Name"), 'name', 'id'),
        'Id_RA' => array_column(db_all("SELECT Id_RA AS id, CONCAT(A_Name, ' — ', Full_Name) AS name FROM responsible_associate ORDER BY A_Name"), 'name', 'id'),
    ];
}

/**
 * Lee y valida un estudio desde $_POST.
 * @return array{0: array<string, string>, 1: array<int, string>}
 */
function study_input(): array
{
    $options = study_options();
    $errors = [];
    $v = [];

    $labels = [
        'Id_Study_Types' => 'Tipo de estudio',
        'Id_Units' => 'Unidad adscrita',
        'Id_Academy' => 'Academia',
        'Id_RA' => 'Responsable asociado',
    ];
    foreach ($labels as $name => $label) {
        $v[$name] = input($name);
        if (!ctype_digit($v[$name]) || !array_key_exists((int) $v[$name], $options[$name])) {
            $errors[] = "Seleccione «{$label}».";
        }
    }

    $v['Study_Name'] = mb_strtoupper(input('Study_Name'), 'UTF-8');
    if ($v['Study_Name'] === '' || mb_strlen($v['Study_Name']) > 60) {
        $errors[] = '«Nombre del estudio» es obligatorio (máximo 60 caracteres).';
    }

    $v['Cohort'] = input('Cohort');
    if (!ctype_digit($v['Cohort']) || (int) $v['Cohort'] < 1 || (int) $v['Cohort'] > 9999) {
        $errors[] = '«Cohorte» debe ser un número entero positivo.';
    }

    $v['Year'] = input('Year');
    $maxYear = (int) date('Y') + 1;
    if (!preg_match('/^\d{4}$/', $v['Year']) || (int) $v['Year'] < 1962 || (int) $v['Year'] > $maxYear) {
        $errors[] = "«Año» debe estar entre 1962 y {$maxYear}.";
    }

    $v['Identification_Document'] = mb_strtoupper(input('Identification_Document'), 'UTF-8');
    if (!preg_match('/^[0-9A-Z\-]{1,10}$/', $v['Identification_Document'])) {
        $errors[] = '«Número de identificación» admite letras, números y guiones (máximo 10).';
    }

    $v['Number_Hours'] = input('Number_Hours');
    if (!ctype_digit($v['Number_Hours']) || (int) $v['Number_Hours'] < 1 || (int) $v['Number_Hours'] > 10000) {
        $errors[] = '«Número de horas» debe ser un número entero positivo.';
    }

    $v['Comment_Studies'] = mb_strtoupper(input('Comment_Studies'), 'UTF-8');
    if (mb_strlen($v['Comment_Studies']) > 1000) {
        $errors[] = '«Observación» admite como máximo 1000 caracteres.';
    }

    return [$v, $errors];
}

/** Dibuja una lista desplegable de estudio. */
function render_study_select(string $name, string $label, array $options, string $idPrefix): string
{
    $id = e($idPrefix . '_' . $name);
    $html = '<label class="form-label" for="' . $id . '">' . e($label) . '</label>';
    $html .= '<select class="form-select" id="' . $id . '" name="' . e($name) . '" required>';
    $html .= '<option value="">Seleccione…</option>';
    foreach ($options as $value => $text) {
        $html .= '<option value="' . e($value) . '">' . e($text) . '</option>';
    }
    return $html . '</select>';
}
