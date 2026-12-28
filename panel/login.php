<?php
require __DIR__ . '/inc/auth.php';

if (!empty($_SESSION['uid']) && usuario()) redirect('mensajes.php');

const MAX_INTENTOS = 5;
const BLOQUEO_MIN  = 15;

$error = '';
$email = '';
$flash = flash_get();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
    $pass  = (string)($_POST['password'] ?? '');
    $pdo   = db();

    $st = $pdo->prepare("SELECT * FROM usuarios WHERE email = ? LIMIT 1");
    $st->execute([$email]);
    $u = $st->fetch() ?: null;

    $bloqueado = $u && $u['bloqueado_hasta'] && strtotime($u['bloqueado_hasta']) > time();

    if ($bloqueado) {
        $min = max(1, (int)ceil((strtotime($u['bloqueado_hasta']) - time()) / 60));
        $error = "Demasiados intentos fallidos. Inténtalo de nuevo en $min min.";
    } else {
        // hash falso para no delatar si el correo existe (tiempo de respuesta parecido)
        $hash = $u['password_hash'] ?? '$2y$10$usesomesillystringforeAnH0Jv0qkq5v8b6u9mY4d1Zk3sX2pQe6r1W';
        $ok = password_verify($pass, $hash) && $u;

        if (!$ok) {
            if ($u) {
                $n = (int)$u['intentos_fallidos'] + 1;
                if ($n >= MAX_INTENTOS) {
                    $pdo->prepare("UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = NOW() + INTERVAL " . BLOQUEO_MIN . " MINUTE WHERE id = ?")->execute([$u['id']]);
                    audit((int)$u['id'], 'login.bloqueado', 'Bloqueo temporal por intentos fallidos');
                } else {
                    $pdo->prepare("UPDATE usuarios SET intentos_fallidos = ? WHERE id = ?")->execute([$n, $u['id']]);
                    audit((int)$u['id'], 'login.fallido');
                }
            } else {
                audit(null, 'login.fallido', 'Correo desconocido: ' . mb_substr($email, 0, 100));
            }
            $error = 'Correo o contraseña incorrectos.';
        } elseif (!$u['activo']) {
            $error = 'Tu cuenta está desactivada. Habla con el administrador.';
        } else {
            session_regenerate_id(true);
            $_SESSION['uid']  = (int)$u['id'];
            $_SESSION['last'] = time();
            unset($_SESSION['csrf']);
            $pdo->prepare("UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = NULL, ultimo_ingreso = NOW() WHERE id = ?")->execute([$u['id']]);
            if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
                $pdo->prepare("UPDATE usuarios SET password_hash = ? WHERE id = ?")->execute([password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
            }
            audit((int)$u['id'], 'login');
            redirect('mensajes.php');
        }
    }
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Ingresar | STG Panel</title>
    <script>try{var t=localStorage.getItem('stg_panel_tema')||'light';document.documentElement.dataset.theme=t;document.documentElement.dataset.bsTheme=t;}catch(e){}</script>
    <link rel="icon" type="image/webp" href="../imagenes/logo1.webp">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="assets/css/shared.css" rel="stylesheet">
    <link href="assets/css/panel.css" rel="stylesheet">
</head>
<body class="auth-body">
<main class="auth-card">
    <img class="auth-logo" src="../imagenes/logo1.webp" alt="Smart Talent Group" onerror="this.style.display='none'">
    <h1 class="auth-title">Panel de administración</h1>
    <p class="auth-sub">Ingresa con tu cuenta para gestionar los mensajes.</p>

    <?php if ($error): ?>
        <div class="alert-stg alert-stg-error" role="alert"><i class="fas fa-circle-exclamation"></i><span><?= h($error) ?></span></div>
    <?php elseif ($flash): ?>
        <div class="alert-stg alert-stg-error" role="alert"><i class="fas fa-circle-exclamation"></i><span><?= h($flash[1]) ?></span></div>
    <?php endif; ?>

    <form method="post" autocomplete="on" data-once>
        <?= csrf_field() ?>
        <div class="field">
            <label class="field-label" for="email">Correo</label>
            <input class="form-control" type="email" id="email" name="email" value="<?= h($email) ?>" required autofocus autocomplete="username" maxlength="150">
        </div>
        <div class="field">
            <label class="field-label" for="password">Contraseña</label>
            <div class="pw-wrap">
                <input class="form-control" type="password" id="password" name="password" required autocomplete="current-password" maxlength="200">
                <button class="pw-toggle" type="button" aria-label="Mostrar u ocultar contraseña" onclick="var i=document.getElementById('password');i.type=i.type==='password'?'text':'password'"><i class="fas fa-eye"></i></button>
            </div>
        </div>
        <button class="btn-stg btn-stg-primary btn-stg-block" type="submit" id="btnLogin"><i class="fas fa-right-to-bracket"></i> Ingresar</button>
    </form>
    <p class="auth-foot">Acceso restringido · Smart Talent Group</p>
</main>
<div class="stg-login-skeleton" id="loginSkeleton" aria-hidden="true">
    <div style="display:flex;align-items:center;gap:1rem">
        <span class="stg-spinner" style="width:24px;height:24px;color:#0d9488"></span>
        <div class="stg-skeleton" style="height:28px;width:220px"></div>
    </div>
    <div class="stg-skeleton" style="height:72px;width:100%"></div>
    <div class="stg-skeleton" style="height:260px;width:100%"></div>
</div>
<script>
document.querySelector('form').addEventListener('submit', function () {
    var btn = document.getElementById('btnLogin');
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="stg-spinner"></span> Ingresando...';
    }
    var sk = document.getElementById('loginSkeleton');
    if (sk) sk.classList.add('is-active');
});
</script>
</body>
</html>
