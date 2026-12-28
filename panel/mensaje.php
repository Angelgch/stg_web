<?php
require __DIR__ . '/inc/auth.php';
$u = require_login();
$pdo = db();

$id = (int)($_GET['id'] ?? 0);
$st = $pdo->prepare("SELECT m.*, a.nombre AS atendido_nombre FROM mensajes m LEFT JOIN usuarios a ON a.id = m.atendido_por WHERE m.id = ?");
$st->execute([$id]);
$m = $st->fetch();
if (!$m) { flash('error', 'Ese mensaje no existe.'); redirect('mensajes.php'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $accion = (string)($_POST['accion'] ?? '');

    if ($accion === 'guardar') {
        $nuevo = (string)($_POST['estado'] ?? '');
        $nota  = mb_substr(trim((string)($_POST['nota'] ?? '')), 0, 2000);
        if (!in_array($nuevo, ESTADOS, true)) { flash('error', 'Estado inválido.'); redirect("mensaje.php?id=$id"); }

        // Quien guarda un cambio queda como responsable (salvo que siga "Nuevo")
        $atiende = $m['atendido_por'];
        if ($nuevo !== 'nuevo' && ($nuevo !== $m['estado'] || !$atiende)) $atiende = $u['id'];

        $pdo->prepare("UPDATE mensajes SET estado = ?, nota_interna = ?, atendido_por = ? WHERE id = ?")
            ->execute([$nuevo, $nota !== '' ? $nota : null, $atiende, $id]);
        if ($nuevo !== $m['estado']) audit((int)$u['id'], 'mensaje.estado', "#$id: {$m['estado']} → $nuevo");
        if ($nota !== (string)$m['nota_interna']) audit((int)$u['id'], 'mensaje.nota', "#$id");
        flash('ok', 'Cambios guardados.');

    } elseif ($accion === 'anonimizar') {
        $pass = (string)($_POST['password'] ?? '');
        $stPass = $pdo->prepare("SELECT password_hash FROM usuarios WHERE id = ?");
        $stPass->execute([(int)$u['id']]);
        $hash = (string)$stPass->fetchColumn();
        if (!password_verify($pass, $hash)) {
            flash('error', 'Contraseña incorrecta. No se anonimizó el mensaje.');
            redirect("mensaje.php?id=$id");
        }
        $pdo->prepare("UPDATE mensajes SET nombres = 'Persona anonimizada', empresa = NULL, telefono = '—',
                email = CONCAT('anonimizado-', id, '@anonimo.invalid'),
                mensaje = '[Contenido eliminado a solicitud del titular]', nota_interna = NULL,
                ip = NULL, user_agent = NULL, estado = 'respondido', anonimizado_at = NOW()
            WHERE id = ?")->execute([$id]);
        audit((int)$u['id'], 'mensaje.anonimizado', "#$id");
        flash('ok', 'Los datos personales fueron anonimizados.');

    } elseif ($accion === 'eliminar') {
        $pass = (string)($_POST['password'] ?? '');
        $stPass = $pdo->prepare("SELECT password_hash FROM usuarios WHERE id = ?");
        $stPass->execute([(int)$u['id']]);
        $hash = (string)$stPass->fetchColumn();
        if (!password_verify($pass, $hash)) {
            flash('error', 'Contraseña incorrecta. No se eliminó el mensaje.');
            redirect("mensaje.php?id=$id");
        }
        $pdo->prepare("DELETE FROM mensajes WHERE id = ?")->execute([$id]);
        audit((int)$u['id'], 'mensaje.eliminado', "#$id");
        flash('ok', 'Mensaje eliminado.');
        redirect('mensajes.php');
    }
    redirect("mensaje.php?id=$id");
}

$anon = (bool)$m['anonimizado_at'];
[$etq, $cls, $ico] = estado_info($m['estado']);
$wa = $anon ? '' : wa_link($m['telefono'], $m['nombres']);
$titulo = 'Mensaje #' . $id; $nav = 'mensajes';
include __DIR__ . '/inc/header.php';
?>
<div class="crumbs"><a href="mensajes.php">Mensajes</a><i class="fas fa-chevron-right"></i><strong>#<?= $id ?></strong></div>

<div class="page-header">
    <div class="page-header-main">
        <span class="avatar avatar-xl" style="width:56px;height:56px;font-size:1.1rem"><?= h(iniciales($m['nombres'])) ?></span>
        <div>
            <div class="page-header-titlerow">
                <h1 class="page-header-title"><?= h($m['nombres']) ?></h1>
                <span class="pill <?= $cls ?>"><i class="fas <?= $ico ?>"></i><?= h($etq) ?></span>
            </div>
            <p class="page-header-sub"><?= h($m['empresa'] ?: 'Sin empresa') ?> · Recibido el <?= fecha($m['created_at']) ?></p>
        </div>
    </div>
    <div class="page-header-actions">
        <a class="btn-stg btn-stg-outline" href="mensajes.php"><i class="fas fa-arrow-left"></i> Volver</a>
    </div>
</div>

<div class="detail-grid">
    <div class="detail-stack">
        <section class="panel accent-teal">
            <div class="panel-head"><h2 class="panel-title">Mensaje</h2></div>
            <?php
            $msgTexto = (string)$m['mensaje'];
            $msgLargo = mb_strlen($msgTexto) > 250;
            $msgCorto = $msgLargo ? mb_substr($msgTexto, 0, 250) . '…' : $msgTexto;
            ?>
            <div class="msg-body" id="msgBody" data-full="<?= h($msgTexto) ?>" data-short="<?= h($msgCorto) ?>"><?= h($msgLargo ? $msgCorto : $msgTexto) ?></div>
            <?php if ($msgLargo): ?>
                <button type="button" class="btn-stg btn-stg-outline" id="btnVerMasMsg" style="margin-top:.75rem;padding:.35rem .75rem;font-size:.85rem">Ver más</button>
                <script>
                (function(){
                    var b = document.getElementById('btnVerMasMsg'), d = document.getElementById('msgBody'), exp = false;
                    b.addEventListener('click', function(){
                        exp = !exp;
                        d.textContent = exp ? d.dataset.full : d.dataset.short;
                        b.textContent = exp ? 'Ver menos' : 'Ver más';
                    });
                })();
                </script>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-head"><h2 class="panel-title">Datos de contacto</h2></div>
            <ul class="info-list">
                <li><span class="info-list-label">Correo</span><span class="info-list-value"><?= $anon ? '—' : h($m['email']) ?></span></li>
                <li><span class="info-list-label">Teléfono</span><span class="info-list-value tabular"><?= h($m['telefono']) ?></span></li>
                <li><span class="info-list-label">Empresa</span><span class="info-list-value"><?= h($m['empresa'] ?: '—') ?></span></li>
                <li><span class="info-list-label">Consentimiento</span><span class="info-list-value"><?= fecha($m['consentimiento_at']) ?> · política <?= h($m['consentimiento_version']) ?></span></li>
                <li><span class="info-list-label">Atendido por</span><span class="info-list-value"><?= h($m['atendido_nombre'] ?: ($m['estado'] !== 'nuevo' ? 'Usuario eliminado' : '—')) ?></span></li>
                <?php if ($anon): ?><li><span class="info-list-label">Anonimizado</span><span class="info-list-value"><?= fecha($m['anonimizado_at']) ?></span></li><?php endif; ?>
            </ul>
        </section>

        <?php if (!$anon): ?>
        <section class="panel">
            <div class="panel-head">
                <h2 class="panel-title">Responder</h2>
                <p class="panel-sub">Se abre con un texto ya armado. Después marca el mensaje como “Respondido”.</p>
            </div>
            <div class="reply-actions">
                <?php if ($wa): ?><a class="btn-stg btn-stg-wa" href="<?= h($wa) ?>" target="_blank" rel="noopener"><i class="fab fa-whatsapp"></i> Responder por WhatsApp</a><?php endif; ?>
                <a class="btn-stg btn-stg-outline" href="<?= h(mail_link($m['email'], $m['nombres'], $u['nombre'])) ?>"><i class="fas fa-envelope"></i> Responder por correo</a>
            </div>
        </section>
        <?php endif; ?>
    </div>

    <div class="detail-stack">
        <form class="panel accent-orange" method="post" data-once>
            <?= csrf_field() ?>
            <input type="hidden" name="accion" value="guardar">
            <div class="panel-head"><h2 class="panel-title">Gestión</h2><p class="panel-sub">Estado y notas internas (solo las ve el equipo).</p></div>

            <div class="option-grid" style="margin-bottom:1.25rem">
                <?php foreach (ESTADOS as $e): [$l, , $ic] = estado_info($e); ?>
                    <label class="option-card"<?= $e === 'respondido' ? ' style="grid-column:1 / -1"' : '' ?>>
                        <input type="radio" name="estado" value="<?= $e ?>" <?= $m['estado'] === $e ? 'checked' : '' ?>>
                        <i class="fas <?= $ic ?>"></i><span><?= h($l) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>

            <div class="field">
                <label class="field-label" for="nota">Nota interna</label>
                <textarea class="textarea-stg" id="nota" name="nota" maxlength="2000" placeholder="Ej. Llamé el lunes, quiere cotización de reclutamiento…"><?= h($m['nota_interna']) ?></textarea>
            </div>
            <button class="btn-stg btn-stg-primary btn-stg-block" type="submit"><i class="fas fa-floppy-disk"></i> Guardar cambios</button>
        </form>

        <section class="panel danger-zone">
            <div class="panel-head"><h2 class="panel-title">Privacidad de datos</h2>
                <p class="panel-sub">Para cuando la persona pida que borremos sus datos.</p></div>
            <div class="privacy-actions">
                <?php if (!$anon): ?>
                <button class="btn-stg btn-stg-outline" type="button" data-bs-toggle="modal" data-bs-target="#modalAnon"><i class="fas fa-user-slash"></i> Anonimizar datos personales</button>
                <?php endif; ?>
                <button class="btn-stg btn-stg-danger" type="button" data-bs-toggle="modal" data-bs-target="#modalDel"><i class="fas fa-trash"></i> Eliminar mensaje</button>
            </div>
        </section>
    </div>
</div>

<!-- Modal: anonimizar -->
<div class="modal fade" id="modalAnon" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post" data-once>
    <?= csrf_field() ?><input type="hidden" name="accion" value="anonimizar">
    <div class="modal-header"><h2 class="modal-title">¿Anonimizar este mensaje?</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
    <div class="modal-body">
        <p style="margin:0 0 1rem">Se borrarán nombre, empresa, correo, teléfono, IP y el texto del mensaje. Queda solo el registro estadístico. <strong>No se puede deshacer.</strong></p>
        <div class="field" style="margin:0">
            <label class="field-label" for="passAnon">Confirma tu contraseña actual</label>
            <input class="input-stg" id="passAnon" name="password" type="password" required autocomplete="current-password" placeholder="Tu contraseña">
        </div>
    </div>
    <div class="modal-footer"><button type="button" class="btn-stg btn-stg-outline" data-bs-dismiss="modal">Cancelar</button><button class="btn-stg btn-stg-danger" type="submit">Sí, anonimizar</button></div>
  </form></div>
</div>

<!-- Modal: eliminar -->
<div class="modal fade" id="modalDel" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="post" data-once>
    <?= csrf_field() ?><input type="hidden" name="accion" value="eliminar">
    <div class="modal-header"><h2 class="modal-title">¿Eliminar este mensaje?</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
    <div class="modal-body">
        <p style="margin:0 0 1rem">El mensaje se borra por completo de la base de datos. <strong>No se puede deshacer.</strong></p>
        <div class="field" style="margin:0">
            <label class="field-label" for="passDel">Confirma tu contraseña actual</label>
            <input class="input-stg" id="passDel" name="password" type="password" required autocomplete="current-password" placeholder="Tu contraseña">
        </div>
    </div>
    <div class="modal-footer"><button type="button" class="btn-stg btn-stg-outline" data-bs-dismiss="modal">Cancelar</button><button class="btn-stg btn-stg-danger" type="submit">Sí, eliminar</button></div>
  </form></div>
</div>
<?php include __DIR__ . '/inc/footer.php'; ?>
