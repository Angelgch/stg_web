<?php
declare(strict_types=1);
/*
 * Crea el primer superadministrador (por consola, una sola vez).
 *   php database/crear_admin.php
 * La contraseña nunca queda escrita en ningún archivo.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Solo por consola.'); }
require __DIR__ . '/../src/bootstrap.php';

function preguntar(string $t): string { echo $t; return trim((string)fgets(STDIN)); }

$pdo = db();
if ((int)$pdo->query("SELECT COUNT(*) FROM usuarios")->fetchColumn() > 0) {
    exit("Ya existen usuarios. Los siguientes se crean desde el panel.\n");
}

$nombre = preguntar("Nombre completo: ");
$email  = strtolower(preguntar("Correo: "));
$pass   = preguntar("Contraseña (mín. 10 caracteres; se verá al escribir): ");

if (mb_strlen($nombre) < 3)                      exit("Nombre muy corto.\n");
if (!filter_var($email, FILTER_VALIDATE_EMAIL))  exit("Correo inválido.\n");
if (mb_strlen($pass) < 10)                       exit("La contraseña necesita al menos 10 caracteres.\n");

$pdo->prepare("INSERT INTO usuarios (nombre, email, password_hash, rol) VALUES (?, ?, ?, 'superadmin')")
    ->execute([$nombre, $email, password_hash($pass, PASSWORD_DEFAULT)]);
$id = (int)$pdo->lastInsertId();

$pdo->prepare("INSERT INTO auditoria (usuario_id, accion, detalle) VALUES (?, 'usuario.creado', 'Primer superadmin (consola)')")
    ->execute([$id]);

echo "✔ Superadmin creado: $email\n";
