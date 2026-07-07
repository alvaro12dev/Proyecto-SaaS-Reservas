// Modulo sencillo para gestionar usuarios.
// Esta hecho separado para no llenar panel_owner.js con mas codigo.
(function () {
    function crearModuloAdminUsuarios(config) {
        var pedirDatos = config.pedirDatos;
        var ejecutarCambio = config.ejecutarCambio;
        var mostrarAviso = config.mostrarAviso;
        var formatearFecha = config.formatearFecha;
        var obtenerSesion = config.obtenerSesion;

        var tablaUsuarios = config.cuerpoUsuariosAdmin;
        var botonRecargar = config.botonRecargarUsuarios;
        var inputBuscar = document.getElementById('usersAdminSearch');
        var filtroRol = document.getElementById('usersAdminRoleFilter');
        var filtroEstado = document.getElementById('usersAdminStatusFilter');

        var usuarios = [];

        function esAdmin() {
            var sesion = obtenerSesion();
            return sesion && sesion.rol === 'admin';
        }

        function puedeGestionar() {
            var sesion = obtenerSesion();
            var permisos = sesion && sesion.permisos ? sesion.permisos : {};
            return Boolean(esAdmin() || permisos.gestionar_usuarios);
        }

        function permisosAdmin(activado) {
            // Permisos que usa la API para saber que puede hacer cada usuario.
            return {
                acceso_panel: true,
                gestionar_negocios: true,
                gestionar_usuarios: activado,
                bloquear_usuarios: activado,
                eliminar_usuarios: activado,
                editar_roles: activado
            };
        }

        function ponerLinksAdmin() {
            var nav = document.querySelector('.navegacion-propietario');
            if (!nav) return;

            var iconoAdmin =
                '<svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">' +
                '<path d="M0 2a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2zm5 2.5a.5.5 0 0 0-1 0v7a.5.5 0 0 0 1 0zm3 2a.5.5 0 0 0-1 0v5a.5.5 0 0 0 1 0zm3-2a.5.5 0 0 0-1 0v7a.5.5 0 0 0 1 0z" />' +
                '</svg>';

            var iconoUsuarios =
                '<svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">' +
                '<path d="M11 6a3 3 0 1 1-6 0 3 3 0 0 1 6 0" />' +
                '<path fill-rule="evenodd" d="M0 8a8 8 0 1 1 16 0A8 8 0 0 1 0 8m8-7a7 7 0 0 0-5.468 11.37C3.242 11.226 4.805 10 8 10s4.757 1.225 5.468 2.37A7 7 0 0 0 8 1" />' +
                '</svg>';

            // Si el usuario es admin, aparece el panel global.
            if (esAdmin() && !nav.querySelector('[href="./admin_panel.html"]')) {
                var liAdmin = document.createElement('li');
                liAdmin.className = 'nav-item';
                liAdmin.innerHTML = '<a class="nav-link enlace-propietario d-flex align-items-center gap-2" href="./admin_panel.html">' + iconoAdmin + '<span>Admin global</span></a>';
                nav.insertBefore(liAdmin, nav.firstChild);
            }

            // Si puede gestionar usuarios, aparece el enlace de usuarios.
            if (puedeGestionar() && !nav.querySelector('[href="./usuarios_panel.html"]')) {
                var liUsuarios = document.createElement('li');
                liUsuarios.className = 'nav-item';
                liUsuarios.innerHTML = '<a class="nav-link enlace-propietario d-flex align-items-center gap-2" href="./usuarios_panel.html">' + iconoUsuarios + '<span>Usuarios</span></a>';
                nav.appendChild(liUsuarios);
            }
        }

        function limpiarTexto(texto) {
            return String(texto || '').replace(/[&<>"']/g, function (letra) {
                return {
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#039;'
                }[letra];
            });
        }

        function claseEstado(estado) {
            if (estado === 'bloqueado') return 'estado-cancelada';
            if (estado === 'eliminado') return 'estado-eliminado';
            return 'estado-confirmada';
        }

        function esPremium(usuario) {
            var suscripcion = usuario.suscripcion || {};
            var codigo = String(suscripcion.plan_codigo || 'free');
            var estado = String(suscripcion.estado || '');
            return codigo !== 'free' && ['activa', 'prueba', 'incompleta'].includes(estado);
        }

        function textoPlan(usuario) {
            var suscripcion = usuario.suscripcion || {};
            var nombre = suscripcion.plan_nombre || 'Free';
            var proveedor = suscripcion.proveedor ? ' · ' + suscripcion.proveedor : '';
            var fin = suscripcion.periodo_fin ? ' · hasta ' + formatearFecha(suscripcion.periodo_fin) : '';
            return nombre + proveedor + fin;
        }

        function crearUrlListado() {
            var params = new URLSearchParams();

            if (inputBuscar && inputBuscar.value.trim() !== '') {
                params.append('q', inputBuscar.value.trim());
            }
            if (filtroRol && filtroRol.value !== '') {
                params.append('rol', filtroRol.value);
            }
            if (filtroEstado && filtroEstado.value !== '') {
                params.append('estado', filtroEstado.value);
            }

            return '../api/propietario/usuarios_admin.php' + (params.toString() ? '?' + params.toString() : '');
        }

        async function guardarUsuario(usuario, fila) {
            var datos = {
                id: usuario.id,
                nombre: fila.querySelector('.js-nombre').value,
                username: fila.querySelector('.js-username').value,
                email: fila.querySelector('.js-email').value,
                telefono: fila.querySelector('.js-telefono').value,
                rol: fila.querySelector('.js-rol').value,
                estado: fila.querySelector('.js-estado').value,
                email_verificado: fila.querySelector('.js-verificado').checked,
                permisos: permisosAdmin(fila.querySelector('.js-permisos').checked)
            };

            await ejecutarCambio({
                url: '../api/propietario/usuarios_admin.php',
                method: 'PUT',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(datos),
                mensajeOk: 'Usuario guardado.',
                mensajeError: 'No se pudo guardar el usuario.',
                recargar: [cargarUsuarios]
            });
        }

        async function cambiarEstado(usuario, estadoNuevo) {
            await ejecutarCambio({
                url: '../api/propietario/usuarios_admin.php',
                method: 'PUT',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    id: usuario.id,
                    nombre: usuario.nombre,
                    username: usuario.username,
                    email: usuario.email,
                    telefono: usuario.telefono || '',
                    rol: usuario.rol || 'cliente',
                    estado: estadoNuevo,
                    email_verificado: Number(usuario.email_verificado || 0) === 1,
                    permisos: usuario.permisos || {}
                }),
                mensajeOk: 'Estado actualizado.',
                mensajeError: 'No se pudo cambiar el estado.',
                recargar: [cargarUsuarios]
            });
        }

        async function eliminarUsuario(usuario) {
            if (!window.confirm('Se eliminara el usuario "' + (usuario.username || usuario.nombre) + '".')) {
                return;
            }

            // Lo hacemos con PUT para evitar problemas con servidores que no aceptan DELETE.
            await cambiarEstado(usuario, 'eliminado');
        }

        async function asignarPlanManual(usuario, planCodigo, duracionDias) {
            var mensaje = planCodigo === 'free'
                ? '¿Pasar a Free a "' + (usuario.username || usuario.nombre) + '"?'
                : '¿Asignar premium manual a "' + (usuario.username || usuario.nombre) + '" durante ' + duracionDias + ' días?';

            if (!window.confirm(mensaje)) {
                return;
            }

            await ejecutarCambio({
                url: '../api/propietario/usuarios_admin.php?accion=suscripcion_manual',
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    usuario_id: usuario.id,
                    plan_codigo: planCodigo,
                    duracion_dias: duracionDias || 30
                }),
                mensajeOk: planCodigo === 'free' ? 'Plan cambiado a Free.' : 'Premium manual asignado.',
                mensajeError: 'No se pudo actualizar el plan manual.',
                recargar: [cargarUsuarios]
            });
        }

        function crearFila(usuario) {
            var fila = document.createElement('tr');
            var permisos = usuario.permisos || {};
            var estado = usuario.estado || 'activo';
            var fechaAlta = usuario.creado_en ? formatearFecha(usuario.creado_en) : 'Sin fecha';
            var usuarioActual = obtenerSesion() && String(obtenerSesion().id) === String(usuario.id);

            if (estado === 'eliminado') {
                fila.className = 'table-light text-muted';
            }

            fila.innerHTML =
                '<td>' +
                '<input class="campo js-nombre mb-2" value="' + limpiarTexto(usuario.nombre) + '">' +
                '<input class="campo js-username" value="' + limpiarTexto(usuario.username) + '">' +
                '<div class="text-muted small mt-1">ID ' + usuario.id + ' | Alta: ' + fechaAlta + '</div>' +
                '<div class="mt-2"><span class="insignia-suave ' + (esPremium(usuario) ? 'estado-confirmada' : '') + '">' + limpiarTexto(textoPlan(usuario)) + '</span></div>' +
                '</td>' +
                '<td>' +
                '<input class="campo js-email mb-2" type="email" value="' + limpiarTexto(usuario.email) + '">' +
                '<input class="campo js-telefono" value="' + limpiarTexto(usuario.telefono || '') + '" placeholder="Teléfono">' +
                '</td>' +
                '<td><select class="selector-campo js-rol"><option value="cliente">cliente</option><option value="propietario">propietario</option><option value="admin">admin</option></select></td>' +
                '<td><select class="selector-campo js-estado"><option value="activo">activo</option><option value="bloqueado">bloqueado</option><option value="eliminado">eliminado</option></select><div class="mt-2"><span class="insignia-suave ' + claseEstado(estado) + '">' + estado + '</span></div></td>' +
                '<td>' +
                '<label class="form-check mb-2"><input class="form-check-input js-verificado" type="checkbox"> Verificado</label>' +
                '<label class="form-check"><input class="form-check-input js-permisos" type="checkbox"> Gestión usuarios</label>' +
                '</td>' +
                '<td><div class="acciones-usuario-admin"></div></td>';

            fila.querySelector('.js-rol').value = usuario.rol || 'cliente';
            fila.querySelector('.js-estado').value = estado;
            fila.querySelector('.js-verificado').checked = Number(usuario.email_verificado || 0) === 1;
            fila.querySelector('.js-permisos').checked = Boolean(permisos.gestionar_usuarios);

            if (usuarioActual) {
                fila.querySelector('.js-estado').disabled = true;
            }

            var acciones = fila.querySelector('.acciones-usuario-admin');

            acciones.appendChild(crearBoton('Guardar', 'btn btn-sm boton-accion-admin boton-admin-guardar', function () {
                guardarUsuario(usuario, fila);
            }));

            if (estado === 'bloqueado') {
                acciones.appendChild(crearBoton('Desbloquear', 'btn btn-sm boton-accion-admin boton-admin-ok', function () {
                    cambiarEstado(usuario, 'activo');
                }));
            } else {
                acciones.appendChild(crearBoton('Bloquear', 'btn btn-sm boton-accion-admin boton-admin-aviso', function () {
                    cambiarEstado(usuario, 'bloqueado');
                }));
            }

            acciones.appendChild(crearBoton('Verificar', 'btn btn-sm boton-accion-admin boton-admin-ok', function () {
                cambiarVerificado(usuario);
            }));

            if (esAdmin() && usuario.rol === 'propietario' && estado !== 'eliminado') {
                if (esPremium(usuario)) {
                    acciones.appendChild(crearBoton('Pasar a Free', 'btn btn-sm boton-accion-admin boton-admin-aviso', function () {
                        asignarPlanManual(usuario, 'free', 0);
                    }));
                } else {
                    acciones.appendChild(crearBoton('Premium prueba', 'btn btn-sm boton-accion-admin boton-admin-premium', function () {
                        asignarPlanManual(usuario, 'premium_mensual', 30);
                    }));
                }
            }

            if (estado === 'eliminado') {
                acciones.appendChild(crearBoton('Restaurar', 'btn btn-sm boton-accion-admin boton-admin-ok', function () {
                    cambiarEstado(usuario, 'activo');
                }));
            } else if (usuarioActual) {
                var botonCuentaActual = crearBoton('Cuenta actual', 'btn btn-sm boton-accion-admin boton-admin-desactivado', function () {
                    mostrarAviso('No puedes eliminar la cuenta con la que has iniciado sesion.', 'error');
                });
                botonCuentaActual.title = 'No puedes eliminar tu propia cuenta.';
                acciones.appendChild(botonCuentaActual);
            } else {
                var botonEliminar = crearBoton('Eliminar', 'btn btn-sm boton-accion-admin boton-admin-peligro', function () {
                    eliminarUsuario(usuario);
                });
                acciones.appendChild(botonEliminar);
            }

            return fila;
        }

        async function cambiarVerificado(usuario) {
            await ejecutarCambio({
                url: '../api/propietario/usuarios_admin.php',
                method: 'PUT',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    id: usuario.id,
                    nombre: usuario.nombre,
                    username: usuario.username,
                    email: usuario.email,
                    telefono: usuario.telefono || '',
                    rol: usuario.rol || 'cliente',
                    estado: usuario.estado === 'eliminado' ? 'activo' : (usuario.estado || 'activo'),
                    email_verificado: true,
                    permisos: usuario.permisos || {}
                }),
                mensajeOk: 'Usuario verificado.',
                mensajeError: 'No se pudo verificar el usuario.',
                recargar: [cargarUsuarios]
            });
        }

        function crearBoton(texto, clase, accion) {
            var boton = document.createElement('button');
            boton.type = 'button';
            boton.className = clase;
            boton.textContent = texto;
            boton.addEventListener('click', accion);
            return boton;
        }

        function pintarUsuarios() {
            if (!tablaUsuarios) return;

            if (!puedeGestionar()) {
                tablaUsuarios.innerHTML = '<tr><td colspan="6" class="text-muted">No tienes permisos para gestionar usuarios.</td></tr>';
                return;
            }

            if (usuarios.length === 0) {
                tablaUsuarios.innerHTML = '<tr><td colspan="6" class="text-muted">No hay usuarios.</td></tr>';
                return;
            }

            tablaUsuarios.innerHTML = '';
            for (var i = 0; i < usuarios.length; i++) {
                tablaUsuarios.appendChild(crearFila(usuarios[i]));
            }
        }

        async function cargarUsuarios() {
            if (!obtenerSesion()) return;

            ponerLinksAdmin();

            if (!puedeGestionar()) {
                usuarios = [];
                pintarUsuarios();
                return;
            }

            var respuesta = await pedirDatos(crearUrlListado());
            usuarios = Array.isArray(respuesta.data) ? respuesta.data : [];
            pintarUsuarios();

            // El dashboard usa este evento para actualizar los numeros superiores.
            window.dispatchEvent(new CustomEvent('users-admin:updated', {
                detail: { usuarios: usuarios }
            }));
        }

        function activarEventos() {
            if (botonRecargar) {
                botonRecargar.addEventListener('click', cargarUsuarios);
            }

            if (inputBuscar) {
                inputBuscar.addEventListener('input', cargarUsuarios);
            }

            if (filtroRol) {
                filtroRol.addEventListener('change', cargarUsuarios);
            }

            if (filtroEstado) {
                filtroEstado.addEventListener('change', cargarUsuarios);
            }
        }

        activarEventos();

        return {
            sincronizarSesionUI: ponerLinksAdmin,
            cargarUsuarios: cargarUsuarios
        };
    }

    window.ModuloAdminUsuarios = crearModuloAdminUsuarios;
})();
