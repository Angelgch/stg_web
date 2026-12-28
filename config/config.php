<?php
// Copia este archivo como config.php y ajusta los valores.
// config.php NO se sube a git. En cada entorno (XAMPP, InfinityFree, Hostinger) tiene valores distintos.
return [
    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'stg_consultoria',   // en Hostinger será algo como u123456789_stg
        'user'    => 'root',              // XAMPP: root
        'pass'    => '',                  // XAMPP: vacío
        'charset' => 'utf8mb4',
    ],
    'app' => [
        'entorno' => 'local',             // local | produccion
        'version_politica' => 'v1',       // se guarda junto al consentimiento
        // Orígenes que pueden llamar a api/contacto.php desde OTRO puerto/dominio.
        // Si abres el sitio por http://localhost/stg_web/ no necesitas ninguno.
        'origenes_permitidos' => [
            'http://127.0.0.1:5500',      // Live Server
            'http://localhost:5500',
        ],
        // Anti-spam: máximo de mensajes por IP en la ventana (minutos)
        'limite_mensajes' => 3,
        'limite_ventana_min' => 10,
    ],
];
