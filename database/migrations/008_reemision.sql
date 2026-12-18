-- Fase 2, etapa 4: emisión y reemisión.
-- Antes había un solo borrador por inscripción para siempre, así que un diploma anulado no podía
-- volver a pasar por el aval. Ahora puede haber varios, pero solo uno abierto a la vez
-- (los emitidos y cancelados quedan como historia), y el nuevo apunta al certificado que reemplaza.

ALTER TABLE certificate_drafts ADD INDEX ix_drafts_enrollment (enrollment_id);
ALTER TABLE certificate_drafts DROP INDEX uq_drafts_enrollment;
ALTER TABLE certificate_drafts
    ADD COLUMN replaces_certificate_id INT UNSIGNED NULL COMMENT 'Certificado anulado que este borrador reemplaza' AFTER certificate_id,
    ADD COLUMN open_enrollment_id INT UNSIGNED AS (IF(status IN ('issued','cancelled'), NULL, enrollment_id)) PERSISTENT
        COMMENT 'Solo un borrador abierto por inscripción',
    ADD UNIQUE KEY uq_drafts_open (open_enrollment_id),
    ADD CONSTRAINT fk_drafts_replaces FOREIGN KEY (replaces_certificate_id) REFERENCES certificates (id);

-- Libros de registro: un libro abierto por organización a la vez.
ALTER TABLE registry_books
    ADD COLUMN open_organization_id INT UNSIGNED AS (IF(closed_on IS NULL, organization_id, NULL)) PERSISTENT
        COMMENT 'Solo un libro abierto por organización',
    ADD UNIQUE KEY uq_registry_books_open (open_organization_id);
