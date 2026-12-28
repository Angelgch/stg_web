<?php
require __DIR__ . '/inc/auth.php';
$yo = require_super();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $accion = (string)($_POST['accion'] ?? '');

    if ($accion === 'crear') {
        $nombre = mb_substr(trim((string)($_POST['nombre'] ?? '')), 0, 100);
        $email  = mb_strtolower(trim((string)($_POST['email'] ?? '')));
        $rol    = ($_POST['rol'] ?? '') === 'superadmin' ? 'superadmin' : 'admin';
        $pass   = (string)($_POST['password'] ?? '');

        if (mb_strlen($nombre) < 3)                       flash('error', 'Escribe el nombre completo.');
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) flash('error', 'Correo inválido.');
        elseif (mb_strlen($pass) < 10)                    flash('error', 'La contraseña necesita al menos 10 caracteres.');
        else {
            $ya = $pdo->prepare("SELECT 1 FROM usuarios WHERE email = ?"); $ya->execute([$email]);
            if ($ya->fetchColumn()) flash('error', 'Ya existe un usuario con ese correo.');
            else {
                $pdo->prepare("INSERT INTO usuarios (nombre, email, password_hash, rol) VALUES (?, ?, ?, ?)")
                    ->execute([$nombre, $email, password_hash($pass, PASSWORD_DEFAULT), $rol]);
                audit((int)$yo['id'], 'usuario.creado', "$email ($rol)");
                flash('ok', "Usuario creado: $email");
            }
        }

    } elseif ($accion === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $st = $pdo->prepare("SELECT * FROM usuarios WHERE id = ?"); $st->execute([$id]);
        $t = $st->fetch();
        if (!$t) flash('error', 'Usuario no encontrado.');
        elseif ($id === (int)$yo['id']) flash('error', 'No puedes desactivar tu propia cuenta desde aquí.');
        elseif ($t['rol'] === 'superadmin') flash('error', 'No se puede desactivar ni modificar a un Superadministrador.');
        else {
            $nuevo = $t['activo'] ? 0 : 1;
            if (!$nuevo && $t['rol'] === 'superadmin') {
                $otros = (int)$pdo->query("SELECT COUNT(*) FROM usuarios WHERE rol='superadmin' AND activo=1")->fetchColumn();
                if ($otros <= 1) { flash('error', 'Debe quedar al menos un superadministrador activo.'); redirect('usuarios.php'); }
            }
            $pdo->prepare("UPDATE usuarios SET activo = ?, intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ?")->execute([$nuevo, $id]);
            audit((int)$yo['id'], $nuevo ? 'usuario.activado' : 'usuario.desactivado', $t['email']);
            flash('ok', $nuevo ? 'Usuario activado.' : 'Usuario desactivado.');
        }

    } elseif ($accion === 'password') {
        $id = (int)($_POST['id'] ?? 0);
        $pass = (string)($_POST['password'] ?? '');
        $passActual = (string)($_POST['password_actual'] ?? '');
        $st = $pdo->prepare("SELECT email, rol FROM usuarios WHERE id = ?"); $st->execute([$id]);
        $t = $st->fetch();
        $stYo = $pdo->prepare("SELECT password_hash FROM usuarios WHERE id = ?"); $stYo->execute([(int)$yo['id']]);
        $hashYo = (string)$stYo->fetchColumn();
        if (!$t) flash('error', 'Usuario no encontrado.');
        elseif ($id === (int)$yo['id']) flash('error', 'No puedes cambiar tu propia contraseña desde aquí. Usa "Mi cuenta".');
        elseif (!password_verify($passActual, $hashYo)) flash('error', 'Tu contraseña actual es incorrecta.');
        elseif (mb_strlen($pass) < 10) flash('error', 'La contraseña necesita al menos 10 caracteres.');
        else {
            $pdo->prepare("UPDATE usuarios SET password_hash = ?, intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ?")
                ->execute([password_hash($pass, PASSWORD_DEFAULT), $id]);
            audit((int)$yo['id'], 'usuario.password', $t['email']);
            flash('ok', "Contraseña de {$t['email']} actualizada.");
        }
    }
    redirect('usuarios.php');
}

