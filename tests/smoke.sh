#!/usr/bin/env bash
# Prueba de humo de punta a punta contra un servidor en marcha y su base de datos.
#
#   php -S 127.0.0.1:8080 router.php   (en otra terminal)
#   ./tests/smoke.sh
#
# Variables: BASE_URL (http://127.0.0.1:8080), TEST_USER y TEST_PASS (usuario semilla de ucla_system.sql),
# SERVER_LOG (opcional: log del servidor para detectar warnings de PHP).
# Crea registros de prueba con el prefijo ZZ en la base configurada en .env: úsela solo en desarrollo.

set -u
cd "$(dirname "$0")/.."

BASE_URL="${BASE_URL:-http://127.0.0.1:8080}"
TEST_USER="${TEST_USER:-root}"
TEST_PASS="${TEST_PASS:-root}"
SERVER_LOG="${SERVER_LOG:-}"
JAR="$(mktemp)"
PAGE="$(mktemp)"
trap 'rm -f "$JAR" "$PAGE"' EXIT

PASS=0
FAIL=0
TAG="ZZ$(date +%s | tail -c 6)"
LOG_START=0
[ -n "$SERVER_LOG" ] && [ -f "$SERVER_LOG" ] && LOG_START=$(wc -l < "$SERVER_LOG")

ok()   { PASS=$((PASS + 1)); printf '  \033[32m✓\033[0m %s\n' "$1"; }
bad()  { FAIL=$((FAIL + 1)); printf '  \033[31m✗\033[0m %s\n' "$1"; }
check() { if [ "$2" = "$3" ]; then ok "$1"; else bad "$1 (esperado «$3», obtenido «$2»)"; fi; }
q()    { php tests/q.php "$@"; }

# GET y guarda la página; imprime código HTTP y destino de la redirección.
get()  { curl -s -b "$JAR" -c "$JAR" -o "$PAGE" -w '%{http_code} %{redirect_url}' "$BASE_URL/$1"; }
# POST con el token CSRF de la sesión; imprime el destino de la redirección.
post() {
    local path="$1"; shift
    local args=()
    for kv in "$@"; do args+=(--data-urlencode "$kv"); done
    curl -s -b "$JAR" -c "$JAR" -o "$PAGE" -w '%{redirect_url}' ${args[@]+"${args[@]}"} --data-urlencode "csrf_token=$(token)" "$BASE_URL/$path"
}
token() { get "PHP/Dashboard.php" > /dev/null; grep -o 'name="csrf-token" content="[a-f0-9]*"' "$PAGE" | head -1 | sed 's/.*content="//; s/"//'; }
login_token() { get "Login.php" > /dev/null; grep -o 'name="csrf_token" value="[a-f0-9]*"' "$PAGE" | head -1 | sed 's/.*value="//; s/"//'; }
# Mensajes flash que la siguiente página mostrará.
flash_of() { get "$1" > /dev/null; grep -o 'App.showFlashes([^)]*)' "$PAGE"; }

echo "Acceso sin sesión"
for p in PHP/Dashboard.php PHP/Academic_Data.php PHP/Academic_Consultation.php PHP/Register_Study.php PHP/Study_Information.php; do
    check "$p redirige al inicio de sesión" "$(get "$p")" "302 $BASE_URL/Login.php"
done
before=$(q "SELECT COUNT(*) FROM studies")
curl -s -o /dev/null -d "Study_Name=X" "$BASE_URL/Configuration/Register_Study.php"
check "Un procesador sin sesión no escribe" "$(q "SELECT COUNT(*) FROM studies")" "$before"
for p in .env includes/bootstrap.php ucla_system.sql database/migrate.php docs/DIAGNOSTICO.md; do
    check "/$p no se sirve" "$(curl -s -o /dev/null -w '%{http_code}' "$BASE_URL/$p")" "404"
done

