<?php
require __DIR__ . '/inc/auth.php';
$u = require_login();
$pdo = db();

[$where, $params, $q, $estado] = filtro_mensajes($_GET);

$porPagina = 15;
$st = $pdo->prepare("SELECT COUNT(*) FROM mensajes m $where");
$st->execute($params);
$total = (int)$st->fetchColumn();
$paginas = max(1, (int)ceil($total / $porPagina));
$pag = min(max(1, (int)($_GET['p'] ?? 1)), $paginas);
$desde = ($pag - 1) * $porPagina;

$st = $pdo->prepare("
    SELECT m.*, a.nombre AS atendido_nombre
    FROM mensajes m LEFT JOIN usuarios a ON a.id = m.atendido_por
    $where
    ORDER BY m.created_at DESC, m.id DESC
    LIMIT $porPagina OFFSET $desde");
$st->execute($params);
$filas = $st->fetchAll();

$cuenta = array_fill_keys(ESTADOS, 0);
foreach ($pdo->query("SELECT estado, COUNT(*) c FROM mensajes GROUP BY estado") as $r) $cuenta[$r['estado']] = (int)$r['c'];
$totalGlobal = array_sum($cuenta);

$qs = array_filter(['q' => $q, 'estado' => $estado]);
$titulo = 'Mensajes'; $nav = 'mensajes';
include __DIR__ . '/inc/header.php';
?>
<div class="page-header">
    <div class="page-header-main">
        <div class="page-header-icon"><i class="fas fa-inbox"></i></div>
        <div>
            <div class="page-header-titlerow">
                <h1 class="page-header-title">Mensajes de contacto</h1>
                <?php if ($cuenta['nuevo'] > 0): ?><span class="chip chip-pink"><?= $cuenta['nuevo'] ?> por atender</span><?php endif; ?>
            </div>
            <p class="page-header-sub">Lo que las personas escriben desde “Contáctanos” en la web.</p>
        </div>
    </div>
    <div class="page-header-actions">
        <a class="btn-stg btn-stg-ink" href="exportar.php?<?= h(http_build_query($qs)) ?>"><i class="fas fa-file-csv"></i> Exportar a Excel</a>
    </div>
</div>

<div class="stat-grid">
    <div class="stat-tile"><div class="stat-tile-icon pink"><i class="fas fa-bell"></i></div><div><div class="stat-tile-value"><?= $cuenta['nuevo'] ?></div><div class="stat-tile-label">Nuevos</div></div></div>
    <div class="stat-tile"><div class="stat-tile-icon orange"><i class="fas fa-spinner"></i></div><div><div class="stat-tile-value"><?= $cuenta['en_proceso'] ?></div><div class="stat-tile-label">En proceso</div></div></div>
    <div class="stat-tile"><div class="stat-tile-icon"><i class="fas fa-circle-check"></i></div><div><div class="stat-tile-value"><?= $cuenta['respondido'] ?></div><div class="stat-tile-label">Respondidos</div></div></div>
    <div class="stat-tile"><div class="stat-tile-icon" style="background:var(--bg-soft);color:var(--text-muted)"><i class="fas fa-layer-group"></i></div><div><div class="stat-tile-value"><?= $totalGlobal ?></div><div class="stat-tile-label">Total recibidos</div></div></div>
</div>

<form class="toolbar" method="get" data-filtro data-q="<?= h($q) ?>" data-estado="<?= h($estado) ?>" data-limpiar="mensajes.php">
    <div class="input-icon">
        <i class="fas fa-magnifying-glass"></i>
        <input class="form-control" type="search" name="q" value="<?= h($q) ?>" placeholder="Buscar por nombre, empresa, correo, teléfono o mensaje…">
    </div>
    <div class="toolbar-end">
        <label class="toolbar-select is-bordered">
            <i class="fas fa-filter"></i>
            <select name="estado" onchange="this.form.submit()" aria-label="Filtrar por estado">
                <option value="">Todos los estados</option>
                <?php foreach (ESTADOS as $e): ?>
                    <option value="<?= $e ?>" <?= $estado === $e ? 'selected' : '' ?>><?= h(estado_info($e)[0]) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button class="btn-stg btn-filtro <?= $qs ? 'btn-stg-soft' : 'btn-stg-primary' ?>" type="<?= $qs ? 'button' : 'submit' ?>" data-accion-filtro data-modo="<?= $qs ? 'limpiar' : 'buscar' ?>">
            <i class="fas <?= $qs ? 'fa-xmark' : 'fa-magnifying-glass' ?>"></i><span><?= $qs ? 'Limpiar' : 'Buscar' ?></span>
        </button>
    </div>
</form>

<div class="data-card">
    <div class="table-scroll">
        <table class="data-table sticky-actions" style="--table-min:1040px">
            <thead>
                <tr><th>Persona</th><th>Contacto</th><th>Mensaje</th><th>Estado</th><th>Recibido</th><th>Atendido por</th><th class="is-center">Acciones</th></tr>
            </thead>
            <tbody>
            <?php if (!$filas): ?>
                <tr><td class="data-empty" colspan="7">
                    <i class="fas fa-inbox" style="font-size:1.5rem;display:block;margin-bottom:.5rem"></i>
                    <?= $qs ? 'No hay mensajes con esos filtros.' : 'Todavía no llegan mensajes.' ?>
                </td></tr>
            <?php endif; ?>
            <?php foreach ($filas as $m):
                [$etq, $cls, $ico] = estado_info($m['estado']);
                $anon = (bool)$m['anonimizado_at'];
                $wa = $anon ? '' : wa_link($m['telefono'], $m['nombres']);
            ?>
                <tr class="<?= $m['estado'] === 'nuevo' ? 'row-new' : '' ?> <?= $anon ? 'is-anon' : '' ?>">
                    <td>
                        <a class="person row-link" href="mensaje.php?id=<?= (int)$m['id'] ?>">
                            <span class="avatar avatar-md <?= $m['estado'] === 'nuevo' ? '' : 'avatar-soft' ?>"><?= h(iniciales($m['nombres'])) ?></span>
                            <span>
                                <span class="person-name"><?= h($m['nombres']) ?></span>
                                <span class="person-meta"><?= h($m['empresa'] ?: 'Sin empresa') ?></span>
                            </span>
                        </a>
                    </td>
                    <td>
                        <span class="person-name" style="font-weight:500"><?= $anon ? '—' : h($m['email']) ?></span>
                        <span class="person-meta"><?= $anon ? '' : h($m['telefono']) ?></span>
                    </td>
                    <td class="is-wrap"><div class="cell-clip"><?= h(mb_substr($m['mensaje'], 0, 140)) ?></div></td>
                    <td><span class="pill <?= $cls ?>"><i class="fas <?= $ico ?>"></i><?= h($etq) ?></span></td>
                    <td class="cell-muted tabular"><?= fecha($m['created_at']) ?></td>
                    <td class="cell-muted"><?= h($m['atendido_nombre'] ?: '—') ?></td>
                    <td class="is-center">
                        <div class="row-actions">
                            <a class="row-btn" href="mensaje.php?id=<?= (int)$m['id'] ?>" title="Ver y gestionar"><i class="fas fa-eye"></i></a>
                            <?php if ($wa): ?><a class="row-btn row-btn-wa" href="<?= h($wa) ?>" target="_blank" rel="noopener" title="Responder por WhatsApp"><i class="fab fa-whatsapp"></i></a><?php endif; ?>
                            <?php if (!$anon): ?><a class="row-btn" href="<?= h(mail_link($m['email'], $m['nombres'], $u['nombre'])) ?>" title="Responder por correo"><i class="fas fa-envelope"></i></a><?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="data-footer">
        <span>
            <?php if ($total): ?>Mostrando <strong><?= $desde + 1 ?>–<?= $desde + count($filas) ?></strong> de <strong><?= $total ?></strong><?php else: ?>Sin resultados<?php endif; ?>
        </span>
        <?= pager_html($pag, $paginas, $qs) ?>
    </div>
</div>
<?php include __DIR__ . '/inc/footer.php'; ?>
