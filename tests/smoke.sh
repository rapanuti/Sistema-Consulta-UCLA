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
trap 'rm -f "$JAR" "$PAGE"; [ -n "${MAINT_ON:-}" ] && php database/maintenance.php off > /dev/null' EXIT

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
for p in PHP/Dashboard.php PHP/Catalogs.php PHP/Partners.php PHP/Users.php PHP/Signers.php PHP/Programs.php PHP/Templates.php PHP/Template_Designer.php?new=1 PHP/Registry_Books.php PHP/Partner_Endorsements.php PHP/Logos.php PHP/Settings.php PHP/Students.php; do
    check "$p redirige al inicio de sesión" "$(get "$p")" "302 $BASE_URL/Login.php"
done
before=$(q "SELECT COUNT(*) FROM program_types")
curl -s -o /dev/null -d "catalog=program_types&action=save&code=X&name=X" "$BASE_URL/Configuration/Process_Catalog.php"
check "Un procesador sin sesión no escribe" "$(q "SELECT COUNT(*) FROM program_types")" "$before"
for p in .env includes/bootstrap.php ucla_system.sql database/migrate.php docs/DIAGNOSTICO.md storage/x.png; do
    check "/$p no se sirve" "$(curl -s -o /dev/null -w '%{http_code}' "$BASE_URL/$p")" "404"
done

echo "Inicio de sesión"
# Preparación: el usuario de prueba entra sin el cambio obligatorio de clave y sin bloqueos de corridas anteriores.
q "UPDATE users SET must_change_password = 0 WHERE User = ?" "$TEST_USER" > /dev/null
rm -rf storage/ratelimit
t=$(login_token)
curl -s -b "$JAR" -c "$JAR" -o /dev/null --data-urlencode "csrf_token=$t" --data-urlencode "User=$TEST_USER" --data-urlencode "Password=incorrecta" "$BASE_URL/Configuration/Login.php"
flash_of "Login.php" | grep -q 'incorrectos' && ok "Contraseña errónea muestra mensaje genérico" || bad "Contraseña errónea muestra mensaje genérico"
curl -s -b "$JAR" -c "$JAR" -o /dev/null --data-urlencode "User=$TEST_USER" --data-urlencode "Password=$TEST_PASS" "$BASE_URL/Configuration/Login.php"
check "Sin token CSRF no inicia sesión" "$(get PHP/Dashboard.php)" "302 $BASE_URL/Login.php"
t=$(login_token)
r=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' --data-urlencode "csrf_token=$t" --data-urlencode "User=$TEST_USER" --data-urlencode "Password=$TEST_PASS" "$BASE_URL/Configuration/Login.php")
check "Credenciales válidas llevan al panel" "$r" "$BASE_URL/PHP/Dashboard.php"
check "La contraseña quedó con hash seguro" "$(q "SELECT LEFT(Password, 4) FROM users WHERE User = ?" "$TEST_USER")" '$2y$'
for p in PHP/Dashboard.php "PHP/Catalogs.php?c=organizations" "PHP/Catalogs.php?c=program_types" "PHP/Catalogs.php?c=funding_units"; do
    check "$p abre con sesión" "$(get "$p")" "200 "
done
check "Catálogo inexistente: 404" "$(get "PHP/Catalogs.php?c=studies" | cut -d' ' -f1)" "404"
for pair in Academic_Data:Catalogs Academic_Consultation:Catalogs Register_Study:Programs Study_Information:Programs; do
    check "La pantalla retirada ${pair%%:*} lleva a ${pair##*:}" "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "$BASE_URL/PHP/${pair%%:*}.php")" "301 $BASE_URL/PHP/${pair##*:}.php"
done
check "Los procesadores retirados ya no existen" "$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -d x=1 "$BASE_URL/Configuration/Register_Study.php")" "404"

echo "Catálogos"
cat_post() { post Configuration/Process_Catalog.php "$@"; }
before=$(q "SELECT COUNT(*) FROM program_types")
curl -s -b "$JAR" -o /dev/null -d "catalog=program_types&action=save&code=Q$TAG&name=x" "$BASE_URL/Configuration/Process_Catalog.php"
check "Sin token CSRF no registra" "$(q "SELECT COUNT(*) FROM program_types")" "$before"
cat_post catalog=program_types action=save "code=t$TAG" "name=tipo $TAG" "certificate_title=Diplomado de prueba" > /dev/null
PT="$(q "SELECT id FROM program_types WHERE code = ?" "T$TAG")"
check "Tipo de programa registrado (código y nombre en mayúsculas)" "$(q "SELECT CONCAT(name, '|', certificate_title) FROM program_types WHERE id = ?" "$PT")" "TIPO $TAG|Diplomado de prueba"
cat_post catalog=program_types action=save "code=T$TAG" "name=Otro $TAG" > /dev/null
check "Código repetido no se registra" "$(q "SELECT COUNT(*) FROM program_types WHERE name = ?" "OTRO $TAG")" "0"
flash_of "PHP/Catalogs.php?c=program_types" | grep -q "Ya existe un registro con el código" && ok "Código repetido: mensaje claro" || bad "Código repetido: mensaje claro"
cat_post catalog=program_types action=save "code=a b" "name=Malo $TAG" > /dev/null
check "Código con espacios no se registra" "$(q "SELECT COUNT(*) FROM program_types WHERE name = ?" "MALO $TAG")" "0"
cat_post catalog=program_types action=save "id=$PT" "code=t$TAG" "name=editado $TAG" certificate_title= > /dev/null
check "Edición: mismo código en minúsculas se conserva" "$(q "SELECT CONCAT(code, '|', name, '|', IFNULL(certificate_title, '-')) FROM program_types WHERE id = ?" "$PT")" "T$TAG|EDITADO $TAG|-"
PARENT="$(q "SELECT MIN(id) FROM organizations WHERE status = 'active'")"
cat_post catalog=organizations action=save "code=O$TAG" "name=Unidad $TAG" kind=decanato "parent_id=$PARENT" email=no-es-correo > /dev/null
check "Organización con correo inválido no se registra" "$(q "SELECT COUNT(*) FROM organizations WHERE code = ?" "O$TAG")" "0"
cat_post catalog=organizations action=save "code=O$TAG" "name=Unidad $TAG" kind=decanato "parent_id=$PARENT" email=Unidad@Ejemplo.COM linkedin_organization_id=12345 > /dev/null
OU="$(q "SELECT id FROM organizations WHERE code = ?" "O$TAG")"
check "Organización registrada con su dependencia" "$(q "SELECT CONCAT(kind, '|', parent_id = ?, '|', email, '|', linkedin_organization_id) FROM organizations WHERE id = ?" "$PARENT" "$OU")" "decanato|1|unidad@ejemplo.com|12345"
cat_post catalog=organizations action=save "id=$OU" "code=O$TAG" "name=Unidad $TAG" kind=decanato "parent_id=$OU" > /dev/null
check "Una organización no depende de sí misma" "$(q "SELECT parent_id = ? FROM organizations WHERE id = ?" "$PARENT" "$OU")" "1"
cat_post catalog=funding_units action=save "code=R$TAG" "name=Recursos $TAG" > /dev/null
FU="$(q "SELECT id FROM funding_units WHERE code = ?" "R$TAG")"
[ -n "$FU" ] && ok "Unidad de recursos registrada" || bad "Unidad de recursos registrada"
post Configuration/Process_Program.php action=save "organization_id=$OU" "program_type_id=$PT" "code=P$TAG" "name=Programa catálogo $TAG" total_hours=20 > /dev/null
PGC="$(q "SELECT id FROM programs WHERE organization_id = ? AND program_type_id = ?" "$OU" "$PT")"
[ -n "$PGC" ] && ok "Programa con la organización y el tipo nuevos" || bad "Programa con la organización y el tipo nuevos"
cat_post catalog=program_types action=save "id=$PT" "code=X$TAG" "name=editado $TAG" > /dev/null
check "Con programas, el código del tipo no cambia" "$(q "SELECT code FROM program_types WHERE id = ?" "$PT")" "T$TAG"
cat_post catalog=organizations action=save "id=$OU" "code=Y$TAG" "name=Unidad $TAG" kind=decanato > /dev/null
check "Con programas, el código de la organización no cambia" "$(q "SELECT code FROM organizations WHERE id = ?" "$OU")" "O$TAG"
cat_post catalog=program_types action=delete "id=$PT" > /dev/null
check "No se da de baja un tipo con programas activos" "$(q "SELECT status FROM program_types WHERE id = ?" "$PT")" "active"
check "Alta y edición del catálogo quedan en la bitácora" "$(q "SELECT GROUP_CONCAT(action ORDER BY id) FROM audit_log WHERE entity = 'program_types' AND entity_id = ?" "$PT")" "create,update"
check "La edición guarda el valor anterior y el nuevo" \
    "$(q "SELECT CONCAT(JSON_VALUE(before_data, '$.name'), '>', JSON_VALUE(after_data, '$.name')) FROM audit_log WHERE entity = 'program_types' AND entity_id = ? AND action = 'update'" "$PT")" "TIPO $TAG>EDITADO $TAG"
check "Cada registro indica el usuario" \
    "$(q "SELECT COUNT(*) FROM audit_log WHERE entity IN ('program_types','organizations','funding_units') AND entity_id IN (?, ?, ?) AND user_id IS NULL" "$PT" "$OU" "$FU")" "0"

echo "Bitácora de auditoría"
check "El intento fallido de inicio de sesión queda registrado" \
    "$(q "SELECT COUNT(*) > 0 FROM audit_log WHERE action = 'login_failed' AND occurred_at >= NOW() - INTERVAL 10 MINUTE")" "1"
check "La bitácora no guarda contraseñas (ni la errónea del intento fallido)" \
    "$(q "SELECT COUNT(*) FROM audit_log WHERE CONCAT(IFNULL(before_data, ''), IFNULL(after_data, '')) LIKE '%incorrecta%' OR after_data LIKE '%\"Password\":\"$%'")" "0"

echo "Organizaciones aliadas"
check "La pantalla carga" "$(get PHP/Partners.php | cut -d' ' -f1)" "200"
post Configuration/Process_Partner.php action=save role=aliada "code=$TAG" "name=Aliada $TAG" kind=academia endorsement_required=1 accredited_on=2025-01-15 "accreditation_reference=Acta 1" > /dev/null
PID="$(q "SELECT id FROM partners WHERE code = ?" "$TAG")"
check "Aliada registrada con su código" "$(q "SELECT CONCAT(role, '|', name, '|', endorsement_required) FROM partners WHERE id = ?" "$PID")" "aliada|ALIADA $TAG|1"
post Configuration/Process_Partner.php action=save role=aliada "code=$TAG" "name=Otra $TAG" kind=academia endorsement_required=1 > /dev/null
flash_of PHP/Partners.php | grep -q "Ya existe una organización con el código" && ok "Código repetido se rechaza con mensaje claro" || bad "Código repetido se rechaza con mensaje claro"
post Configuration/Process_Partner.php action=save role=aliada code= "name=Sin codigo $TAG" kind=academia endorsement_required=1 > /dev/null
check "Aliada sin código no se registra" "$(q "SELECT COUNT(*) FROM partners WHERE name = ?" "SIN CODIGO $TAG")" "0"
post Configuration/Process_Partner.php action=save role=coorganizador "code=X$TAG" "name=Coorg $TAG" kind=fundacion endorsement_required=1 > /dev/null
check "Coorganizador sin código ni aval" "$(q "SELECT CONCAT(role, '|', IFNULL(code, '-'), '|', endorsement_required) FROM partners WHERE name = ?" "COORG $TAG")" "coorganizador|-|0"
post Configuration/Process_Partner.php action=save "id=$PID" role=aliada "code=$TAG" "name=Aliada editada $TAG" kind=empresa endorsement_required=0 > /dev/null
check "Aliada editada (aval opcional)" "$(q "SELECT CONCAT(name, '|', kind, '|', endorsement_required) FROM partners WHERE id = ?" "$PID")" "ALIADA EDITADA $TAG|empresa|0"
ACAD="$(q "SELECT endorsing_partner_id FROM cohorts WHERE endorsing_partner_id IS NOT NULL LIMIT 1")"
if [ -n "$ACAD" ]; then
    post Configuration/Process_Partner.php action=save "id=$ACAD" role=coorganizador "name=$(q "SELECT name FROM partners WHERE id = ?" "$ACAD")" kind=academia > /dev/null
    check "Una aliada que avala cursos no pasa a coorganizador" "$(q "SELECT role FROM partners WHERE id = ?" "$ACAD")" "aliada"
fi
post Configuration/Process_Partner.php action=delete "id=$PID" > /dev/null
check "Baja lógica de la aliada" "$(q "SELECT status FROM partners WHERE id = ?" "$PID")" "inactive"
check "Alta, edición y baja quedan en la bitácora" \
    "$(q "SELECT GROUP_CONCAT(action ORDER BY id) FROM audit_log WHERE entity = 'partners' AND entity_id = ?" "$PID")" "create,update,deactivate"