$lista = $pdo->query("SELECT * FROM usuarios ORDER BY activo DESC, rol DESC, nombre")->fetchAll();
$titulo = 'Usuarios'; $nav = 'usuarios';
include __DIR__ . '/inc/header.php';
?>
<div class="page-header">
    <div class="page-header-main">
        <div class="page-header-icon"><i class="fas fa-users"></i></div>
        <div>
            <div class="page-header-titlerow"><h1 class="page-header-title">Usuarios del panel</h1><span class="chip chip-teal"><?= count($lista) ?> en total</span></div>
            <p class="page-header-sub">Quién puede entrar a gestionar los mensajes. Los administradores solo ven mensajes; tú ves también esta sección.</p>
        </div>
    </div>
    <div class="page-header-actions">
        <button class="btn-stg btn-stg-primary" type="button" data-bs-toggle="modal" data-bs-target="#modalNuevo"><i class="fas fa-user-plus"></i> Nuevo usuario</button>
    </div>
</div>

<div class="data-card">
    <div class="table-scroll">
        <table class="data-table sticky-actions" style="--table-min:860px">
            <thead><tr><th>Usuario</th><th>Rol</th><th>Estado</th><th>Último ingreso</th><th class="is-center">Acciones</th></tr></thead>
            <tbody>
            <?php foreach ($lista as $r):
                $lock = $r['bloqueado_hasta'] && strtotime($r['bloqueado_hasta']) > time();
                $esYo = (int)$r['id'] === (int)$yo['id']; ?>
                <tr>
                    <td><div class="person">
                        <span class="avatar avatar-md <?= $r['activo'] ? '' : 'avatar-soft-gray' ?>"><?= h(iniciales($r['nombre'])) ?></span>
                        <span><span class="person-name"><?= h($r['nombre']) ?><?= $esYo ? ' (tú)' : '' ?></span><span class="person-meta"><?= h($r['email']) ?></span></span>
                    </div></td>
                    <td><span class="pill <?= $r['rol'] === 'superadmin' ? 'pill-solid' : 'pill-neutral' ?>"><?= $r['rol'] === 'superadmin' ? 'Superadmin' : 'Admin' ?></span></td>
                    <td>
                        <?php if ($lock): ?><span class="pill pill-pink"><i class="fas fa-lock"></i>Bloqueado</span>
                        <?php elseif ($r['activo']): ?><span class="pill pill-teal"><i class="fas fa-circle-check"></i>Activo</span>
                        <?php else: ?><span class="pill pill-neutral"><i class="fas fa-ban"></i>Desactivado</span><?php endif; ?>
                    </td>
                    <td class="cell-muted tabular"><?= fecha($r['ultimo_ingreso']) ?></td>
                    <td class="is-center"><div class="row-actions">
                        <?php if (!$esYo): ?>
                        <button class="row-btn" type="button" title="Cambiar contraseña" data-bs-toggle="modal" data-bs-target="#modalClave" data-id="<?= (int)$r['id'] ?>" data-nombre="<?= h($r['nombre']) ?>"><i class="fas fa-key"></i></button>
                        <?php if ($r['rol'] !== 'superadmin'): ?>
                        <button class="row-btn <?= $r['activo'] ? 'row-btn-danger' : '' ?>" type="button" title="<?= $r['activo'] ? 'Desactivar' : 'Activar' ?>"
                            data-bs-toggle="modal" data-bs-target="#modalToggle" data-id="<?= (int)$r['id'] ?>" data-nombre="<?= h($r['nombre']) ?>" data-activo="<?= (int)$r['activo'] ?>">
                            <i class="fas <?= $r['activo'] ? 'fa-user-slash' : 'fa-user-check' ?>"></i></button>
                        <?php endif; ?>
                        <?php else: ?>
                        <a class="btn-stg btn-stg-outline" href="cuenta.php" style="padding:.25rem .6rem;font-size:.8rem">Mi cuenta</a>
                        <?php endif; ?>
                    </div></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal: confirmar activar / desactivar -->
