<?php
return [
    'up' => ["
        CREATE TABLE mensajes (
            id                   INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            nombres              VARCHAR(120) NOT NULL,
            empresa              VARCHAR(150) NULL,
            telefono             VARCHAR(20)  NOT NULL,
            email                VARCHAR(150) NOT NULL,
            mensaje              TEXT NOT NULL,
            estado               ENUM('nuevo','en_proceso','respondido','archivado') NOT NULL DEFAULT 'nuevo',
            consentimiento_at    DATETIME NOT NULL,
            consentimiento_version VARCHAR(10) NOT NULL,
            nota_interna         TEXT NULL,
            atendido_por         INT UNSIGNED NULL,
            anonimizado_at       DATETIME NULL,
            ip                   VARCHAR(45) NULL,
            user_agent           VARCHAR(255) NULL,
            created_at           TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at           TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY ix_mensajes_estado (estado),
            KEY ix_mensajes_created (created_at),
            KEY ix_mensajes_ip_fecha (ip, created_at),
            CONSTRAINT fk_mensajes_usuario FOREIGN KEY (atendido_por)
                REFERENCES usuarios(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    "],
    'down' => ["DROP TABLE IF EXISTS mensajes"],
];
