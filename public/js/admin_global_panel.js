(function () {
    // JS principal del panel admin global.
    // Hace 3 cosas: comprueba sesion, carga metricas y carga usuarios.
    var sesion = null;
    var moduloAdminUsuarios = null;

    var usuarioNav = document.getElementById('navbarUser');
    var botonAcceso = document.getElementById('accessButton');
    var botonCerrarSesion = document.getElementById('logoutButton');
    var aviso = document.getElementById('statusBanner');
    var cuerpoUsuariosAdmin = document.getElementById('usersAdminBody');
    var botonRecargarUsuarios = document.getElementById('refreshUsersButton');
    var pagosBody = document.getElementById('recentPaymentsBody');

    function mostrarAviso(mensaje, tipo) {
        if (!aviso) return;
        aviso.textContent = mensaje;
        aviso.className = 'aviso show ' + (tipo || 'success');
    }

    async function pedirDatos(url, opciones) {
        var respuesta = await fetch(url, Object.assign({ credentials: 'same-origin' }, opciones || {}));
        var texto = await respuesta.text();
        var datos = {};
        try {
            datos = texto ? JSON.parse(texto.replace(/^\uFEFF/, '').trim()) : {};
        } catch (_error) {
            throw new Error('La respuesta no es valida.');
        }
        if (!respuesta.ok) {
            var error = new Error((datos && datos.message) || 'Ha ocurrido un error.');
            error.httpStatus = respuesta.status;
            throw error;
        }
        return datos;
    }

    async function ejecutarCambio(config) {
        try {
            var opciones = { method: config.method || 'POST' };
            if (config.headers) opciones.headers = config.headers;
            if (config.body !== undefined && config.body !== null) opciones.body = config.body;
            var respuesta = await pedirDatos(config.url, opciones);
            if (config.mensajeOk) mostrarAviso(config.mensajeOk, 'success');
            var recargar = config.recargar || [];
            for (var i = 0; i < recargar.length; i++) {
                if (typeof recargar[i] === 'function') await recargar[i]();
            }
            await cargarMetricasGlobales();
            return respuesta;
        } catch (error) {
            mostrarAviso((config.mensajeError || 'No se pudo completar la operación.') + ' ' + (error.message || ''), 'error');
            return null;
        }
    }

    function formatearFecha(fecha) {
        if (!fecha) return 'Sin fecha';
        var objeto = new Date(fecha);
        if (Number.isNaN(objeto.getTime())) return fecha;
        return new Intl.DateTimeFormat('es-ES', { day: '2-digit', month: 'short', year: 'numeric' }).format(objeto);
    }

    function formatearDinero(valor, moneda) {
        return new Intl.NumberFormat('es-ES', {
            style: 'currency',
            currency: moneda || 'EUR'
        }).format(Number(valor || 0));
    }

    function ponerTexto(id, value) {
        var el = document.getElementById(id);
        if (el) el.textContent = value;
    }

    function pintarMetricas(metricas) {
        ponerTexto('metricTotalUsers', String(metricas.usuarios_totales || 0));
        ponerTexto('metricClients', String(metricas.clientes_registrados || 0));
        ponerTexto('metricOwners', String(metricas.propietarios_registrados || 0));
        ponerTexto('metricBusinesses', String(metricas.negocios_activos || 0));
        ponerTexto('metricAppointments', String(metricas.citas_totales || 0));
        ponerTexto('metricAppointmentsToday', String(metricas.citas_hoy || 0));
        ponerTexto('metricMonthRevenue', formatearDinero(metricas.ingresos_mes || 0, 'EUR'));
        ponerTexto('metricSubscriptions', String(metricas.suscripciones_activas || 0));
        ponerTexto('metricBlockedUsers', String(metricas.usuarios_bloqueados || 0));
    }

    function pintarPagos(pagos) {
        if (!pagosBody) return;
        if (!Array.isArray(pagos) || pagos.length === 0) {
            pagosBody.innerHTML = '<tr><td colspan="5" class="text-muted">No hay pagos recientes.</td></tr>';
            return;
        }

        pagosBody.innerHTML = pagos.map(function (pago) {
            return '<tr>' +
                '<td><div class="fw-semibold">' + escaparHtml(pago.usuario_nombre || '-') + '</div><div class="text-muted small">' + escaparHtml(pago.usuario_email || '-') + '</div></td>' +
                '<td>' + escaparHtml(pago.plan_nombre || '-') + '</td>' +
                '<td><span class="insignia-suave">' + escaparHtml(pago.estado || '-') + '</span></td>' +
                '<td>' + formatearDinero(pago.monto || 0, pago.moneda || 'EUR') + '</td>' +
                '<td>' + formatearFecha(pago.pagado_en || pago.creado_en) + '</td>' +
                '</tr>';
        }).join('');
    }

    function escaparHtml(valor) {
        return String(valor).replace(/[&<>"']/g, function (char) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[char];
        });
    }

    async function cargarMetricasGlobales() {
        var respuesta = await pedirDatos('../api/admin_global.php');
        var data = respuesta.data || {};
        pintarMetricas(data.metricas || {});
        pintarPagos(data.pagos_recientes || []);
    }

    async function cargarSesion() {
        var respuesta = await pedirDatos('../api/auth/session.php');
        sesion = respuesta.data || null;
        if (!sesion) throw new Error('No hay sesión.');
        if (sesion.rol !== 'admin') throw new Error('Solo admin global.');

        if (usuarioNav) usuarioNav.textContent = sesion.nombre || sesion.username || 'Admin';
        if (botonAcceso) botonAcceso.classList.add('d-none');
        document.body.classList.add('rol-admin');
    }

    if (window.ModuloAdminUsuarios) {
        moduloAdminUsuarios = window.ModuloAdminUsuarios({
            pedirDatos: pedirDatos,
            ejecutarCambio: ejecutarCambio,
            mostrarAviso: mostrarAviso,
            formatearFecha: formatearFecha,
            obtenerSesion: function () { return sesion; },
            cuerpoUsuariosAdmin: cuerpoUsuariosAdmin,
            botonRecargarUsuarios: botonRecargarUsuarios
        });
    }

    if (botonCerrarSesion) {
        botonCerrarSesion.addEventListener('click', async function () {
            try {
                await pedirDatos('../api/auth/logout.php', { method: 'POST' });
                window.location.href = './index.html';
            } catch (error) {
                mostrarAviso('No se pudo cerrar la sesión. ' + (error.message || ''), 'error');
            }
        });
    }

    async function iniciar() {
        try {
            await cargarSesion();
            if (moduloAdminUsuarios) moduloAdminUsuarios.sincronizarSesionUI();
            await cargarMetricasGlobales();
            if (moduloAdminUsuarios) await moduloAdminUsuarios.cargarUsuarios();
        } catch (error) {
            if (Number(error.httpStatus || 0) === 401) {
                window.location.href = './index.html';
                return;
            }
            if (String(error.message || '') === 'Solo admin global.') {
                window.location.href = './dashboard.html';
                return;
            }
            mostrarAviso('No se pudo cargar el panel admin. ' + (error.message || ''), 'error');
        }
    }

    iniciar();
})();
