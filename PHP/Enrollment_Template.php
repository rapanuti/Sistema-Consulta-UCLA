<?php
/** Plantilla CSV para cargar participantes (con BOM para que Excel respete los acentos). */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

require_login();

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="plantilla_participantes.csv"');
header('X-Content-Type-Options: nosniff');

echo "\xEF\xBB\xBF";
echo "tipo_documento;numero_documento;nombres;apellidos;correo;participacion;resultado\r\n";
echo "V;12345678;María José;Pérez Rodríguez;maria@example.com;Participante;Aprobado\r\n";
echo "E;81234567;John;Smith;;Ponente;Asistió\r\n";
