-- Fase 2, etapa 2: papel explícito de cada ente externo.
-- La UCLA es siempre la institución principal. A su lado:
--   * aliada: organización acreditada con código único, que dicta cursos y los avala;
--   * coorganizador: organiza junto con la UCLA y no avala (antes "asociados").

ALTER TABLE partners
    ADD COLUMN role ENUM('aliada','coorganizador') NOT NULL DEFAULT 'coorganizador' AFTER code;

UPDATE partners SET role = 'aliada' WHERE code IS NOT NULL OR legacy_academy_id IS NOT NULL;

ALTER TABLE partners
    ADD CONSTRAINT ck_partners_role CHECK (role = 'coorganizador' OR code IS NOT NULL);