echo "Inicio de sesión"
t=$(login_token)
curl -s -b "$JAR" -c "$JAR" -o /dev/null --data-urlencode "csrf_token=$t" --data-urlencode "User=$TEST_USER" --data-urlencode "Password=incorrecta" "$BASE_URL/Configuration/Login.php"
flash_of "Login.php" | grep -q 'incorrectos' && ok "Contraseña errónea muestra mensaje genérico" || bad "Contraseña errónea muestra mensaje genérico"
curl -s -b "$JAR" -c "$JAR" -o /dev/null --data-urlencode "User=$TEST_USER" --data-urlencode "Password=$TEST_PASS" "$BASE_URL/Configuration/Login.php"
check "Sin token CSRF no inicia sesión" "$(get PHP/Dashboard.php)" "302 $BASE_URL/Login.php"
t=$(login_token)
r=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' --data-urlencode "csrf_token=$t" --data-urlencode "User=$TEST_USER" --data-urlencode "Password=$TEST_PASS" "$BASE_URL/Configuration/Login.php")
check "Credenciales válidas llevan al panel" "$r" "$BASE_URL/PHP/Dashboard.php"
check "La contraseña quedó con hash seguro" "$(q "SELECT LEFT(Password, 4) FROM users WHERE User = ?" "$TEST_USER")" '$2y$'
for p in PHP/Dashboard.php PHP/Academic_Data.php PHP/Academic_Consultation.php PHP/Register_Study.php PHP/Study_Information.php; do
    check "$p abre con sesión" "$(get "$p")" "200 "
done

echo "Datos académicos: alta"
before=$(q "SELECT COUNT(*) FROM study_types")
curl -s -b "$JAR" -o /dev/null -d "Register_Type=study_types&Diminutive_Study=ZZ&Study_Type=$TAG" "$BASE_URL/Configuration/Academic_Data.php"
check "Sin token CSRF no registra" "$(q "SELECT COUNT(*) FROM study_types")" "$before"
post Configuration/Academic_Data.php Register_Type=study_types Diminutive_Study=zz "Study_Type=tipo $TAG" > /dev/null
ST=$(q "SELECT Id_Study_Types FROM study_types WHERE Study_Type = ?" "TIPO $TAG")
[ -n "$ST" ] && ok "Tipo de estudio registrado (en mayúsculas)" || bad "Tipo de estudio registrado"
post Configuration/Academic_Data.php Register_Type=attached_units Diminutive_Unit=ZU "Attached_Unit=Unidad $TAG" > /dev/null
UN=$(q "SELECT Id_Units FROM attached_units WHERE Attached_Unit = ?" "UNIDAD $TAG")
[ -n "$UN" ] && ok "Unidad adscrita registrada" || bad "Unidad adscrita registrada"
post Configuration/Academic_Data.php Register_Type=academy Academy_Number=Z-1 "Academy_Name=Academia $TAG" > /dev/null
AC=$(q "SELECT Id_Academy FROM academy WHERE Academy_Name = ?" "ACADEMIA $TAG")
[ -n "$AC" ] && ok "Academia registrada" || bad "Academia registrada"
post Configuration/Academic_Data.php Register_Type=unit_resources Diminutive_Resource=ZR "Resource_Name=Recursos $TAG" > /dev/null
[ -n "$(q "SELECT Id_Resources FROM unit_resources WHERE Resource_Name = ?" "RECURSOS $TAG")" ] && ok "Unidad de recursos registrada" || bad "Unidad de recursos registrada"
post Configuration/Academic_Data.php Register_Type=associates "Associate_Name=Asociado $TAG" Associate_Comment=prueba > /dev/null
AS=$(q "SELECT Id_Associate FROM associates WHERE Associate_Name = ?" "ASOCIADO $TAG")
[ -n "$AS" ] && ok "Asociado registrado" || bad "Asociado registrado"

