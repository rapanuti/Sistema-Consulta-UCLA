<div align="center">

<img src="Images/logo_UCLA.png" alt="Escudo de la UCLA" width="96">

# Sistema de Consulta UCLA

**Diplomas verificables para la Universidad Centroccidental «Lisandro Alvarado»**

Registra programas y cohortes, emite diplomas con firma, QR y número de registro,
y permite que cualquiera compruebe en segundos si un diploma es auténtico.

![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white)
![MariaDB 10.4+](https://img.shields.io/badge/MariaDB-10.4%2B-003545?logo=mariadb&logoColor=white)
![Bootstrap 5](https://img.shields.io/badge/Bootstrap-5-7952B3?logo=bootstrap&logoColor=white)
![Sin framework](https://img.shields.io/badge/framework-ninguno-lightgrey)
![Pruebas](https://img.shields.io/badge/pruebas-391%20comprobaciones-2ea44f)

[Funcionalidades](#-funcionalidades) ·
[Cómo funciona](#-cómo-funciona) ·
[Inicio rápido](#-inicio-rápido) ·
[Configuración](#-configuración) ·
[Pruebas](#-pruebas) ·
[Documentación](#-documentación)

</div>

---

## 🎓 ¿Qué es?

La **UCLA** es siempre la institución principal de cada diploma. A su lado participan:

| Quién | Qué hace |
|---|---|
| 🏛️ **Organizaciones de la universidad** | Decanatos, direcciones, rectorado… Ofrecen los programas. |
| 🤝 **Organizaciones aliadas** | Academias acreditadas con código único. Dictan cursos y los **avalan**; cada una decide si su aval es obligatorio. |
| 🧩 **Coorganizadores** | Fundaciones y asociaciones que organizan junto con la UCLA. No avalan. |

La UCLA también puede emitir diplomas sola, sin ninguna aliada.

## ✨ Funcionalidades

<table>
<tr>
<td width="50%" valign="top">

**🖋️ Diseño de diplomas**
- Plantillas base por organización
- Diseño propio por cohorte, con elementos que se arrastran: textos con campos (`{nombre}`, `{horas}`…), firmas, logos y QR
- Versiones: un diseño guardado no se modifica
- Dos bancos de firmas: académicas y de cada aliada

</td>
<td width="50%" valign="top">

**📜 Emisión**
- Participantes uno a uno o por CSV
- Ficha de cada estudiante: búsqueda por cédula o nombre, inscripciones, diplomas y corrección de datos
- Aval en el portal propio de cada aliada
- Emisión en lote, todo o nada
- Libro, folio y renglón; número de registro `ORG-AÑO-00001`
- Cada cohorte guarda el N.º de registro de su estudio, que puede ir impreso (`{registro_estudio}`) y se muestra al verificar
- PDF con QR y huella SHA-256
- Anulación con motivo y reemisión enlazada

</td>
</tr>
<tr>
<td valign="top">

**🔎 Verificación pública**
- Por QR, enlace o código impreso (`XXXX-XXXX-XX`)
- Estado claro: válido o anulado, con fecha
- Cédula enmascarada (`V-•••••162`)
- Descargar PDF, agregar a LinkedIn y copiar enlace
- Búsqueda por cédula completa, con límite por IP

</td>
<td valign="top">

**🛡️ Seguridad y trazabilidad**
- CSRF, contraseñas con hash, consultas preparadas
- Permisos por institución, organización o aliada
- Diplomas emitidos y bitácora inmutables
- Pantallas de error con código de referencia
- Cierre de sesión por inactividad y modo mantenimiento
- Cambio obligatorio de la clave inicial y bloqueo de 15 minutos tras 5 intentos fallidos

</td>
</tr>
</table>

## 🔄 Cómo funciona

```mermaid
flowchart LR
    A[Programa y cohorte] --> B[Participantes]
    B --> C[Diseño del diploma]
    C --> D[Preparar diplomas]
    D -->|aval obligatorio| E[Portal de la aliada]
    E -->|avala| F[Listos]
    E -->|rechaza con motivo| D
    D -->|sin aval| F
    F --> G[Emitir: libro, folio y PDF con QR]
    G --> H[Verificación pública]
```

Cada diploma emitido guarda una copia de todo lo que dice (datos, diseño, firmas y logos),
así que su PDF se puede volver a dibujar idéntico aunque después cambien los datos.

## 🗺️ Estado

| Etapa | Contenido | |
|---|---|:-:|
| **0** · Estabilización | Seguridad, errores corregidos, tema tipo macOS | ✅ |
| **1** · Modelo de datos | Esquema nuevo, importador repetible, certificados y bitácora inmutables | ✅ |
| **2.1** · Modelo de diplomas | Aliadas con código, usuarios de aliadas, dos bancos de firmas, aval | ✅ |
| **2.2** · Administración | Aliadas, usuarios, firmantes, programas, cohortes y participantes | ✅ |
| **2.3** · Diseñador | Plantillas base y diseño por cohorte con versiones | ✅ |
| **2.4** · Emisión | Libros de registro, aval, emisión en lote, PDF, anulación y reemisión | ✅ |
| **2.5** · Parte pública | Verificación, LinkedIn y búsqueda por cédula | ✅ |
| **2.6** · Pantallas de error | 404, 403, 500, sesión vencida y mantenimiento | ✅ |
| Logos | UCLA, organizaciones y aliadas | ✅ |
| Retiro de lo heredado | Catálogos y programas en el modelo nuevo | ✅ |
| Ajustes | Dirección pública del QR, definida por quien instala el sistema | ✅ |
| Acceso seguro | Cambio obligatorio de la clave inicial, bloqueo tras intentos fallidos, cambio de la propia contraseña y recuperación por correo con enlace de un solo uso | ✅ |
| Estudiantes | Búsqueda por cédula, nombre o correo; ficha con inscripciones y diplomas; corrección de datos | ✅ |
| Ayuda | Recorridos animados por tarea (sin video: réplica de la pantalla, cursor y subtítulos) y botón «¿Cómo se hace?» en las pantallas principales: inscribir participantes (con carga masiva por planilla), diseñar el diploma, preparar y emitir, avalar (aliadas), buscar y corregir un estudiante, y verificar un diploma. Este último también es público (`Verify_Guide.php`), enlazado desde Verificar y Buscar | ✅ |

> [!IMPORTANT]
> **Al instalarlo**, un administrador debe definir la **dirección pública** del sistema en
> **Ajustes**: va impresa en el QR de cada diploma y no debe cambiar después. Hasta entonces,
> el sistema no emite diplomas.

## 🚀 Inicio rápido

**Requisitos:** PHP 8.1+ con `gd`, `mysqli`, `mbstring`, `dom` y `fileinfo` · Composer 2 · MariaDB 10.4+ (o MySQL 8) · Docker (opcional).

**1. Base de datos** (con Docker):

```bash
docker run -d --name ucla-db -p 127.0.0.1:3307:3306 \
  -e MARIADB_ROOT_PASSWORD=ucla_dev -e MARIADB_DATABASE=ucla_system \
  -v "$PWD/ucla_system.sql:/docker-entrypoint-initdb.d/ucla_system.sql:ro" mariadb:10.11
```

`ucla_system.sql` trae **solo la inicialización**: las 14 unidades de la UCLA (decanatos y
direcciones), los tipos de estudio (diplomado, curso y taller), el usuario administrador y
el responsable del sistema. No trae programas, cohortes, aliadas, participantes ni diplomas:
se cargan desde el sistema.

**2. Configuración:** copie `.env.example` como `.env` y complete la base
(con el contenedor anterior: puerto `3307`, usuario `root`, clave `ucla_dev`).

```bash
cp .env.example .env
```

**3. Dependencias:**

```bash
composer install
```

**4. Migraciones e importación** al modelo nuevo:

```bash
php database/migrate.php
php database/import_legacy.php
```

**5. Servidor:**

```bash
php -S 127.0.0.1:8080 router.php
```

Abra <http://127.0.0.1:8080> y entre con el usuario inicial (`root`, clave `root`).
El sistema **obliga a cambiar esa contraseña** al entrar por primera vez, antes de abrir cualquier
otra pantalla. Cada usuario puede cambiar la suya después desde su nombre, arriba a la derecha.

**6. Dirección pública:** en **Ajustes**, escriba la dirección donde quedó publicado el sistema
(o use «Usar la dirección actual»). Sin ella no se emiten diplomas.

<details>
<summary><b>Sobre el importador y las migraciones</b></summary>

<br>

- El importador se puede repetir: agrega lo que falte y **no toca lo ya importado**, porque los datos
  se corrigen en el modelo nuevo. `--refresh` vuelve a copiar todo desde las tablas heredadas y pisa
  esas correcciones: úselo solo sobre una base nueva. `--dry-run` muestra qué haría sin guardar.
- En un servidor con datos, **respalde la base antes de migrar**: MariaDB no deshace los cambios de
  estructura, y una migración que falla a mitad deja la base a medio cambiar.

</details>

## ⚙️ Configuración

Variables de `.env`:

| Variable | Para qué sirve |
|---|---|
| `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS`, `DB_NAME` | Conexión a la base de datos |
| `PUBLIC_BASE_URL` | Opcional. Lo normal es definir la dirección pública en **Ajustes**; si se escribe aquí, manda sobre Ajustes |
| `APP_BASE_URL` | Carpeta del sitio si no está en la raíz del dominio (p. ej. `/diplomas`) |
| `SESSION_IDLE_MINUTES` | Minutos sin actividad antes de cerrar la sesión (120 por defecto) |
| `LINKEDIN_ORGANIZATION_ID` | Número de la página de la UCLA en LinkedIn, para mostrar su logo en el perfil |
| `APP_DEBUG` | `1` solo en desarrollo: muestra el detalle de los errores |
| `APP_KEY` | Texto largo al azar, propio de cada instalación |
| `APP_TIMEZONE` | Zona horaria de las fechas de emisión (`America/Caracas` por defecto) |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_ENCRYPTION`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM`, `MAIL_FROM_NAME` | Correo SMTP para recuperar contraseñas. Sin `MAIL_HOST`, la recuperación queda desactivada |
| `MAIL_DRIVER` | `log` guarda los correos en `storage/mail/` en vez de enviarlos (solo desarrollo y pruebas) |

## 🧰 Operación

**Modo mantenimiento**, antes de migrar o restaurar la base en un servidor con usuarios:

```bash
php database/maintenance.php on "Volvemos a las 3:00 p. m."
```

```bash
php database/maintenance.php off
```

**Errores:** si un usuario ve «Algo salió mal», la pantalla le da un **código de referencia**.
Búsquelo en el log de PHP como `[ucla] ref <código>` para ver el error técnico.

**Intentos fallidos:** tras 5 contraseñas erróneas de un mismo usuario desde un mismo equipo (o 20
desde una misma dirección), el inicio de sesión se bloquea 15 minutos y queda en la bitácora. Para
desbloquear antes, borre `storage/ratelimit/`.

**Respaldos:** respalde la base **y** la carpeta `storage/` juntas. Ahí están las firmas, los logos y
los PDF de los diplomas emitidos; un PDF perdido no se puede reemplazar por otro distinto.

## 🧪 Pruebas

Con el servidor en marcha. Crean registros de prueba con el prefijo `ZZ`: úselas solo en desarrollo.

```bash
./tests/smoke.sh
```

```bash
php tests/db_test.php
```

| Prueba | Qué recorre | Comprobaciones |
|---|---|:-:|
| `smoke.sh` | Todas las pantallas por HTTP, de punta a punta: permisos, emisión, PDF, verificación pública, errores | 318 |
| `db_test.php` | Reglas del modelo, restricciones de la base e importación | 73 |

`db_test.php` también sirve contra otra base: `DB_PORT=3308 DB_PASS=… php tests/db_test.php`.

<details>
<summary><b>Volver a una base limpia después de las pruebas</b></summary>

<br>

Las pruebas dejan registros con el prefijo `ZZ`. Para volver a la inicialización (con el contenedor
del inicio rápido; **borra todo lo cargado**):

```bash
docker exec ucla-db mariadb -uroot -pucla_dev -e "DROP DATABASE ucla_system; CREATE DATABASE ucla_system CHARACTER SET utf8mb4"
docker exec -i ucla-db mariadb -uroot -pucla_dev ucla_system < ucla_system.sql
php database/migrate.php && php database/import_legacy.php
```

Los archivos cargados (firmas, logos, fondos y PDF) quedan en `storage/`: bórrelos también, salvo
`storage/fonts`.

</details>

## 📁 Estructura

```text
├── Login.php · Forgot_Password.php · Reset_Password.php   Inicio de sesión y recuperación de la contraseña
├── Verify.php · Search.php · Verify_Guide.php   Páginas públicas
├── PHP/              Pantallas del panel y del portal de aliadas
├── Configuration/    Procesadores de formularios (solo POST con token CSRF)
├── includes/         Arranque, permisos, auditoría, errores y lógica de cada pantalla
├── database/         Migraciones, importador y modo mantenimiento
├── CSS/ · JS/        Estilos (tema macos.css) y comportamiento
├── storage/          Firmas, logos y PDF emitidos (no se publica ni va a git)
├── vendor/           Dependencias de Composer (no va a git)
├── tests/            Prueba de humo y pruebas de base de datos
└── docs/             Instalación, diagnóstico, modelo de datos y plan
```

<details>
<summary><b>Despliegue con Apache</b></summary>

<br>

La instalación completa en un servidor, paso a paso (Apache o Nginx, HTTPS, permisos, respaldos y
actualizaciones), está en **[`docs/INSTALACION.md`](docs/INSTALACION.md)**. En resumen:

- `.htaccess` impide servir `.env`, `includes/`, `database/`, `docs/`, `tests/`, `storage/`, `vendor/`,
  los `.sql` y los archivos de Composer, y muestra las pantallas de error del sistema.
- Si el sitio no está en la raíz del dominio, anteponga su carpeta en `ErrorDocument` y en los `Redirect`
  de `.htaccess`.
- El servidor necesita permiso de escritura en `storage/`.
- Las páginas públicas (`Verify.php` y `Search.php`) tienen un límite de consultas por dirección IP,
  guardado en `storage/ratelimit/` (solo una huella de la IP, nunca la IP).

</details>

## 📚 Documentación

| Documento | Contenido |
|---|---|
| [`docs/INSTALACION.md`](docs/INSTALACION.md) | **Instalación en producción**: servidor, base, HTTPS, permisos, respaldos y actualizaciones |
| [`docs/DIAGNOSTICO.md`](docs/DIAGNOSTICO.md) | Errores encontrados y análisis académico y archivístico |
| [`docs/MODELO_DATOS.md`](docs/MODELO_DATOS.md) | Tablas, diagrama y correspondencia con las tablas heredadas |
| [`docs/PLAN_FASE_2.md`](docs/PLAN_FASE_2.md) | Requisitos, etapas y decisiones de la fase 2 |

## 👥 Autoría

- **Luisana** — base original del sistema.
- **Oswaldo Anzola** — estabilización, modelo de diplomas verificables y fase 2.

<div align="center">
<sub>Universidad Centroccidental «Lisandro Alvarado» · Barquisimeto, Venezuela</sub>
</div>
