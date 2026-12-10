<?php
declare(strict_types=1);
/*
 * Migraciones sin framework.
 *   php database/migrate.php            → aplica las pendientes
 *   php database/migrate.php status     → qué está aplicado
 *   php database/migrate.php rollback   → deshace el último lote
 *   php database/migrate.php fresh --si → BORRA todo y rehace (solo entorno local)
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Solo por consola.'); }
require __DIR__ . '/../src/bootstrap.php';

$cmd = $argv[1] ?? 'migrate';

try {
    // 1) Crear la BD si no existe (en hosting compartido puede no haber permiso: se ignora)
    $nombre = (string)config('db.name');
    if (!preg_match('/^[A-Za-z0-9_]+$/', $nombre)) exit("Nombre de BD inválido.\n");
    try {
        db(false)->exec("CREATE DATABASE IF NOT EXISTS `$nombre` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    } catch (Throwable $e) {
        echo "(aviso) No pude crear la BD, asumo que ya existe.\n";
    }

    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS migraciones (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        archivo VARCHAR(190) NOT NULL UNIQUE,
        lote INT UNSIGNED NOT NULL,
        ejecutada_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $archivos = glob(__DIR__ . '/migrations/*.php') ?: [];
    sort($archivos);

    $aplicadas = fn() => $pdo->query("SELECT archivo FROM migraciones ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);

    $migrar = function () use ($pdo, $archivos, $aplicadas) {
        $hechas = $aplicadas();
        $pend = array_filter($archivos, fn($f) => !in_array(basename($f), $hechas, true));
        if (!$pend) { echo "Nada pendiente. Todo al día.\n"; return; }
        $lote = (int)$pdo->query("SELECT COALESCE(MAX(lote),0) FROM migraciones")->fetchColumn() + 1;
        foreach ($pend as $f) {
            $m = require $f;
            foreach ($m['up'] as $sql) $pdo->exec($sql);
            $pdo->prepare("INSERT INTO migraciones (archivo, lote) VALUES (?, ?)")->execute([basename($f), $lote]);
            echo "  ✔ " . basename($f) . "\n";
        }
        echo "Lote $lote aplicado.\n";
    };

    $deshacer = function (array $nombres) use ($pdo) {
        foreach ($nombres as $n) {
            $m = require __DIR__ . '/migrations/' . $n;
            foreach ($m['down'] as $sql) $pdo->exec($sql);
            $pdo->prepare("DELETE FROM migraciones WHERE archivo = ?")->execute([$n]);
            echo "  ↩ $n\n";
        }
    };

    switch ($cmd) {
        case 'migrate':
            $migrar();
            break;

        case 'status':
            $hechas = $aplicadas();
            foreach ($archivos as $f) {
                echo (in_array(basename($f), $hechas, true) ? '[aplicada]  ' : '[PENDIENTE] ') . basename($f) . "\n";
            }
            break;

        case 'rollback':
            $lote = (int)$pdo->query("SELECT COALESCE(MAX(lote),0) FROM migraciones")->fetchColumn();
            if (!$lote) { echo "No hay nada que deshacer.\n"; break; }
            $st = $pdo->prepare("SELECT archivo FROM migraciones WHERE lote = ? ORDER BY id DESC");
            $st->execute([$lote]);
            $deshacer($st->fetchAll(PDO::FETCH_COLUMN));
            break;

        case 'fresh':
            if (config('app.entorno') !== 'local' || ($argv[2] ?? '') !== '--si') {
                exit("fresh solo en entorno local y con --si (borra TODOS los datos).\n");
            }
            $deshacer(array_reverse($aplicadas()));
            $migrar();
            break;

        default:
            echo "Comando desconocido: $cmd\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, "ERROR: " . $e->getMessage() . "\n");
    exit(1);
}