post Configuration/Process_Partner.php action=delete "id=$(q "SELECT id FROM partners WHERE name = ?" "COORG $TAG")" > /dev/null

echo "Usuarios y permisos"
# Inicia sesión con otro usuario en una sesión aparte; imprime adónde lo envía el sistema.
OTHER_JAR="$JAR.other"
login_other() {
    rm -f "$OTHER_JAR"
    curl -s -b "$OTHER_JAR" -c "$OTHER_JAR" -o "$PAGE.other" "$BASE_URL/Login.php"
    local t; t=$(grep -o 'name="csrf_token" value="[a-f0-9]*"' "$PAGE.other" | head -1 | sed 's/.*value="//; s/"//')
    curl -s -b "$OTHER_JAR" -c "$OTHER_JAR" -o /dev/null -w '%{redirect_url}' --data-urlencode "csrf_token=$t" \
        --data-urlencode "User=$1" --data-urlencode "Password=$2" "$BASE_URL/Configuration/Login.php"
}
other_get() { curl -s -b "$OTHER_JAR" -c "$OTHER_JAR" -o /dev/null -w '%{http_code} %{redirect_url}' "$BASE_URL/$1"; }
U1="$(echo "$TAG" | tr 'A-Z' 'a-z')a"; U2="$(echo "$TAG" | tr 'A-Z' 'a-z')b"; UPASS="Clave-de-prueba-$TAG"
check "La pantalla de usuarios carga" "$(get PHP/Users.php | cut -d' ' -f1)" "200"
post Configuration/Process_User.php action=save "User=$U1" User_Name=Uno User_LastName=Prueba "Email=$U1@example.test" Password=corta Password_Confirm=corta > /dev/null
check "Contraseña corta se rechaza" "$(q "SELECT COUNT(*) FROM users WHERE User = ?" "$U1")" "0"
r=$(post Configuration/Process_User.php action=save "User=$U1" User_Name=Uno User_LastName=Prueba "Email=$U1@example.test" "Password=$UPASS" "Password_Confirm=$UPASS")
UID1="$(q "SELECT Id_User FROM users WHERE User = ?" "$U1")"
check "Alta de usuario lleva a asignar permisos" "$r" "$BASE_URL/PHP/User_Permissions.php?id=$UID1"
check "La contraseña se guarda cifrada" "$(q "SELECT LEFT(Password, 4) FROM users WHERE Id_User = ?" "$UID1")" "\$2y\$"
post Configuration/Process_User.php action=save "User=$U1" User_Name=Otro User_LastName=Prueba "Email=x$U1@example.test" "Password=$UPASS" "Password_Confirm=$UPASS" > /dev/null
flash_of PHP/Users.php | grep -q "Ya existe el usuario" && ok "Usuario repetido se rechaza" || bad "Usuario repetido se rechaza"
check "Sin permisos no puede entrar" "$(login_other "$U1" "$UPASS")" "$BASE_URL/Login.php"
ORG="$(q "SELECT MIN(id) FROM organizations WHERE status = 'active'")"
post Configuration/Process_Membership.php "user_id=$UID1" action=add scope=organization "organization_id=$ORG" role=viewer > /dev/null
check "Con permiso en una organización entra al panel" "$(login_other "$U1" "$UPASS")" "$BASE_URL/PHP/Dashboard.php"
check "Quien no es administrador no ve la pantalla de usuarios" "$(other_get PHP/Users.php)" "302 $BASE_URL/PHP/Dashboard.php"
check "Quien no es administrador no asigna permisos" \
    "$(curl -s -b "$OTHER_JAR" -o /dev/null -w '%{http_code}' --data-urlencode "user_id=$UID1" --data-urlencode action=add --data-urlencode scope=institution --data-urlencode role=admin "$BASE_URL/Configuration/Process_Membership.php"; q "SELECT COUNT(*) FROM memberships WHERE user_id = ? AND role = 'admin'" "$UID1")" "3020"
post Configuration/Process_User.php action=save "User=$U2" User_Name=Dos User_LastName=Prueba "Email=$U2@example.test" "Password=$UPASS" "Password_Confirm=$UPASS" > /dev/null
UID2="$(q "SELECT Id_User FROM users WHERE User = ?" "$U2")"
# Aliada propia de la prueba, sin aval obligatorio: no depende de los datos que tenga la base.
post Configuration/Process_Partner.php action=save role=aliada "code=S$TAG" "name=Aliada simple $TAG" kind=academia endorsement_required=0 > /dev/null
ALLY="$(q "SELECT id FROM partners WHERE code = ?" "S$TAG")"
post Configuration/Process_Membership.php "user_id=$UID2" action=add scope=partner "partner_id=$ALLY" role=endorser > /dev/null
check "Usuario de aliada con permiso de aval" "$(q "SELECT CONCAT(partner_id, '|', role) FROM memberships WHERE user_id = ?" "$UID2")" "$ALLY|endorser"
check "Un usuario de aliada entra a su portal" "$(login_other "$U2" "$UPASS")" "$BASE_URL/PHP/Partner_Endorsements.php"
check "Un usuario de aliada no entra al panel" "$(other_get PHP/Dashboard.php)" "302 $BASE_URL/PHP/Partner_Endorsements.php"
post Configuration/Process_Membership.php "user_id=$UID2" action=add scope=institution role=viewer > /dev/null
check "No se mezclan permisos de aliada y de la UCLA" "$(q "SELECT COUNT(*) FROM memberships WHERE user_id = ?" "$UID2")" "1"
ROOTID="$(q "SELECT Id_User FROM users WHERE User = ?" "$TEST_USER")"
post Configuration/Process_Membership.php "user_id=$ROOTID" action=remove "membership_id=$(q "SELECT id FROM memberships WHERE user_id = ? AND role = 'admin' AND organization_id IS NULL AND partner_id IS NULL" "$ROOTID")" > /dev/null
check "Nadie se quita a sí mismo el permiso de administrador" "$(q "SELECT COUNT(*) FROM memberships WHERE user_id = ? AND role = 'admin'" "$ROOTID")" "1"
post Configuration/Process_User.php action=save "id=$ROOTID" "User=$TEST_USER" User_Name=Root User_LastName=Root "Email=$TEST_USER@example.test" Status=Inactive > /dev/null
check "Nadie desactiva su propio usuario" "$(q "SELECT Status FROM users WHERE Id_User = ?" "$ROOTID")" "Active"
post Configuration/Process_User.php action=save "id=$UID1" "User=$U1" User_Name=Uno User_LastName=Editado "Email=$U1@example.test" Status=Inactive > /dev/null
check "Usuario editado y desactivado" "$(q "SELECT CONCAT(User_LastName, '|', Status) FROM users WHERE Id_User = ?" "$UID1")" "EDITADO|Inactive"
check "Un usuario inactivo no entra" "$(login_other "$U1" "$UPASS")" "$BASE_URL/Login.php"
check "Permisos otorgados quedan en la bitácora" "$(q "SELECT COUNT(*) FROM audit_log WHERE action = 'grant_permission' AND JSON_VALUE(after_data, '$.user_id') IN (?, ?)" "$UID1" "$UID2")" "2"
post Configuration/Process_User.php action=save "id=$UID2" "User=$U2" User_Name=Dos User_LastName=Prueba "Email=$U2@example.test" Status=Inactive > /dev/null
rm -f "$OTHER_JAR" "$PAGE.other"

echo "Firmantes"
# POST multipart (con archivo). Uso: post_file ruta campo=@archivo clave=valor...
post_file() {
    local path="$1"; shift
    local args=()
    for kv in "$@"; do
        case "$kv" in *=@*) args+=(-F "$kv") ;; *) args+=(--form-string "$kv") ;; esac
    done
    curl -s -b "$JAR" -c "$JAR" -o "$PAGE" -w '%{redirect_url}' "${args[@]}" --form-string "csrf_token=$(token)" "$BASE_URL/$path"
}
IMG="$(mktemp -d)"; php -r '$i=imagecreatetruecolor(300,90);imagesavealpha($i,true);imagefill($i,0,0,imagecolorallocatealpha($i,0,0,0,127));imagestring($i,5,20,30,"Firma",imagecolorallocate($i,10,30,120));imagepng($i,$argv[1]);' "$IMG/firma.png"
printf 'GIF89a<?php echo 1; ?>' > "$IMG/falsa.png"
DOC="9$(date +%s | tail -c 7)"
check "La pantalla de firmantes carga" "$(get 'PHP/Signers.php?bank=partner' | cut -d' ' -f1)" "200"
post_file Configuration/Process_Signer.php action=save source=academic organization_id= document_type=V "document_number=$DOC" first_name=Firma last_name=Prueba "position_title=Rector $TAG" > /dev/null
check "Sin imagen no se registra" "$(q "SELECT COUNT(*) FROM signers WHERE position_title = ?" "RECTOR $TAG")" "0"
post_file Configuration/Process_Signer.php action=save source=academic organization_id= document_type=V "document_number=$DOC" first_name=Firma last_name=Prueba "position_title=Rector $TAG" "signature=@$IMG/falsa.png;type=image/png" > /dev/null
check "Un archivo que no es imagen se rechaza" "$(q "SELECT COUNT(*) FROM signers WHERE position_title = ?" "RECTOR $TAG")" "0"
post_file Configuration/Process_Signer.php action=save source=academic organization_id= document_type=V "document_number=$DOC" first_name=Firma last_name=Prueba "position_title=Rector $TAG" "signature=@$IMG/firma.png;type=image/png" > /dev/null
SG="$(q "SELECT id FROM signers WHERE position_title = ?" "RECTOR $TAG")"
check "Firmante académico de toda la UCLA" "$(q "SELECT CONCAT(source, '|', IFNULL(organization_id, '-'), '|', IFNULL(partner_id, '-')) FROM signers WHERE id = ?" "$SG")" "academic|-|-"
SPATH="$(q "SELECT signature_path FROM signers WHERE id = ?" "$SG")"
check "La firma se guarda fuera de la web con su huella" "$(shasum -a 256 "storage/$SPATH" 2>/dev/null | cut -d' ' -f1)" "$(q "SELECT signature_sha256 FROM signers WHERE id = ?" "$SG")"
check "Con sesión se ve la firma" "$(curl -s -b "$JAR" -o /dev/null -w '%{http_code} %{content_type}' "$BASE_URL/PHP/File.php?signer=$SG")" "200 image/png"
check "Sin sesión no se ve la firma" "$(curl -s -o /dev/null -w '%{http_code}' "$BASE_URL/PHP/File.php?signer=$SG")" "403"
check "La carpeta storage no se sirve" "$(curl -s -o /dev/null -w '%{http_code}' "$BASE_URL/storage/$SPATH")" "404"
post_file Configuration/Process_Signer.php action=save source=academic organization_id= document_type=V "document_number=$DOC" first_name=Firma last_name=Prueba "position_title=Rector $TAG" "signature=@$IMG/firma.png;type=image/png" > /dev/null
check "Mismo cargo y banco no se repite" "$(q "SELECT COUNT(*) FROM signers WHERE position_title = ?" "RECTOR $TAG")" "1"
post_file Configuration/Process_Signer.php action=save source=partner "partner_id=$ALLY" document_type=V "document_number=$DOC" first_name=Firma last_name=Prueba "position_title=Director $TAG" "signature=@$IMG/firma.png;type=image/png" > /dev/null
check "Firmante de aliada" "$(q "SELECT CONCAT(source, '|', partner_id) FROM signers WHERE position_title = ?" "DIRECTOR $TAG")" "partner|$ALLY"
check "La persona se registra una sola vez" "$(q "SELECT COUNT(*) FROM persons WHERE document_type = 'V' AND document_number = ?" "$DOC")" "1"
post_file Configuration/Process_Signer.php action=save "id=$SG" "position_title=Rector encargado $TAG" valid_from=2026-01-01 valid_until=2025-01-01 > /dev/null
check "Vigencia invertida se rechaza" "$(q "SELECT position_title FROM signers WHERE id = ?" "$SG")" "RECTOR $TAG"
post_file Configuration/Process_Signer.php action=save "id=$SG" "position_title=Rector encargado $TAG" valid_from=2026-01-01 > /dev/null
check "Firmante editado" "$(q "SELECT CONCAT(position_title, '|', valid_from) FROM signers WHERE id = ?" "$SG")" "RECTOR ENCARGADO $TAG|2026-01-01"
post_file Configuration/Process_Signer.php action=delete "id=$SG" > /dev/null
check "Baja lógica del firmante" "$(q "SELECT status FROM signers WHERE id = ?" "$SG")" "inactive"
check "Alta, edición y baja quedan en la bitácora" "$(q "SELECT GROUP_CONCAT(action ORDER BY id) FROM audit_log WHERE entity = 'signers' AND entity_id = ?" "$SG")" "create,update,deactivate"
post_file Configuration/Process_Signer.php action=delete "id=$(q "SELECT id FROM signers WHERE position_title = ?" "DIRECTOR $TAG")" > /dev/null
rm -rf "$IMG"

