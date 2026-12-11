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

    // Tema claro / oscuro
    var tb = document.getElementById('btnTema');
    function pintarTema() {
        if (!tb) return;
        var osc = html.dataset.theme === 'dark';
        tb.querySelector('i').className = osc ? 'fas fa-sun' : 'fas fa-moon';
        tb.querySelector('span').textContent = osc ? 'Claro' : 'Oscuro';
    }
    if (tb) tb.addEventListener('click', function () {
        var t = html.dataset.theme === 'dark' ? 'light' : 'dark';
        html.dataset.theme = t; html.dataset.bsTheme = t;
        try { localStorage.setItem('stg_panel_tema', t); } catch (e) {}
        pintarTema();
    });
    pintarTema();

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
