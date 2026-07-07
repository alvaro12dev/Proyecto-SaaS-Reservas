// Estado básico de la vista cliente.
        let negocios = [];
        let servicios = [];
        let disponibilidadActual = [];
        let calendarioFecha = null;
        let misReservas = [];
        const API_BASE_URL = new URL('../api/', window.location.href);

        function urlApi(path) {
            return new URL(path, API_BASE_URL).toString();
        }

        const usuarioInfo = document.getElementById('usuarioInfo');
        const usuarioInfoTop = document.getElementById('usuarioInfoTop');
        const mensaje = document.getElementById('mensaje');
        const selectorNegocio = document.getElementById('selectorNegocio');
        const selectorServicio = document.getElementById('selectorServicio');
        const listaDisponibilidad = document.getElementById('listaDisponibilidad');
        const listaMisReservas = document.getElementById('listaMisReservas');
        const listaHorasDisponibles = document.getElementById('listaHorasDisponibles');
        const inputHoraReserva = document.getElementById('horaReserva');
        const inputFechaReserva = document.getElementById('fechaReserva');
        const horaSeleccionadaTexto = document.getElementById('horaSeleccionadaTexto');
        const infoNegocioNombre = document.getElementById('infoNegocioNombre');
        const infoNegocioDireccion = document.getElementById('infoNegocioDireccion');
        const infoNegocioHorario = document.getElementById('infoNegocioHorario');
        const infoServicioNombre = document.getElementById('infoServicioNombre');
        const infoServicioDuracion = document.getElementById('infoServicioDuracion');
        const infoServicioPrecio = document.getElementById('infoServicioPrecio');
        const inicioProximaCita = document.getElementById('inicioProximaCita');
        const inicioResumenEstados = document.getElementById('inicioResumenEstados');
        const irReservarBtn = document.getElementById('irReservarBtn');
        const spaProgress = document.getElementById('spaProgress');
        const avatarUsuarioImg = document.getElementById('avatarUsuarioImg');
        const negocioImagen = document.getElementById('negocioImagen');
        const negocioNombreCard = document.getElementById('negocioNombreCard');
        const negocioMetaCard = document.getElementById('negocioMetaCard');
        const adminGlobalLinkTop = document.getElementById('adminGlobalLinkTop');
        const adminGlobalLinkBottom = document.getElementById('adminGlobalLinkBottom');
        const perfilForm = document.getElementById('perfilForm');
        const perfilAvatarFile = document.getElementById('perfilAvatarFile');
        const perfilNombre = document.getElementById('perfilNombre');
        const perfilUsername = document.getElementById('perfilUsername');
        const perfilEmail = document.getElementById('perfilEmail');
        const linksSpa = Array.from(document.querySelectorAll('.bottom-nav a[href^="#"], a.btn[href^="#"]'));
        const themeToggleButton = document.getElementById('themeToggleButton');
        const THEME_STORAGE_KEY = 'clienteTema';

        function aplicarTemaCliente(tema) {
            const temaFinal = tema === 'dark' ? 'dark' : 'light';
            document.body.dataset.theme = temaFinal;
            if (themeToggleButton) {
                themeToggleButton.textContent = temaFinal === 'dark' ? 'Claro' : 'Oscuro';
                themeToggleButton.setAttribute('aria-pressed', temaFinal === 'dark' ? 'true' : 'false');
            }
        }

        function configurarTemaCliente() {
            let temaGuardado = 'light';
            try {
                temaGuardado = localStorage.getItem(THEME_STORAGE_KEY) || 'light';
            } catch (_error) {
                temaGuardado = 'light';
            }

            aplicarTemaCliente(temaGuardado);

            if (themeToggleButton) {
                themeToggleButton.addEventListener('click', function () {
                    const temaActual = document.body.dataset.theme === 'dark' ? 'dark' : 'light';
                    const temaNuevo = temaActual === 'dark' ? 'light' : 'dark';
                    aplicarTemaCliente(temaNuevo);
                    try {
                        localStorage.setItem(THEME_STORAGE_KEY, temaNuevo);
                    } catch (_error) {
                        // Si localStorage no esta disponible, el cambio queda en la sesion actual.
                    }
                });
            }
        }

        function crearAvatarComoImagen(texto, fondoA = '#1f6f78', fondoB = '#2f5961') {
            const etiqueta = String(texto || '?').trim().slice(0, 2).toUpperCase();
            const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="128" height="128"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="${fondoA}"/><stop offset="100%" stop-color="${fondoB}"/></linearGradient></defs><rect width="128" height="128" fill="url(#g)"/><text x="50%" y="54%" dominant-baseline="middle" text-anchor="middle" font-family="Segoe UI, Arial, sans-serif" font-size="52" font-weight="700" fill="#ffffff">${etiqueta}</text></svg>`;
            return `data:image/svg+xml;utf8,${encodeURIComponent(svg)}`;
        }

        function primerasIniciales(texto, max = 2) {
            const partes = String(texto || '').trim().split(/\s+/).filter(Boolean);
            if (partes.length === 0) return '?';
            return partes.slice(0, max).map((p) => p[0]).join('').toUpperCase();
        }

        function resolverUrlRecurso(urlRaw) {
            const url = String(urlRaw || '').trim();
            if (!url) return '';
            if (url.startsWith('data:')) return url;
            if (/^https?:\/\//i.test(url)) return url;
            if (url.startsWith('/')) {
                const publicIndex = window.location.pathname.toLowerCase().indexOf('/public/');
                const publicBase = publicIndex >= 0
                    ? window.location.pathname.slice(0, publicIndex + '/public/'.length)
                    : '/';

                if (url.startsWith('/uploads/')) {
                    return new URL(publicBase + url.replace(/^\//, ''), window.location.origin).toString();
                }

                return new URL(url, window.location.origin).toString();
            }

            const candidatos = [
                new URL(url, window.location.href).toString(),
                new URL(url, API_BASE_URL).toString(),
                new URL(`./${url}`, window.location.origin + '/').toString()
            ];
            return candidatos[0];
        }

        function sincronizarNombreUI(etiquetaCliente) {
            const nombreLimpio = String(etiquetaCliente || '').trim() || 'Cliente';
            if (usuarioInfo) usuarioInfo.textContent = nombreLimpio;
            if (usuarioInfoTop) usuarioInfoTop.textContent = nombreLimpio;
        }

        function iniciarTransicionVista() {
            if (!spaProgress) return;
            document.body.classList.remove('spa-loaded');
            document.body.classList.add('spa-loading');
        }

        function cerrarTransicionVista() {
            if (!spaProgress) return;
            document.body.classList.remove('spa-loading');
            document.body.classList.add('spa-loaded');
            setTimeout(function () {
                document.body.classList.remove('spa-loaded');
            }, 220);
        }

        function aplicarVistaPagina() {
            const seleccionPanel = document.getElementById('seleccionPanel');
            const reservaPanel = document.getElementById('reservaPanel');
            const misReservasPanel = document.getElementById('misReservasPanel');

            if (seleccionPanel) {
                seleccionPanel.style.display = '';
                seleccionPanel.classList.add('spa-enter');
            }
            if (reservaPanel) {
                reservaPanel.style.display = '';
                reservaPanel.classList.add('spa-enter');
            }
            if (misReservasPanel) {
                misReservasPanel.style.display = '';
                misReservasPanel.classList.add('spa-enter');
            }

            setTimeout(function () {
                const animados = document.querySelectorAll('.spa-enter');
                for (let i = 0; i < animados.length; i++) {
                    animados[i].classList.remove('spa-enter');
                }
            }, 220);
        }

        function mostrarMensaje(texto, tipo = 'success') {
            mensaje.textContent = texto;
            mensaje.className = `alert estado ${tipo === 'error' ? 'alert-danger' : 'alert-success'}`;
        }

        async function pedirDatos(url, opciones = {}) {
            const response = await fetch(url, { credentials: 'same-origin', ...opciones });
            const texto = await response.text();
            const textoLimpio = texto.replace(/^\uFEFF/, '');
            let data = {};

            try {
                data = textoLimpio ? JSON.parse(textoLimpio) : {};
            } catch (error) {
                const errorParseo = new Error('Respuesta no válida del servidor: ' + textoLimpio.slice(0, 180));
                errorParseo.httpStatus = response.status;
                throw errorParseo;
            }

            if (!response.ok) {
                const errorHttp = new Error(data.message || 'Error');
                errorHttp.httpStatus = response.status;
                throw errorHttp;
            }
            return data;
        }

        function nombreDia(dia) {
            const dias = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
            return dias[dia] || 'Día';
        }

        function formatearPrecio(precioBase) {
            const numero = Number(precioBase);
            if (!Number.isFinite(numero)) {
                return 'No disponible';
            }

            return `${numero.toFixed(2)} EUR`;
        }

        function formatearDuracionServicio(minutos) {
            const totalMinutos = Math.round(Number(minutos));
            if (!Number.isFinite(totalMinutos) || totalMinutos <= 0) {
                return 'No disponible';
            }

            if (totalMinutos < 60) {
                return `${totalMinutos} min`;
            }

            const horas = Math.floor(totalMinutos / 60);
            const restoMinutos = totalMinutos % 60;
            const textoHoras = horas === 1 ? '1 hora' : `${horas} horas`;

            return restoMinutos > 0 ? `${textoHoras} ${restoMinutos} min` : textoHoras;
        }

        function obtenerDiaSistema(fecha) {
            const jsDay = fecha.getDay(); // 0 domingo...6 sabado
            return jsDay === 0 ? 6 : jsDay - 1; // 0 lunes...6 domingo
        }

        function fechaSeleccionable(fecha, diasDisponibles) {
            return Array.isArray(diasDisponibles) && diasDisponibles.includes(obtenerDiaSistema(fecha));
        }

        function obtenerNegocioSeleccionado() {
            const negocioId = String(selectorNegocio.value || '');
            return negocios.find(function (n) {
                return String(n.id) === negocioId;
            }) || null;
        }

        function obtenerServicioSeleccionado() {
            const servicioId = String(selectorServicio.value || '');
            return servicios.find(function (s) {
                return String(s.id) === servicioId;
            }) || null;
        }

        function pintarInformacionSeleccion() {
            if (!infoNegocioNombre || !infoNegocioDireccion || !infoNegocioHorario || !infoServicioNombre || !infoServicioDuracion || !infoServicioPrecio) {
                return;
            }
            const negocio = obtenerNegocioSeleccionado();
            const servicio = obtenerServicioSeleccionado();

            infoNegocioNombre.textContent = negocio ? negocio.nombre : 'Sin seleccionar';
            infoNegocioDireccion.textContent = negocio && negocio.direccion ? negocio.direccion : 'No disponible';
            infoNegocioHorario.textContent = negocio && negocio.horario_general ? negocio.horario_general : 'No disponible';

            infoServicioNombre.textContent = servicio ? servicio.nombre : 'Sin seleccionar';
            infoServicioDuracion.textContent = servicio ? formatearDuracionServicio(servicio.duracion) : 'No disponible';
            infoServicioPrecio.textContent = servicio ? formatearPrecio(servicio.precio_base) : 'No disponible';
            actualizarTarjetaNegocio(negocio);
            actualizarBotonIrReservar();
        }

        function actualizarTarjetaNegocio(negocio) {
            if (!negocioImagen || !negocioNombreCard || !negocioMetaCard) {
                return;
            }
            if (!negocio) {
                negocioNombreCard.textContent = 'Establecimiento';
                negocioMetaCard.textContent = 'Selecciona un negocio para ver detalles';
                negocioImagen.src = crearAvatarComoImagen('ES', '#f0b27a', '#d9822b');
                return;
            }

            const nombre = String(negocio.nombre || 'Establecimiento');
            const direccion = String(negocio.direccion || 'Dirección no disponible');
            negocioNombreCard.textContent = nombre;
            negocioMetaCard.textContent = direccion;
            const urlImagen = String(negocio.imagen_url || negocio.logo_url || negocio.foto_url || '').trim();
            negocioImagen.src = resolverUrlRecurso(urlImagen) || crearAvatarComoImagen(primerasIniciales(nombre), '#f0b27a', '#d9822b');
        }

        function actualizarBotonIrReservar() {
            if (!irReservarBtn || !selectorNegocio || !selectorServicio) {
                return;
            }

            const negocioId = String(selectorNegocio.value || '').trim();
            const servicioId = String(selectorServicio.value || '').trim();
            const fecha = inputFechaReserva ? String(inputFechaReserva.value || '').trim() : '';
            const puedeContinuar = !!negocioId && !!servicioId && !!fecha;

            irReservarBtn.classList.toggle('is-disabled-link', !puedeContinuar);
            irReservarBtn.setAttribute('aria-disabled', puedeContinuar ? 'false' : 'true');
            irReservarBtn.href = '#reservaPanel';
        }

        function aplicarSeleccionDesdeURL() {
            if (!selectorNegocio || !selectorServicio) {
                return;
            }

            const params = new URLSearchParams(window.location.search);
            const negocioIdUrl = String(params.get('negocio_id') || '').trim();
            const servicioIdUrl = String(params.get('servicio_id') || '').trim();

            if (negocioIdUrl) {
                selectorNegocio.value = negocioIdUrl;
            }

            if (servicioIdUrl) {
                selectorServicio.value = servicioIdUrl;
            }
        }

        function pintarNegocios() {
            if (!selectorNegocio) {
                return;
            }
            const negocioSeleccionado = String(selectorNegocio.value || '');
            selectorNegocio.innerHTML = '';
            if (negocios.length === 0) {
                selectorNegocio.innerHTML = '<option value="">No hay negocios</option>';
                pintarInformacionSeleccion();
                return;
            }

            const placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = 'Selecciona un negocio';
            selectorNegocio.appendChild(placeholder);

            for (let i = 0; i < negocios.length; i++) {
                const op = document.createElement('option');
                op.value = negocios[i].id;
                op.textContent = `${negocios[i].nombre} (${negocios[i].total_servicios} servicios)`;
                selectorNegocio.appendChild(op);
            }

            if (negocioSeleccionado) {
                selectorNegocio.value = negocioSeleccionado;
            }

            pintarInformacionSeleccion();
        }

        function pintarServicios() {
            if (!selectorServicio) {
                return;
            }
            const negocioId = selectorNegocio ? String(selectorNegocio.value || '').trim() : '';
            const servicioSeleccionado = String(selectorServicio.value || '');
            selectorServicio.innerHTML = '';
            selectorServicio.disabled = !negocioId;

            if (!negocioId) {
                selectorServicio.innerHTML = '<option value="">Elige primero un negocio</option>';
                pintarInformacionSeleccion();
                return;
            }

            if (servicios.length === 0) {
                selectorServicio.innerHTML = '<option value="">No hay servicios</option>';
                pintarInformacionSeleccion();
                return;
            }

            const placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = 'Selecciona un servicio';
            selectorServicio.appendChild(placeholder);

            for (let i = 0; i < servicios.length; i++) {
                const op = document.createElement('option');
                op.value = servicios[i].id;
                const precio = Number(servicios[i].precio_base);
                const textoPrecio = Number.isFinite(precio) ? ` | ${precio.toFixed(2)} EUR` : '';
                op.textContent = `${servicios[i].nombre} (${formatearDuracionServicio(servicios[i].duracion)}${textoPrecio})`;
                selectorServicio.appendChild(op);
            }

            if (servicioSeleccionado) {
                selectorServicio.value = servicioSeleccionado;
            }

            pintarInformacionSeleccion();
        }

        // Pinta disponibilidad semanal en texto.
        function pintarDisponibilidad(items) {
            if (!listaDisponibilidad) {
                return;
            }
            listaDisponibilidad.innerHTML = '';
            if (!items || items.length === 0) {
                listaDisponibilidad.innerHTML = '<div class="text-secondary">Sin tramos definidos.</div>';
                return;
            }

            for (let i = 0; i < items.length; i++) {
                const div = document.createElement('div');
                div.className = 'item-simple';
                div.textContent = `${nombreDia(Number(items[i].dia_semana))}: ${items[i].hora_inicio} - ${items[i].hora_fin}`;
                listaDisponibilidad.appendChild(div);
            }
        }

        function pintarHorasDisponibles(horas) {
            if (!listaHorasDisponibles || !inputHoraReserva || !horaSeleccionadaTexto) {
                return;
            }
            listaHorasDisponibles.innerHTML = '';
            reiniciarSeleccionHora();

            if (!horas || horas.length === 0) {
                listaHorasDisponibles.innerHTML = '<div class="text-secondary">No hay horas disponibles para esta fecha.</div>';
                return;
            }

            for (let i = 0; i < horas.length; i++) {
                const boton = document.createElement('button');
                boton.type = 'button';
                boton.className = 'hora-chip';
                boton.textContent = `${horas[i].hora_inicio} - ${horas[i].hora_fin}`;
                boton.addEventListener('click', function () {
                    const hora = String(horas[i].hora_inicio || '');
                    inputHoraReserva.value = hora.slice(0, 5);
                    horaSeleccionadaTexto.textContent = `${hora.slice(0, 5)} - ${String(horas[i].hora_fin || '').slice(0, 5)}`;
                    const chips = listaHorasDisponibles.querySelectorAll('.hora-chip');
                    for (let j = 0; j < chips.length; j++) {
                        chips[j].classList.remove('activa');
                    }
                    boton.classList.add('activa');
                });
                listaHorasDisponibles.appendChild(boton);
            }
        }

        function reiniciarSeleccionHora() {
            if (!inputHoraReserva || !horaSeleccionadaTexto || !listaHorasDisponibles) {
                return;
            }
            inputHoraReserva.value = '';
            horaSeleccionadaTexto.textContent = 'Sin seleccionar';
            const chips = listaHorasDisponibles.querySelectorAll('.hora-chip');
            for (let i = 0; i < chips.length; i++) {
                chips[i].classList.remove('activa');
            }
        }

        function limpiarFormularioReservaCompleto() {
            sessionStorage.removeItem('clienteSpaEstado');

            if (formReserva) {
                formReserva.reset();
            }

            if (selectorNegocio) {
                selectorNegocio.value = '';
            }

            servicios = [];
            disponibilidadActual = [];
            pintarServicios();
            pintarDisponibilidad([]);

            if (calendarioFecha) {
                calendarioFecha.clear();
                calendarioFecha.destroy();
                calendarioFecha = null;
            }

            if (inputFechaReserva) {
                inputFechaReserva.value = '';
            }

            reiniciarSeleccionHora();

            if (listaHorasDisponibles) {
                listaHorasDisponibles.innerHTML = '<div class="text-secondary">Selecciona negocio, servicio y fecha para ver horas.</div>';
            }

            pintarInformacionSeleccion();
            actualizarBotonIrReservar();

            if (history.replaceState) {
                history.replaceState({ hash: '#top', form: null }, '', '#top');
            }
        }

        async function cargarHorasDisponibles() {
            if (!selectorNegocio || !selectorServicio || !listaHorasDisponibles) {
                return;
            }
            const inputFecha = document.getElementById('fechaReserva');
            if (!inputFecha) {
                return;
            }
            const negocioId = String(selectorNegocio.value || '').trim();
            const servicioId = String(selectorServicio.value || '').trim();
            const fecha = String(inputFecha.value || '').trim();

            if (!negocioId || !servicioId || !fecha) {
                listaHorasDisponibles.innerHTML = '<div class="text-secondary">Selecciona negocio, servicio y fecha para ver horas.</div>';
                return;
            }

            try {
                const data = await pedirDatos(
                    `${urlApi('cliente/horarios_disponibles.php')}?negocio_id=${encodeURIComponent(negocioId)}&servicio_id=${encodeURIComponent(servicioId)}&fecha=${encodeURIComponent(fecha)}`
                );
                const horas = Array.isArray(data.data) ? data.data : [];
                pintarHorasDisponibles(horas);
            } catch (_error) {
                listaHorasDisponibles.innerHTML = '<div class="text-secondary">No se pudieron cargar las horas disponibles.</div>';
            }
        }

        // Pinta reservas del cliente y permite cancelarlas.
        function pintarMisReservas() {
            listaMisReservas.innerHTML = '';

            if (!misReservas || misReservas.length === 0) {
                listaMisReservas.innerHTML = '<div class="text-secondary">Aún no tienes citas registradas. Cuando reserves una, aparecerá aquí.</div>';
                if (inicioProximaCita) {
                    inicioProximaCita.innerHTML = '<div class="text-secondary">No tienes ninguna cita próxima por ahora.</div>';
                }
                if (inicioResumenEstados) {
                    inicioResumenEstados.innerHTML = '<div class="text-secondary">Sin actividad de citas todavía.</div>';
                }
                return;
            }

            pintarResumenInicio();
            const listaParaPintar = misReservas;

            for (let i = 0; i < listaParaPintar.length; i++) {
                const r = listaParaPintar[i];
                const horaInicio = String(r.hora_inicio || '').substring(0, 5);
                const horaFin = String(r.hora_fin || '').substring(0, 5);
                const div = document.createElement('div');
                div.className = 'item-simple';

                const texto = document.createElement('div');
                texto.textContent = `${r.fecha} ${horaInicio} - ${horaFin} | ${r.negocio_nombre} / ${r.servicio_nombre} | Estado: ${r.estado}`;
                div.appendChild(texto);

                if (r.estado !== 'cancelada') {
                    const boton = document.createElement('button');
                    boton.type = 'button';
                    boton.className = 'btn btn-sm btn-outline-danger mt-2';
                    boton.textContent = 'Cancelar';
                    boton.addEventListener('click', async function () {
                        try {
                            await pedirDatos(`${urlApi('cliente/mis_reservas_cliente.php')}?id=${encodeURIComponent(r.id)}`, { method: 'DELETE' });
                            mostrarMensaje('Reserva cancelada correctamente.');
                            await cargarMisReservas();
                        } catch (error) {
                            mostrarMensaje(error.message, 'error');
                        }
                    });
                    div.appendChild(boton);
                }

                listaMisReservas.appendChild(div);
            }
        }

        function obtenerFechaHoraCita(cita) {
            const fecha = String(cita.fecha || '');
            const hora = String(cita.hora_inicio || '').slice(0, 5);
            const fechaHora = new Date(`${fecha}T${hora}:00`);
            return Number.isNaN(fechaHora.getTime()) ? null : fechaHora;
        }

        function compararReservasPorProximidad(a, b) {
            const fechaA = obtenerFechaHoraCita(a);
            const fechaB = obtenerFechaHoraCita(b);
            const tiempoA = fechaA ? fechaA.getTime() : Number.MAX_SAFE_INTEGER;
            const tiempoB = fechaB ? fechaB.getTime() : Number.MAX_SAFE_INTEGER;

            if (tiempoA !== tiempoB) {
                return tiempoA - tiempoB;
            }

            return Number(a.id || 0) - Number(b.id || 0);
        }

        function pintarResumenInicio() {
            if (!inicioProximaCita || !inicioResumenEstados) {
                return;
            }

            const ahora = new Date();
            let pendientes = 0;
            let confirmadas = 0;
            let canceladas = 0;
            let proxima = null;

            for (let i = 0; i < misReservas.length; i++) {
                const cita = misReservas[i];
                const estado = String(cita.estado || '').toLowerCase();
                if (estado === 'confirmada') confirmadas++;
                else if (estado === 'cancelada') canceladas++;
                else pendientes++;

                if (estado !== 'cancelada') {
                    const fechaHora = obtenerFechaHoraCita(cita);
                    if (fechaHora && fechaHora >= ahora) {
                        if (!proxima || fechaHora < proxima.fechaHora) {
                            proxima = { cita: cita, fechaHora: fechaHora };
                        }
                    }
                }
            }

            if (proxima) {
                const c = proxima.cita;
                inicioProximaCita.innerHTML = `<strong>Próxima cita:</strong> ${c.fecha} ${String(c.hora_inicio || '').slice(0, 5)} - ${String(c.hora_fin || '').slice(0, 5)} | ${c.negocio_nombre} / ${c.servicio_nombre}`;
            } else {
                inicioProximaCita.innerHTML = '<strong>Próxima cita:</strong> No hay citas próximas.';
            }

            inicioResumenEstados.innerHTML = `
                <div class="panel resumen-mini"><span class="valor">${pendientes}</span><span class="label">Pendientes</span></div>
                <div class="panel resumen-mini"><span class="valor">${confirmadas}</span><span class="label">Confirmadas</span></div>
                <div class="panel resumen-mini"><span class="valor">${canceladas}</span><span class="label">Canceladas</span></div>
            `;
        }

        // Crea flatpickr de fecha y permite seleccionar solo dias con disponibilidad.
        function construirCalendario() {
            if (!document.getElementById('fechaReserva') || typeof flatpickr !== 'function') {
                return;
            }
            if (calendarioFecha) {
                calendarioFecha.destroy();
            }

            const diasDisponibles = [...new Set(disponibilidadActual.map((i) => Number(i.dia_semana)).filter(Number.isFinite))];

            calendarioFecha = flatpickr('#fechaReserva', {
                dateFormat: 'Y-m-d',
                minDate: 'today',
                disableMobile: true,
                disable: [
                    function (date) {
                        return !fechaSeleccionable(date, diasDisponibles);
                    }
                ],
                onChange: function () {
                    actualizarBotonIrReservar();
                    cargarHorasDisponibles();
                },
                onDayCreate: function (_dObj, _dStr, _fp, dayElem) {
                    if (fechaSeleccionable(dayElem.dateObj, diasDisponibles)) {
                        dayElem.classList.add('dia-disponible');
                    }
                }
            });

            if (inputFechaReserva && inputFechaReserva.value) {
                const fechaActual = calendarioFecha.parseDate(inputFechaReserva.value, 'Y-m-d');
                if (!fechaActual || !fechaSeleccionable(fechaActual, diasDisponibles)) {
                    calendarioFecha.clear();
                    reiniciarSeleccionHora();
                    actualizarBotonIrReservar();
                }
            }
        }

        // Valida sesión y fuerza que solo entre rol cliente.
        async function cargarSesionCliente() {
            const data = await pedirDatos(urlApi('auth/session.php'));
            const usuario = data.data || null;
            if (!usuario) {
                window.location.href = './index.html';
                return false;
            }

            if (!['cliente', 'admin'].includes(usuario.rol)) {
                window.location.href = './dashboard.html';
                return false;
            }

            if (usuario.rol === 'admin') {
                if (adminGlobalLinkTop) adminGlobalLinkTop.classList.remove('d-none');
                if (adminGlobalLinkBottom) adminGlobalLinkBottom.classList.remove('d-none');
            }

            const etiquetaCliente = (usuario.nombre || usuario.username || '')
                .toString()
                .trim();
            sincronizarNombreUI(etiquetaCliente);
            if (avatarUsuarioImg) {
                const base = etiquetaCliente || 'Cliente';
                const urlAvatar = String(usuario.avatar_url || usuario.foto_url || usuario.imagen_url || '').trim();
                avatarUsuarioImg.src = resolverUrlRecurso(urlAvatar) || crearAvatarComoImagen(primerasIniciales(base));
            }
            return true;
        }

        async function cargarPerfilUsuario() {
            if (!perfilForm || !perfilNombre || !perfilUsername || !perfilEmail) {
                return;
            }
            const res = await pedirDatos(urlApi('cliente/perfil.php'));
            const u = res.data || {};
            perfilNombre.value = String(u.nombre || '');
            perfilUsername.value = String(u.username || '');
            perfilEmail.value = String(u.email || '');
            sincronizarNombreUI(u.nombre || u.username || 'Cliente');

            if (avatarUsuarioImg) {
                const urlAvatar = resolverUrlRecurso(u.avatar_url || '');
                if (urlAvatar) {
                    avatarUsuarioImg.src = urlAvatar;
                }
            }
        }

        // Carga de catálogo para elegir negocio.
        async function cargarNegocios() {
            if (!selectorNegocio) {
                return;
            }
            const data = await pedirDatos(urlApi('catalogo/catalogo.php'));
            negocios = Array.isArray(data.data) ? data.data : [];
            pintarNegocios();
        }

        // Carga servicios y disponibilidad del negocio seleccionado.
        async function cargarServiciosYDisponibilidad() {
            if (!selectorNegocio || !selectorServicio) {
                return;
            }
            const negocioId = selectorNegocio.value;
            if (!negocioId) {
                servicios = [];
                disponibilidadActual = [];
                pintarServicios();
                pintarDisponibilidad([]);
                construirCalendario();
                await cargarHorasDisponibles();
                return;
            }

            const [serviciosRes, disponibilidadRes] = await Promise.all([
                pedirDatos(`${urlApi('catalogo/catalogo_servicios.php')}?negocio_id=${encodeURIComponent(negocioId)}`),
                pedirDatos(`${urlApi('catalogo/catalogo_disponibilidad.php')}?negocio_id=${encodeURIComponent(negocioId)}`)
            ]);

            servicios = Array.isArray(serviciosRes.data) ? serviciosRes.data : [];
            disponibilidadActual = Array.isArray(disponibilidadRes.data) ? disponibilidadRes.data : [];
            pintarServicios();
            pintarDisponibilidad(disponibilidadActual);
            construirCalendario();
            pintarInformacionSeleccion();
            await cargarHorasDisponibles();
            actualizarBotonIrReservar();
        }

        // Carga "mis reservas" del cliente logueado.
        async function cargarMisReservas() {
            const data = await pedirDatos(urlApi('cliente/mis_reservas_cliente.php'));
            misReservas = Array.isArray(data.data) ? data.data.sort(compararReservasPorProximidad) : [];
            pintarMisReservas();
        }

        // Crear reserva nueva.
        const formReserva = document.getElementById('formReserva');
        if (formReserva) {
            formReserva.addEventListener('submit', async function (e) {
                e.preventDefault();

                if (!selectorServicio || !selectorServicio.value) {
                    mostrarMensaje('Selecciona un servicio para reservar.', 'error');
                    return;
                }

                if (!inputHoraReserva || !inputHoraReserva.value) {
                    mostrarMensaje('Selecciona una hora disponible.', 'error');
                    return;
                }

                if (!inputFechaReserva || !String(inputFechaReserva.value || '').trim()) {
                    mostrarMensaje('Selecciona una fecha para reservar.', 'error');
                    return;
                }

                const formData = new FormData(e.target);
                formData.append('servicio_id', selectorServicio.value);
                formData.append('fecha', String(inputFechaReserva.value || '').trim());

                try {
                    await pedirDatos(urlApi('cliente/reservas_cliente.php'), { method: 'POST', body: formData });
                    mostrarMensaje('Reserva creada correctamente.');
                    await cargarMisReservas();
                    limpiarFormularioReservaCompleto();
                    document.getElementById('misReservasPanel')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                } catch (error) {
                    mostrarMensaje(error.message, 'error');
                }
            });
        }

        if (perfilAvatarFile) {
            perfilAvatarFile.addEventListener('change', function () {
                const archivo = perfilAvatarFile.files && perfilAvatarFile.files[0];
                if (!archivo || !avatarUsuarioImg) return;
                const temporal = URL.createObjectURL(archivo);
                avatarUsuarioImg.src = temporal;
            });
        }

        if (perfilForm) {
            perfilForm.addEventListener('submit', async function (e) {
                e.preventDefault();
                const formData = new FormData(perfilForm);
                try {
                    const res = await pedirDatos(urlApi('cliente/perfil.php'), {
                        method: 'POST',
                        body: formData
                    });
                    const data = res.data || {};
                    sincronizarNombreUI(data.nombre || data.username || perfilNombre?.value || 'Cliente');
                    if (data.avatar_url && avatarUsuarioImg) {
                        avatarUsuarioImg.src = resolverUrlRecurso(data.avatar_url);
                    }
                    mostrarMensaje('Perfil actualizado correctamente.');
                } catch (error) {
                    mostrarMensaje(error.message || 'No se pudo guardar el perfil.', 'error');
                }
            });
        }

        // Al cambiar de negocio se recargan servicios/disponibilidad.
        if (selectorNegocio) {
            selectorNegocio.addEventListener('change', async function () {
                try {
                    if (selectorServicio) selectorServicio.value = '';
                    if (inputFechaReserva) inputFechaReserva.value = '';
                    reiniciarSeleccionHora();
                    await cargarServiciosYDisponibilidad();
                } catch (error) {
                    mostrarMensaje('No se pudo cargar la info del negocio.', 'error');
                }
            });
        }

        if (selectorServicio) {
            selectorServicio.addEventListener('change', function () {
                reiniciarSeleccionHora();
                pintarInformacionSeleccion();
                cargarHorasDisponibles();
            });
        }

        if (irReservarBtn) {
            irReservarBtn.addEventListener('click', function (e) {
                const deshabilitado = irReservarBtn.getAttribute('aria-disabled') === 'true';
                if (deshabilitado) {
                    e.preventDefault();
                    mostrarMensaje('Selecciona negocio, servicio y fecha para buscar disponibilidad.', 'error');
                    return;
                }
                e.preventDefault();
                document.getElementById('reservaPanel')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        }

        if (inputFechaReserva) {
            inputFechaReserva.addEventListener('change', function () {
                actualizarBotonIrReservar();
                cargarHorasDisponibles();
            });
        }

        function guardarEstadoFormulario() {
            const estado = {
                negocioId: selectorNegocio ? String(selectorNegocio.value || '') : '',
                servicioId: selectorServicio ? String(selectorServicio.value || '') : '',
                fecha: document.getElementById('fechaReserva') ? String(document.getElementById('fechaReserva').value || '') : '',
                hora: inputHoraReserva ? String(inputHoraReserva.value || '') : ''
            };
            sessionStorage.setItem('clienteSpaEstado', JSON.stringify(estado));
            return estado;
        }

        function restaurarEstadoFormulario() {
            let estado = null;
            try {
                estado = JSON.parse(sessionStorage.getItem('clienteSpaEstado') || 'null');
            } catch (_error) {
                estado = null;
            }
            if (!estado) return;
            if (selectorNegocio && estado.negocioId) selectorNegocio.value = estado.negocioId;
            if (selectorServicio && estado.servicioId) selectorServicio.value = estado.servicioId;
            const fechaReserva = document.getElementById('fechaReserva');
            if (fechaReserva && estado.fecha) fechaReserva.value = estado.fecha;
            if (inputHoraReserva && estado.hora) inputHoraReserva.value = estado.hora;
        }

        function configurarEstadoLocal() {
            document.addEventListener('change', function (e) {
                const target = e.target;
                if (target && (target.id === 'selectorNegocio' || target.id === 'selectorServicio' || target.id === 'fechaReserva' || target.id === 'horaReserva')) {
                    guardarEstadoFormulario();
                }
            });
        }

        function actualizarNavActiva(hashObjetivo) {
            const hash = String(hashObjetivo || '#top').toLowerCase();
            const menuLinks = document.querySelectorAll('.bottom-nav a[href^="#"]');
            for (let i = 0; i < menuLinks.length; i++) {
                const href = String(menuLinks[i].getAttribute('href') || '').toLowerCase();
                const activa = href === hash;
                menuLinks[i].classList.toggle('active', activa);
                if (activa) menuLinks[i].setAttribute('aria-current', 'page');
                else menuLinks[i].removeAttribute('aria-current');
            }
        }

        function navegarInterno(hash, push = true) {
            const destino = String(hash || '#top');
            const objetivo = document.querySelector(destino);
            if (!objetivo) return;
            iniciarTransicionVista();
            if (push) {
                const estado = guardarEstadoFormulario();
                history.pushState({ hash: destino, form: estado }, '', destino);
            }
            objetivo.scrollIntoView({ behavior: 'smooth', block: 'start' });
            actualizarNavActiva(destino);
            setTimeout(cerrarTransicionVista, 180);
        }

        function configurarNavegacionSPA() {
            for (let i = 0; i < linksSpa.length; i++) {
                linksSpa[i].addEventListener('click', function (e) {
                    const href = String(linksSpa[i].getAttribute('href') || '');
                    if (!href.startsWith('#')) return;
                    e.preventDefault();
                    navegarInterno(href, true);
                });
            }

            window.addEventListener('popstate', function (event) {
                iniciarTransicionVista();
                const hash = String(event.state?.hash || window.location.hash || '#top');
                const estado = event.state?.form || null;
                if (estado) {
                    sessionStorage.setItem('clienteSpaEstado', JSON.stringify(estado));
                    restaurarEstadoFormulario();
                }
                const objetivo = document.querySelector(hash);
                if (objetivo) {
                    objetivo.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
                actualizarNavActiva(hash);
                setTimeout(cerrarTransicionVista, 180);
            });

            if (!history.state) {
                history.replaceState({ hash: '#top', form: guardarEstadoFormulario() }, '', '#top');
            }
            actualizarNavActiva(window.location.hash || '#top');
        }

        // Cierre de sesión simple.
        const logoutButton = document.getElementById('logoutButton');
        if (logoutButton) {
            logoutButton.addEventListener('click', async function () {
                try {
                    await pedirDatos(urlApi('auth/logout.php'), { method: 'POST' });
                    window.location.href = './index.html';
                } catch (error) {
                    mostrarMensaje('No se pudo cerrar sesión.', 'error');
                }
            });
        }

        // Inicializa toda la vista cliente.
        async function iniciar() {
            try {
                configurarTemaCliente();
                iniciarTransicionVista();
                if (avatarUsuarioImg && !avatarUsuarioImg.src) {
                    avatarUsuarioImg.src = crearAvatarComoImagen('CL');
                }
                actualizarTarjetaNegocio(null);
                configurarEstadoLocal();
                configurarNavegacionSPA();
                aplicarVistaPagina();
                const ok = await cargarSesionCliente();
                if (!ok) return;
                if (selectorNegocio && selectorServicio) {
                    await cargarNegocios();
                    restaurarEstadoFormulario();
                    aplicarSeleccionDesdeURL();
                    await cargarServiciosYDisponibilidad();
                    restaurarEstadoFormulario();
                    aplicarSeleccionDesdeURL();
                    pintarInformacionSeleccion();
                }
                await cargarPerfilUsuario();
                await cargarMisReservas();
                cerrarTransicionVista();
            } catch (error) {
                const status = Number(error?.httpStatus || 0);
                if (status === 401) {
                    window.location.href = './index.html';
                    return;
                }
                const detalle = String(error?.message || '').trim();
                mostrarMensaje(detalle || 'No se pudo cargar la vista cliente.', 'error');
                cerrarTransicionVista();
            }
        }

        iniciar();


