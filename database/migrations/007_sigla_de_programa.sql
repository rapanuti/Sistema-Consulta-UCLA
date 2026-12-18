-- Fase 2, etapa 2: la sigla del programa forma parte del código de sus cohortes
-- (TIPO-ORG-SIGLA-COHORTE-AÑO[-ALIADA]); sin ella, dos programas del mismo tipo y
-- organización darían el mismo código.
ALTER TABLE programs
    MODIFY COLUMN code VARCHAR(30) NULL COMMENT 'Sigla única en la organización; va en el código de las cohortes',
    ADD CONSTRAINT ck_programs_code CHECK (code IS NULL OR code REGEXP '^[0-9A-Z]{2,12}$');
