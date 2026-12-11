<?php
declare(strict_types=1);
/* Núcleo del panel: sesión segura, CSRF, auditoría y utilidades. */
require __DIR__ . '/../../src/bootstrap.php';

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Cache-Control: no-store');

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
      || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('stg_panel');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
session_start();

const ESTADOS = ['nuevo', 'en_proceso', 'respondido', 'archivado'];
const SESION_MAX_INACTIVO = 3600; // 1 hora

/* ---------- utilidades ---------- */
function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function redirect(string $url): void { header('Location: ' . $url); exit; }
function ip_cliente(): string { return substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45); }

function flash(string $tipo, string $msg): void { $_SESSION['flash'] = [$tipo, $msg]; }
function flash_get(): ?array { $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f; }

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">'; }
function csrf_verify(): void
{
    $t = (string)($_POST['csrf'] ?? '');
    if (!hash_equals($_SESSION['csrf'] ?? '', $t)) {
        http_response_code(400);
        exit('Sesión inválida o expirada. Vuelve atrás y recarga la página.');
    }
}

function audit(?int $uid, string $accion, ?string $detalle = null): void
{
    try {
        db()->prepare("INSERT INTO auditoria (usuario_id, accion, detalle, ip) VALUES (?, ?, ?, ?)")
            ->execute([$uid, $accion, $detalle !== null ? mb_substr($detalle, 0, 255) : null, ip_cliente()]);
    } catch (Throwable $e) { error_log('[auditoria] ' . $e->getMessage()); }
}

/* ---------- autenticación ---------- */
function usuario(): ?array
{
    static $u = false;
    if ($u !== false) return $u;
    $id = (int)($_SESSION['uid'] ?? 0);
    if (!$id) return $u = null;
    $st = db()->prepare("SELECT id, nombre, email, rol, activo, ultimo_ingreso FROM usuarios WHERE id = ?");
    $st->execute([$id]);
    $row = $st->fetch();
    return $u = ($row && $row['activo']) ? $row : null;
}

function cerrar_sesion(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function require_login(): array
{
    if (empty($_SESSION['uid'])) redirect('login.php');
    if (time() - (int)($_SESSION['last'] ?? 0) > SESION_MAX_INACTIVO) {
        cerrar_sesion(); session_start();
        flash('error', 'Tu sesión expiró por inactividad. Ingresa de nuevo.');
        redirect('login.php');
    }
    $_SESSION['last'] = time();
    $u = usuario();
    if (!$u) {
        cerrar_sesion(); session_start();
        flash('error', 'Tu cuenta ya no está activa.');
        redirect('login.php');
    }
    return $u;
}

function require_super(): array
{
    $u = require_login();
    if ($u['rol'] !== 'superadmin') {
        flash('error', 'Solo el superadministrador puede entrar a esa sección.');
        redirect('mensajes.php');
    }
    return $u;
}

/* ---------- presentación ---------- */
function fecha(?string $d, bool $hora = true): string
{
    if (!$d) return '—';
    $t = strtotime($d);
    return $t ? date($hora ? 'd/m/Y H:i' : 'd/m/Y', $t) : '—';
}

/** [etiqueta, clase pill, icono] */
function estado_info(string $e): array
{
    return match ($e) {
        'nuevo'      => ['Nuevo',      'pill-pink',    'fa-circle-exclamation'],
        'en_proceso' => ['En proceso', 'pill-orange',  'fa-spinner'],
        'respondido' => ['Respondido', 'pill-teal',    'fa-circle-check'],
        default      => ['Archivado',  'pill-neutral', 'fa-box-archive'],
    };
}

function iniciales(string $n): string
{
    $p = preg_split('/\s+/u', trim($n)) ?: [];
    $s = mb_substr($p[0] ?? '?', 0, 1) . (isset($p[1]) ? mb_substr($p[1], 0, 1) : '');
    return mb_strtoupper($s);
}

function wa_link(string $tel, string $nombre): string
{
    $d = preg_replace('/\D/', '', $tel);
    if (strlen($d) === 9) $d = '51' . $d;
    if (strlen($d) < 11) return '';
    $primero = explode(' ', trim($nombre))[0] ?? '';
    $txt = "Hola $primero, te escribimos de Smart Talent Group. Recibimos tu mensaje y con gusto te ayudamos.";
    return 'https://wa.me/' . $d . '?text=' . rawurlencode($txt);
}

function mail_link(string $email, string $nombre, string $remitente): string
{
    $primero = explode(' ', trim($nombre))[0] ?? '';
    $cuerpo = "Hola $primero,\n\nGracias por escribirnos a Smart Talent Group. Recibimos tu mensaje y queremos ayudarte.\n\n\n\nSaludos cordiales,\n$remitente\nSmart Talent Group";
    return 'mailto:' . $email . '?subject=' . rawurlencode('Respuesta a tu consulta - Smart Talent Group')
         . '&body=' . rawurlencode($cuerpo);
}

/* ---------- filtros de la bandeja (los usa la lista y el CSV) ---------- */
function filtro_mensajes(array $get): array
{
    $q = trim((string)($get['q'] ?? ''));
    $estado = (string)($get['estado'] ?? '');
    $where = []; $params = [];
    if (in_array($estado, ESTADOS, true)) { $where[] = 'm.estado = ?'; $params[] = $estado; } else { $estado = ''; }
    if ($q !== '') {
        $like = '%' . addcslashes(mb_substr($q, 0, 100), '%_\\') . '%';
        $where[] = '(m.nombres LIKE ? OR m.empresa LIKE ? OR m.email LIKE ? OR m.telefono LIKE ? OR m.mensaje LIKE ?)';
        array_push($params, $like, $like, $like, $like, $like);
    }
    return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $params, $q, $estado];
}

function pager_html(int $page, int $pages, array $qs): string
{
    if ($pages <= 1) return '';
    $url = fn(int $p) => '?' . http_build_query($qs + ['p' => $p]);
    $o = '<nav class="pager" aria-label="Paginación">';
    $o .= '<a class="pager-btn' . ($page <= 1 ? ' is-disabled' : '') . '" href="' . h($url(max(1, $page - 1))) . '" aria-label="Anterior"><i class="fas fa-chevron-left"></i></a>';
    for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++) {
        $o .= '<a class="pager-btn' . ($i === $page ? ' is-active' : '') . '" href="' . h($url($i)) . '">' . $i . '</a>';
    }
    $o .= '<a class="pager-btn' . ($page >= $pages ? ' is-disabled' : '') . '" href="' . h($url(min($pages, $page + 1))) . '" aria-label="Siguiente"><i class="fas fa-chevron-right"></i></a>';
    return $o . '</nav>';
}
