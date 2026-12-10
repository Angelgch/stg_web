<?php
return [
    'up' => ["
        CREATE TABLE auditoria (
            id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            usuario_id INT UNSIGNED NULL,
            accion     VARCHAR(60)  NOT NULL,
            detalle    VARCHAR(255) NULL,
            ip         VARCHAR(45)  NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY ix_auditoria_usuario (usuario_id),
            KEY ix_auditoria_fecha (created_at),
            CONSTRAINT fk_auditoria_usuario FOREIGN KEY (usuario_id)
                REFERENCES usuarios(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    "],
    'down' => ["DROP TABLE IF EXISTS auditoria"],
];
