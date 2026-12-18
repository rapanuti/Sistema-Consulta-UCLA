-- Fase 2, etapa 1: organizaciones aliadas, firmas académicas y de aliadas,
-- diseño por curso y aval antes de emitir. Plan: docs/PLAN_FASE_2.md
--
-- Decisión (18-12-2026): la "Academia" heredada es una organización aliada acreditada
-- por la universidad, y su número es su código único. Se fusiona `academies` en `partners`
-- y la cohorte apunta a la aliada que la avala (`endorsing_partner_id`). Los asociados
-- heredados siguen como aliados coorganizadores (`partner_id`).

-- ---------------------------------------------------------------------------
-- Organizaciones aliadas
-- ---------------------------------------------------------------------------

ALTER TABLE partners
    ADD COLUMN code                     VARCHAR(20) NULL COMMENT 'Código único de acreditación; forma parte del código de sus cursos' AFTER institution_id,
    ADD COLUMN kind                     ENUM('academia','fundacion','asociacion','empresa','otra') NOT NULL DEFAULT 'otra' AFTER name,
    ADD COLUMN logo_path                VARCHAR(255) NULL AFTER kind,
    ADD COLUMN endorsement_required     TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1: sus diplomas no se emiten sin su aval' AFTER logo_path,
    ADD COLUMN accredited_on            DATE NULL AFTER endorsement_required,
    ADD COLUMN accreditation_reference  VARCHAR(100) NULL COMMENT 'Acta o resolución que la acredita' AFTER accredited_on,
    ADD COLUMN legacy_academy_id        INT NULL AFTER legacy_associate_id,
    ADD UNIQUE KEY uq_partners_code (institution_id, code),
    ADD UNIQUE KEY uq_partners_legacy_academy (legacy_academy_id),
    ADD CONSTRAINT ck_partners_code CHECK (code IS NULL OR code REGEXP '^[0-9A-Z][0-9A-Z-]{0,19}$'),
    COMMENT = 'Organizaciones aliadas: academias y entes acreditados que dictan o coorganizan cursos avalados por la universidad';

-- Las academias ya importadas pasan a ser aliadas (el nombre se distingue si choca).
INSERT INTO partners (institution_id, code, name, kind, status, legacy_academy_id, created_at)
SELECT a.institution_id,
       a.number,
       IF(EXISTS (SELECT 1 FROM partners p WHERE p.institution_id = a.institution_id AND p.name = a.name),
          CONCAT(a.name, ' (', a.number, ')'), a.name),
       'academia',
       a.status,
       a.legacy_academy_id,
       a.created_at
FROM academies a;

ALTER TABLE cohorts
    ADD COLUMN endorsing_partner_id INT UNSIGNED NULL COMMENT 'Aliada acreditada que avala la cohorte (antes academia)' AFTER hours,
    ADD CONSTRAINT fk_cohorts_endorsing_partner FOREIGN KEY (endorsing_partner_id) REFERENCES partners (id),
    MODIFY COLUMN partner_id INT UNSIGNED NULL COMMENT 'Aliado coorganizador (antes asociado)';

UPDATE cohorts c
JOIN academies a ON a.id = c.academy_id
JOIN partners p ON p.institution_id = a.institution_id AND p.code = a.number
SET c.endorsing_partner_id = p.id;

ALTER TABLE cohorts DROP FOREIGN KEY fk_cohorts_academy;
ALTER TABLE cohorts DROP COLUMN academy_id;
DROP TABLE academies;

-- ---------------------------------------------------------------------------
-- Permisos: usuarios de la universidad (por organización) y de las aliadas
-- ---------------------------------------------------------------------------

-- uq_memberships también sostiene la clave foránea del usuario: primero un índice propio.
ALTER TABLE memberships ADD KEY ix_memberships_user (user_id);

ALTER TABLE memberships
    DROP INDEX uq_memberships,
    DROP COLUMN scope_key,
    ADD COLUMN partner_id INT UNSIGNED NULL COMMENT 'Usuario de una aliada: solo ve lo de esa aliada' AFTER organization_id,
    MODIFY COLUMN role ENUM('admin','issuer','viewer','endorser') NOT NULL
        COMMENT 'admin: todo; issuer: registra y emite; viewer: consulta; endorser: avala (solo aliadas)';

ALTER TABLE memberships
    ADD COLUMN org_scope     INT UNSIGNED AS (IFNULL(organization_id, 0)) PERSISTENT,
    ADD COLUMN partner_scope INT UNSIGNED AS (IFNULL(partner_id, 0)) PERSISTENT,
    ADD UNIQUE KEY uq_memberships (user_id, org_scope, partner_scope),
    ADD KEY ix_memberships_partner (partner_id),
    ADD CONSTRAINT fk_memberships_partner FOREIGN KEY (partner_id) REFERENCES partners (id),
    ADD CONSTRAINT ck_memberships_scope CHECK (
        (partner_id IS NULL AND role IN ('admin','issuer','viewer'))
        OR (partner_id IS NOT NULL AND organization_id IS NULL AND role IN ('endorser','viewer'))
    );

