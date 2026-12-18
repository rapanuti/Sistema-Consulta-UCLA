-- Las vistas heredadas se crearon con DEFINER=`root`@`localhost`: fallan en un servidor sin ese
-- usuario. Se recrean con SQL SECURITY INVOKER (usan los permisos de quien consulta).
-- El contenido de las vistas no cambia.

CREATE OR REPLACE SQL SECURITY INVOKER VIEW responsible_associate AS
SELECT ra.Id_RA AS Id_RA,
       a.Id_Associate AS Id_A,
       a.Associate_Name AS A_Name,
       r.Id_Responsible AS Id_R,
       CONCAT(r.Firts_Name, ' ', r.Second_Name, ' ', r.First_LastName, ' ', r.Second_LastName) AS Full_Name,
       ra.Date AS Date
FROM responsible_associates ra
JOIN associates a ON ra.Id_Associate = a.Id_Associate
JOIN responsibles r ON ra.Id_Responsible = r.Id_Responsible
WHERE a.Status = 'Active' AND ra.Status = 'Active' AND r.Status = 'Active';

CREATE OR REPLACE SQL SECURITY INVOKER VIEW study_consultation AS
SELECT s.Id_Studies AS Id_Studies,
       CONCAT(st.Diminutive_Study, '-', au.Diminutive_Unit, '-', s.Cohort, '-', s.Year, '-', a.Academy_Number, '-', s.Identification_Document) AS Study_Code,
       s.Cohort AS Cohort,
       s.Study_Name AS Study_Name,
       s.Identification_Document AS Identification_Document,
       s.Year AS Year,
       s.Comment_Studies AS Comment_Studies,
       s.Number_Hours AS Number_Hours,
       st.Id_Study_Types AS Id_Study_Types,
       st.Study_Type AS Study_Type,
       au.Id_Units AS Id_Units,
       au.Attached_Unit AS Attached_Unit,
       a.Id_Academy AS Id_Academy,
       a.Academy_Name AS Academy_Name,
       ra.Id_RA AS Id_RA,
       CONCAT(ra.A_Name, ' ', ra.Full_Name) AS Associate,
       s.Date AS Date
FROM studies s
JOIN study_types st ON st.Id_Study_Types = s.Id_Study_Types
JOIN attached_units au ON au.Id_Units = s.Id_Units
JOIN academy a ON a.Id_Academy = s.Id_Academy
JOIN responsible_associate ra ON ra.Id_RA = s.Id_RA
WHERE st.Status = 'Active' AND s.Status = 'Active' AND a.Status = 'Active' AND au.Status = 'Active';
