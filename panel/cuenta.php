<?php
require __DIR__ . '/inc/auth.php';
$u = require_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $accion = (string)($_POST['accion'] ?? '');

    if ($accion === 'perfil') {
        $nombre = mb_substr(trim((string)($_POST['nombre'] ?? '')), 0, 100);
        if (mb_strlen($nombre) < 3) flash('error', 'Escribe tu nombre completo.');
        else {
            $pdo->prepare("UPDATE usuarios SET nombre = ? WHERE id = ?")->execute([$nombre, $u['id']]);
            audit((int)$u['id'], 'cuenta.nombre');
            flash('ok', 'Nombre actualizado.');
        }
    } elseif ($accion === 'password') {
        $actual = (string)($_POST['actual'] ?? '');
        $nueva  = (string)($_POST['nueva'] ?? '');
        $conf   = (string)($_POST['confirmar'] ?? '');
        $hash = $pdo->prepare("SELECT password_hash FROM usuarios WHERE id = ?"); $hash->execute([$u['id']]);
        if (!password_verify($actual, (string)$hash->fetchColumn())) flash('error', 'La contraseña actual no es correcta.');
        elseif (mb_strlen($nueva) < 10)  flash('error', 'La nueva contraseña necesita al menos 10 caracteres.');
        elseif ($nueva !== $conf)        flash('error', 'La confirmación no coincide.');
        elseif ($nueva === $actual)      flash('error', 'La nueva contraseña debe ser distinta.');
        else {
            $pdo->prepare("UPDATE usuarios SET password_hash = ? WHERE id = ?")->execute([password_hash($nueva, PASSWORD_DEFAULT), $u['id']]);
            session_regenerate_id(true);
            audit((int)$u['id'], 'cuenta.password');
            flash('ok', 'Contraseña actualizada.');
        }
    }
    redirect('cuenta.php');
}

$titulo = 'Mi cuenta'; $nav = 'cuenta';
include __DIR__ . '/inc/header.php';
?>
<div class="page-header">
    <div class="page-header-main">
        <div class="page-header-icon"><i class="fas fa-user-gear"></i></div>
        <div><h1 class="page-header-title">Mi cuenta</h1><p class="page-header-sub">Tus datos y tu contraseña.</p></div>
    </div>
</div>

<div class="account-grid">
    <form class="panel accent-teal" method="post" data-once>
        <?= csrf_field() ?><input type="hidden" name="accion" value="perfil">
        <div class="panel-head"><h2 class="panel-title">Perfil</h2></div>
        <div class="field"><label class="field-label" for="nombre">Nombre completo</label><input class="form-control" id="nombre" name="nombre" value="<?= h($u['nombre']) ?>" required minlength="3" maxlength="100"></div>
        <div class="field"><label class="field-label">Correo</label><input class="form-control" value="<?= h($u['email']) ?>" readonly></div>
        <ul class="info-list" style="margin-bottom:1.25rem">
            <li><span class="info-list-label">Rol</span><span class="info-list-value"><?= $u['rol'] === 'superadmin' ? 'Superadministrador' : 'Administrador' ?></span></li>
            <li><span class="info-list-label">Último ingreso</span><span class="info-list-value"><?= fecha($u['ultimo_ingreso']) ?></span></li>
        </ul>
        <button class="btn-stg btn-stg-primary" type="submit"><i class="fas fa-floppy-disk"></i> Guardar</button>
    </form>

    <form class="panel accent-orange" method="post" data-once autocomplete="off">
        <?= csrf_field() ?><input type="hidden" name="accion" value="password">
        <div class="panel-head"><h2 class="panel-title">Cambiar contraseña</h2></div>
        <div class="field"><label class="field-label" for="actual">Contraseña actual</label><input class="form-control" type="password" id="actual" name="actual" required autocomplete="current-password"></div>
        <div class="field"><label class="field-label" for="nueva">Nueva contraseña</label><input class="form-control" type="password" id="nueva" name="nueva" required minlength="10" autocomplete="new-password"><p class="field-hint">Mínimo 10 caracteres.</p></div>
        <div class="field"><label class="field-label" for="confirmar">Repetir nueva contraseña</label><input class="form-control" type="password" id="confirmar" name="confirmar" required minlength="10" autocomplete="new-password"></div>
        <button class="btn-stg btn-stg-primary" type="submit"><i class="fas fa-key"></i> Cambiar contraseña</button>
    </form>
</div>
<?php include __DIR__ . '/inc/footer.php'; ?>
