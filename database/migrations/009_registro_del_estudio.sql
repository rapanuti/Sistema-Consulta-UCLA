-- El «Número de identificación» heredado (studies.Identification_Document) es el número de
-- registro de cada estudio. Se le da su nombre y espacio para registros más largos.
ALTER TABLE cohorts
    CHANGE COLUMN reference_document study_registration_number VARCHAR(30) NULL
        COMMENT 'N.º de registro del estudio (antes studies.Identification_Document)';