echo "Programas y cohortes"
other_post() {
    local path="$1"; shift
    curl -s -b "$OTHER_JAR" -c "$OTHER_JAR" -o "$PAGE.other" "$BASE_URL/PHP/Dashboard.php"
    local t; t=$(grep -o 'name="csrf-token" content="[a-f0-9]*"' "$PAGE.other" | head -1 | sed 's/.*content="//; s/"//')
    local args=(); for kv in "$@"; do args+=(--data-urlencode "$kv"); done
    curl -s -b "$OTHER_JAR" -c "$OTHER_JAR" -o /dev/null -w '%{redirect_url}' "${args[@]}" --data-urlencode "csrf_token=$t" "$BASE_URL/$path"
}
check "La pantalla de programas carga" "$(get PHP/Programs.php | cut -d' ' -f1)" "200"
TYPE="$(q "SELECT MIN(id) FROM program_types WHERE status = 'active'")"
ORG2="$(q "SELECT MAX(id) FROM organizations WHERE status = 'active' AND id <> ?" "$ORG")"
r=$(post Configuration/Process_Program.php action=save "organization_id=$ORG" "program_type_id=$TYPE" "code=$TAG" "name=Programa $TAG" total_hours=40 "competencies=Uno")
PG="$(q "SELECT id FROM programs WHERE name = ?" "PROGRAMA $TAG")"
check "Alta de programa lleva a sus cohortes" "$r" "$BASE_URL/PHP/Cohorts.php?program=$PG"
post Configuration/Process_Program.php action=save "organization_id=$ORG" "program_type_id=$TYPE" "code=X$TAG" "name=Programa $TAG" > /dev/null
flash_of PHP/Programs.php | grep -q "Ya existe un programa" && ok "Programa repetido se rechaza" || bad "Programa repetido se rechaza"
check "La pantalla de cohortes carga" "$(get "PHP/Cohorts.php?program=$PG" | cut -d' ' -f1)" "200"
post Configuration/Process_Cohort.php "program_id=$PG" action=save cohort_number=1 year=2026 hours=40 > /dev/null
C1="$(q "SELECT id FROM cohorts WHERE program_id = ? AND cohort_number = 1" "$PG")"
PFX="$(q "SELECT CONCAT(t.code, '-', o.code) FROM programs p JOIN program_types t ON t.id = p.program_type_id JOIN organizations o ON o.id = p.organization_id WHERE p.id = ?" "$PG")"
check "Cohorte solo de la UCLA: código con la sigla y sin aliada" "$(q "SELECT CONCAT(code, '|', IFNULL(endorsing_partner_id, '-'), '|', status) FROM cohorts WHERE id = ?" "$C1")" "$PFX-$TAG-1-2026|-|open"
post Configuration/Process_Cohort.php "program_id=$PG" action=save cohort_number=2 year=2026 hours=40 "endorsing_partner_id=$ALLY" > /dev/null
check "Cohorte con aliada: su código va en el de la cohorte" "$(q "SELECT code FROM cohorts WHERE program_id = ? AND cohort_number = 2" "$PG")" "$PFX-$TAG-2-2026-$(q "SELECT code FROM partners WHERE id = ?" "$ALLY")"
post Configuration/Process_Cohort.php "program_id=$PG" action=save cohort_number=1 year=2026 hours=40 > /dev/null
flash_of "PHP/Cohorts.php?program=$PG" | grep -q "Ya existe la cohorte" && ok "Cohorte repetida se rechaza" || bad "Cohorte repetida se rechaza"
post Configuration/Process_Cohort.php "program_id=$PG" action=save cohort_number=3 year=2026 hours=40 starts_on=2026-05-01 ends_on=2026-04-01 > /dev/null
check "Fin antes del inicio se rechaza" "$(q "SELECT COUNT(*) FROM cohorts WHERE program_id = ? AND cohort_number = 3" "$PG")" "0"
post Configuration/Process_Cohort.php "program_id=$PG" action=save "id=$C1" cohort_number=1 year=2026 hours=45 "endorsing_partner_id=$ALLY" status=closed starts_on=2026-01-10 ends_on=2026-03-10 > /dev/null
check "Editar no cambia el código" "$(q "SELECT CONCAT(code, '|', hours, '|', status, '|', endorsing_partner_id) FROM cohorts WHERE id = ?" "$C1")" "$PFX-$TAG-1-2026|45|closed|$ALLY"
# N.º de registro del estudio
post Configuration/Process_Cohort.php "program_id=$PG" action=save "id=$C1" cohort_number=1 year=2026 hours=45 "endorsing_partner_id=$ALLY" status=closed "study_registration_number=  ce-$TAG/01 " > /dev/null
check "Se guarda el N.º de registro del estudio (en mayúsculas)" "$(q "SELECT study_registration_number FROM cohorts WHERE id = ?" "$C1")" "CE-$TAG/01"
get "PHP/Cohorts.php?program=$PG" > /dev/null
grep -q "Reg. CE-$TAG/01" "$PAGE" && ok "El N.º de registro aparece en la lista de cohortes" || bad "El N.º de registro aparece en la lista de cohortes"
post Configuration/Process_Cohort.php "program_id=$PG" action=save cohort_number=4 year=2026 hours=40 "study_registration_number=CE-$TAG/01" > /dev/null
check "Un N.º de registro repetido se rechaza" "$(q "SELECT COUNT(*) FROM cohorts WHERE program_id = ? AND cohort_number = 4" "$PG")" "0"
flash_of "PHP/Cohorts.php?program=$PG" | grep -q "ya lo tiene la cohorte" && ok "Dice qué cohorte tiene ese N.º de registro" || bad "Dice qué cohorte tiene ese N.º de registro"
post Configuration/Process_Cohort.php "program_id=$PG" action=save cohort_number=4 year=2026 hours=40 "study_registration_number=CE<b>1" > /dev/null
check "Un N.º de registro con caracteres no permitidos se rechaza" "$(q "SELECT COUNT(*) FROM cohorts WHERE program_id = ? AND cohort_number = 4" "$PG")" "0"
post Configuration/Process_Program.php action=save "id=$PG" "organization_id=$ORG" "program_type_id=$TYPE" "code=Z$TAG" "name=Programa $TAG" > /dev/null
check "La sigla no cambia si ya hay cohortes con ella" "$(q "SELECT code FROM programs WHERE id = ?" "$PG")" "$TAG"
NOCODE="$(q "SELECT MIN(p.id) FROM programs p WHERE p.code IS NULL AND p.status = 'active'")"
if [ -n "$NOCODE" ]; then
    post Configuration/Process_Cohort.php "program_id=$NOCODE" action=save cohort_number=99 year=2026 hours=10 > /dev/null
    check "Sin sigla no se registran cohortes" "$(q "SELECT COUNT(*) FROM cohorts WHERE program_id = ? AND cohort_number = 99" "$NOCODE")" "0"
fi
post Configuration/Process_Program.php action=delete "id=$PG" > /dev/null
check "Programa con cohortes abiertas no se da de baja" "$(q "SELECT status FROM programs WHERE id = ?" "$PG")" "active"
# Emisor de una sola organización
U3="$(echo "$TAG" | tr 'A-Z' 'a-z')c"
post Configuration/Process_User.php action=save "User=$U3" User_Name=Tres User_LastName=Prueba "Email=$U3@example.test" "Password=$UPASS" "Password_Confirm=$UPASS" > /dev/null
UID3="$(q "SELECT Id_User FROM users WHERE User = ?" "$U3")"
post Configuration/Process_Membership.php "user_id=$UID3" action=add scope=organization "organization_id=$ORG" role=issuer > /dev/null
login_other "$U3" "$UPASS" > /dev/null
other_post Configuration/Process_Program.php action=save "organization_id=$ORG2" "program_type_id=$TYPE" "code=A$TAG" "name=Ajeno $TAG" > /dev/null
check "Un emisor no registra programas en otra organización" "$(q "SELECT COUNT(*) FROM programs WHERE name = ?" "AJENO $TAG")" "0"
other_post Configuration/Process_Program.php action=save "organization_id=$ORG" "program_type_id=$TYPE" "code=B$TAG" "name=Propio $TAG" > /dev/null
check "Un emisor registra programas en su organización" "$(q "SELECT COUNT(*) FROM programs WHERE name = ?" "PROPIO $TAG")" "1"
OTHERPG="$(q "SELECT MIN(id) FROM programs WHERE organization_id <> ? AND status = 'active'" "$ORG")"
if [ -n "$OTHERPG" ]; then
    check "Un emisor no ve cohortes de otra organización" "$(other_get "PHP/Cohorts.php?program=$OTHERPG")" "302 $BASE_URL/PHP/Programs.php"
fi
post Configuration/Process_Membership.php "user_id=$UID3" action=remove "membership_id=$(q "SELECT id FROM memberships WHERE user_id = ?" "$UID3")" > /dev/null
post Configuration/Process_Membership.php "user_id=$UID3" action=add scope=organization "organization_id=$ORG" role=viewer > /dev/null
login_other "$U3" "$UPASS" > /dev/null
other_post Configuration/Process_Program.php action=save "organization_id=$ORG" "program_type_id=$TYPE" "code=C$TAG" "name=Consulta $TAG" > /dev/null
check "Quien solo consulta no registra programas" "$(q "SELECT COUNT(*) FROM programs WHERE name = ?" "CONSULTA $TAG")" "0"
other_post Configuration/Process_Logo.php kind=organization "id=$ORG" action=remove > /dev/null
check "Un usuario de consulta no cambia el logo de su organización" "$(q "SELECT COUNT(*) FROM audit_log WHERE entity = 'organizations' AND entity_id = ? AND action IN ('update_logo','remove_logo') AND user_id = ?" "$ORG" "$UID3")" "0"
post Configuration/Process_User.php action=save "id=$UID3" "User=$U3" User_Name=Tres User_LastName=Prueba "Email=$U3@example.test" Status=Inactive > /dev/null
# Cambio obligatorio de contraseña
U5="$(echo "$TAG" | tr 'A-Z' 'a-z')e"; NEWPASS="Otra clave segura $TAG"
post Configuration/Process_User.php action=save "User=$U5" User_Name=Cinco User_LastName=Prueba "Email=$U5@example.test" "Password=$UPASS" "Password_Confirm=$UPASS" > /dev/null
UID5="$(q "SELECT Id_User FROM users WHERE User = ?" "$U5")"
post Configuration/Process_Membership.php "user_id=$UID5" action=add scope=organization "organization_id=$ORG" role=viewer > /dev/null
check "La clave inicial heredada (MD5) obliga a cambiarla" "$(q "SELECT COUNT(*) FROM users WHERE Password REGEXP '^[a-f0-9]{32}$' AND must_change_password = 0")" "0"
q "UPDATE users SET must_change_password = 1 WHERE Id_User = ?" "$UID5" > /dev/null
check "Con cambio obligatorio, al entrar va a cambiar la contraseña" "$(login_other "$U5" "$UPASS")" "$BASE_URL/PHP/Change_Password.php"
check "No abre otras pantallas hasta cambiarla" "$(other_get PHP/Dashboard.php)" "302 $BASE_URL/PHP/Change_Password.php"
check "Tampoco ejecuta acciones" "$(other_post Configuration/Process_Program.php action=save "organization_id=$ORG" "program_type_id=$TYPE" "code=F$TAG" "name=Forzado $TAG")" "$BASE_URL/PHP/Change_Password.php"
curl -s -b "$OTHER_JAR" -c "$OTHER_JAR" -o "$PAGE.other" "$BASE_URL/PHP/Change_Password.php"
grep -q "Debe cambiar su contraseña antes de continuar" "$PAGE.other" && ok "La pantalla explica por qué debe cambiarla" || bad "La pantalla explica por qué debe cambiarla"
pw_post() { # cambia la contraseña en la sesión aparte (el token sale de la propia pantalla)
    curl -s -b "$OTHER_JAR" -c "$OTHER_JAR" -o "$PAGE.other" "$BASE_URL/PHP/Change_Password.php"
    local t; t=$(grep -o 'name="csrf_token" value="[a-f0-9]*"' "$PAGE.other" | head -1 | sed 's/.*value="//; s/"//')
    curl -s -b "$OTHER_JAR" -c "$OTHER_JAR" -o /dev/null -w '%{redirect_url}' --data-urlencode "csrf_token=$t" \
        --data-urlencode "current_password=$1" --data-urlencode "new_password=$2" --data-urlencode "confirm_password=$3" "$BASE_URL/Configuration/Process_Password.php"
}
pw_post "$UPASS" "corta" "corta" > /dev/null
check "Una contraseña nueva corta se rechaza" "$(q "SELECT must_change_password FROM users WHERE Id_User = ?" "$UID5")" "1"
pw_post "$UPASS" "mi clave $U5 larga" "mi clave $U5 larga" > /dev/null
check "Una contraseña con el nombre de usuario se rechaza" "$(q "SELECT must_change_password FROM users WHERE Id_User = ?" "$UID5")" "1"
pw_post "$UPASS" "$UPASS" "$UPASS" > /dev/null
check "La contraseña nueva debe ser distinta de la actual" "$(q "SELECT must_change_password FROM users WHERE Id_User = ?" "$UID5")" "1"
pw_post "$UPASS" "$NEWPASS" "Otra cosa" > /dev/null
check "La confirmación debe coincidir" "$(q "SELECT must_change_password FROM users WHERE Id_User = ?" "$UID5")" "1"
check "Con la contraseña nueva válida entra al panel" "$(pw_post "$UPASS" "$NEWPASS" "$NEWPASS")" "$BASE_URL/PHP/Dashboard.php"
check "Ya no está obligado a cambiarla" "$(q "SELECT must_change_password FROM users WHERE Id_User = ?" "$UID5")" "0"
check "El cambio queda en la bitácora" "$(q "SELECT COUNT(*) FROM audit_log WHERE action = 'password_change' AND entity_id = ?" "$UID5")" "1"
check "Entra con la contraseña nueva" "$(login_other "$U5" "$NEWPASS")" "$BASE_URL/PHP/Dashboard.php"
# Bloqueo temporal tras intentos fallidos
for i in 1 2 3 4 5; do login_other "$U5" "Equivocada $i" > /dev/null; done
check "Tras 5 fallos ni la contraseña correcta entra" "$(login_other "$U5" "$NEWPASS")" "$BASE_URL/Login.php"
curl -s -b "$OTHER_JAR" -c "$OTHER_JAR" -o "$PAGE.other" "$BASE_URL/Login.php"
grep -q "Demasiados intentos fallidos" "$PAGE.other" && ok "Avisa que debe esperar" || bad "Avisa que debe esperar"
check "El bloqueo queda en la bitácora" "$(q "SELECT COUNT(*) > 0 FROM audit_log WHERE action = 'login_blocked' AND JSON_VALUE(after_data, '$.user') = ?" "$U5")" "1"
check "El bloqueo de un usuario no afecta a otro" "$(login_other "$TEST_USER" "$TEST_PASS")" "$BASE_URL/PHP/Dashboard.php"
check "Programas y cohortes quedan en la bitácora" "$(q "SELECT COUNT(*) FROM audit_log WHERE (entity = 'programs' AND entity_id = ?) OR (entity = 'cohorts' AND entity_id = ?)" "$PG" "$C1")" "4"
rm -f "$OTHER_JAR" "$PAGE.other"

