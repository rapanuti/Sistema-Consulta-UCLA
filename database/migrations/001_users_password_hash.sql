-- Amplía la columna de contraseña para hashes de password_hash() (bcrypt/argon2).
-- Las contraseñas MD5 existentes siguen funcionando: se convierten al iniciar sesión.
ALTER TABLE `users` MODIFY `Password` varchar(255) NOT NULL;