-- ---------------------------------------------------------------------------
-- Firmantes: banco académico (universidad) y banco de cada aliada
-- ---------------------------------------------------------------------------

ALTER TABLE signers
    DROP FOREIGN KEY fk_signers_org,
    DROP INDEX uq_signers;

ALTER TABLE signers
    ADD COLUMN source ENUM('academic','partner') NOT NULL DEFAULT 'academic' FIRST,
    MODIFY COLUMN organization_id INT UNSIGNED NULL COMMENT 'Firmante académico: su organización (NULL = autoridad de toda la institución)',
    ADD COLUMN partner_id INT UNSIGNED NULL COMMENT 'Firmante de una aliada' AFTER organization_id,
    ADD COLUMN signature_sha256 CHAR(64) NULL AFTER signature_path,
    ADD COLUMN org_scope     INT UNSIGNED AS (IFNULL(organization_id, 0)) PERSISTENT,
    ADD COLUMN partner_scope INT UNSIGNED AS (IFNULL(partner_id, 0)) PERSISTENT,
    ADD UNIQUE KEY uq_signers (person_id, position_title, org_scope, partner_scope),
    ADD CONSTRAINT fk_signers_org FOREIGN KEY (organization_id) REFERENCES organizations (id),
    ADD CONSTRAINT fk_signers_partner FOREIGN KEY (partner_id) REFERENCES partners (id),
    ADD CONSTRAINT ck_signers_source CHECK (
        (source = 'academic' AND partner_id IS NULL)
        OR (source = 'partner' AND partner_id IS NOT NULL AND organization_id IS NULL)
    ),
    ADD CONSTRAINT ck_signers_sha CHECK (signature_sha256 IS NULL OR signature_sha256 REGEXP '^[0-9a-f]{64}$'),
    ADD CONSTRAINT ck_signers_validity CHECK (valid_until IS NULL OR valid_from IS NULL OR valid_until >= valid_from),
    COMMENT = 'Firmantes: autoridades académicas y de las aliadas, con cargo, vigencia e imagen de firma';

-- ---------------------------------------------------------------------------
-- Plantillas: base de la organización y diseño propio de cada curso
-- ---------------------------------------------------------------------------

ALTER TABLE certificate_templates
    ADD COLUMN cohort_id        INT UNSIGNED NULL COMMENT 'Diseño propio de un curso; NULL = plantilla base' AFTER program_type_id,
    ADD COLUMN base_template_id INT UNSIGNED NULL COMMENT 'Plantilla de la que se partió' AFTER cohort_id,
    ADD COLUMN orientation      ENUM('landscape','portrait') NOT NULL DEFAULT 'landscape' AFTER version,
    ADD COLUMN page_size        ENUM('letter','legal','a4') NOT NULL DEFAULT 'letter' AFTER orientation,
    ADD KEY ix_templates_cohort (cohort_id),
    ADD CONSTRAINT fk_templates_cohort FOREIGN KEY (cohort_id) REFERENCES cohorts (id),
    ADD CONSTRAINT fk_templates_base FOREIGN KEY (base_template_id) REFERENCES certificate_templates (id);

-- Una versión no se edita (solo se activa o desactiva): para cambiar el diseño se crea la siguiente.
CREATE TRIGGER trg_templates_versioned BEFORE UPDATE ON certificate_templates
FOR EACH ROW
BEGIN
    IF NOT (OLD.layout <=> NEW.layout AND OLD.background_path <=> NEW.background_path
        AND OLD.version <=> NEW.version AND OLD.name <=> NEW.name
        AND OLD.organization_id <=> NEW.organization_id AND OLD.cohort_id <=> NEW.cohort_id
        AND OLD.orientation <=> NEW.orientation AND OLD.page_size <=> NEW.page_size) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Una versión de plantilla no se modifica: cree una versión nueva';
    END IF;
END;

-- ---------------------------------------------------------------------------
-- Borradores y aval: paso previo a la emisión (el certificado emitido es inmutable)
-- ---------------------------------------------------------------------------