echo "Participantes"
C2="$(q "SELECT id FROM cohorts WHERE program_id = ? AND cohort_number = 2" "$PG")"
CSVD="$(mktemp -d)"
N1="8$(date +%s | tail -c 7)"; N2="$((N1 + 1))"; N3="$((N1 + 2))"
check "La pantalla de participantes carga" "$(get "PHP/Enrollments.php?cohort=$C2" | cut -d' ' -f1)" "200"
check "Participantes enlaza su recorrido de ayuda" "$(grep -c 'PHP/Help.php?t=participantes' "$PAGE")" "1"
check "Estudiantes enlaza su recorrido de ayuda" "$(get PHP/Students.php > /dev/null; grep -c 'PHP/Help.php?t=estudiantes' "$PAGE")" "1"
check "La plantilla CSV se descarga" "$(curl -s -b "$JAR" -o /dev/null -w '%{http_code} %{content_type}' "$BASE_URL/PHP/Enrollment_Template.php")" "200 text/csv; charset=UTF-8"
post Configuration/Process_Enrollment.php "cohort_id=$C2" action=add document_type=V "document_number=$N1" "first_name=Ana María" "last_name=Pérez" "email=Ana.$TAG@Example.test" participation=participant outcome=pending > /dev/null
check "Participante agregado (persona nueva)" "$(q "SELECT CONCAT(p.first_name, '|', p.last_name, '|', p.email, '|', e.outcome) FROM enrollments e JOIN persons p ON p.id = e.person_id WHERE e.cohort_id = ? AND p.document_number = ?" "$C2" "$N1")" "ANA MARÍA|PÉREZ|ana.$(echo "$TAG" | tr 'A-Z' 'a-z')@example.test|pending"
post Configuration/Process_Enrollment.php "cohort_id=$C2" action=add document_type=V "document_number=$N1" first_name=Ana last_name=Pérez participation=participant > /dev/null
flash_of "PHP/Enrollments.php?cohort=$C2" | grep -q "ya está inscrita" && ok "No se inscribe dos veces" || bad "No se inscribe dos veces"
printf '\xEF\xBB\xBFtipo_documento;numero_documento;nombres;apellidos;correo;participacion;resultado\r\nV;%s;Ana María;Pérez;;Participante;Aprobado\r\nV;%s.%s;José Ñúñez;Gómez;jose@example.test;Participante;\r\n;E-%s;John;Smith;;Ponente;Asistió\r\n' \
    "$N1" "${N2:0:4}" "${N2:4}" "$N3" > "$CSVD/buena.csv"
post_file Configuration/Process_Enrollment.php "cohort_id=$C2" action=import "csv=@$CSVD/buena.csv;type=text/csv" > /dev/null
check "Planilla importada (acentos, BOM, «;», cédula con puntos)" \
    "$(q "SELECT GROUP_CONCAT(CONCAT(p.document_type, p.document_number, ':', p.first_name, ':', e.participation, ':', e.outcome) ORDER BY p.document_number SEPARATOR ' ') FROM enrollments e JOIN persons p ON p.id = e.person_id WHERE e.cohort_id = ?" "$C2")" \
    "V$N1:ANA MARÍA:participant:pending V$N2:JOSÉ ÑÚÑEZ:participant:pending E$N3:JOHN:speaker:attended"
printf 'numero_documento,nombres,apellidos\n%s,Bien,Uno\n12,Mal,Documento\n%s,Repetido,Dos\n%s,Repetido,Tres\n' "$((N1 + 3))" "$((N1 + 4))" "$((N1 + 4))" > "$CSVD/mala.csv"
post_file Configuration/Process_Enrollment.php "cohort_id=$C2" action=import "csv=@$CSVD/mala.csv;type=text/csv" > /dev/null
check "Con una fila mala no se importa nada" "$(q "SELECT COUNT(*) FROM persons WHERE document_number = ?" "$((N1 + 3))")" "0"
f="$(flash_of "PHP/Enrollments.php?cohort=$C2")"
echo "$f" | grep -q "Fila 3: documento no válido" && echo "$f" | grep -q "Fila 5: repite el documento de la fila 4" && ok "El error indica la fila y el motivo" || bad "El error indica la fila y el motivo"
printf 'nombre;correo\nX;y\n' > "$CSVD/sin_columnas.csv"
post_file Configuration/Process_Enrollment.php "cohort_id=$C2" action=import "csv=@$CSVD/sin_columnas.csv;type=text/csv" > /dev/null
flash_of "PHP/Enrollments.php?cohort=$C2" | grep -q "Faltan columnas" && ok "Planilla sin columnas obligatorias se rechaza" || bad "Planilla sin columnas obligatorias se rechaza"
EID="$(q "SELECT e.id FROM enrollments e JOIN persons p ON p.id = e.person_id WHERE e.cohort_id = ? AND p.document_number = ?" "$C2" "$N2")"
post Configuration/Process_Enrollment.php "cohort_id=$C2" action=update "id=$EID" outcome=not_approved grade=120 > /dev/null
check "Nota fuera de rango se rechaza" "$(q "SELECT outcome FROM enrollments WHERE id = ?" "$EID")" "pending"
post Configuration/Process_Enrollment.php "cohort_id=$C2" action=update "id=$EID" outcome=not_approved grade=8,5 attendance_percent=60 > /dev/null
check "Resultado, nota y asistencia guardados" "$(q "SELECT CONCAT(outcome, '|', grade, '|', attendance_percent) FROM enrollments WHERE id = ?" "$EID")" "not_approved|8.50|60.00"
post Configuration/Process_Enrollment.php "cohort_id=$C2" action=approve_pending > /dev/null
check "Aprobar pendientes solo toca los pendientes" "$(q "SELECT GROUP_CONCAT(outcome ORDER BY id) FROM enrollments WHERE cohort_id = ?" "$C2")" "approved,not_approved,attended"
check "La carga queda en la bitácora" "$(q "SELECT JSON_VALUE(after_data, '$.rows') FROM audit_log WHERE entity = 'enrollments' AND action = 'import' AND entity_id = ? ORDER BY id DESC LIMIT 1" "$C2")" "3"
post Configuration/Process_Cohort.php "program_id=$PG" action=save "id=$C2" cohort_number=2 year=2026 hours=40 "endorsing_partner_id=$ALLY" status=cancelled > /dev/null
post Configuration/Process_Enrollment.php "cohort_id=$C2" action=add document_type=V "document_number=$((N1 + 9))" first_name=Tarde last_name=Uno > /dev/null
check "Una cohorte cancelada no admite participantes" "$(q "SELECT COUNT(*) FROM persons WHERE document_number = ?" "$((N1 + 9))")" "0"
rm -rf "$CSVD"

