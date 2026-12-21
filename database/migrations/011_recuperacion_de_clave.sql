-- Recuperación de la contraseña por correo. Se guarda solo la huella (SHA-256) del enlace, nunca el
-- enlace: quien lea la base no puede usarlo. Cada enlace vence, sirve una sola vez y queda anulado
-- cuando se pide otro o cuando la contraseña cambia.
CREATE TABLE password_resets (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT(11) NOT NULL,
    token_hash CHAR(64) NOT NULL COMMENT 'SHA-256 del enlace enviado',
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL COMMENT 'Cuando se usó o se anuló',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_password_resets_token (token_hash),
    KEY ix_password_resets_user (user_id, used_at),
    CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users (Id_User) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
