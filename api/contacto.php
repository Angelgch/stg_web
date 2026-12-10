<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function responder(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function limpiar($v, int $max): string
{
    $v = is_string($v) ? $v : '';
    $v = preg_replace('/[^\P{C}\n\t]/u', '', $v) ?? '';   // quita caracteres de control
    return mb_substr(trim($v), 0, $max);
}

// --- CORS (solo si abres el sitio desde otro puerto/dominio, p. ej. Live Server) ---
$origen = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origen !== '' && in_array($origen, config('app.origenes_permitidos', []), true)) {
    header("Access-Control-Allow-Origin: $origen");
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
}
$metodo = $_SERVER['REQUEST_METHOD'] ?? '';
if ($metodo === 'OPTIONS') { http_response_code(204); exit; }
if ($metodo !== 'POST')    { header('Allow: POST'); responder(405, ['ok' => false, 'mensaje' => 'Método no permitido.']); }

// --- Leer cuerpo (JSON) ---
$crudo = file_get_contents('php://input', false, null, 0, 20001);
if ($crudo === false || strlen($crudo) > 20000) responder(413, ['ok' => false, 'mensaje' => 'Mensaje demasiado grande.']);
$d = json_decode($crudo, true);
if (!is_array($d)) responder(400, ['ok' => false, 'mensaje' => 'Solicitud inválida.']);

// --- Honeypot: los bots lo llenan; fingimos éxito y no guardamos nada ---
if (!empty($d['_honey'])) responder(200, ['ok' => true]);

// --- Validación en el servidor ---
$nombres = limpiar($d['nombres'] ?? '', 120);
$empresa = limpiar($d['rsocial'] ?? '', 150);
$email   = mb_strtolower(limpiar($d['email'] ?? '', 150));
$mensaje = limpiar($d['mensaje'] ?? '', 3000);
$acepto  = ($d['acepto'] ?? false) === true;

// Teléfono: acepta "987654321" o "+51 987654321"; se guarda como "+51 987654321"
$tel = preg_replace('/\D/', '', (string)($d['telefono'] ?? ''));
if (strlen($tel) === 11 && substr($tel, 0, 2) === '51') $tel = substr($tel, 2);
$telefono = '+51 ' . $tel;

$err = [];
if (!preg_match('/^\p{L}[\p{L}\s.\'’-]{2,119}$/u', $nombres)) $err['nombres']  = 'Escribe tu nombre completo (solo letras).';
if (!preg_match('/^9\d{8}$/', $tel))                           $err['telefono'] = 'Ingresa 9 dígitos, empezando con 9.';
if (!filter_var($email, FILTER_VALIDATE_EMAIL))                $err['email']    = 'Ingresa un correo válido.';
if (mb_strlen($mensaje) < 10)                                  $err['mensaje']  = 'Cuéntanos un poco más (mínimo 10 caracteres).';
if (!$acepto)                                                  $err['acepto']   = 'Debes aceptar la política de privacidad.';
if ($err) responder(422, ['ok' => false, 'mensaje' => 'Revisa los datos del formulario.', 'errores' => $err]);

try {
    $pdo = db();
    $ip  = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45);   // (detrás de proxy/CDN habría que revisar esto)
    $ua  = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);

    // --- Anti-spam: límite por IP ---
    $max = (int)config('app.limite_mensajes', 3);
    $min = (int)config('app.limite_ventana_min', 10);
    $st = $pdo->prepare("SELECT COUNT(*) FROM mensajes WHERE ip = ? AND created_at > (NOW() - INTERVAL $min MINUTE)");
    $st->execute([$ip]);
    if ((int)$st->fetchColumn() >= $max) {
        responder(429, ['ok' => false, 'mensaje' => 'Enviaste varios mensajes seguidos. Inténtalo de nuevo en unos minutos.']);
    }

    // --- Anti-duplicado (doble clic / reenvío) ---
    $st = $pdo->prepare("SELECT 1 FROM mensajes WHERE email = ? AND mensaje = ? AND created_at > (NOW() - INTERVAL 1 HOUR) LIMIT 1");
    $st->execute([$email, $mensaje]);
    if ($st->fetchColumn()) responder(200, ['ok' => true]);

    $pdo->prepare("
        INSERT INTO mensajes
            (nombres, empresa, telefono, email, mensaje, consentimiento_at, consentimiento_version, ip, user_agent)
        VALUES (?, ?, ?, ?, ?, NOW(), ?, ?, ?)
    ")->execute([
        $nombres, $empresa !== '' ? $empresa : null, $telefono, $email, $mensaje,
        (string)config('app.version_politica', 'v1'), $ip, $ua,
    ]);

    responder(201, ['ok' => true]);
} catch (Throwable $e) {
    error_log('[contacto] ' . $e->getMessage());
    responder(500, ['ok' => false, 'mensaje' => 'No pudimos guardar tu mensaje. Inténtalo más tarde.']);
}