echo "Plantillas y diseño de diplomas"
TPLD="$(mktemp -d)"
php -r '$i=imagecreatetruecolor(600,400);imagefill($i,0,0,imagecolorallocate($i,250,245,230));imagepng($i,$argv[1]);' "$TPLD/fondo.png"
php -r '$i=imagecreatetruecolor(300,90);imagefill($i,0,0,imagecolorallocate($i,255,255,255));imagestring($i,5,20,30,"Decano",imagecolorallocate($i,10,30,120));imagepng($i,$argv[1]);' "$TPLD/firma.png"
LAYOUT="$(php -r 'require "includes/bootstrap.php"; require "includes/diploma.php"; echo json_encode(default_layout(), JSON_UNESCAPED_UNICODE);')"
SIN_NOMBRE="${LAYOUT//\{nombre\}/sin campo}"
FUERA="$(php -r '$l=json_decode($argv[1],true); $l["elements"][0]["x"]=9999; echo json_encode($l);' "$LAYOUT")"
check "La pantalla de plantillas carga" "$(get PHP/Templates.php | cut -d' ' -f1)" "200"
check "El diseñador carga" "$(get 'PHP/Template_Designer.php?new=1' | cut -d' ' -f1)" "200"
post Configuration/Process_Template.php action=save "organization_id=$ORG" "name=Base $TAG" page_size=letter orientation=landscape "layout=$SIN_NOMBRE" > /dev/null
check "Sin {nombre} no se guarda" "$(q "SELECT COUNT(*) FROM certificate_templates WHERE name = ?" "BASE $TAG")" "0"
f="$(flash_of 'PHP/Template_Designer.php?new=1')"
echo "$f" | grep -q 'debe mostrar el campo {nombre}' && ok "El error dice qué falta" || bad "El error dice qué falta"
grep -q '"dirty":true' "$PAGE" && grep -q "BASE $TAG\|Base $TAG" "$PAGE" && ok "Lo diseñado se recupera tras el error" || bad "Lo diseñado se recupera tras el error"
r=$(post Configuration/Process_Template.php action=save "organization_id=$ORG" "name=Base $TAG" page_size=letter orientation=landscape "layout=$LAYOUT")
T1="$(q "SELECT id FROM certificate_templates WHERE name = ? AND version = 1" "BASE $TAG")"
check "Plantilla base creada (versión 1)" "$r" "$BASE_URL/PHP/Template_Designer.php?template=$T1"
post Configuration/Process_Template.php action=save "organization_id=$ORG" "name=Base $TAG" page_size=letter orientation=landscape "layout=$LAYOUT" > /dev/null
check "Nombre de plantilla repetido se rechaza" "$(q "SELECT COUNT(*) FROM certificate_templates WHERE name = ?" "BASE $TAG")" "1"
post_file Configuration/Process_Template.php action=save "template_id=$T1" page_size=a4 orientation=landscape "layout=$FUERA" "background=@$TPLD/fondo.png;type=image/png" > /dev/null
T2="$(q "SELECT id FROM certificate_templates WHERE name = ? AND version = 2" "BASE $TAG")"
check "Editar crea la versión 2 y retira la 1" "$(q "SELECT GROUP_CONCAT(CONCAT(version, ':', is_active, ':', page_size) ORDER BY version) FROM certificate_templates WHERE name = ?" "BASE $TAG")" "1:0:letter,2:1:a4"
check "Un elemento fuera de la página se trae adentro" "$(q "SELECT JSON_VALUE(layout, '$.elements[0].x') <= 292 FROM certificate_templates WHERE id = ?" "$T2")" "1"
check "El fondo se guarda fuera de la web" "$(q "SELECT background_path LIKE 'templates/%.png' FROM certificate_templates WHERE id = ?" "$T2")" "1"
check "Con sesión se ve el fondo" "$(curl -s -b "$JAR" -o /dev/null -w '%{http_code} %{content_type}' "$BASE_URL/PHP/File.php?template=$T2")" "200 image/png"
check "Sin sesión no se ve el fondo" "$(curl -s -o /dev/null -w '%{http_code}' "$BASE_URL/PHP/File.php?template=$T2")" "403"
post Configuration/Process_Template.php action=save "template_id=$T1" page_size=letter orientation=landscape "layout=$LAYOUT" > /dev/null
check "Guardar sobre una versión vieja se rechaza" "$(q "SELECT MAX(version) FROM certificate_templates WHERE name = ?" "BASE $TAG")" "2"
check "La versión vieja lleva a la vigente" "$(get "PHP/Template_Designer.php?template=$T1")" "302 $BASE_URL/PHP/Template_Designer.php?template=$T2"
get "PHP/Template_Preview.php?template=$T2" > /dev/null
grep -q 'MARÍA JOSÉ PÉREZ RODRÍGUEZ' "$PAGE" && grep -q "File.php?template=$T2" "$PAGE" && ok "Vista previa con datos de ejemplo y fondo" || bad "Vista previa con datos de ejemplo y fondo"
# Diseño de una cohorte con su firmante
post_file Configuration/Process_Signer.php action=save source=academic "organization_id=$ORG" document_type=V "document_number=$((N1 + 20))" first_name=Decano last_name=Prueba "position_title=Decano $TAG" "signature=@$TPLD/firma.png;type=image/png" > /dev/null
SD="$(q "SELECT id FROM signers WHERE position_title = ?" "DECANO $TAG")"
check "La cohorte aún no tiene diseño: parte de la plantilla" "$(get "PHP/Template_Designer.php?cohort=$C1&base=$T2" | cut -d' ' -f1)" "200"
check "El diseño enlaza su recorrido de ayuda" "$(grep -c 'PHP/Help.php?t=disenar' "$PAGE")" "1"
post Configuration/Process_Template.php action=save "cohort_id=$C1" template_id= "base_id=$T2" page_size=a4 orientation=landscape "layout=$LAYOUT" "signers[1]=$SG" > /dev/null
check "Un firmante dado de baja no firma" "$(q "SELECT COUNT(*) FROM certificate_templates WHERE cohort_id = ?" "$C1")" "0"
post Configuration/Process_Template.php action=save "cohort_id=$C1" template_id= "base_id=$T2" page_size=a4 orientation=landscape "layout=$LAYOUT" "signers[2]=$SD" > /dev/null
CT="$(q "SELECT id FROM certificate_templates WHERE cohort_id = ? AND is_active = 1" "$C1")"
check "Diseño de la cohorte: parte de la base y hereda el fondo" "$(q "SELECT CONCAT(base_template_id, '|', version, '|', background_path = (SELECT background_path FROM certificate_templates WHERE id = ?)) FROM certificate_templates WHERE id = ?" "$T2" "$CT")" "$T2|1|1"
check "El firmante queda en su casilla" "$(q "SELECT CONCAT(signer_id, '@', sort_order) FROM cohort_signers WHERE cohort_id = ?" "$C1")" "$SD@2"
flash_of "PHP/Template_Designer.php?cohort=$C1" > /dev/null
grep -q "Faltan firmantes en las casillas 1, 3" "$PAGE" && ok "Avisa de las casillas sin firmante" || bad "Avisa de las casillas sin firmante"
post Configuration/Process_Template.php action=save "cohort_id=$C1" template_id= "base_id=$T2" page_size=a4 orientation=landscape "layout=$LAYOUT" > /dev/null
check "Dos personas guardando a la vez: gana la primera" "$(q "SELECT COUNT(*) FROM certificate_templates WHERE cohort_id = ?" "$C1")" "1"
post Configuration/Process_Template.php action=save "cohort_id=$C1" "template_id=$CT" page_size=a4 orientation=portrait "layout=$LAYOUT" > /dev/null
check "Nueva versión del diseño; sin firmantes, se quitan" "$(q "SELECT CONCAT(MAX(version), '|', (SELECT COUNT(*) FROM cohort_signers WHERE cohort_id = ?)) FROM certificate_templates WHERE cohort_id = ?" "$C1" "$C1")" "2|0"
get "PHP/Template_Preview.php?template=$CT" > /dev/null
grep -q "PROGRAMA $TAG" "$PAGE" && ok "La vista previa de la cohorte usa sus datos reales" || bad "La vista previa de la cohorte usa sus datos reales"
post Configuration/Process_Template.php action=save "cohort_id=$C2" template_id= page_size=letter orientation=landscape "layout=$LAYOUT" > /dev/null
check "Una cohorte cancelada no se diseña" "$(q "SELECT COUNT(*) FROM certificate_templates WHERE cohort_id = ?" "$C2")" "0"
check "Cada versión queda en la bitácora" "$(q "SELECT COUNT(*) FROM audit_log WHERE entity = 'certificate_templates' AND entity_id IN (SELECT id FROM certificate_templates WHERE name = ? OR cohort_id = ?)" "BASE $TAG" "$C1")" "4"
post_file Configuration/Process_Signer.php action=delete "id=$SD" > /dev/null
rm -rf "$TPLD"

echo "Libros de registro, aval y emisión"
EMD="$(mktemp -d)"
php -r '$i=imagecreatetruecolor(300,90);imagefill($i,0,0,imagecolorallocate($i,255,255,255));imagestring($i,5,20,30,"Rector",imagecolorallocate($i,10,30,120));imagepng($i,$argv[1]);' "$EMD/firma.png"
UNA_FIRMA="$(php -r '$l=json_decode($argv[1],true); $l["elements"]=array_values(array_filter($l["elements"], fn($e)=>$e["type"]!=="signature" || $e["slot"]===1)); echo json_encode($l, JSON_UNESCAPED_UNICODE);' "$LAYOUT")"
other_post_to() { # como other_post, pero con el token del portal de aliadas
    local path="$1"; shift
    curl -s -b "$OTHER_JAR" -c "$OTHER_JAR" -o "$PAGE.other" "$BASE_URL/PHP/Partner_Endorsements.php"
    local t; t=$(grep -o 'name="csrf-token" content="[a-f0-9]*"' "$PAGE.other" | head -1 | sed 's/.*content="//; s/"//')
    local args=(); for kv in "$@"; do args+=(--data-urlencode "$kv"); done
    curl -s -b "$OTHER_JAR" -c "$OTHER_JAR" -o /dev/null -w '%{redirect_url}' "${args[@]}" --data-urlencode "csrf_token=$t" "$BASE_URL/$path"
}
OPENBOOK="$(q "SELECT id FROM registry_books WHERE organization_id = ? AND closed_on IS NULL" "$ORG")"
[ -n "$OPENBOOK" ] && post Configuration/Process_Registry_Book.php action=close "id=$OPENBOOK" > /dev/null
post Configuration/Process_Registry_Book.php action=open "organization_id=$ORG" folios=1 lines_per_folio=1 > /dev/null
B1="$(q "SELECT id FROM registry_books WHERE organization_id = ? AND closed_on IS NULL" "$ORG")"
check "Libro abierto con el número siguiente" "$(q "SELECT book_number = (SELECT MAX(book_number) FROM registry_books WHERE organization_id = ?) FROM registry_books WHERE id = ?" "$ORG" "$B1")" "1"
post Configuration/Process_Registry_Book.php action=open "organization_id=$ORG" folios=10 lines_per_folio=10 > /dev/null
check "Solo un libro abierto por organización" "$(q "SELECT COUNT(*) FROM registry_books WHERE organization_id = ? AND closed_on IS NULL" "$ORG")" "1"
# Aliada que exige aval, su usuario avalador, una cohorte con tres aprobados y uno que no aprobó
post Configuration/Process_Partner.php action=save role=aliada "code=E$TAG" "name=Avaladora $TAG" kind=academia endorsement_required=1 > /dev/null
P2="$(q "SELECT id FROM partners WHERE code = ?" "E$TAG")"
U4="$(echo "$TAG" | tr 'A-Z' 'a-z')d"
post Configuration/Process_User.php action=save "User=$U4" User_Name=Cuatro User_LastName=Prueba "Email=$U4@example.test" "Password=$UPASS" "Password_Confirm=$UPASS" > /dev/null
UID4="$(q "SELECT Id_User FROM users WHERE User = ?" "$U4")"
post Configuration/Process_Membership.php "user_id=$UID4" action=add scope=partner "partner_id=$P2" role=endorser > /dev/null
post Configuration/Process_Cohort.php "program_id=$PG" action=save cohort_number=5 year=2026 hours=40 "endorsing_partner_id=$P2" starts_on=2026-02-01 ends_on=2026-05-30 "study_registration_number=RE-$TAG" > /dev/null
C3="$(q "SELECT id FROM cohorts WHERE program_id = ? AND cohort_number = 5" "$PG")"
for i in 1 2 3; do
    post Configuration/Process_Enrollment.php "cohort_id=$C3" action=add document_type=V "document_number=$((N1 + 30 + i))" "first_name=Persona $i" "last_name=Emision $TAG" participation=participant outcome=approved > /dev/null
done
post Configuration/Process_Enrollment.php "cohort_id=$C3" action=add document_type=V "document_number=$((N1 + 39))" first_name=Reprobado "last_name=Emision $TAG" participation=participant outcome=not_approved > /dev/null
post_file Configuration/Process_Signer.php action=save source=academic organization_id= document_type=V "document_number=$((N1 + 21))" first_name=Rector last_name=Prueba "position_title=Rector E$TAG" "signature=@$EMD/firma.png;type=image/png" > /dev/null
SE="$(q "SELECT id FROM signers WHERE position_title = ?" "RECTOR E$TAG")"
check "La pantalla de emisión carga" "$(get "PHP/Issuance.php?cohort=$C3" | cut -d' ' -f1)" "200"
check "La emisión enlaza su recorrido de ayuda" "$(grep -c 'PHP/Help.php?t=emitir' "$PAGE")" "1"
grep -q "no tiene diseño" "$PAGE" && ok "Sin diseño se avisa qué falta" || bad "Sin diseño se avisa qué falta"
check "La Ayuda lista los recorridos" "$(get PHP/Help.php | cut -d' ' -f1)|$(grep -c 'class="card help-card"' "$PAGE")" "200|6"
check "El recorrido de emisión carga con sus pasos" "$(get "PHP/Help.php?t=emitir" | cut -d' ' -f1)|$(grep -c 'data-tour-goto=' "$PAGE")" "200|15"
check "El recorrido de diseño carga con sus pasos" "$(get "PHP/Help.php?t=disenar" | cut -d' ' -f1)|$(grep -c 'data-tour-goto=' "$PAGE")" "200|13"
check "El recorrido de participantes carga con sus pasos" "$(get "PHP/Help.php?t=participantes" | cut -d' ' -f1)|$(grep -c 'data-tour-goto=' "$PAGE")" "200|16"
for t in avalar:12 estudiantes:13 verificar:11; do
    check "El recorrido «${t%%:*}» carga con sus pasos" "$(get "PHP/Help.php?t=${t%%:*}" | cut -d' ' -f1)|$(grep -c 'data-tour-goto=' "$PAGE")" "200|${t##*:}"
done
check "Recorrido inexistente vuelve a la Ayuda" "$(get "PHP/Help.php?t=../x")" "302 $BASE_URL/PHP/Help.php"
post Configuration/Process_Template.php action=save "cohort_id=$C3" template_id= "base_id=$T2" page_size=letter orientation=landscape "layout=$UNA_FIRMA" "signers[1]=$SE" > /dev/null
BLOQUEO="$(php -r 'foreach (["bootstrap", "programs", "enrollments", "signers", "issuance"] as $f) { require "includes/$f.php"; }
    $c = db_one("SELECT c.*, p.organization_id FROM cohorts c JOIN programs p ON p.id = c.program_id WHERE c.id = ?", [$argv[1]]); $t = cohort_template((int) $argv[1]);
    $l = json_decode($t["layout"], true); $l["elements"][] = ["type" => "text", "text" => "Registro {registro_estudio}"]; $t["layout"] = json_encode($l);
    $con = implode(" ", issuance_blockers($c, $t)); $c["study_registration_number"] = null; $sin = implode(" ", issuance_blockers($c, $t));
    echo (str_contains($con, "registro del estudio") ? "bloquea" : "no") . "|" . (str_contains($sin, "registro del estudio") ? "bloquea" : "no");' "$C3")"
