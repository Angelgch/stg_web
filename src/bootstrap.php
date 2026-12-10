<?php
declare(strict_types=1);

define('ROOT', dirname(__DIR__));
date_default_timezone_set('America/Lima');

function config(string $key, $default = null)
{
    static $cfg = null;
    if ($cfg === null) {
        $file = ROOT . '/config/config.php';
        if (!is_file($file)) {
            http_response_code(500);
            exit("Falta config/config.php (copia config.example.php).\n");
        }
        $cfg = require $file;
    }
    $v = $cfg;
    foreach (explode('.', $key) as $k) {
        if (!is_array($v) || !array_key_exists($k, $v)) return $default;
        $v = $v[$k];
    }
    return $v;
}

/** Conexión PDO. $conBD=false conecta solo al servidor (para crear la BD). */
function db(bool $conBD = true): PDO
{
    static $cache = [];
    if (isset($cache[(int)$conBD])) return $cache[(int)$conBD];

    $c = config('db');
    $dsn = "mysql:host={$c['host']};port={$c['port']};charset={$c['charset']}"
         . ($conBD ? ";dbname={$c['name']}" : '');

    $pdo = new PDO($dsn, $c['user'], $c['pass'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,   // consultas preparadas reales
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '-05:00'",
    ]);
    return $cache[(int)$conBD] = $pdo;
}
