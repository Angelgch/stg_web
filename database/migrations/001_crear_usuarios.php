<?php
return [
    'up' => ["
        CREATE TABLE usuarios (
            id                INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            nombre            VARCHAR(100) NOT NULL,
            email             VARCHAR(150) NOT NULL,
            password_hash     VARCHAR(255) NOT NULL,
            rol               ENUM('superadmin','admin') NOT NULL DEFAULT 'admin',
            activo            TINYINT(1) NOT NULL DEFAULT 1,
            ultimo_ingreso    DATETIME NULL,
            intentos_fallidos TINYINT UNSIGNED NOT NULL DEFAULT 0,
            bloqueado_hasta   DATETIME NULL,
            created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_usuarios_email (email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    "],
    'down' => ["DROP TABLE IF EXISTS usuarios"],
];