check "Si el diseño imprime el N.º de registro, la cohorte debe tenerlo para emitir" "$BLOQUEO" "no|bloquea"
# Ajustes: la dirección pública del QR
if [ -z "$(grep -E '^PUBLIC_BASE_URL=.+' .env 2>/dev/null)" ]; then
    q "UPDATE institutions SET verify_base_url = NULL" > /dev/null
    get "PHP/Issuance.php?cohort=$C3" > /dev/null
    grep -q "Falta definir la dirección pública" "$PAGE" && grep -q "PHP/Settings.php" "$PAGE" && ok "Sin dirección pública no se emite y se indica dónde definirla" || bad "Sin dirección pública no se emite y se indica dónde definirla"
    check "La pantalla de Ajustes carga" "$(get PHP/Settings.php | cut -d' ' -f1)" "200"
    grep -q "Todavía no está definida" "$PAGE" && ok "Ajustes avisa que falta la dirección" || bad "Ajustes avisa que falta la dirección"
    post Configuration/Process_Settings.php public_url=http://diplomas.ucla.edu.ve confirm_change=1 > /dev/null
    check "Una dirección pública sin https se rechaza" "$(q "SELECT IFNULL(verify_base_url, 'sin definir') FROM institutions ORDER BY id LIMIT 1")" "sin definir"
    if [ "$(q "SELECT COUNT(*) FROM certificates")" != "0" ]; then
        post Configuration/Process_Settings.php "public_url=$BASE_URL" > /dev/null
        check "Con diplomas emitidos, cambiarla exige confirmación" "$(q "SELECT IFNULL(verify_base_url, 'sin definir') FROM institutions ORDER BY id LIMIT 1")" "sin definir"
    fi
    post Configuration/Process_Settings.php "public_url=$BASE_URL/" confirm_change=1 > /dev/null
    check "Dirección pública guardada (sin barra final)" "$(q "SELECT verify_base_url FROM institutions ORDER BY id LIMIT 1")" "$BASE_URL"
    check "El cambio queda en la bitácora" "$(q "SELECT JSON_VALUE(after_data, '$.verify_base_url') FROM audit_log WHERE action = 'update_settings' ORDER BY id DESC LIMIT 1")" "$BASE_URL"
fi
post Configuration/Process_Issuance.php "cohort_id=$C3" action=prepare > /dev/null
check "Preparar: solo los aprobados, esperando aval" "$(q "SELECT GROUP_CONCAT(d.status) FROM certificate_drafts d JOIN enrollments e ON e.id = d.enrollment_id WHERE e.cohort_id = ?" "$C3")" "pending_endorsement,pending_endorsement,pending_endorsement"
post Configuration/Process_Issuance.php "cohort_id=$C3" action=issue_all > /dev/null
check "Sin aval no se emite nada" "$(q "SELECT COUNT(*) FROM certificates c JOIN enrollments e ON e.id = c.enrollment_id WHERE e.cohort_id = ?" "$C3")" "0"
D1="$(q "SELECT d.id FROM certificate_drafts d JOIN enrollments e ON e.id = d.enrollment_id JOIN persons p ON p.id = e.person_id WHERE e.cohort_id = ? AND p.first_name = 'PERSONA 1'" "$C3")"
D3="$(q "SELECT d.id FROM certificate_drafts d JOIN enrollments e ON e.id = d.enrollment_id JOIN persons p ON p.id = e.person_id WHERE e.cohort_id = ? AND p.first_name = 'PERSONA 3'" "$C3")"
check "El borrador se ve antes de emitir" "$(get "PHP/Diploma_Draft.php?draft=$D1" | cut -d' ' -f1)" "200"
grep -q "PERSONA 1 EMISION $TAG" "$PAGE" && grep -q 'se asigna al emitir' "$PAGE" && ok "El borrador muestra sus datos y lo que falta asignar" || bad "El borrador muestra sus datos y lo que falta asignar"
# Portal de la aliada
check "El avalador entra a su portal" "$(login_other "$U4" "$UPASS")" "$BASE_URL/PHP/Partner_Endorsements.php"
curl -s -b "$OTHER_JAR" -o "$PAGE.other" "$BASE_URL/PHP/Partner_Endorsements.php"
check "Ve los tres diplomas por avalar" "$(grep -c 'Diploma_Draft.php?draft=' "$PAGE.other")" "3"
check "Ve cómo quedará cada diploma" "$(curl -s -b "$OTHER_JAR" -o /dev/null -w '%{http_code}' "$BASE_URL/PHP/Diploma_Draft.php?draft=$D1")" "200"
OTHERDRAFT="$(q "SELECT MIN(id) FROM certificate_drafts WHERE endorsing_partner_id IS NULL OR endorsing_partner_id <> ?" "$P2")"
[ -n "$OTHERDRAFT" ] && check "No ve diplomas de otras aliadas" "$(curl -s -b "$OTHER_JAR" -o /dev/null -w '%{http_code}' "$BASE_URL/PHP/Diploma_Draft.php?draft=$OTHERDRAFT")" "404"
other_post_to Configuration/Process_Endorsement.php action=reject "drafts[]=$D3" > /dev/null
check "Rechazar sin motivo no se acepta" "$(q "SELECT status FROM certificate_drafts WHERE id = ?" "$D3")" "pending_endorsement"
other_post_to Configuration/Process_Endorsement.php action=reject "drafts[]=$D3" "reason=El nombre está incompleto" > /dev/null
check "Rechazo con motivo" "$(q "SELECT CONCAT(d.status, '|', ce.reason) FROM certificate_drafts d JOIN certificate_endorsements ce ON ce.draft_id = d.id WHERE d.id = ?" "$D3")" "rejected|El nombre está incompleto"
other_post_to Configuration/Process_Endorsement.php action=approve "drafts[]=$D1" "drafts[]=$((D1 + 1))" > /dev/null
check "Avalados quedan listos para emitir" "$(q "SELECT GROUP_CONCAT(d.status ORDER BY d.id) FROM certificate_drafts d JOIN enrollments e ON e.id = d.enrollment_id WHERE e.cohort_id = ?" "$C3")" "ready,ready,rejected"
check "El avalador no entra al panel de emisión" "$(other_get "PHP/Issuance.php?cohort=$C3")" "302 $BASE_URL/PHP/Partner_Endorsements.php"
check "El avalador no entra a Ajustes" "$(other_get PHP/Settings.php)" "302 $BASE_URL/PHP/Partner_Endorsements.php"
check "El recorrido de verificación es público" "$(curl -s -o "$PAGE" -w '%{http_code}' "$BASE_URL/Verify_Guide.php")|$(grep -c 'data-tour-goto=' "$PAGE")" "200|11"
check "Verificar y Buscar enlazan el recorrido público" "$(curl -s "$BASE_URL/Verify.php" | grep -c 'Verify_Guide.php')|$(curl -s "$BASE_URL/Search.php" | grep -c 'Verify_Guide.php')" "1|1"
check "El avalador ve solo sus recorridos de ayuda" "$(curl -s -b "$OTHER_JAR" "$BASE_URL/PHP/Help.php" | grep -c 'class="card help-card"')" "2"
check "El avalador no abre los recorridos del personal" "$(other_get "PHP/Help.php?t=emitir")" "302 $BASE_URL/PHP/Help.php"
check "El portal de la aliada enlaza su recorrido" "$(curl -s -b "$OTHER_JAR" "$BASE_URL/PHP/Partner_Endorsements.php" | grep -c 'PHP/Help.php?t=avalar')" "1"
# Emisión
post Configuration/Process_Issuance.php "cohort_id=$C3" action=issue_all > /dev/null
check "Libro lleno: no se emite ninguno" "$(q "SELECT COUNT(*) FROM certificates c JOIN enrollments e ON e.id = c.enrollment_id WHERE e.cohort_id = ?" "$C3")" "0"
flash_of "PHP/Issuance.php?cohort=$C3" | grep -q "se llenó" && ok "Avisa que el libro se llenó" || bad "Avisa que el libro se llenó"
check "No quedan PDF a medias" "$(ls storage/certificates 2>/dev/null | wc -l | tr -d ' ')" "$(q "SELECT COUNT(*) FROM certificates WHERE pdf_path IS NOT NULL")"
post Configuration/Process_Registry_Book.php action=close "id=$B1" > /dev/null
post Configuration/Process_Registry_Book.php action=open "organization_id=$ORG" folios=2 lines_per_folio=2 > /dev/null
B2="$(q "SELECT id FROM registry_books WHERE organization_id = ? AND closed_on IS NULL" "$ORG")"
post Configuration/Process_Issuance.php "cohort_id=$C3" action=issue_all > /dev/null
check "Emitidos en el libro nuevo, folio y renglón seguidos" "$(q "SELECT GROUP_CONCAT(CONCAT(c.registry_book_id = ?, ':', c.folio, '-', c.line) ORDER BY c.id) FROM certificates c JOIN enrollments e ON e.id = c.enrollment_id WHERE e.cohort_id = ?" "$B2" "$C3")" "1:1-1,1:1-2"
CE1="$(q "SELECT MIN(c.id) FROM certificates c JOIN enrollments e ON e.id = c.enrollment_id WHERE e.cohort_id = ?" "$C3")"
ORGCODE="$(q "SELECT code FROM organizations WHERE id = ?" "$ORG")"
check "Número de registro de la organización y el año" "$(q "SELECT registration_number REGEXP CONCAT('^', ?, '-', YEAR(CURDATE()), '-[0-9]{5}$') FROM certificates WHERE id = ?" "$ORGCODE" "$CE1")" "1"
check "Código de verificación legible" "$(q "SELECT verification_code REGEXP '^[2-9A-HJKMNP-TV-Z]{4}-[2-9A-HJKMNP-TV-Z]{4}-[2-9A-HJKMNP-TV-Z]{2}$' FROM certificates WHERE id = ?" "$CE1")" "1"
check "El snapshot guarda el enlace del QR y el aval" "$(q "SELECT CONCAT(JSON_VALUE(snapshot, '$.verify_url') = CONCAT(?, '/Verify.php?id=', public_id), '|', JSON_VALUE(snapshot, '$.endorsement.partner'), '|', JSON_VALUE(snapshot, '$.data.registro')) FROM certificates WHERE id = ?" "$BASE_URL" "$CE1")" "1|AVALADORA $TAG|Libro $(q "SELECT book_number FROM registry_books WHERE id = ?" "$B2") · Folio 1 · N.º 1"
PDFP="$(q "SELECT pdf_path FROM certificates WHERE id = ?" "$CE1")"
check "PDF guardado con su huella" "$(shasum -a 256 "storage/$PDFP" | cut -d' ' -f1)" "$(q "SELECT pdf_sha256 FROM certificates WHERE id = ?" "$CE1")"
check "El archivo es un PDF" "$(head -c 5 "storage/$PDFP")" "%PDF-"
check "Descarga del PDF con sesión" "$(curl -s -b "$JAR" -o "$EMD/d.pdf" -w '%{http_code} %{content_type}' "$BASE_URL/PHP/Certificate_File.php?id=$CE1")" "200 application/pdf"
check "La aliada descarga los de sus cursos" "$(curl -s -b "$OTHER_JAR" -o /dev/null -w '%{http_code}' "$BASE_URL/PHP/Certificate_File.php?id=$CE1")" "200"
check "Sin sesión no se descarga" "$(curl -s -o /dev/null -w '%{http_code}' "$BASE_URL/PHP/Certificate_File.php?id=$CE1")" "403"
curl -s -b "$OTHER_JAR" -o "$PAGE.other" "$BASE_URL/PHP/Partner_Certificates.php"
grep -q "$(q "SELECT verification_code FROM certificates WHERE id = ?" "$CE1")" "$PAGE.other" && ok "La aliada ve sus diplomas emitidos" || bad "La aliada ve sus diplomas emitidos"
# Anulación y reemisión
post Configuration/Process_Issuance.php "cohort_id=$C3" action=revoke "certificate_id=$CE1" reason=corto > /dev/null
check "Anular sin motivo suficiente no se acepta" "$(q "SELECT status FROM certificates WHERE id = ?" "$CE1")" "issued"
post Configuration/Process_Issuance.php "cohort_id=$C3" action=revoke "certificate_id=$CE1" "reason=Error en el nombre del participante" > /dev/null
check "Diploma anulado con motivo" "$(q "SELECT CONCAT(status, '|', revocation_reason) FROM certificates WHERE id = ?" "$CE1")" "revoked|Error en el nombre del participante"
post Configuration/Process_Issuance.php "cohort_id=$C3" action=prepare > /dev/null
D1B="$(q "SELECT id FROM certificate_drafts WHERE replaces_certificate_id = ?" "$CE1")"
check "Reemisión: borrador nuevo enlazado al anulado, vuelve a aval" "$(q "SELECT status FROM certificate_drafts WHERE id = ?" "$D1B")" "pending_endorsement"
check "El rechazado se reenvía a aval" "$(q "SELECT status FROM certificate_drafts WHERE id = ?" "$D3")" "pending_endorsement"
other_post_to Configuration/Process_Endorsement.php action=approve "drafts[]=$D1B" > /dev/null
post Configuration/Process_Issuance.php "cohort_id=$C3" action=issue "drafts[]=$D1B" > /dev/null
check "El diploma reemitido reemplaza al anulado" "$(q "SELECT CONCAT(status, '|', folio, '-', line) FROM certificates WHERE replaces_certificate_id = ?" "$CE1")" "issued|2-1"
check "La emisión queda en la bitácora" "$(q "SELECT COUNT(*) FROM audit_log WHERE entity = 'certificates' AND action IN ('issue','revoke') AND entity_id IN (SELECT c.id FROM certificates c JOIN enrollments e ON e.id = c.enrollment_id WHERE e.cohort_id = ?)" "$C3")" "4"
# Estudiantes
SP1="$(q "SELECT id FROM persons WHERE document_number = ?" "$((N1 + 31))")"
check "La pantalla de estudiantes carga" "$(get PHP/Students.php | cut -d' ' -f1)" "200"
post PHP/Students.php "q=V-$(php -r 'echo number_format((int)$argv[1], 0, "", ".");' "$((N1 + 31))")" > /dev/null
grep -q "PERSONA 1 EMISION $TAG" "$PAGE" && ok "Busca por cédula con letra y puntos" || bad "Busca por cédula con letra y puntos"
post PHP/Students.php "q=emision $TAG persona" > /dev/null
grep -q "PERSONA 1 EMISION $TAG" "$PAGE" && grep -q "PERSONA 2 EMISION $TAG" "$PAGE" && ok "Busca por partes del nombre en cualquier orden" || bad "Busca por partes del nombre en cualquier orden"
post PHP/Students.php "q=nadie-se-llama-asi-$TAG" > /dev/null
grep -q "No hay personas que coincidan" "$PAGE" && ok "Avisa cuando no hay resultados" || bad "Avisa cuando no hay resultados"
check "La búsqueda exige el token del formulario" "$(curl -s -b "$JAR" -o /dev/null -w '%{redirect_url}' --data-urlencode "q=$TAG" "$BASE_URL/PHP/Students.php")" "$BASE_URL/PHP/Students.php"
check "La ficha del estudiante carga" "$(get "PHP/Student.php?id=$SP1" | cut -d' ' -f1)" "200"
grep -q "Vigente" "$PAGE" && grep -q "Anulado" "$PAGE" && ok "La ficha muestra los diplomas vigentes y anulados" || bad "La ficha muestra los diplomas vigentes y anulados"
grep -q "$(q "SELECT code FROM cohorts WHERE id = ?" "$C3")" "$PAGE" && ok "La ficha muestra sus inscripciones" || bad "La ficha muestra sus inscripciones"
person_post() { post Configuration/Process_Person.php "id=$SP1" document_type=V "document_number=$((N1 + 31))" "first_name=Persona 1" "last_name=Emision $TAG" "$@"; }
person_post "second_last_name=  de la  cruz " "email=PERSONA1@Example.TEST" birth_date=1990-02-03 gender=F > /dev/null
check "Corrige los datos (mayúsculas y espacios normalizados)" "$(q "SELECT CONCAT(second_last_name, '|', email, '|', birth_date, '|', gender) FROM persons WHERE id = ?" "$SP1")" "DE LA CRUZ|persona1@example.test|1990-02-03|F"
check "La corrección queda en la bitácora" "$(q "SELECT JSON_VALUE(after_data, '$.second_last_name') FROM audit_log WHERE entity = 'persons' AND entity_id = ? ORDER BY id DESC LIMIT 1" "$SP1")" "DE LA CRUZ"
check "El diploma emitido no cambia" "$(q "SELECT JSON_VALUE(snapshot, '$.data.nombre') FROM certificates WHERE replaces_certificate_id = ?" "$CE1")" "PERSONA 1 EMISION $TAG"
person_post "second_last_name=Cruz 2" > /dev/null
check "Un nombre con números se rechaza" "$(q "SELECT second_last_name FROM persons WHERE id = ?" "$SP1")" "DE LA CRUZ"
person_post birth_date=2999-01-01 > /dev/null
check "Una fecha de nacimiento futura se rechaza" "$(q "SELECT birth_date FROM persons WHERE id = ?" "$SP1")" "1990-02-03"
post Configuration/Process_Person.php "id=$SP1" document_type=V "document_number=$((N1 + 32))" "first_name=Persona 1" "last_name=Emision $TAG" > /dev/null
check "No toma el documento de otra persona" "$(q "SELECT document_number FROM persons WHERE id = ?" "$SP1")" "$((N1 + 31))"
post Configuration/Process_Person.php "id=$SP1" document_type=V "document_number=V-$((N1 + 38))" "first_name=Persona 1" "last_name=Emision $TAG" > /dev/null
check "La institución corrige el documento" "$(q "SELECT CONCAT(document_type, '-', document_number) FROM persons WHERE id = ?" "$SP1")" "V-$((N1 + 38))"
person_post > /dev/null
U6="$(echo "$TAG" | tr 'A-Z' 'a-z')f"
post Configuration/Process_User.php action=save "User=$U6" User_Name=Seis User_LastName=Prueba "Email=$U6@example.test" "Password=$UPASS" "Password_Confirm=$UPASS" > /dev/null
post Configuration/Process_Membership.php "user_id=$(q "SELECT Id_User FROM users WHERE User = ?" "$U6")" action=add scope=organization "organization_id=$ORG" role=viewer > /dev/null
login_other "$U6" "$UPASS" > /dev/null
check "Quien consulta ve la ficha de su organización" "$(other_get "PHP/Student.php?id=$SP1" | cut -d' ' -f1)" "200"
other_post Configuration/Process_Person.php "id=$SP1" document_type=V "document_number=$((N1 + 31))" "first_name=Cambiado" "last_name=Emision $TAG" > /dev/null
check "Quien solo consulta no corrige datos" "$(q "SELECT first_name FROM persons WHERE id = ?" "$SP1")" "PERSONA 1"
ALIEN="$(q "SELECT MIN(p.id) FROM persons p WHERE NOT EXISTS (SELECT 1 FROM enrollments e JOIN cohorts c ON c.id = e.cohort_id JOIN programs pr ON pr.id = c.program_id WHERE e.person_id = p.id AND pr.organization_id = ?)" "$ORG")"
if [ -n "$ALIEN" ]; then
    check "No ve a personas ajenas a su organización" "$(other_get "PHP/Student.php?id=$ALIEN")" "302 $BASE_URL/PHP/Students.php"
