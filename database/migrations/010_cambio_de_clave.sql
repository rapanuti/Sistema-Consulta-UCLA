-- Las cuentas que aún tienen la contraseña heredada (MD5), como la del usuario inicial,
-- deben cambiarla al entrar. Lo mismo cualquier cuenta que un administrador marque.
ALTER TABLE users
    ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1: debe cambiar la contraseña al iniciar sesión';

UPDATE users SET must_change_password = 1 WHERE Password REGEXP '^[a-f0-9]{32}$';
