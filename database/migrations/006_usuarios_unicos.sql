-- Fase 2, etapa 2: el nombre de usuario identifica a la persona al iniciar sesión,
-- así que no puede repetirse.
ALTER TABLE users ADD UNIQUE KEY uq_users_user (User);