fi
check "Los firmantes no aparecen como estudiantes" "$(get "PHP/Student.php?id=$(q "SELECT id FROM persons WHERE document_number = ?" "$((N1 + 21))")")" "302 $BASE_URL/PHP/Students.php"
# Parte pública (sin sesión)
CE2="$(q "SELECT id FROM certificates WHERE replaces_certificate_id = ?" "$CE1")"
PUB1="$(q "SELECT public_id FROM certificates WHERE id = ?" "$CE1")"; PUB2="$(q "SELECT public_id FROM certificates WHERE id = ?" "$CE2")"
CODE2="$(q "SELECT verification_code FROM certificates WHERE id = ?" "$CE2")"
DOC1="$((N1 + 31))"
check "Verificación pública por el enlace del QR" "$(curl -s -o "$PAGE.pub" -w '%{http_code}' "$BASE_URL/Verify.php?id=$PUB2")" "200"
grep -q "Diploma válido" "$PAGE.pub" && ok "Muestra que el diploma es válido" || bad "Muestra que el diploma es válido"
grep -q "PERSONA 1 EMISION $TAG" "$PAGE.pub" && ok "Muestra el nombre" || bad "Muestra el nombre"
grep -q "Registro del estudio" "$PAGE.pub" && grep -q "RE-$TAG" "$PAGE.pub" && ok "Muestra el N.º de registro del estudio" || bad "Muestra el N.º de registro del estudio"
grep -q "$(php -r 'echo "V-" . str_repeat("•", strlen($argv[1]) - 3) . substr($argv[1], -3);' "$DOC1")" "$PAGE.pub" && ok "La cédula aparece enmascarada" || bad "La cédula aparece enmascarada"
grep -q "$DOC1\|$(php -r 'echo number_format((int)$argv[1], 0, "", ".");' "$DOC1")" "$PAGE.pub" && bad "La cédula completa no aparece en ningún lado" || ok "La cédula completa no aparece en ningún lado"
grep -q "linkedin.com/profile/add?startTask=CERTIFICATION_NAME" "$PAGE.pub" && ok "Botón de LinkedIn listo" || bad "Botón de LinkedIn listo"
grep -q "data-copy=\"[^\"]*Verify.php?id=$PUB2\"" "$PAGE.pub" && ok "Botón de copiar enlace" || bad "Botón de copiar enlace"
check "Descarga pública del PDF" "$(curl -s -o "$EMD/p.pdf" -w '%{http_code} %{content_type}' "$BASE_URL/Verify.php?id=$PUB2&pdf=1")" "200 application/pdf"
check "El PDF público es el emitido" "$(shasum -a 256 "$EMD/p.pdf" | cut -d' ' -f1)" "$(q "SELECT pdf_sha256 FROM certificates WHERE id = ?" "$CE2")"
curl -s -o "$PAGE.pub" "$BASE_URL/Verify.php?id=$PUB1"
grep -q "Diploma anulado" "$PAGE.pub" && grep -q "Verify.php?id=$PUB2" "$PAGE.pub" && ok "El anulado lo dice y enlaza al que lo reemplaza" || bad "El anulado lo dice y enlaza al que lo reemplaza"
grep -q "Descargar PDF" "$PAGE.pub" && bad "El anulado no ofrece PDF ni LinkedIn" || ok "El anulado no ofrece PDF ni LinkedIn"
check "Del anulado no se descarga el PDF" "$(curl -s -o /dev/null -w '%{content_type}' "$BASE_URL/Verify.php?id=$PUB1&pdf=1" | cut -d';' -f1)" "text/html"
check "El código impreso lleva a su diploma (con o sin guiones, en minúsculas)" "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "$BASE_URL/Verify.php?code=$(echo "$CODE2" | tr -d '-' | tr 'A-Z' 'a-z')")" "302 $BASE_URL/Verify.php?id=$PUB2"
check "Código inexistente: no encontrado" "$(curl -s -o /dev/null -w '%{http_code}' "$BASE_URL/Verify.php?code=2222-2222-22")" "404"
check "Enlace mal formado: no encontrado" "$(curl -s -o /dev/null -w '%{http_code}' "$BASE_URL/Verify.php?id=1%27%20OR%201=1")" "404"
PJAR="$(mktemp)"
search() { # $1 tipo $2 número
    curl -s -b "$PJAR" -c "$PJAR" -o "$PAGE.pub" "$BASE_URL/Search.php"
    local t; t=$(grep -o 'name="csrf_token" value="[a-f0-9]*"' "$PAGE.pub" | head -1 | sed 's/.*value="//; s/"//')
    curl -s -b "$PJAR" -c "$PJAR" -o "$PAGE.pub" -w '%{http_code}' --data-urlencode "csrf_token=$t" --data-urlencode "document_type=$1" --data-urlencode "document_number=$2" "$BASE_URL/Search.php"
}
check "Búsqueda por cédula" "$(search V "$(php -r 'echo number_format((int)$argv[1], 0, "", ".");' "$DOC1")")" "200"
grep -q "PERSONA 1 EMISION $TAG" "$PAGE.pub" && grep -q "Verify.php?id=$PUB2" "$PAGE.pub" && ok "Encuentra a la persona y su diploma vigente (acepta puntos)" || bad "Encuentra a la persona y su diploma vigente (acepta puntos)"
grep -q "Verify.php?id=$PUB1" "$PAGE.pub" && bad "No lista los anulados" || ok "No lista los anulados"
search V "${DOC1:0:5}" > /dev/null
grep -q "PERSONA 1 EMISION $TAG" "$PAGE.pub" && bad "Una cédula incompleta no encuentra a nadie" || ok "Una cédula incompleta no encuentra a nadie"
search V "$((N1 + 39))" > /dev/null
grep -q "No hay diplomas vigentes" "$PAGE.pub" && ok "Sin diplomas: lo dice sin revelar el nombre" || bad "Sin diplomas: lo dice sin revelar el nombre"
grep -q "REPROBADO" "$PAGE.pub" && bad "No revela a quien no tiene diploma" || ok "No revela a quien no tiene diploma"
check "Sin token no busca" "$(curl -s -o "$PAGE.pub" -w '%{http_code}' --data "document_type=V&document_number=$DOC1" "$BASE_URL/Search.php"; grep -c "PERSONA 1 EMISION" "$PAGE.pub")" "2000"
check "La búsqueda no deja la cédula en la dirección" "$(grep -c 'method="POST" action="[^"]*Search.php"' "$PAGE.pub")" "1"
rm -f "$PJAR" "$PAGE.pub"
post Configuration/Process_User.php action=save "id=$UID4" "User=$U4" User_Name=Cuatro User_LastName=Prueba "Email=$U4@example.test" Status=Inactive > /dev/null
post_file Configuration/Process_Signer.php action=delete "id=$SE" > /dev/null
echo "Logos"
php -r '$i=imagecreatetruecolor(200,200);imagesavealpha($i,true);imagefill($i,0,0,imagecolorallocatealpha($i,0,0,0,127));imagefilledellipse($i,100,100,160,160,imagecolorallocate($i,200,30,30));imagepng($i,$argv[1]);' "$EMD/logo.png"
printf 'esto no es una imagen' > "$EMD/falso.png"
post_file Configuration/Process_Logo.php kind=partner "id=$P2" action=upload "logo=@$EMD/falso.png;type=image/png" > /dev/null
check "Un archivo que no es imagen se rechaza" "$(q "SELECT IFNULL(logo_path, 'sin logo') FROM partners WHERE id = ?" "$P2")" "sin logo"
post_file Configuration/Process_Logo.php kind=partner "id=$P2" action=upload "logo=@$EMD/logo.png;type=image/png" > /dev/null
LOGO1="$(q "SELECT logo_path FROM partners WHERE id = ?" "$P2")"
check "Logo de la aliada guardado" "$([ -f "storage/$LOGO1" ] && echo si)" "si"
check "El logo se sirve como imagen" "$(curl -s -b "$JAR" -o /dev/null -w '%{http_code} %{content_type}' "$BASE_URL/PHP/File.php?partner=$P2")" "200 image/png"
check "El logo no se sirve sin sesión" "$(curl -s -o /dev/null -w '%{http_code}' "$BASE_URL/PHP/File.php?partner=$P2")" "403"
get PHP/Logos.php > /dev/null
grep -q "File.php?partner=$P2&amp;v=" "$PAGE" && ok "La pantalla muestra el logo nuevo" || bad "La pantalla muestra el logo nuevo"
check "El diploma ya emitido no cambia" "$(q "SELECT IFNULL(JSON_VALUE(snapshot, '$.logos.partner'), 'sin logo') FROM certificates WHERE id = ?" "$CE2")" "sin logo"
check "Una aliada no cambia logos" "$(other_post_to Configuration/Process_Logo.php kind=partner "id=$P2" action=remove > /dev/null; q "SELECT logo_path FROM partners WHERE id = ?" "$P2")" "$LOGO1"
post_file Configuration/Process_Logo.php kind=partner "id=$P2" action=upload "logo=@$EMD/firma.png;type=image/png" > /dev/null
LOGO2="$(q "SELECT logo_path FROM partners WHERE id = ?" "$P2")"
[ "$LOGO2" != "$LOGO1" ] && [ -f "storage/$LOGO1" ] && ok "Cambiar el logo conserva el archivo anterior" || bad "Cambiar el logo conserva el archivo anterior"
post_file Configuration/Process_Logo.php kind=partner "id=$P2" action=remove > /dev/null
check "Quitar el logo" "$(q "SELECT IFNULL(logo_path, 'sin logo') FROM partners WHERE id = ?" "$P2")" "sin logo"
check "Los cambios de logo quedan en la bitácora" "$(q "SELECT GROUP_CONCAT(action ORDER BY id) FROM audit_log WHERE entity = 'partners' AND entity_id = ? AND action LIKE '%logo'" "$P2")" "update_logo,update_logo,remove_logo"
if [ "$(q "SELECT IFNULL(logo_path, '') FROM organizations WHERE id = ?" "$ORG")" = "" ]; then
    post_file Configuration/Process_Logo.php kind=organization "id=$ORG" action=upload "logo=@$EMD/logo.png;type=image/png" > /dev/null
    get "PHP/Template_Designer.php?cohort=$C3" > /dev/null
    grep -q "File.php?organization=$ORG" "$PAGE" && ok "El diseñador usa el logo de la organización" || bad "El diseñador usa el logo de la organización"
    post_file Configuration/Process_Logo.php kind=organization "id=$ORG" action=remove > /dev/null
    check "Logo de la organización quitado (queda como estaba)" "$(q "SELECT IFNULL(logo_path, 'sin logo') FROM organizations WHERE id = ?" "$ORG")" "sin logo"
fi
rm -rf "$EMD" "$PAGE.other"

echo "Limpieza de catálogos de prueba"
post Configuration/Process_Program.php action=delete "id=$PGC" > /dev/null
for pair in "program_types:$PT" "organizations:$OU" "funding_units:$FU"; do
    cat_post "catalog=${pair%%:*}" "id=${pair##*:}" action=delete > /dev/null
done
check "Baja lógica de catálogos" "$(q "SELECT CONCAT((SELECT status FROM program_types WHERE id = ?), '|', (SELECT status FROM organizations WHERE id = ?), '|', (SELECT status FROM funding_units WHERE id = ?))" "$PT" "$OU" "$FU")" "inactive|inactive|inactive"

echo "Pantallas de error"
check "Dirección inexistente: pantalla 404 del sistema" "$(get no-existe-$TAG.php | cut -d' ' -f1)" "404"
grep -q "Página no encontrada" "$PAGE" && grep -q 'href="[^"]*PHP/Dashboard.php"' "$PAGE" && ok "La 404 con sesión ofrece volver al inicio" || bad "La 404 con sesión ofrece volver al inicio"
check "Código interno bloqueado con la misma pantalla" "$(get includes/bootstrap.php | cut -d' ' -f1)" "404"
grep -q "Página no encontrada" "$PAGE" && ok "Sin revelar que el archivo existe" || bad "Sin revelar que el archivo existe"
check "Plantilla ajena: pantalla 404" "$(get "PHP/Template_Preview.php?id=999999999" | cut -d' ' -f1)" "404"
check "Diploma sin sesión: pantalla 403" "$(curl -s -o "$PAGE" -w '%{http_code}' "$BASE_URL/PHP/Certificate_File.php?id=1")" "403"
grep -q "No tiene permiso" "$PAGE" && grep -q "Iniciar sesión" "$PAGE" && ok "La 403 sin sesión ofrece iniciar sesión" || bad "La 403 sin sesión ofrece iniciar sesión"
if [ "$BASE_URL" = "http://127.0.0.1:8080" ] || [ "$BASE_URL" = "http://localhost:8080" ]; then
    MAINT_ON=1; php database/maintenance.php on "Volvemos pronto $TAG" > /dev/null
    check "Mantenimiento: todo responde 503" "$(curl -s -o "$PAGE" -w '%{http_code}' "$BASE_URL/Login.php") $(curl -s -o /dev/null -w '%{http_code}' "$BASE_URL/Verify.php")" "503 503"
    grep -q "Volvemos pronto $TAG" "$PAGE" && ok "Mantenimiento muestra el aviso" || bad "Mantenimiento muestra el aviso"
    php database/maintenance.php off > /dev/null; MAINT_ON=
    check "Al salir de mantenimiento vuelve a funcionar" "$(curl -s -o /dev/null -w '%{http_code}' "$BASE_URL/Login.php")" "200"
    # Sesión vencida: se envejece el archivo de la sesión del servidor
    SID="$(awk '$6 == "ucla_session" {print $7}' "$JAR")"
    SFILE="$(php -r 'echo session_save_path() ?: sys_get_temp_dir();')/sess_$SID"
    if [ -n "$SID" ] && [ -w "$SFILE" ]; then
        perl -pi -e 's/last_activity\|i:\d+/last_activity|i:1/' "$SFILE"
        check "Sesión inactiva: vuelve al inicio de sesión" "$(get PHP/Dashboard.php)" "302 $BASE_URL/Login.php"
        get Login.php > /dev/null
        grep -q "se cerró por inactividad" "$PAGE" && ok "Explica que la sesión venció" || bad "Explica que la sesión venció"
        login_again=1
    fi
fi
if [ -n "${login_again:-}" ]; then
    t="$(login_token)"
    curl -s -b "$JAR" -c "$JAR" -o /dev/null --data-urlencode "csrf_token=$t" --data-urlencode "User=$TEST_USER" --data-urlencode "Password=$TEST_PASS" "$BASE_URL/Configuration/Login.php"
fi

echo "Recuperación de contraseña"
if grep -qE '^MAIL_DRIVER=log' .env 2>/dev/null; then
    RU="R$TAG"
    RMAIL="$(echo "r$TAG" | tr 'A-Z' 'a-z')@example.com"
    q "INSERT INTO users (User, User_Name, User_LastName, Email, Password, Level, Date, Status) VALUES (?, 'RECUPERA', 'PRUEBA', ?, ?, '2', CURDATE(), 'Active')" \
        "$RU" "$RMAIL" "$(php -r 'echo password_hash("Vieja-Clave-1", PASSWORD_DEFAULT);')" > /dev/null
    RID="$(q "SELECT Id_User FROM users WHERE User = ?" "$RU")"
    RJAR="$(mktemp)"
    rm -rf storage/mail
    rget() { curl -s -b "$RJAR" -c "$RJAR" -o "$PAGE" -w '%{http_code} %{redirect_url}' "$BASE_URL/$1"; }
    rcsrf() { rget "$1" > /dev/null; grep -o 'name="csrf_token" value="[a-f0-9]*"' "$PAGE" | head -1 | sed 's/.*value="//; s/"//'; }
    # El token CSRF es el de la sesión: se toma del inicio de sesión (tras un pedido, la recuperación muestra el aviso, sin formulario).
    forgot() { curl -s -b "$RJAR" -c "$RJAR" -o /dev/null -w '%{redirect_url}' --data-urlencode "csrf_token=$(rcsrf Login.php)" --data-urlencode "login=$1" "$BASE_URL/Configuration/Process_Forgot.php"; }
    mails() { ls storage/mail 2>/dev/null | wc -l | tr -d ' '; }
    last_link() { grep -ho 'Reset_Password.php?token=[a-f0-9]*' "$(ls -t storage/mail/*.eml | head -1)"; }
    reset() { curl -s -b "$RJAR" -c "$RJAR" -o /dev/null -w '%{redirect_url}' --data-urlencode "csrf_token=$(rcsrf "$1")" --data-urlencode "token=${1##*=}" \
        --data-urlencode "new_password=$2" --data-urlencode "confirm_password=$3" "$BASE_URL/Configuration/Process_Reset.php"; }

    rget Login.php > /dev/null
    check "El inicio de sesión enlaza la recuperación" "$(grep -c 'Forgot_Password.php' "$PAGE")" "1"
    check "La pantalla de recuperación carga" "$(rget Forgot_Password.php | cut -d' ' -f1)|$(grep -c 'Process_Forgot.php' "$PAGE")" "200|1"
    check "Un usuario inexistente recibe la misma respuesta y ningún correo" \
        "$(forgot "noexiste$TAG")|$(rget Forgot_Password.php > /dev/null; grep -c 'Revise su correo' "$PAGE")|$(mails)" "$BASE_URL/Forgot_Password.php|1|0"
    forgot "$RMAIL" > /dev/null
    LINK1="$(last_link)"
    check "Se envía un enlace al correo del usuario" "$(mails)|$(echo "$LINK1" | grep -c '^Reset_Password.php?token=[a-f0-9]\{64\}$')" "1|1"
    check "En la base queda solo la huella del enlace" "$(q "SELECT COUNT(*) FROM password_resets WHERE token_hash = ?" "${LINK1##*=}")|$(q "SELECT COUNT(*) FROM password_resets WHERE token_hash = SHA2(?, 256)" "${LINK1##*=}")" "0|1"
    sleep 1
    forgot "$RU" > /dev/null
    LINK2="$(last_link)"
    check "Pedir otro enlace anula el anterior" "$(rget "$LINK1" > /dev/null; grep -c 'Enlace no válido' "$PAGE")|$(rget "$LINK2" > /dev/null; grep -c 'Process_Reset.php' "$PAGE")" "1|1"
    check "Una contraseña débil se rechaza y el enlace sigue sirviendo" \
        "$(reset "$LINK2" 1234567890 1234567890)|$(q "SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND used_at IS NULL" "$RID")" "$BASE_URL/$LINK2|1"
    NEWPASS="Clave-Nueva-$RANDOM-ok"
    check "Con el enlace se elige la contraseña nueva" "$(reset "$LINK2" "$NEWPASS" "$NEWPASS")" "$BASE_URL/Login.php"
    check "La contraseña nueva queda guardada con hash" \
        "$(php -r 'echo password_verify($argv[1], $argv[2]) ? "sí" : "no";' "$NEWPASS" "$(q "SELECT Password FROM users WHERE Id_User = ?" "$RID")")" "sí"
    check "El enlace no sirve dos veces" "$(rget "$LINK2" > /dev/null; grep -c 'Enlace no válido' "$PAGE")" "1"
    check "Un enlace inventado no sirve" "$(rget "Reset_Password.php?token=$(printf '0%.0s' {1..64})" > /dev/null; grep -c 'Enlace no válido' "$PAGE")" "1"
    check "Queda en la auditoría" "$(q "SELECT COUNT(*) FROM audit_log WHERE entity = 'users' AND entity_id = ? AND action IN ('password_reset_requested', 'password_reset')" "$RID")" "3"
    before="$(mails)"
    forgot "$RU" > /dev/null; forgot "$RU" > /dev/null
    check "Más de 3 pedidos por hora no envían más correos" "$(( $(mails) - before ))" "1"
    q "UPDATE users SET Status = 'Inactive' WHERE Id_User = ?" "$RID" > /dev/null
    q "DELETE FROM password_resets WHERE user_id = ?" "$RID" > /dev/null
    before="$(mails)"
    forgot "$RU" > /dev/null
    check "Una cuenta inactiva no recibe enlace" "$(( $(mails) - before ))" "0"
    rm -f "$RJAR"
    rm -rf storage/mail
else
    echo "  (omitida: requiere MAIL_DRIVER=log en .env)"
fi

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