<div class="modal fade" id="modalToggle" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post" data-once>
    <?= csrf_field() ?><input type="hidden" name="accion" value="toggle"><input type="hidden" name="id" value="">
    <div class="modal-header"><h2 class="modal-title js-titulo">¿Estás seguro?</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
    <div class="modal-body"><p style="margin:0"><strong class="js-nombre"></strong> <span class="js-resto"></span></p></div>
    <div class="modal-footer"><button type="button" class="btn-stg btn-stg-outline" data-bs-dismiss="modal">No, cancelar</button><button class="btn-stg js-ok" type="submit">Sí</button></div>
  </form></div>
</div>

<!-- Modal: nuevo usuario -->
<div class="modal fade" id="modalNuevo" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post" data-once autocomplete="off">
    <?= csrf_field() ?><input type="hidden" name="accion" value="crear">
    <div class="modal-header"><div><h2 class="modal-title">Nuevo usuario</h2><p class="modal-sub">Compártele la contraseña temporal por un canal seguro.</p></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
    <div class="modal-body">
        <div class="field"><label class="field-label" for="n-nombre">Nombre completo</label><input class="form-control" id="n-nombre" name="nombre" required minlength="3" maxlength="100"></div>
        <div class="field"><label class="field-label" for="n-email">Correo</label><input class="form-control" type="email" id="n-email" name="email" required maxlength="150"></div>
        <div class="field"><label class="field-label" for="n-rol">Rol</label>
            <select class="form-select" id="n-rol" name="rol"><option value="admin">Administrador (gestiona mensajes)</option><option value="superadmin">Superadministrador (también usuarios)</option></select></div>
        <div class="field" style="margin-bottom:0"><label class="field-label" for="n-pass">Contraseña temporal</label>
            <div class="pw-row"><input class="form-control" type="password" id="n-pass" name="password" required minlength="10" maxlength="200" autocomplete="new-password">
            <button class="btn-stg btn-stg-soft" type="button" data-generar="#n-pass"><i class="fas fa-wand-magic-sparkles"></i> Generar</button></div>
            <p class="mini-note">Mínimo 10 caracteres.</p></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn-stg btn-stg-outline" data-bs-dismiss="modal">Cancelar</button><button class="btn-stg btn-stg-primary" type="submit">Crear usuario</button></div>
  </form></div>
</div>

<!-- Modal: cambiar contraseña -->
<div class="modal fade" id="modalClave" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post" data-once autocomplete="off">
    <?= csrf_field() ?><input type="hidden" name="accion" value="password"><input type="hidden" name="id" value="">
    <div class="modal-header"><div><h2 class="modal-title">Cambiar contraseña</h2><p class="modal-sub js-nombre"></p></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
    <div class="modal-body">
        <div class="field"><label class="field-label" for="c-pass">Nueva contraseña</label>
            <div class="pw-row"><input class="form-control" type="password" id="c-pass" name="password" required minlength="10" maxlength="200" autocomplete="new-password">
            <button class="btn-stg btn-stg-soft" type="button" data-generar="#c-pass"><i class="fas fa-wand-magic-sparkles"></i> Generar</button></div>
            <p class="mini-note">También desbloquea la cuenta si estaba bloqueada.</p></div>
        <div class="field" style="margin-bottom:0"><label class="field-label" for="c-actual">Tu contraseña actual (confirmación)</label>
            <input class="form-control" type="password" id="c-actual" name="password_actual" required autocomplete="current-password" placeholder="Ingresa tu contraseña actual"></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn-stg btn-stg-outline" data-bs-dismiss="modal">Cancelar</button><button class="btn-stg btn-stg-primary" type="submit">Guardar contraseña</button></div>
  </form></div>
</div>
<?php include __DIR__ . '/inc/footer.php'; ?>