before=$(q "SELECT COUNT(*) FROM responsibles")
post Configuration/Academic_Data.php Register_Type=responsibles Document_Type=V- Identification_Document=12345678 Firts_Name=Ana "First_LastName=$TAG" Date_Birth=1990-01-01 Gender=Female Phone_Number=04140000000 Email=no-es-correo > /dev/null
check "Correo inválido se rechaza" "$(q "SELECT COUNT(*) FROM responsibles")" "$before"
post Configuration/Academic_Data.php Register_Type=responsibles Document_Type=V- Identification_Document=12345678 Firts_Name=Ana "First_LastName=$TAG" Date_Birth=1990-01-01 Gender=Female Phone_Number=04140000000 Email=Ana@Ejemplo.COM > /dev/null
RE=$(q "SELECT Id_Responsible FROM responsibles WHERE First_LastName = ?" "$TAG")
[ -n "$RE" ] && ok "Responsable registrado" || bad "Responsable registrado"
check "El correo se guarda en minúsculas" "$(q "SELECT Email FROM responsibles WHERE Id_Responsible = ?" "$RE")" "ana@ejemplo.com"
post Configuration/Academic_Data.php Register_Type=responsible_associates "Id_Associate=$AS" "Id_Responsible=$RE" > /dev/null
RA=$(q "SELECT Id_RA FROM responsible_associates WHERE Id_Associate = ? AND Id_Responsible = ?" "$AS" "$RE")
[ -n "$RA" ] && ok "Relación responsable–asociado registrada" || bad "Relación responsable–asociado registrada"

echo "Datos académicos: edición y baja"
q "UPDATE study_types SET Date = '2020-01-01' WHERE Id_Study_Types = ?" "$ST" > /dev/null
post Configuration/Process_Academic_Data.php catalog=study_types "id=$ST" action=edit Diminutive_Study=ZE "Study_Type=editado $TAG" > /dev/null
check "Tipo de estudio editado" "$(q "SELECT Study_Type FROM study_types WHERE Id_Study_Types = ?" "$ST")" "EDITADO $TAG"
check "La edición conserva la fecha de registro" "$(q "SELECT Date FROM study_types WHERE Id_Study_Types = ?" "$ST")" "2020-01-01"
check "Editar un catálogo no toca los demás" "$(q "SELECT Attached_Unit FROM attached_units WHERE Id_Units = ?" "$UN")" "UNIDAD $TAG"
post Configuration/Process_Academic_Data.php catalog=responsible_associates "id=$RA" action=edit "Id_Associate=$AS" "Id_Responsible=$RE" > /dev/null
flash_of PHP/Academic_Consultation.php | grep -q 'cambios guardados' && ok "Relación responsable–asociado editable" || bad "Relación responsable–asociado editable"

echo "Estudios"
before=$(q "SELECT COUNT(*) FROM studies")
r=$(post Configuration/Register_Study.php "Id_Study_Types=$ST" "Id_Units=$UN" "Id_Academy=$AC" "Id_RA=$RA" "Study_Name=Curso $TAG" Cohort=3 Year=2026 Identification_Document=V-123 Number_Hours=40 Comment_Studies=)
check "Registrar estudio redirige a la consulta" "$r" "$BASE_URL/PHP/Study_Information.php"
SID=$(q "SELECT Id_Studies FROM studies WHERE Study_Name = ?" "CURSO $TAG")
[ -n "$SID" ] && ok "Estudio registrado" || bad "Estudio registrado"
check "La identificación se guarda como texto" "$(q "SELECT Identification_Document FROM studies WHERE Id_Studies = ?" "$SID")" "V-123"
check "El código del estudio es correcto" "$(q "SELECT Study_Code FROM study_consultation WHERE Id_Studies = ?" "$SID")" "ZE-ZU-3-2026-Z-1-V-123"
post Configuration/Register_Study.php "Id_Study_Types=$ST" "Id_Units=$UN" "Id_Academy=$AC" "Id_RA=$RA" "Study_Name=Malo $TAG" Cohort=-1 Year=1800 Identification_Document=V-1 Number_Hours=abc > /dev/null
check "Datos inválidos no se registran" "$(q "SELECT COUNT(*) FROM studies")" "$((before + 1))"
post Configuration/Process_Study.php "Id_Studies=$SID" action=edit "Id_Study_Types=$ST" "Id_Units=$UN" "Id_Academy=$AC" "Id_RA=$RA" "Study_Name=Curso editado $TAG" Cohort=4 Year=2026 Identification_Document=E-99 Number_Hours=48 Comment_Studies=ok > /dev/null
check "Estudio editado" "$(q "SELECT CONCAT(Study_Name, '|', Cohort, '|', Identification_Document, '|', Number_Hours) FROM studies WHERE Id_Studies = ?" "$SID")" "CURSO EDITADO $TAG|4|E-99|48"
post Configuration/Process_Study.php "Id_Studies=$SID" action=delete > /dev/null
check "Estudio eliminado (baja lógica)" "$(q "SELECT Status FROM studies WHERE Id_Studies = ?" "$SID")" "Inactive"

