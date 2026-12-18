-- Fase 1: modelo de datos para diplomas verificables multi-organización.
--
-- Se crea JUNTO a las tablas actuales (study_types, attached_units, studies, ...), que
-- siguen usando las pantallas hasta que se porten. Los datos se copian con
-- `php database/import_legacy.php`, que se puede repetir.
--
-- Convenciones:
--   * nombres en inglés y snake_case; textos de interfaz en español;
--   * created_at / updated_at en todas las tablas, created_by / updated_by donde hay edición;
--   * status para catálogos (se desactivan, no se borran);
--   * legacy_* guarda el id de la tabla vieja de origen (trazabilidad de la importación);
--   * compatible con MariaDB 10.4 (versión del servidor original);
--   * misma intercalación que las tablas heredadas (utf8mb4_general_ci) para poder cruzarlas.
--
-- Detalle y diagrama: docs/MODELO_DATOS.md

-- ---------------------------------------------------------------------------
-- Institución y organizaciones
-- ---------------------------------------------------------------------------

CREATE TABLE institutions (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    short_name      VARCHAR(20)  NOT NULL,
    name            VARCHAR(200) NOT NULL,
    tax_id          VARCHAR(20)  NULL COMMENT 'RIF',
    website         VARCHAR(200) NULL,
    logo_path       VARCHAR(255) NULL,
    verify_base_url VARCHAR(200) NULL COMMENT 'URL pública de verificación, p. ej. https://certificados.ucla.edu.ve/v/',
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_institutions_short_name (short_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Institución dueña del sistema (UCLA)';

CREATE TABLE organizations (
    id                       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    institution_id           INT UNSIGNED NOT NULL,
    parent_id                INT UNSIGNED NULL COMMENT 'Dependencia jerárquica (p. ej. coordinación dentro de un decanato)',
    code                     VARCHAR(10)  NOT NULL COMMENT 'Siglas usadas en los códigos (CEE, DC, ...)',
    name                     VARCHAR(150) NOT NULL,
    kind                     ENUM('rectorado','vicerrectorado','decanato','direccion','coordinacion','externa','otra') NOT NULL DEFAULT 'otra',
    email                    VARCHAR(150) NULL,
    logo_path                VARCHAR(255) NULL,
    linkedin_organization_id VARCHAR(30)  NULL COMMENT 'Id de la página de empresa en LinkedIn (para "Agregar a mi perfil")',
    status                   ENUM('active','inactive') NOT NULL DEFAULT 'active',
    legacy_unit_id           INT NULL,
    created_at               DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at               DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_by               INT NULL,
    updated_by               INT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_organizations_code (institution_id, code),
    UNIQUE KEY uq_organizations_legacy (legacy_unit_id),
    KEY ix_organizations_parent (parent_id),
    CONSTRAINT fk_organizations_institution FOREIGN KEY (institution_id) REFERENCES institutions (id),
    CONSTRAINT fk_organizations_parent FOREIGN KEY (parent_id) REFERENCES organizations (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Decanatos, direcciones y demás entes que emiten diplomas (antes attached_units)';

-- Usuarios: se reutiliza la tabla `users` existente (Id_User). Permisos por organización:
CREATE TABLE memberships (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id         INT NOT NULL,
    organization_id INT UNSIGNED NULL COMMENT 'NULL = toda la institución',
    scope_key       INT UNSIGNED AS (IFNULL(organization_id, 0)) PERSISTENT COMMENT 'Para la unicidad con NULL',
    role            ENUM('admin','issuer','viewer') NOT NULL COMMENT 'admin: todo; issuer: registra y emite; viewer: consulta',
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by      INT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_memberships (user_id, scope_key),
    KEY ix_memberships_org (organization_id),
    CONSTRAINT fk_memberships_user FOREIGN KEY (user_id) REFERENCES users (Id_User),
    CONSTRAINT fk_memberships_org FOREIGN KEY (organization_id) REFERENCES organizations (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Qué puede hacer cada usuario y en qué organización';

-- ---------------------------------------------------------------------------
-- Personas (estudiantes, responsables, firmantes): una sola ficha por documento
-- ---------------------------------------------------------------------------

CREATE TABLE persons (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    document_type      ENUM('V','E','P','J','G') NOT NULL COMMENT 'V venezolano, E extranjero, P pasaporte, J jurídico, G gubernamental',
    document_number    VARCHAR(20)  NOT NULL,
    first_name         VARCHAR(60)  NOT NULL,
    middle_name        VARCHAR(60)  NULL,
    last_name          VARCHAR(60)  NOT NULL,
    second_last_name   VARCHAR(60)  NULL,
    birth_date         DATE         NULL,
    gender             ENUM('F','M','O') NULL,
    email              VARCHAR(150) NULL,
    phone              VARCHAR(20)  NULL,
    notes              TEXT         NULL,
    legacy_responsible_id INT NULL,
    legacy_student_id     INT NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_by         INT NULL,
    updated_by         INT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_persons_document (document_type, document_number),
    UNIQUE KEY uq_persons_legacy_responsible (legacy_responsible_id),
    UNIQUE KEY uq_persons_legacy_student (legacy_student_id),
    KEY ix_persons_last_name (last_name, first_name),
    KEY ix_persons_email (email),
    CONSTRAINT ck_persons_document CHECK (document_number REGEXP '^[0-9A-Z]{4,20}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Ficha única de persona (antes responsibles y student, duplicadas)';

-- ---------------------------------------------------------------------------
-- Aliados (antes associates) y sus representantes (antes responsible_associates)
-- ---------------------------------------------------------------------------

CREATE TABLE partners (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    institution_id      INT UNSIGNED NOT NULL,
    name                VARCHAR(150) NOT NULL,
    notes               TEXT NULL,
    status              ENUM('active','inactive') NOT NULL DEFAULT 'active',
    legacy_associate_id INT NULL,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_by          INT NULL,
    updated_by          INT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_partners_name (institution_id, name),
    UNIQUE KEY uq_partners_legacy (legacy_associate_id),
    CONSTRAINT fk_partners_institution FOREIGN KEY (institution_id) REFERENCES institutions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Entes coorganizadores o avales externos (fundaciones, asociaciones)';

CREATE TABLE partner_contacts (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    partner_id    INT UNSIGNED NOT NULL,
    person_id     INT UNSIGNED NOT NULL,
    role_title    VARCHAR(100) NULL,
    status        ENUM('active','inactive') NOT NULL DEFAULT 'active',
    legacy_ra_id  INT NULL,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_partner_contacts (partner_id, person_id),
    UNIQUE KEY uq_partner_contacts_legacy (legacy_ra_id),
    CONSTRAINT fk_partner_contacts_partner FOREIGN KEY (partner_id) REFERENCES partners (id),
    CONSTRAINT fk_partner_contacts_person FOREIGN KEY (person_id) REFERENCES persons (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Persona responsable por un aliado';

-- ---------------------------------------------------------------------------
-- Catálogos heredados cuyo uso se conserva tal cual
-- ---------------------------------------------------------------------------

CREATE TABLE academies (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    institution_id    INT UNSIGNED NOT NULL,
    number            VARCHAR(20)  NOT NULL,
    name              VARCHAR(100) NOT NULL,
    status            ENUM('active','inactive') NOT NULL DEFAULT 'active',
    legacy_academy_id INT NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_academies_number (institution_id, number),
    UNIQUE KEY uq_academies_legacy (legacy_academy_id),
    CONSTRAINT fk_academies_institution FOREIGN KEY (institution_id) REFERENCES institutions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Antes academy. Significado institucional por confirmar (ver docs/MODELO_DATOS.md)';

CREATE TABLE funding_units (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    institution_id     INT UNSIGNED NOT NULL,
    code               VARCHAR(10)  NOT NULL,
    name               VARCHAR(150) NOT NULL,
    status             ENUM('active','inactive') NOT NULL DEFAULT 'active',
    legacy_resource_id INT NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_funding_units_code (institution_id, code),
    UNIQUE KEY uq_funding_units_legacy (legacy_resource_id),
    CONSTRAINT fk_funding_units_institution FOREIGN KEY (institution_id) REFERENCES institutions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Unidades generadoras de recursos (antes unit_resources); ahora se pueden asociar a una cohorte';

-- ---------------------------------------------------------------------------
-- Oferta académica: tipo de programa -> programa -> cohorte
-- ---------------------------------------------------------------------------

CREATE TABLE program_types (
    id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    institution_id       INT UNSIGNED NOT NULL,
    code                 VARCHAR(10)  NOT NULL COMMENT 'DIP, CUR, T, ...',
    name                 VARCHAR(60)  NOT NULL,
    certificate_title    VARCHAR(100) NULL COMMENT 'Texto en el diploma, p. ej. "Certificado de aprobación"',
    status               ENUM('active','inactive') NOT NULL DEFAULT 'active',
    legacy_study_type_id INT NULL,
    created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_program_types_code (institution_id, code),
    UNIQUE KEY uq_program_types_legacy (legacy_study_type_id),
    CONSTRAINT fk_program_types_institution FOREIGN KEY (institution_id) REFERENCES institutions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Curso, diplomado, taller... (antes study_types)';

CREATE TABLE programs (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id INT UNSIGNED NOT NULL,
    program_type_id INT UNSIGNED NOT NULL,
    code            VARCHAR(30)  NULL,
    name            VARCHAR(200) NOT NULL,
    description     TEXT NULL,
    content         TEXT NULL COMMENT 'Contenido programático',
    competencies    TEXT NULL,
    total_hours     SMALLINT UNSIGNED NULL,
    credits         DECIMAL(5,2) NULL,
    status          ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_by      INT NULL,
    updated_by      INT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_programs_name (organization_id, program_type_id, name),
    UNIQUE KEY uq_programs_code (organization_id, code),
    KEY ix_programs_type (program_type_id),
    CONSTRAINT fk_programs_org FOREIGN KEY (organization_id) REFERENCES organizations (id),
    CONSTRAINT fk_programs_type FOREIGN KEY (program_type_id) REFERENCES program_types (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Lo que se ofrece (el diplomado), independiente de cuántas veces se dicte';

CREATE TABLE cohorts (
    id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    program_id           INT UNSIGNED NOT NULL,
    code                 VARCHAR(80)  NOT NULL COMMENT 'Código permanente; no cambia aunque se editen otros datos',
    cohort_number        SMALLINT UNSIGNED NOT NULL,
    year                 SMALLINT UNSIGNED NOT NULL,
    period_label         VARCHAR(20)  NULL COMMENT 'Opcional: 2026-I, 2026-II...',
    starts_on            DATE NULL,
    ends_on              DATE NULL,
    modality             ENUM('presencial','virtual','mixta') NULL,
    hours                SMALLINT UNSIGNED NOT NULL,
    academy_id           INT UNSIGNED NULL,
    funding_unit_id      INT UNSIGNED NULL,
    partner_id           INT UNSIGNED NULL COMMENT 'Aliado coorganizador',
    partner_contact_id   INT UNSIGNED NULL,
    reference_document   VARCHAR(20)  NULL COMMENT 'Antes studies.Identification_Document (forma parte del código heredado)',
    notes                TEXT NULL,
    status               ENUM('planned','open','closed','cancelled') NOT NULL DEFAULT 'open',
    legacy_study_id      INT NULL,
    created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_by           INT NULL,
    updated_by           INT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cohorts_code (code),
    UNIQUE KEY uq_cohorts_number (program_id, year, cohort_number),
    UNIQUE KEY uq_cohorts_legacy (legacy_study_id),
    KEY ix_cohorts_year (year),
    CONSTRAINT fk_cohorts_program FOREIGN KEY (program_id) REFERENCES programs (id),
    CONSTRAINT fk_cohorts_academy FOREIGN KEY (academy_id) REFERENCES academies (id),
    CONSTRAINT fk_cohorts_funding FOREIGN KEY (funding_unit_id) REFERENCES funding_units (id),
    CONSTRAINT fk_cohorts_partner FOREIGN KEY (partner_id) REFERENCES partners (id),
    CONSTRAINT fk_cohorts_partner_contact FOREIGN KEY (partner_contact_id) REFERENCES partner_contacts (id),
    CONSTRAINT ck_cohorts_dates CHECK (ends_on IS NULL OR starts_on IS NULL OR ends_on >= starts_on),
    CONSTRAINT ck_cohorts_year CHECK (year BETWEEN 1962 AND 2155),
    CONSTRAINT ck_cohorts_hours CHECK (hours > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Cada vez que se dicta un programa (antes cada fila de studies)';

-- ---------------------------------------------------------------------------
-- Firmantes
-- ---------------------------------------------------------------------------

CREATE TABLE signers (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id INT UNSIGNED NOT NULL,
    person_id       INT UNSIGNED NOT NULL,
    position_title  VARCHAR(150) NOT NULL COMMENT 'Cargo tal como sale en el diploma',
    signature_path  VARCHAR(255) NULL COMMENT 'Imagen de la firma',
    valid_from      DATE NULL,
    valid_until     DATE NULL,
    status          ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_by      INT NULL,
    updated_by      INT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_signers (organization_id, person_id, position_title),
    CONSTRAINT fk_signers_org FOREIGN KEY (organization_id) REFERENCES organizations (id),
    CONSTRAINT fk_signers_person FOREIGN KEY (person_id) REFERENCES persons (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Autoridades que firman diplomas, con su cargo y vigencia';

CREATE TABLE cohort_signers (
    cohort_id     INT UNSIGNED NOT NULL,
    signer_id     INT UNSIGNED NOT NULL,
    sort_order    TINYINT UNSIGNED NOT NULL DEFAULT 1,
    display_title VARCHAR(150) NULL COMMENT 'Si se quiere un cargo distinto al del firmante en este diploma',
    PRIMARY KEY (cohort_id, signer_id),
    CONSTRAINT fk_cohort_signers_cohort FOREIGN KEY (cohort_id) REFERENCES cohorts (id),
    CONSTRAINT fk_cohort_signers_signer FOREIGN KEY (signer_id) REFERENCES signers (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Quiénes firman los diplomas de cada cohorte y en qué orden';

-- ---------------------------------------------------------------------------
-- Inscripción y resultado
-- ---------------------------------------------------------------------------

CREATE TABLE enrollments (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    cohort_id          INT UNSIGNED NOT NULL,
    person_id          INT UNSIGNED NOT NULL,
    participation      ENUM('participant','speaker','facilitator','organizer') NOT NULL DEFAULT 'participant',
    outcome            ENUM('pending','approved','attended','not_approved','withdrawn') NOT NULL DEFAULT 'pending',
    grade              DECIMAL(5,2) NULL,
    attendance_percent DECIMAL(5,2) NULL,
    completed_on       DATE NULL,
    notes              TEXT NULL,
    legacy_student_studies_id INT NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_by         INT NULL,
    updated_by         INT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_enrollments (cohort_id, person_id, participation),
    UNIQUE KEY uq_enrollments_legacy (legacy_student_studies_id),
    KEY ix_enrollments_person (person_id),
    CONSTRAINT fk_enrollments_cohort FOREIGN KEY (cohort_id) REFERENCES cohorts (id),
    CONSTRAINT fk_enrollments_person FOREIGN KEY (person_id) REFERENCES persons (id),
    CONSTRAINT ck_enrollments_attendance CHECK (attendance_percent IS NULL OR attendance_percent BETWEEN 0 AND 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Participación de una persona en una cohorte y su resultado';

-- ---------------------------------------------------------------------------
-- Plantillas y certificados
-- ---------------------------------------------------------------------------

CREATE TABLE certificate_templates (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id INT UNSIGNED NULL COMMENT 'NULL = plantilla institucional disponible para todas',
    program_type_id INT UNSIGNED NULL COMMENT 'NULL = sirve para cualquier tipo',
    name            VARCHAR(100) NOT NULL,
    version         SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    layout          LONGTEXT NOT NULL COMMENT 'JSON: tamaño, fondo, posiciones, tipografías y textos; los datos base son obligatorios',
    background_path VARCHAR(255) NULL,
    is_active       TINYINT(1) NOT NULL DEFAULT 1,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by      INT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_templates_version (organization_id, name, version),
    CONSTRAINT fk_templates_org FOREIGN KEY (organization_id) REFERENCES organizations (id),
    CONSTRAINT fk_templates_type FOREIGN KEY (program_type_id) REFERENCES program_types (id),
    CONSTRAINT ck_templates_layout CHECK (JSON_VALID(layout))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Diseños de diploma. Una versión no se edita: se crea la siguiente';

CREATE TABLE registry_books (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    organization_id  INT UNSIGNED NOT NULL,
    book_number      SMALLINT UNSIGNED NOT NULL,
    folios           SMALLINT UNSIGNED NOT NULL DEFAULT 200,
    lines_per_folio  TINYINT UNSIGNED NOT NULL DEFAULT 20,
    opened_on        DATE NOT NULL,
    closed_on        DATE NULL,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by       INT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_registry_books (organization_id, book_number),
    CONSTRAINT fk_registry_books_org FOREIGN KEY (organization_id) REFERENCES organizations (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Libros de registro de títulos (libro / folio / renglón)';

CREATE TABLE certificates (
    id                      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    public_id               CHAR(36)    NOT NULL COMMENT 'UUID para la URL pública de verificación',
    verification_code       VARCHAR(16) NOT NULL COMMENT 'Código corto impreso en el diploma',
    registration_number     VARCHAR(40) NOT NULL COMMENT 'Número de registro institucional',
    enrollment_id           INT UNSIGNED NOT NULL,
    template_id             INT UNSIGNED NOT NULL,
    registry_book_id        INT UNSIGNED NOT NULL,
    folio                   SMALLINT UNSIGNED NOT NULL,
    line                    TINYINT UNSIGNED NOT NULL,
    issued_on               DATE NOT NULL,
    completed_on            DATE NULL,
    snapshot                LONGTEXT NOT NULL COMMENT 'JSON congelado con todo lo que dice el diploma el día de emisión',
    pdf_path                VARCHAR(255) NULL,
    pdf_sha256              CHAR(64) NULL,
    status                  ENUM('issued','revoked') NOT NULL DEFAULT 'issued',
    revoked_at              DATETIME NULL,
    revoked_by              INT NULL,
    revocation_reason       VARCHAR(500) NULL,
    replaces_certificate_id INT UNSIGNED NULL,
    issued_by               INT NOT NULL,
    created_at              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_certificates_public (public_id),
    UNIQUE KEY uq_certificates_code (verification_code),
    UNIQUE KEY uq_certificates_number (registration_number),
    UNIQUE KEY uq_certificates_registry (registry_book_id, folio, line),
    KEY ix_certificates_enrollment (enrollment_id),
    CONSTRAINT fk_certificates_enrollment FOREIGN KEY (enrollment_id) REFERENCES enrollments (id),
    CONSTRAINT fk_certificates_template FOREIGN KEY (template_id) REFERENCES certificate_templates (id),
    CONSTRAINT fk_certificates_book FOREIGN KEY (registry_book_id) REFERENCES registry_books (id),
    CONSTRAINT fk_certificates_replaces FOREIGN KEY (replaces_certificate_id) REFERENCES certificates (id),
    CONSTRAINT ck_certificates_snapshot CHECK (JSON_VALID(snapshot)),
    CONSTRAINT ck_certificates_sha CHECK (pdf_sha256 IS NULL OR pdf_sha256 REGEXP '^[0-9a-f]{64}$'),
    CONSTRAINT ck_certificates_revocation CHECK (
        (status = 'issued' AND revoked_at IS NULL)
        OR (status = 'revoked' AND revoked_at IS NOT NULL AND revocation_reason IS NOT NULL)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Diplomas emitidos. Documento de archivo: no se edita ni se borra, se anula';

-- Un certificado emitido es inmutable: solo puede pasar de emitido a anulado
-- (y completar el PDF una única vez, si se generó después del registro).
CREATE TRIGGER trg_certificates_no_update BEFORE UPDATE ON certificates
FOR EACH ROW
BEGIN
    IF NOT (OLD.public_id <=> NEW.public_id AND OLD.verification_code <=> NEW.verification_code
        AND OLD.registration_number <=> NEW.registration_number AND OLD.enrollment_id <=> NEW.enrollment_id
        AND OLD.template_id <=> NEW.template_id AND OLD.registry_book_id <=> NEW.registry_book_id
        AND OLD.folio <=> NEW.folio AND OLD.line <=> NEW.line AND OLD.issued_on <=> NEW.issued_on
        AND OLD.completed_on <=> NEW.completed_on AND OLD.snapshot <=> NEW.snapshot
        AND OLD.issued_by <=> NEW.issued_by AND OLD.replaces_certificate_id <=> NEW.replaces_certificate_id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un certificado emitido no se modifica: anúlelo y emita otro';
    END IF;
    IF (OLD.pdf_path IS NOT NULL AND NOT (OLD.pdf_path <=> NEW.pdf_path))
        OR (OLD.pdf_sha256 IS NOT NULL AND NOT (OLD.pdf_sha256 <=> NEW.pdf_sha256)) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El PDF de un certificado emitido no se reemplaza';
    END IF;
    IF OLD.status = 'revoked' AND NOT (OLD.status <=> NEW.status AND OLD.revoked_at <=> NEW.revoked_at
        AND OLD.revoked_by <=> NEW.revoked_by AND OLD.revocation_reason <=> NEW.revocation_reason) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un certificado anulado no se reactiva ni se modifica';
    END IF;
END;

CREATE TRIGGER trg_certificates_no_delete BEFORE DELETE ON certificates
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Los certificados no se borran: se anulan';
END;

-- ---------------------------------------------------------------------------
-- Bitácora de auditoría (solo se agregan filas)
-- ---------------------------------------------------------------------------

CREATE TABLE audit_log (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    occurred_at     DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    user_id         INT NULL,
    organization_id INT UNSIGNED NULL,
    action          VARCHAR(40)  NOT NULL COMMENT 'create, update, deactivate, login, login_failed, logout, issue, revoke, import...',
    entity          VARCHAR(60)  NOT NULL,
    entity_id       VARCHAR(40)  NULL,
    before_data     LONGTEXT NULL,
    after_data      LONGTEXT NULL,
    ip              VARCHAR(45)  NULL,
    user_agent      VARCHAR(255) NULL,
    PRIMARY KEY (id),
    KEY ix_audit_entity (entity, entity_id),
    KEY ix_audit_user (user_id, occurred_at),
    KEY ix_audit_time (occurred_at),
    CONSTRAINT ck_audit_before CHECK (before_data IS NULL OR JSON_VALID(before_data)),
    CONSTRAINT ck_audit_after CHECK (after_data IS NULL OR JSON_VALID(after_data))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Quién hizo qué y cuándo. No se modifica ni se borra';

CREATE TRIGGER trg_audit_no_update BEFORE UPDATE ON audit_log
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La bitácora de auditoría no se modifica';
END;

CREATE TRIGGER trg_audit_no_delete BEFORE DELETE ON audit_log
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La bitácora de auditoría no se borra';
END;