CREATE TABLE certificate_drafts (
    id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    enrollment_id        INT UNSIGNED NOT NULL,
    template_id          INT UNSIGNED NOT NULL,
    endorsing_partner_id INT UNSIGNED NULL COMMENT 'Aliada que debe avalar (copiada de la cohorte)',
    endorsement_required TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Copiado de la aliada al crear el borrador',
    preview              LONGTEXT NULL COMMENT 'JSON con los datos que se mostrarán; se congela en el certificado al emitir',
    status               ENUM('draft','pending_endorsement','ready','rejected','issued','cancelled') NOT NULL DEFAULT 'draft',
    certificate_id       INT UNSIGNED NULL,
    created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_by           INT NULL,
    updated_by           INT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_drafts_enrollment (enrollment_id),
    UNIQUE KEY uq_drafts_certificate (certificate_id),
    KEY ix_drafts_partner_status (endorsing_partner_id, status),
    CONSTRAINT fk_drafts_enrollment FOREIGN KEY (enrollment_id) REFERENCES enrollments (id),
    CONSTRAINT fk_drafts_template FOREIGN KEY (template_id) REFERENCES certificate_templates (id),
    CONSTRAINT fk_drafts_partner FOREIGN KEY (endorsing_partner_id) REFERENCES partners (id),
    CONSTRAINT fk_drafts_certificate FOREIGN KEY (certificate_id) REFERENCES certificates (id),
    CONSTRAINT ck_drafts_preview CHECK (preview IS NULL OR JSON_VALID(preview)),
    CONSTRAINT ck_drafts_endorser CHECK (endorsement_required = 0 OR endorsing_partner_id IS NOT NULL),
    CONSTRAINT ck_drafts_issued CHECK ((status = 'issued') = (certificate_id IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Diploma en preparación: se revisa, se avala si corresponde y luego se emite';

CREATE TABLE certificate_endorsements (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    draft_id    INT UNSIGNED NOT NULL,
    partner_id  INT UNSIGNED NOT NULL,
    user_id     INT NOT NULL,
    decision    ENUM('approved','rejected') NOT NULL,
    reason      VARCHAR(500) NULL,
    decided_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY ix_endorsements_draft (draft_id, decided_at),
    CONSTRAINT fk_endorsements_draft FOREIGN KEY (draft_id) REFERENCES certificate_drafts (id),
    CONSTRAINT fk_endorsements_partner FOREIGN KEY (partner_id) REFERENCES partners (id),
    CONSTRAINT fk_endorsements_user FOREIGN KEY (user_id) REFERENCES users (Id_User),
    CONSTRAINT ck_endorsements_reason CHECK (decision = 'approved' OR reason IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
  COMMENT='Avales y rechazos de las aliadas. No se modifica ni se borra';

CREATE TRIGGER trg_endorsements_no_update BEFORE UPDATE ON certificate_endorsements
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un aval registrado no se modifica';
END;

CREATE TRIGGER trg_endorsements_no_delete BEFORE DELETE ON certificate_endorsements
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un aval registrado no se borra';
END;

-- El aval lo da la aliada del borrador, y solo mientras espera aval.
CREATE TRIGGER trg_endorsements_check BEFORE INSERT ON certificate_endorsements
FOR EACH ROW
BEGIN
    DECLARE v_partner INT UNSIGNED;
    DECLARE v_status VARCHAR(30);
    SELECT endorsing_partner_id, status INTO v_partner, v_status FROM certificate_drafts WHERE id = NEW.draft_id;
    IF NOT (v_partner <=> NEW.partner_id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Solo la aliada del curso puede avalar este diploma';
    END IF;
    IF v_status <> 'pending_endorsement' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El diploma no está esperando aval';
    END IF;
END;

-- Estados del borrador: si requiere aval, no queda listo ni se emite sin un aval aprobado
-- posterior a cualquier rechazo; emitido y cancelado son finales.
CREATE TRIGGER trg_drafts_status BEFORE UPDATE ON certificate_drafts
FOR EACH ROW
BEGIN
    DECLARE v_last VARCHAR(10);
    IF OLD.status IN ('issued','cancelled') AND NOT (OLD.status <=> NEW.status AND OLD.certificate_id <=> NEW.certificate_id
        AND OLD.preview <=> NEW.preview AND OLD.template_id <=> NEW.template_id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un borrador emitido o cancelado ya no cambia';
    END IF;
    IF NOT (OLD.endorsement_required <=> NEW.endorsement_required AND OLD.endorsing_partner_id <=> NEW.endorsing_partner_id
        AND OLD.enrollment_id <=> NEW.enrollment_id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La aliada y la exigencia de aval de un borrador no se cambian';
    END IF;
    IF NEW.endorsement_required = 1 AND NEW.status IN ('ready','issued') AND OLD.status <> NEW.status THEN
        SELECT decision INTO v_last FROM certificate_endorsements
        WHERE draft_id = NEW.id ORDER BY decided_at DESC, id DESC LIMIT 1;
        IF v_last IS NULL OR v_last <> 'approved' THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Este diploma requiere el aval de la aliada antes de emitirse';
        END IF;
    END IF;
    IF NEW.status = 'pending_endorsement' AND NEW.endorsement_required = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Este diploma no requiere aval';
    END IF;
END;
