<?php
/* Layout propio del panel. Antes de incluirlo define: $titulo y $nav ('mensajes'|'usuarios'|'cuenta'). */
$u = usuario();
$nuevos = (int)db()->query("SELECT COUNT(*) FROM mensajes WHERE estado = 'nuevo'")->fetchColumn();
$flash = flash_get();
$nav = $nav ?? '';
?>
<!doctype html>
<html lang="es" data-sidebar="expanded">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= h($titulo ?? 'Panel') ?> | STG Panel</title>
    <script>
        try {
            var t = localStorage.getItem('stg_panel_tema') || 'light';
            document.documentElement.dataset.theme = t;
            document.documentElement.dataset.bsTheme = t;
            var s = localStorage.getItem('stg_panel_sb');
            if (s && innerWidth >= 992) document.documentElement.dataset.sidebar = s;
        } catch (e) {}
    </script>
    <link rel="icon" type="image/webp" href="../imagenes/logo1.webp">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="assets/css/shared.css" rel="stylesheet">
    <link href="assets/css/panel.css" rel="stylesheet">
</head>
<body class="app-body">

<header class="topbar">
    <div class="topbar-left">
        <button class="topbar-icon-btn btn-menu" id="btnMenu" type="button" aria-label="Abrir o cerrar menú"><i class="fas fa-bars"></i></button>
        <a class="topbar-brand" href="mensajes.php">
            <img class="topbar-logo" src="../imagenes/logo1.webp" alt="" onerror="this.style.display='none'">
            <span class="brand-text">Smart Talent Group <small>Panel</small></span>
        </a>
    </div>
    <div class="topbar-right">
        <button class="theme-pill" id="btnTema" type="button" aria-label="Cambiar entre tema claro y oscuro" title="Cambiar tema">
            <i class="fas fa-moon"></i>
        </button>
        <a class="user-chip" href="cuenta.php" title="Mi cuenta">
            <span class="avatar"><?= h(iniciales($u['nombre'])) ?></span>
            <span class="user-chip-text">
                <span class="user-chip-name"><?= h($u['nombre']) ?></span>
                <span class="user-chip-role"><?= $u['rol'] === 'superadmin' ? 'Superadministrador' : 'Administrador' ?></span>
            </span>
        </a>
    </div>
</header>

<aside class="sidebar" id="sidebar">
    <p class="sidebar-section-label"><span class="label-full">Navegación</span><span class="label-short">Nav</span></p>
    <nav class="sidebar-nav">
        <a class="sidebar-link<?= $nav === 'mensajes' ? ' active' : '' ?>" href="mensajes.php">
            <i class="fas fa-inbox"></i><span>Mensajes</span>
            <?php if ($nuevos > 0): ?><span class="sb-badge"><?= $nuevos ?></span><?php endif; ?>
        </a>
        <?php if ($u['rol'] === 'superadmin'): ?>
        <a class="sidebar-link<?= $nav === 'usuarios' ? ' active' : '' ?>" href="usuarios.php">
            <i class="fas fa-users"></i><span>Usuarios</span>
        </a>
        <?php endif; ?>
    </nav>

    <p class="sidebar-section-label is-spaced"><span class="label-full">Cuenta y ajustes</span><span class="label-short">Cnf</span></p>
    <nav class="sidebar-nav">
        <a class="sidebar-link<?= $nav === 'cuenta' ? ' active' : '' ?>" href="cuenta.php">
            <i class="fas fa-user-gear"></i><span>Mi cuenta</span>
        </a>
    </nav>

    <div class="sidebar-footer">
        <form method="post" action="logout.php">
            <?= csrf_field() ?>
            <button class="sidebar-link is-logout" type="submit"><i class="fas fa-right-from-bracket"></i><span>Cerrar sesión</span></button>
        </form>
    </div>
</aside>
<div class="sidebar-backdrop" id="sbBackdrop"></div>

<main class="main-content">
<div class="page-container">
<?php if ($flash): ?>
    <div class="alert-stg alert-stg-<?= $flash[0] === 'ok' ? 'success' : 'error' ?>" role="status">
        <i class="fas <?= $flash[0] === 'ok' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i><span><?= h($flash[1]) ?></span>
    </div>
<?php endif; ?>