echo "Bitácora de auditoría"
check "Alta, edición y baja del estudio quedan registradas" \
    "$(q "SELECT GROUP_CONCAT(action ORDER BY id) FROM audit_log WHERE entity = 'studies' AND entity_id = ?" "$SID")" "create,update,deactivate"
check "La edición guarda el valor anterior y el nuevo" \
    "$(q "SELECT CONCAT(JSON_VALUE(before_data, '$.Number_Hours'), '>', JSON_VALUE(after_data, '$.Number_Hours')) FROM audit_log WHERE entity = 'studies' AND entity_id = ? AND action = 'update'" "$SID")" "40>48"
check "Cada registro indica el usuario" \
    "$(q "SELECT COUNT(*) FROM audit_log WHERE entity = 'studies' AND entity_id = ? AND user_id IS NULL" "$SID")" "0"
check "El intento fallido de inicio de sesión queda registrado" \
    "$(q "SELECT COUNT(*) > 0 FROM audit_log WHERE action = 'login_failed' AND occurred_at >= NOW() - INTERVAL 10 MINUTE")" "1"
check "La bitácora no guarda contraseñas (ni la errónea del intento fallido)" \
    "$(q "SELECT COUNT(*) FROM audit_log WHERE CONCAT(IFNULL(before_data, ''), IFNULL(after_data, '')) LIKE '%incorrecta%' OR after_data LIKE '%\"Password\":\"$%'")" "0"

echo "Limpieza de catálogos de prueba"
for pair in "study_types:$ST" "attached_units:$UN" "academy:$AC" "associates:$AS" "responsibles:$RE" "responsible_associates:$RA"; do
    post Configuration/Process_Academic_Data.php "catalog=${pair%%:*}" "id=${pair##*:}" action=delete > /dev/null
done
check "Baja lógica de catálogos" "$(q "SELECT Status FROM study_types WHERE Id_Study_Types = ?" "$ST")" "Inactive"

echo "Cierre de sesión"
check "Cerrar sesión por GET no la cierra" "$(get PHP/Sign_Out.php)" "302 $BASE_URL/PHP/Dashboard.php"
post PHP/Sign_Out.php > /dev/null
check "Cerrar sesión por POST la cierra" "$(get PHP/Dashboard.php)" "302 $BASE_URL/Login.php"

if [ -n "$SERVER_LOG" ] && [ -f "$SERVER_LOG" ]; then
    echo "Log del servidor"
    problems=$(tail -n +"$((LOG_START + 1))" "$SERVER_LOG" | grep -E 'PHP (Warning|Notice|Deprecated|Fatal)' || true)
    [ -z "$problems" ] && ok "Sin warnings ni errores de PHP" || { bad "Hay warnings o errores de PHP"; echo "$problems" | head -10; }
fi

echo
echo "Resultado: $PASS correctas, $FAIL fallidas"
[ "$FAIL" -eq 0 ]
