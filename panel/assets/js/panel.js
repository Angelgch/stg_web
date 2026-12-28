/* Comportamiento básico del panel: menú lateral, tema y utilidades. */
(function () {
    var html = document.documentElement;

    // Menú lateral: en escritorio colapsa, en móvil abre el cajón
    var btn = document.getElementById('btnMenu');
    if (btn) btn.addEventListener('click', function () {
        if (innerWidth >= 992) {
            var v = html.dataset.sidebar === 'collapsed' ? 'expanded' : 'collapsed';
            html.dataset.sidebar = v;
            try { localStorage.setItem('stg_panel_sb', v); } catch (e) {}
        } else {
            document.body.classList.toggle('menu-open');
        }
    });
    var bd = document.getElementById('sbBackdrop');
    if (bd) bd.addEventListener('click', function () { document.body.classList.remove('menu-open'); });

    // Tema claro / oscuro (solo icono)
    var tb = document.getElementById('btnTema');
    function pintarTema() {
        if (!tb) return;
        tb.querySelector('i').className = html.dataset.theme === 'dark' ? 'fas fa-sun' : 'fas fa-moon';
    }
    if (tb) tb.addEventListener('click', function () {
        var t = html.dataset.theme === 'dark' ? 'light' : 'dark';
        html.dataset.theme = t; html.dataset.bsTheme = t;
        try { localStorage.setItem('stg_panel_tema', t); } catch (e) {}
        pintarTema();
    });
    pintarTema();

    // Buscar <-> Limpiar en el mismo botón (la barra no cambia de tamaño)
    var ff = document.querySelector('form[data-filtro]');
    if (ff) {
        var bf = ff.querySelector('[data-accion-filtro]'),
            qi = ff.elements.q, es = ff.elements.estado,
            aq = ff.dataset.q, ae = ff.dataset.estado,
            aplicado = aq !== '' || ae !== '';
        var pintarFiltro = function () {
            var limpiar = aplicado && qi.value.trim() === aq && es.value === ae;
            bf.dataset.modo = limpiar ? 'limpiar' : 'buscar';
            bf.type = limpiar ? 'button' : 'submit';
            bf.classList.toggle('btn-stg-soft', limpiar);
            bf.classList.toggle('btn-stg-primary', !limpiar);
            bf.querySelector('i').className = 'fas ' + (limpiar ? 'fa-xmark' : 'fa-magnifying-glass');
            bf.querySelector('span').textContent = limpiar ? 'Limpiar' : 'Buscar';
        };
        bf.addEventListener('click', function (e) {
            if (bf.dataset.modo === 'limpiar') { e.preventDefault(); location.href = ff.dataset.limpiar; }
        });
        qi.addEventListener('input', pintarFiltro);
        es.addEventListener('change', pintarFiltro);
        pintarFiltro();
    }

    // Modal confirmar activar / desactivar usuario
    var mt = document.getElementById('modalToggle');
    if (mt) mt.addEventListener('show.bs.modal', function (e) {
        var b = e.relatedTarget, des = b.dataset.activo === '1', ok = mt.querySelector('.js-ok');
        mt.querySelector('[name=id]').value = b.dataset.id;
        mt.querySelector('.js-titulo').textContent = des ? '¿Desactivar esta cuenta?' : '¿Activar esta cuenta?';
        mt.querySelector('.js-nombre').textContent = b.dataset.nombre;
        mt.querySelector('.js-resto').textContent = des
            ? 'ya no podrá ingresar al panel. Puedes activarla de nuevo cuando quieras.'
            : 'volverá a poder ingresar al panel.';
        ok.textContent = des ? 'Sí, desactivar' : 'Sí, activar';
        ok.className = 'btn-stg js-ok ' + (des ? 'btn-stg-danger' : 'btn-stg-primary');
        ok.disabled = false;
    });

    // Evita doble envío de formularios
    document.querySelectorAll('form[data-once]').forEach(function (f) {
        f.addEventListener('submit', function () {
            var b = f.querySelector('button[type=submit]');
            if (b) setTimeout(function () { b.disabled = true; }, 0);
        });
    });

    // Modal "cambiar contraseña" de usuarios: rellena datos del usuario elegido
    var mp = document.getElementById('modalClave');
    if (mp) mp.addEventListener('show.bs.modal', function (e) {
        var b = e.relatedTarget;
        mp.querySelector('[name=id]').value = b.dataset.id;
        mp.querySelector('.js-nombre').textContent = b.dataset.nombre;
        mp.querySelector('[name=password]').value = '';
    });

    // Generador de contraseña temporal
    document.querySelectorAll('[data-generar]').forEach(function (b) {
        b.addEventListener('click', function () {
            var cs = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789', p = '', a = new Uint32Array(14);
            crypto.getRandomValues(a);
            a.forEach(function (n) { p += cs[n % cs.length]; });
            var i = document.querySelector(b.dataset.generar);
            i.type = 'text'; i.value = p; i.select();
        });
    });
})();
