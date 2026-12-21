# Guía de instalación en producción

Para el equipo que pone el sistema en un servidor de la UCLA. Para desarrollar en un equipo propio,
basta el **Inicio rápido** del [README](../README.md).

Lleva entre una y dos horas. Al final hay una [lista de comprobación](#9-comprobación-final) para
confirmar que todo quedó bien, y las [pruebas que debe hacer la UCLA](#13-pruebas-de-aceptación-de-la-ucla)
antes de emitir diplomas reales.

> **Instálelo primero como piloto.** El sistema se probó completo en un equipo de desarrollo (servidor
> de PHP y MariaDB 10.11). **Falta probar en un servidor real** las configuraciones de Apache y Nginx
> del punto 7 y el envío de correo por SMTP. Esas pruebas le corresponden al personal de la UCLA.

**Índice**

1. [Qué se necesita](#1-qué-se-necesita)
2. [Base de datos](#2-base-de-datos)
3. [Código y dependencias](#3-código-y-dependencias)
4. [Archivo `.env`](#4-archivo-env)
5. [Cargar la base](#5-cargar-la-base)
6. [Permisos de carpetas](#6-permisos-de-carpetas)
7. [Servidor web y PHP](#7-servidor-web-y-php)
8. [Primer inicio de sesión](#8-primer-inicio-de-sesión)
9. [Comprobación final](#9-comprobación-final)
10. [Respaldos](#10-respaldos)
11. [Actualizaciones](#11-actualizaciones)
12. [Problemas frecuentes](#12-problemas-frecuentes)
13. [Pruebas de aceptación de la UCLA](#13-pruebas-de-aceptación-de-la-ucla)

---

## 1. Qué se necesita

| Pieza | Versión | Notas |
|---|---|---|
| Servidor Linux | Ubuntu 22.04+, Debian 12+ o similar | Los ejemplos usan Ubuntu |
| Servidor web | Apache 2.4 o Nginx | Apache usa el `.htaccess` incluido; Nginx necesita la configuración del punto 7 |
| PHP | 8.1 o superior | Extensiones `gd`, `mysqli`, `mbstring`, `dom` y `fileinfo` |
| Base de datos | MariaDB 10.4+ o MySQL 8 | Con permiso para crear *triggers* (punto 2) |
| Composer | 2.x | Solo para instalar las dependencias |
| Dominio con **HTTPS** | — | Obligatorio: va impreso en el QR de cada diploma |

En Ubuntu:

```bash
sudo apt install apache2 mariadb-server php php-gd php-mysql php-mbstring php-xml php-fileinfo composer
```

> [!IMPORTANT]
> Decida el **dominio definitivo** antes de emitir el primer diploma real (por ejemplo,
> `https://diplomas.ucla.edu.ve`). Va impreso en el QR y no debe cambiar después: si cambia, los
> diplomas ya entregados solo se podrán verificar si la dirección anterior redirige a la nueva.

## 2. Base de datos

Se usan dos usuarios:

- **`ucla_app`**: el que usa el sistema todos los días. Solo lee y escribe datos.
- **`ucla_admin`**: el que aplica las migraciones (cambios de estructura). Debe **existir siempre**:
  los *triggers* que protegen los diplomas emitidos quedan a su nombre y dejan de funcionar si se
  borra.

Como administrador de MariaDB (`sudo mariadb`), cambiando las contraseñas:

```sql
CREATE DATABASE ucla_system CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

CREATE USER 'ucla_app'@'localhost' IDENTIFIED BY 'una-contraseña-larga-para-la-app';
GRANT SELECT, INSERT, UPDATE, DELETE ON ucla_system.* TO 'ucla_app'@'localhost';

CREATE USER 'ucla_admin'@'localhost' IDENTIFIED BY 'otra-contraseña-larga-para-migrar';
GRANT ALL PRIVILEGES ON ucla_system.* TO 'ucla_admin'@'localhost';

FLUSH PRIVILEGES;
```

Si el servidor tiene el registro binario activo (`log_bin`, habitual con réplicas), MariaDB no deja
crear *triggers* sin este ajuste. Agréguelo en `/etc/mysql/mariadb.conf.d/50-server.cnf`, en la
sección `[mysqld]`, y reinicie MariaDB:

```ini
log_bin_trust_function_creators = 1
```

## 3. Código y dependencias

```bash
sudo mkdir -p /var/www/diplomas
sudo chown "$USER" /var/www/diplomas
git clone https://github.com/rapanuti/Sistema-Consulta-UCLA.git /var/www/diplomas
cd /var/www/diplomas
composer install --no-dev --optimize-autoloader
```

`vendor/` no se copia desde otro equipo: se instala siempre con Composer en el servidor.

## 4. Archivo `.env`

```bash
cp .env.example .env
```

Complételo así (los valores entre `<…>` son suyos):

```ini
DB_HOST=127.0.0.1
DB_PORT=3306
DB_USER=ucla_app
DB_PASS=<contraseña de ucla_app>
DB_NAME=ucla_system

APP_DEBUG=0
APP_KEY=<pegue aquí el resultado del comando de abajo>
APP_TIMEZONE=America/Caracas

# Solo si el sistema va en una carpeta del dominio, p. ej. https://www.ucla.edu.ve/diplomas
APP_BASE_URL=

# Vacía: la dirección pública se define en el sistema, en «Ajustes» (punto 8)
PUBLIC_BASE_URL=

LINKEDIN_ORGANIZATION_ID=
SESSION_IDLE_MINUTES=120

# Correo para «¿Olvidó su contraseña?» (SMTP de la UCLA o de un servicio de envío)
MAIL_HOST=<servidor SMTP, p. ej. smtp.ucla.edu.ve>
MAIL_PORT=587
MAIL_ENCRYPTION=tls
MAIL_USERNAME=<usuario SMTP>
MAIL_PASSWORD=<contraseña SMTP>
MAIL_FROM=<remitente, p. ej. no-responder@ucla.edu.ve>
MAIL_FROM_NAME=Diplomas UCLA
```

Para generar `APP_KEY`:

```bash
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

- `APP_DEBUG` debe quedar en `0`: con `1`, cualquier error muestra detalles internos en pantalla.
- `.env` tiene contraseñas: que solo lo lean su dueño y el servidor web (punto 6).
- **Correo:** sin `MAIL_HOST`, la recuperación de contraseña queda desactivada y la pantalla
  «¿Olvidó su contraseña?» indica pedir una clave nueva a un administrador. Use un remitente que el
  servidor SMTP autorice (con SPF y DKIM del dominio), o los correos llegarán a «no deseado».
  Los enlaces que se envían usan la dirección pública de **Ajustes**: defínala primero (punto 8).

## 5. Cargar la base

Con el usuario `ucla_admin`, sin dejar su contraseña en el historial de la terminal:

```bash
mariadb -u ucla_admin -p ucla_system < ucla_system.sql
```

```bash
read -rsp "Contraseña de ucla_admin: " DB_PASS && export DB_PASS && echo
```

```bash
DB_USER=ucla_admin php database/migrate.php
```

```bash
DB_USER=ucla_admin php database/import_legacy.php
```

```bash
unset DB_PASS
```

`ucla_system.sql` trae solo la inicialización: las 14 unidades de la UCLA, los tipos de estudio
(diplomado, curso y taller), el usuario administrador inicial y el responsable del sistema. Los
programas, cohortes, aliadas, participantes y diplomas se cargan desde el sistema.

## 6. Permisos de carpetas

El servidor web (en Ubuntu, `www-data`) solo necesita **escribir** en `storage/`. Ahí quedan las
firmas, los logos, los fondos y los PDF de los diplomas.

```bash
cd /var/www/diplomas
sudo chown -R root:www-data .
sudo find . -type d -exec chmod 750 {} \;
sudo find . -type f -exec chmod 640 {} \;
sudo chown -R www-data:www-data storage
sudo chmod 640 .env
```

`storage/` está dentro del proyecto pero **no se publica**: el `.htaccess` y la configuración de
Nginx del punto 7 lo bloquean, igual que `includes/`, `database/`, `docs/`, `tests/` y `vendor/`.

## 7. Servidor web y PHP

### Apache

Active los módulos y cree el sitio en `/etc/apache2/sites-available/diplomas.conf`:

```bash
sudo a2enmod alias ssl headers
```

```apache
<VirtualHost *:80>
    ServerName diplomas.ucla.edu.ve
    Redirect permanent / https://diplomas.ucla.edu.ve/
</VirtualHost>

<VirtualHost *:443>
    ServerName diplomas.ucla.edu.ve
    DocumentRoot /var/www/diplomas

    <Directory /var/www/diplomas>
        AllowOverride All
        Require all granted
    </Directory>

    SSLEngine on
    SSLCertificateFile    /etc/letsencrypt/live/diplomas.ucla.edu.ve/fullchain.pem
    SSLCertificateKeyFile /etc/letsencrypt/live/diplomas.ucla.edu.ve/privkey.pem

    Header always set Strict-Transport-Security "max-age=31536000"
    Header always set X-Content-Type-Options "nosniff"
</VirtualHost>
```

```bash
sudo a2ensite diplomas && sudo systemctl reload apache2
```

`AllowOverride All` es necesario: sin él, Apache ignora el `.htaccess` y **publica** `.env`,
`storage/` y el resto del código interno.

### Nginx (en lugar de Apache)

Nginx no lee `.htaccess`. Esta configuración hace lo mismo (ajuste la versión de PHP-FPM):

```nginx
server {
    listen 443 ssl;
    server_name diplomas.ucla.edu.ve;
    root /var/www/diplomas;
    index Login.php;

    ssl_certificate     /etc/letsencrypt/live/diplomas.ucla.edu.ve/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/diplomas.ucla.edu.ve/privkey.pem;
    add_header Strict-Transport-Security "max-age=31536000" always;
    add_header X-Content-Type-Options "nosniff" always;

    error_page 400 403 404 405 /Error.php;

    # Código interno, configuración y documentos: no se publican.
    location ~ (^|/)\.                                      { return 404; }
    location ~ ^/(includes|database|docs|tests|storage|vendor)(/|$) { return 404; }
    location ~ \.(sql|md|sh|json|lock)$                      { return 404; }

    # Pantallas retiradas: llevan a su reemplazo.
    location = /PHP/Academic_Data.php          { return 301 /PHP/Catalogs.php; }
    location = /PHP/Academic_Consultation.php  { return 301 /PHP/Catalogs.php; }
    location = /PHP/Register_Study.php         { return 301 /PHP/Programs.php; }
    location = /PHP/Study_Information.php      { return 301 /PHP/Programs.php; }

    location ~ \.php$ {
        try_files $uri =404;
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
}

server {
    listen 80;
    server_name diplomas.ucla.edu.ve;
    return 301 https://$host$request_uri;
}
```

### En una carpeta del dominio

Si el sistema va en `https://www.ucla.edu.ve/diplomas` en lugar de un dominio propio:

- en `.env`, `APP_BASE_URL=/diplomas`;
- en `.htaccess`, anteponga `/diplomas` a cada `ErrorDocument`, `Redirect` y `RedirectMatch`
  (por ejemplo, `ErrorDocument 404 /diplomas/Error.php`).

### PHP

En el `php.ini` del servidor web (`/etc/php/8.x/apache2/php.ini` o `.../fpm/php.ini`):

```ini
upload_max_filesize = 4M      ; firmas, logos y fondos admiten hasta 2 MB; las planillas, 1 MB
post_max_size = 8M
memory_limit = 256M           ; los PDF se generan en el servidor
max_execution_time = 300      ; emitir un lote (hasta 300 diplomas) genera un PDF por diploma
date.timezone = America/Caracas
expose_php = Off
```

Reinicie Apache o PHP-FPM después de cambiarlo.

## 8. Primer inicio de sesión

1. Abra el dominio. Lleva al inicio de sesión.
2. Entre con el usuario inicial: **`root`**, clave **`root`**. El sistema **obliga a cambiarla** antes
   de abrir cualquier otra pantalla: use una frase larga y guárdela en un gestor de contraseñas.
   Esa clave inicial es pública (está en el README): **cámbiela antes de abrir el dominio al público**.
   En **Usuarios**, póngale también un correo real: viene sin uno válido y, sin él, `root` no puede
   recuperar su contraseña.
3. En **Ajustes**, escriba la **dirección pública** (el dominio con `https://`) o pulse «Usar la
   dirección actual». Sin ella, el sistema no emite diplomas.
4. En **Usuarios**, cree una cuenta **personal** para cada administrador y para cada persona que
   vaya a trabajar en el sistema, con los permisos de su organización y **un correo real**: es por
   donde recupera su contraseña si la olvida. Después, entre con la cuenta
   de otro administrador y desactive `root`, o guárdela solo para emergencias. (El sistema no deja
   desactivar la propia cuenta ni al único administrador.)
5. En **Catálogos**, revise los nombres de las organizaciones: vienen en mayúsculas y **sin tildes**
   («TECNOLOGIA») y se imprimen tal cual en el diploma. Corríjalos antes de emitir.
6. Cargue lo que necesita cada diploma:
   - **Logos**: el de la UCLA, el de cada organización y el de cada aliada.
   - **Firmantes**: nombre, cargo e imagen de la firma.
   - **Libros de registro**: uno abierto por organización que vaya a emitir.
   - **Aliadas**, si las hay, con su código y sus usuarios.
7. Antes de entregar diplomas reales, emita **uno de prueba** con el diseño oficial y que lo revise
   quien firma. Luego anúlelo con el motivo «Prueba».

## 9. Comprobación final

Desde cualquier equipo, cambiando el dominio. Cada línea debe responder lo indicado:

```bash
D=https://diplomas.ucla.edu.ve
for p in .env storage/ includes/bootstrap.php vendor/autoload.php ucla_system.sql docs/INSTALACION.md; do
  printf '%-28s %s\n' "/$p" "$(curl -s -o /dev/null -w '%{http_code}' "$D/$p")"   # debe ser 404
done
curl -s -o /dev/null -w 'Inicio:       %{http_code} → %{redirect_url}\n' "$D/"      # 200 o redirección a Login.php
curl -s -o /dev/null -w 'Verificación: %{http_code}\n' "$D/Verify.php"             # 200
curl -s -o /dev/null -w 'HTTP:         %{http_code} → %{redirect_url}\n' "http://${D#https://}/"  # 301 a https
```

En el sistema:

- [ ] Inició sesión con `root` y el sistema obligó a cambiar la clave.
- [ ] **Ajustes** muestra la dirección pública con `https://`, sin aviso de dirección local.
- [ ] «¿Olvidó su contraseña?» envió el enlace a un usuario de prueba, y con él se cambió la clave.
- [ ] Un diploma de prueba se emitió, su PDF se descarga y el QR abre la página de verificación.
- [ ] La búsqueda pública por cédula muestra el diploma de prueba.
- [ ] Hay un respaldo programado (punto 10) y ya se probó restaurarlo.

## 10. Respaldos

Respalde la base **y** la carpeta `storage/` juntas, cada día. Un PDF perdido no se puede
reemplazar por otro distinto: su huella está registrada.

Guarde este script como `/usr/local/bin/respaldo-diplomas` (ejecutable, dueño `root`):

```bash
#!/bin/bash
set -euo pipefail
DESTINO=/var/backups/diplomas
FECHA=$(date +%F)
mkdir -p "$DESTINO"
mariadb-dump --single-transaction --routines --triggers ucla_system | gzip > "$DESTINO/base-$FECHA.sql.gz"
tar -czf "$DESTINO/storage-$FECHA.tgz" -C /var/www/diplomas storage
find "$DESTINO" -type f -mtime +30 -delete   # conserva 30 días
```

Prográmelo a las 2:00 a. m. con `sudo crontab -e`:

```cron
0 2 * * * /usr/local/bin/respaldo-diplomas
```

Copie además los respaldos **fuera del servidor**. Un respaldo solo sirve si se probó restaurarlo:
hágalo al menos una vez en otro equipo.

## 11. Actualizaciones

```bash
cd /var/www/diplomas
php database/maintenance.php on "Actualizando el sistema. Volvemos en unos minutos."
sudo /usr/local/bin/respaldo-diplomas
git pull
composer install --no-dev --optimize-autoloader
```

```bash
read -rsp "Contraseña de ucla_admin: " DB_PASS && export DB_PASS && echo
DB_USER=ucla_admin php database/migrate.php
unset DB_PASS
php database/maintenance.php off
```

Mientras dura el mantenimiento, todas las páginas, incluida la verificación pública, muestran el
aviso: hágalo en un horario de poco uso. Si una migración falla, **no desactive el mantenimiento**: restaure el respaldo
del día y revise el error antes de reintentar.

## 12. Problemas frecuentes

| Qué pasa | Causa probable | Qué hacer |
|---|---|---|
| Se ve el contenido de `.env` o de `storage/` | Apache ignora el `.htaccess` | `AllowOverride All` en el sitio (punto 7) |
| «Algo salió mal» con un código | Error del servidor | Busque `[ucla] ref <código>` en el log de PHP o de Apache (`/var/log/apache2/error.log`) |
| No se generan los PDF | Memoria o permisos | `memory_limit = 256M` y `storage/` del usuario `www-data` |
| No se suben firmas o logos | Límite de subida de PHP | `upload_max_filesize` y `post_max_size` (punto 7) |
| La migración falla al crear un *trigger* | Registro binario activo | `log_bin_trust_function_creators = 1` (punto 2) |
| La fecha de emisión sale con un día de más | Zona horaria | `APP_TIMEZONE=America/Caracas` en `.env` |
| «Demasiados intentos fallidos» | 5 claves erróneas en 15 minutos | Esperar 15 minutos, o borrar `storage/ratelimit/` |
| El QR lleva a `localhost` o a otra dirección | Dirección pública mal definida | **Ajustes**, antes de emitir diplomas reales |
| No llega el correo de recuperación | SMTP mal configurado o remitente no autorizado | Busque «No se pudo enviar el correo» en el log de PHP; revise `MAIL_*`, el puerto y la carpeta de no deseado |
| «La recuperación por correo todavía no está activada» | Falta `MAIL_HOST` o la dirección pública | Complete `MAIL_*` en `.env` y la dirección en **Ajustes** |

## 13. Pruebas de aceptación de la UCLA

Las hace el personal de la UCLA en su servidor, con datos de prueba y **antes de emitir diplomas
reales**. Anote quién hizo cada una y la fecha. Si alguna falla, no pase a producción.

**Servidor** (quien instala)

- [ ] Las comprobaciones del [punto 9](#9-comprobación-final) responden lo indicado; sobre todo, `.env` y
      `storage/` dan 404.
- [ ] El sitio abre con `https://` y sin avisos del navegador.
- [ ] Se restauró un respaldo en otra base y el sistema abrió con esos datos.

**Acceso** (un administrador)

- [ ] `root` / `root` ya no funciona.
- [ ] «¿Olvidó su contraseña?» envía el correo a una cuenta real de la UCLA, llega a la bandeja de
      entrada (no a «no deseado») y el enlace abre el dominio correcto.
- [ ] Con el enlace se cambia la clave; la anterior deja de funcionar y el enlace no sirve otra vez.
- [ ] Un usuario de un decanato no puede abrir **Usuarios** ni **Ajustes**.

**Diplomas** (personal del decanato)

- [ ] Se registra un programa y una cohorte, y se cargan participantes a mano y con la planilla CSV.
- [ ] Se prepara el diseño oficial, con su fondo, sus logos y las firmas.
- [ ] Se emite un diploma de prueba: nombre, tildes, cédula, fechas, libro, folio y renglón correctos.
- [ ] Quien no aprobó no recibe diploma.
- [ ] Si hay una aliada, su usuario rechaza un diploma con motivo y avala otro.

**Verificación** (cualquier persona, desde un teléfono)

- [ ] El diploma **impreso** se escanea y el QR abre la página con «Diploma válido».
- [ ] Un código inventado responde que no existe.
- [ ] Al anular el diploma de prueba, la página muestra «Diploma anulado».

**Decisiones de la UCLA**

- [ ] Quien firma aprobó el diseño impreso.
- [ ] Se confirmó si el diploma necesita **reverso**: hoy el sistema genera una sola cara.
- [ ] La dirección pública es la definitiva: va impresa en el QR y no debe cambiar después.
