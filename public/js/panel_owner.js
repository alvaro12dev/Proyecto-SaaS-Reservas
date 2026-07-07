// Estado global simple del dashboard
        const STORAGE_NEGOCIO_ACTIVO = 'negocio_activo_id';

        let sesion = null;
        let negocios = [];
        let servicios = [];
        let disponibilidades = [];
        let citas = [];
        let estadisticas = null;
        let graficaEstadisticas = null;
        let graficaFacturacionServicios = null;
        let graficaFacturacionDiaria = null;
        let graficaEstadosMes = null;
        let graficaControlSaasAdmin = null;
        let estadisticasPremiumActivas = false;
        let estadoSuscripcion = null;
        let idNegocioSeleccionado = localStorage.getItem(STORAGE_NEGOCIO_ACTIVO) || '';
        let resumenUsuariosAdmin = {
            clientes: 0,
            propietarios: 0
        };

        // Referencias a elementos del DOM
        const usuarioNav = document.getElementById('navbarUser');
        const botonAcceso = document.getElementById('accessButton');
        const botonCerrarSesion = document.getElementById('logoutButton');
        const aviso = document.getElementById('statusBanner');
        const listaNegocios = document.getElementById('businessList');
        const listaServicios = document.getElementById('serviceList');
        const selectorNegocios = document.getElementById('businessSelector');
        const selectorNegociosTop = document.getElementById('businessSelectorTop');
        const botonRecargarServicios = document.getElementById('refreshServicesButton');
        const totalNegocios = document.getElementById('businessCount');
        const totalServicios = document.getElementById('serviceCount');
        const totalCitas = document.getElementById('appointmentCount');
        const summaryLabelOne = document.getElementById('summaryLabelOne');
        const summaryLabelTwo = document.getElementById('summaryLabelTwo');
        const summaryLabelThree = document.getElementById('summaryLabelThree');
        const summaryHelpOne = document.getElementById('summaryHelpOne');
        const summaryHelpTwo = document.getElementById('summaryHelpTwo');
        const summaryHelpThree = document.getElementById('summaryHelpThree');
        const nombreNegocioSeleccionado = document.getElementById('selectedBusinessName');
        const textoNegocioSeleccionado = document.getElementById('selectedBusinessMeta');
        const inputNegocioServicio = document.getElementById('servicioCreateBusinessId');
        const inputNegocioDisponibilidad = document.getElementById('disponibilidadNegocioId');
        const serviceKpiTotal = document.getElementById('serviceKpiTotal');
        const serviceKpiAveragePrice = document.getElementById('serviceKpiAveragePrice');
        const serviceKpiAverageDuration = document.getElementById('serviceKpiAverageDuration');
        const serviceKpiPriceRange = document.getElementById('serviceKpiPriceRange');
        const serviceCatalogPreview = document.getElementById('serviceCatalogPreview');
        const weeklyAvailabilityHours = document.getElementById('weeklyAvailabilityHours');
        const weeklyAvailabilitySummary = document.getElementById('weeklyAvailabilitySummary');
        const plantillaNegocio = document.getElementById('businessCardTemplate');
        const plantillaServicio = document.getElementById('serviceCardTemplate');
        const listaDisponibilidad = document.getElementById('listaDisponibilidad');
        const listaCitas = document.getElementById('listaCitas');
        const selectorServicioCita = document.getElementById('selectorServicioCita');
        const listaHorasCita = document.getElementById('listaHorasCita');
        const inputFechaCita = document.getElementById('fechaCita');
        const inputHoraInicioCita = document.getElementById('horaInicioCita');
        const botonRecargarCitas = document.getElementById('botonRecargarCitas');
        const filtroFechaCitas = document.getElementById('filtroFechaCitas');
        const statsPorDia = document.getElementById('statsPorDia');
        const statsPorSemana = document.getElementById('statsPorSemana');
        const statsPorMes = document.getElementById('statsPorMes');
        const statsRangoTexto = document.getElementById('statsRangoTexto');
        const canvasGraficaEstadisticas = document.getElementById('statsChart');
        const statsUsuariosActivos = document.getElementById('statsUsuariosActivos');
        const statsTopServiciosBody = document.getElementById('statsTopServiciosBody');
        const statsFacturacionMes = document.getElementById('statsFacturacionMes');
        const statsRevenueByServiceChart = document.getElementById('statsRevenueByServiceChart');
        const statsRevenueDailyChart = document.getElementById('statsRevenueDailyChart');
        const statsStatusChart = document.getElementById('statsStatusChart');
        const statsPremiumLock = document.getElementById('statsPremiumLock');
        const statsPremiumContent = document.getElementById('statsPremiumContent');
        const tieneModuloEstadisticas = Boolean(statsPremiumLock && statsPremiumContent);
        const adminSaasControl = document.getElementById('adminSaasControl');
        const adminSaasRango = document.getElementById('adminSaasRango');
        const adminTotalBusinesses = document.getElementById('adminTotalBusinesses');
        const adminNewClientsToday = document.getElementById('adminNewClientsToday');
        const adminNewOwnersToday = document.getElementById('adminNewOwnersToday');
        const adminNewServicesToday = document.getElementById('adminNewServicesToday');
        const adminNewAppointmentsToday = document.getElementById('adminNewAppointmentsToday');
        const adminSaasDailyBody = document.getElementById('adminSaasDailyBody');
        const adminSaasChart = document.getElementById('adminSaasChart');
        const upgradePlanButton = document.getElementById('upgradePlanButton');
        const cancelPlanButton = document.getElementById('cancelPlanButton');
        const premiumPlanSelect = document.getElementById('premiumPlanSelect');
        const cuerpoUsuariosAdmin = document.getElementById('usersAdminBody');
        const botonRecargarUsuarios = document.getElementById('refreshUsersButton');
        const ownerActions = document.querySelector('.acciones-propietario');
        const enlaceUsuariosNav = document.querySelector('.enlace-propietario[href="./usuarios_panel.html"], .enlace-propietario[href="#usuariosPanel"], .enlace-propietario[href="./dashboard.html#usuariosPanel"]');
        const panelUsuarios = document.getElementById('usuariosPanel');
        const subtituloMarca = document.querySelector('.navbar-brand small');
        let moduloAdminUsuarios = null;

        function tienePermisoGestionUsuarios() {
            const permisos = sesion?.permisos;
            return Boolean(sesion?.rol === 'admin' || (permisos && permisos.gestionar_usuarios));
        }

        // Calendarios/horas con flatpickr
        flatpickr('#fechaCita', {
            dateFormat: 'Y-m-d',
            minDate: 'today',
            onChange: function () {
                cargarHorasDisponiblesCita();
            }
        });
        flatpickr('#filtroFechaCitas', { dateFormat: 'Y-m-d', allowInput: true });
        flatpickr('#horaInicioCita', { enableTime: true, noCalendar: true, dateFormat: 'H:i', time_24hr: true });
        flatpickr('#horaInicioDisponibilidad', { enableTime: true, noCalendar: true, dateFormat: 'H:i', time_24hr: true });
        flatpickr('#horaFinDisponibilidad', { enableTime: true, noCalendar: true, dateFormat: 'H:i', time_24hr: true });

        // Muestra un mensaje rapido arriba del panel.
        const mostrarAviso = (mensaje, tipo = 'success') => {
            aviso.textContent = mensaje;
            aviso.className = `aviso show ${tipo}`;
        };

        // Junta un mensaje amigable + detalle tecnico (si existe).
        const mostrarError = (mensaje, error) => {
            const textoExtra = error && error.message ? ` ${error.message}` : '';
            mostrarAviso(mensaje + textoExtra, 'error');
        };

        // Muestra/oculta toda la gestion de usuarios segun rol.
        // Requisito: solo admin o usuarios con permiso explicito.
        const aplicarVisibilidadUsuariosAdmin = () => {
            const puedeVerUsuarios = tienePermisoGestionUsuarios();

            if (enlaceUsuariosNav) {
                const li = enlaceUsuariosNav.closest('li');
                if (li) {
                    li.style.display = puedeVerUsuarios ? '' : 'none';
                } else {
                    enlaceUsuariosNav.style.display = puedeVerUsuarios ? '' : 'none';
                }
            }

            if (panelUsuarios) {
                panelUsuarios.style.display = puedeVerUsuarios ? '' : 'none';
            }
        };

        // El módulo de usuarios admin se monta más abajo (users_admin_module.js).

        // Funcion base para llamar APIs y recibir JSON
        async function pedirDatos(url, opciones = {}) {
            const respuesta = await fetch(url, {
                credentials: 'same-origin',
                ...opciones
            });

            const texto = await respuesta.text();
            let datos = {};
            const textoNormalizado = (texto || '').replace(/^\uFEFF/, '').trim();

            try {
                datos = textoNormalizado ? JSON.parse(textoNormalizado) : {};
            } catch (error) {
                const errorParseo = new Error('La respuesta no es valida.');
                errorParseo.httpStatus = respuesta.status;
                throw errorParseo;
            }

            if (!respuesta.ok) {
                const detalle = datos.detail ? ` ${datos.detail}` : '';
                const errorHttp = new Error((datos.message || 'Ha ocurrido un error.') + detalle);
                errorHttp.httpStatus = respuesta.status;
                throw errorHttp;
            }

            return datos;
        }

        // Helper CRUD reutilizable:
        // - Llama a la API
        // - Muestra aviso de éxito/error
        // - Ejecuta recargas opcionales al terminar
        const ejecutarCambio = async ({
            url,
            method,
            body = null,
            headers = null,
            mensajeOk = '',
            mensajeError = 'No se pudo completar la operación.',
            recargar = []
        }) => {
            try {
                const opciones = { method: method || 'POST' };
                if (headers) {
                    opciones.headers = headers;
                }
                if (body !== null) {
                    opciones.body = body;
                }

                const respuesta = await pedirDatos(url, opciones);

                if (mensajeOk) {
                    mostrarAviso(mensajeOk);
                }

                for (let i = 0; i < recargar.length; i++) {
                    if (typeof recargar[i] === 'function') {
                        await recargar[i]();
                    }
                }

                return respuesta;
            } catch (error) {
                mostrarError(mensajeError, error);
                return null;
            }
        };

        function formatearFecha(fecha) {
            if (!fecha) {
                return 'Sin fecha';
            }

            const fechaObjeto = new Date(fecha);

            if (Number.isNaN(fechaObjeto.getTime())) {
                return fecha;
            }

            return new Intl.DateTimeFormat('es-ES', {
                day: '2-digit',
                month: 'short',
                year: 'numeric'
            }).format(fechaObjeto);
        }

        function formatearPrecioServicio(precioBase) {
            if (precioBase === null || precioBase === undefined || precioBase === '') {
                return '';
            }

            const numero = Number(precioBase);
            if (!Number.isFinite(numero)) {
                return '';
            }

            return `${numero.toFixed(2)} EUR`;
        }

        function formatearPrecioCorto(valor) {
            const numero = Number(valor);
            if (!Number.isFinite(numero)) {
                return '0,00 EUR';
            }

            return `${numero.toFixed(2).replace('.', ',')} EUR`;
        }

        function formatearDuracionServicio(minutos) {
            const totalMinutos = Math.round(Number(minutos));
            if (!Number.isFinite(totalMinutos) || totalMinutos <= 0) {
                return 'Duracion no definida';
            }

            if (totalMinutos < 60) {
                return `${totalMinutos} min`;
            }

            const horas = Math.floor(totalMinutos / 60);
            const restoMinutos = totalMinutos % 60;
            const textoHoras = horas === 1 ? '1 hora' : `${horas} horas`;

            return restoMinutos > 0 ? `${textoHoras} ${restoMinutos} min` : textoHoras;
        }

        function minutosEntreHoras(inicio, fin) {
            const partesInicio = String(inicio || '').slice(0, 5).split(':').map(Number);
            const partesFin = String(fin || '').slice(0, 5).split(':').map(Number);
            if (partesInicio.length < 2 || partesFin.length < 2) {
                return 0;
            }

            const minInicio = (partesInicio[0] * 60) + partesInicio[1];
            const minFin = (partesFin[0] * 60) + partesFin[1];
            return Math.max(0, minFin - minInicio);
        }

        function convertirHoraAMinutos(hora) {
            const partes = String(hora || '').slice(0, 5).split(':').map(Number);
            if (partes.length < 2 || !Number.isFinite(partes[0]) || !Number.isFinite(partes[1])) {
                return null;
            }

            return (partes[0] * 60) + partes[1];
        }

        function convertirMinutosAHora(minutos) {
            const horas = Math.floor(minutos / 60);
            const resto = minutos % 60;
            return `${String(horas).padStart(2, '0')}:${String(resto).padStart(2, '0')}`;
        }

        function obtenerDiaSemanaDesdeFecha(fecha) {
            const fechaObj = new Date(`${fecha}T00:00:00`);
            if (Number.isNaN(fechaObj.getTime())) {
                return null;
            }

            const diaJs = fechaObj.getDay();
            return diaJs === 0 ? 6 : diaJs - 1;
        }

        function obtenerServicioCitaSeleccionado() {
            const servicioId = String(selectorServicioCita?.value || '');
            return servicios.find((servicio) => String(servicio.id) === servicioId) || null;
        }

        function haySolapamientoMinutos(inicio, fin, citasDia) {
            for (let i = 0; i < citasDia.length; i++) {
                const cita = citasDia[i];
                if (String(cita.estado || '').toLowerCase() === 'cancelada') {
                    continue;
                }

                const citaInicio = convertirHoraAMinutos(cita.hora_inicio);
                const citaFin = convertirHoraAMinutos(cita.hora_fin);
                if (citaInicio === null || citaFin === null) {
                    continue;
                }

                if (inicio < citaFin && fin > citaInicio) {
                    return true;
                }
            }

            return false;
        }

        function horaCitaEstaEntreDisponibles() {
            if (!listaHorasCita || !inputHoraInicioCita) {
                return true;
            }

            const botones = Array.from(listaHorasCita.querySelectorAll('.boton-chip'));
            if (botones.length === 0) {
                return false;
            }

            const hora = String(inputHoraInicioCita.value || '').slice(0, 5);
            return botones.some((boton) => boton.textContent.startsWith(hora));
        }

        function formatearRangoCorto(inicio, fin) {
            // Convierte dos fechas a un texto corto: "06-12 abr"
            if (!inicio || !fin) {
                return '-';
            }

            const inicioFecha = new Date(inicio);
            const finFecha = new Date(fin);

            if (Number.isNaN(inicioFecha.getTime()) || Number.isNaN(finFecha.getTime())) {
                return '-';
            }

            const diaInicio = String(inicioFecha.getDate()).padStart(2, '0');
            const diaFin = String(finFecha.getDate()).padStart(2, '0');
            const mes = inicioFecha.toLocaleDateString('es-ES', { month: 'short' }).replace('.', '');
            return `${diaInicio}-${diaFin} ${mes}`;
        }

        function formatearSemanaSinMesSiRepite(inicio, fin, inicioMes) {
            if (!inicio || !fin) {
                return '-';
            }

            const inicioSemana = new Date(inicio);
            const finSemana = new Date(fin);
            const mesBase = inicioMes ? new Date(inicioMes) : null;

            if (Number.isNaN(inicioSemana.getTime()) || Number.isNaN(finSemana.getTime())) {
                return '-';
            }

            const diaInicio = String(inicioSemana.getDate()).padStart(2, '0');
            const diaFin = String(finSemana.getDate()).padStart(2, '0');
            const mesRepetido = mesBase
                && !Number.isNaN(mesBase.getTime())
                && inicioSemana.getMonth() === mesBase.getMonth()
                && inicioSemana.getFullYear() === mesBase.getFullYear();

            if (mesRepetido) {
                return `${diaInicio}-${diaFin}`;
            }

            const mes = inicioSemana.toLocaleDateString('es-ES', { month: 'short' }).replace('.', '');
            return `${diaInicio}-${diaFin} ${mes}`;
        }

        function formatearMesCorto(inicio) {
            // Convierte una fecha de inicio de mes a "abr 2026"
            if (!inicio) {
                return '-';
            }

            const fecha = new Date(inicio);
            if (Number.isNaN(fecha.getTime())) {
                return '-';
            }

            const mes = fecha.toLocaleDateString('es-ES', { month: 'short' }).replace('.', '');
            const anio = fecha.getFullYear();
            return `${mes} ${anio}`;
        }

        function obtenerNegocioSeleccionado() {
            for (let i = 0; i < negocios.length; i++) {
                if (String(negocios[i].id) === String(idNegocioSeleccionado)) {
                    return negocios[i];
                }
            }

            return null;
        }

        function actualizarTextoResumenPorRol() {
            if (!summaryLabelOne || !summaryLabelTwo || !summaryLabelThree) {
                return;
            }

            const esAdmin = sesion?.rol === 'admin';

            if (esAdmin) {
                summaryLabelOne.textContent = 'Total de clientes';
                summaryLabelTwo.textContent = 'Total de propietarios';
                summaryLabelThree.textContent = 'Total de negocios';
                if (summaryHelpOne) summaryHelpOne.textContent = 'Usuarios con rol cliente.';
                if (summaryHelpTwo) summaryHelpTwo.textContent = 'Usuarios con rol propietario.';
                if (summaryHelpThree) summaryHelpThree.textContent = 'Negocios creados en el sistema.';
                return;
            }

            summaryLabelOne.textContent = 'Negocios';
            summaryLabelTwo.textContent = 'Servicios activos';
            summaryLabelThree.textContent = 'Citas visibles';
            if (summaryHelpOne) summaryHelpOne.textContent = 'Total de negocios creados.';
            if (summaryHelpTwo) summaryHelpTwo.textContent = 'Servicios cargados del negocio seleccionado.';
            if (summaryHelpThree) summaryHelpThree.textContent = 'Citas del negocio activo segun el filtro aplicado.';
        }

        function actualizarResumenUsuariosAdmin(usuarios) {
            const list = Array.isArray(usuarios) ? usuarios : [];
            let clientes = 0;
            let propietarios = 0;

            for (let i = 0; i < list.length; i++) {
                const rol = String(list[i].rol || '').toLowerCase();
                if (rol === 'cliente') {
                    clientes += 1;
                } else if (rol === 'propietario') {
                    propietarios += 1;
                }
            }

            resumenUsuariosAdmin = { clientes: clientes, propietarios: propietarios };
            actualizarResumen();
        }

        function actualizarResumen() {
            const negocio = obtenerNegocioSeleccionado();
            const esAdminResumen = sesion?.rol === 'admin'
                && summaryLabelOne
                && summaryLabelTwo
                && summaryLabelThree;

            if (esAdminResumen) {
                totalNegocios.textContent = String(resumenUsuariosAdmin.clientes);
                totalServicios.textContent = String(resumenUsuariosAdmin.propietarios);
                totalCitas.textContent = String(negocios.length);
            } else {
                totalNegocios.textContent = String(negocios.length);
                totalServicios.textContent = String(servicios.length);
                totalCitas.textContent = String(citas.length);
            }
            nombreNegocioSeleccionado.textContent = negocio ? negocio.nombre : 'Ninguno';
            textoNegocioSeleccionado.textContent = negocio
                ? `ID ${negocio.id} - ${servicios.length} servicio(s) cargado(s)`
                : 'Selecciona un negocio para filtrar sus servicios.';
        }

        function aplicarAccesoEstadisticasPremium() {
            if (!tieneModuloEstadisticas) {
                return;
            }

            statsPremiumLock.classList.toggle('d-none', estadisticasPremiumActivas);
            statsPremiumContent.classList.toggle('d-none', !estadisticasPremiumActivas);
        }

        function pintarGraficaEstadisticas(dia, semana, mes) {
            if (!canvasGraficaEstadisticas || typeof Chart === 'undefined') {
                return;
            }

            const datos = [dia, semana, mes];

            if (!graficaEstadisticas) {
                // Primera vez: creamos la instancia.
                graficaEstadisticas = new Chart(canvasGraficaEstadisticas, {
                    type: 'bar',
                    data: {
                        labels: ['Día', 'Semana', 'Mes'],
                        datasets: [{
                            label: 'Citas',
                            data: datos,
                            backgroundColor: ['#f0b27a', '#4b91a0', '#1f6f78']
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    precision: 0
                                }
                            }
                        },
                        plugins: {
                            legend: {
                                display: false
                            }
                        }
                    }
                });
                return;
            }

            // Siguientes veces: solo refrescamos los datos.
            graficaEstadisticas.data.datasets[0].data = datos;
            graficaEstadisticas.update();
        }

        function formatearDinero(valor) {
            return new Intl.NumberFormat('es-ES', {
                style: 'currency',
                currency: 'EUR'
            }).format(Number(valor || 0));
        }

        function pintarGraficasFinancieras() {
            if (typeof Chart === 'undefined') {
                return;
            }

            const facturacionServicios = Array.isArray(estadisticas?.facturacion_servicios_mes)
                ? estadisticas.facturacion_servicios_mes
                : [];
            const labelsServicios = facturacionServicios.map((item) => String(item.nombre || 'Servicio'));
            const valoresServicios = facturacionServicios.map((item) => Number(item.total_facturado || 0));
            const totalMes = valoresServicios.reduce((total, valor) => total + valor, 0);

            if (statsFacturacionMes) {
                statsFacturacionMes.textContent = formatearDinero(totalMes);
            }

            if (statsRevenueByServiceChart) {
                if (!graficaFacturacionServicios) {
                    graficaFacturacionServicios = new Chart(statsRevenueByServiceChart, {
                        type: 'bar',
                        data: {
                            labels: labelsServicios,
                            datasets: [{
                                label: 'Facturacion estimada',
                                data: valoresServicios,
                                backgroundColor: '#4f46e5'
                            }]
                        },
                        options: {
                            indexAxis: 'y',
                            responsive: true,
                            maintainAspectRatio: false,
                            scales: {
                                x: {
                                    beginAtZero: true,
                                    ticks: {
                                        callback: function (value) {
                                            return Number(value || 0).toLocaleString('es-ES') + ' EUR';
                                        }
                                    }
                                }
                            },
                            plugins: {
                                legend: { display: false },
                                tooltip: {
                                    callbacks: {
                                        label: function (context) {
                                            return formatearDinero(context.parsed.x);
                                        }
                                    }
                                }
                            }
                        }
                    });
                } else {
                    graficaFacturacionServicios.data.labels = labelsServicios;
                    graficaFacturacionServicios.data.datasets[0].data = valoresServicios;
                    graficaFacturacionServicios.update();
                }
            }

            const facturacionDiaria = estadisticas?.facturacion_diaria_mes || {};
            const labelsDiarios = Array.isArray(facturacionDiaria.labels) ? facturacionDiaria.labels : [];
            const valoresDiarios = Array.isArray(facturacionDiaria.valores) ? facturacionDiaria.valores.map(Number) : [];

            if (statsRevenueDailyChart) {
                if (!graficaFacturacionDiaria) {
                    graficaFacturacionDiaria = new Chart(statsRevenueDailyChart, {
                        type: 'line',
                        data: {
                            labels: labelsDiarios,
                            datasets: [{
                                label: 'Facturación diaria',
                                data: valoresDiarios,
                                borderColor: '#16a34a',
                                backgroundColor: 'rgba(22, 163, 74, .14)',
                                tension: .3,
                                fill: true
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            scales: {
                                y: {
                                    beginAtZero: true,
                                    ticks: {
                                        callback: function (value) {
                                            return Number(value || 0).toLocaleString('es-ES') + ' EUR';
                                        }
                                    }
                                }
                            },
                            plugins: {
                                legend: { display: false },
                                tooltip: {
                                    callbacks: {
                                        label: function (context) {
                                            return formatearDinero(context.parsed.y);
                                        }
                                    }
                                }
                            }
                        }
                    });
                } else {
                    graficaFacturacionDiaria.data.labels = labelsDiarios;
                    graficaFacturacionDiaria.data.datasets[0].data = valoresDiarios;
                    graficaFacturacionDiaria.update();
                }
            }

            const estadosMes = estadisticas?.estados_mes || {};
            const valoresEstados = [
                Number(estadosMes.pendiente || 0),
                Number(estadosMes.confirmada || 0),
                Number(estadosMes.cancelada || 0)
            ];

            if (statsStatusChart) {
                if (!graficaEstadosMes) {
                    graficaEstadosMes = new Chart(statsStatusChart, {
                        type: 'doughnut',
                        data: {
                            labels: ['Pendientes', 'Confirmadas', 'Canceladas'],
                            datasets: [{
                                data: valoresEstados,
                                backgroundColor: ['#d97706', '#16a34a', '#dc2626']
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: {
                                    position: 'bottom'
                                }
                            }
                        }
                    });
                } else {
                    graficaEstadosMes.data.datasets[0].data = valoresEstados;
                    graficaEstadosMes.update();
                }
            }
        }

        function pintarGraficaControlSaas(labels, clientesSerie, propietarios, serviciosSerie, citasSerie) {
            if (!adminSaasChart) {
                return;
            }

            if (!graficaControlSaasAdmin) {
                graficaControlSaasAdmin = new Chart(adminSaasChart, {
                    type: 'line',
                    data: {
                        labels: labels,
                        datasets: [
                            {
                                label: 'Clientes',
                                data: clientesSerie,
                                borderColor: '#4b91a0',
                                backgroundColor: 'rgba(75, 145, 160, .16)',
                                tension: .3,
                                fill: false
                            },
                            {
                                label: 'Propietarios',
                                data: propietarios,
                                borderColor: '#1f6f78',
                                backgroundColor: 'rgba(31, 111, 120, .16)',
                                tension: .3,
                                fill: false
                            },
                            {
                                label: 'Servicios',
                                data: serviciosSerie,
                                borderColor: '#f0b27a',
                                backgroundColor: 'rgba(240, 178, 122, .16)',
                                tension: .3,
                                fill: false
                            },
                            {
                                label: 'Citas',
                                data: citasSerie,
                                borderColor: '#8a4f6a',
                                backgroundColor: 'rgba(138, 79, 106, .16)',
                                tension: .3,
                                fill: false
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    precision: 0
                                }
                            }
                        }
                    }
                });
                return;
            }

            graficaControlSaasAdmin.data.labels = labels;
            graficaControlSaasAdmin.data.datasets[0].data = clientesSerie;
            graficaControlSaasAdmin.data.datasets[1].data = propietarios;
            graficaControlSaasAdmin.data.datasets[2].data = serviciosSerie;
            graficaControlSaasAdmin.data.datasets[3].data = citasSerie;
            graficaControlSaasAdmin.update();
        }

        function pintarControlSaasAdmin() {
            if (!adminSaasControl) {
                return;
            }

            const esAdminGlobal = sesion?.rol === 'admin';
            const esPaginaEstadisticas = document.body.classList.contains('pagina-estadisticas');
            const control = estadisticas?.admin_control || null;
            const mostrar = Boolean(esAdminGlobal && esPaginaEstadisticas && control);
            adminSaasControl.classList.toggle('d-none', !mostrar);

            if (!mostrar) {
                return;
            }

            const rangoInicio = control?.rango?.inicio || '-';
            const rangoFin = control?.rango?.fin || '-';
            adminSaasRango.textContent = `Últimos 7 días: ${rangoInicio} a ${rangoFin}`;

            const hoy = control?.hoy || {};
            const totales = control?.totales || {};
            adminTotalBusinesses.textContent = String(Number(totales.negocios ?? 0));
            adminNewClientsToday.textContent = String(Number(hoy.clientes ?? 0));
            adminNewOwnersToday.textContent = String(Number(hoy.propietarios ?? 0));
            adminNewServicesToday.textContent = String(Number(hoy.servicios ?? 0));
            adminNewAppointmentsToday.textContent = String(Number(hoy.citas ?? 0));

            const labels = Array.isArray(control?.labels) ? control.labels : [];
            const clientesSerie = Array.isArray(control?.clientes_nuevos_por_dia) ? control.clientes_nuevos_por_dia : [];
            const propietariosSerie = Array.isArray(control?.propietarios_nuevos_por_dia) ? control.propietarios_nuevos_por_dia : [];
            const serviciosSerie = Array.isArray(control?.servicios_nuevos_por_dia) ? control.servicios_nuevos_por_dia : [];
            const citasSerie = Array.isArray(control?.citas_nuevas_por_dia) ? control.citas_nuevas_por_dia : [];

            if (labels.length === 0) {
                adminSaasDailyBody.innerHTML = '<tr><td colspan="5" class="text-muted">Sin datos</td></tr>';
                return;
            }

            let html = '';
            for (let i = 0; i < labels.length; i++) {
                html += `
                    <tr>
                        <td>${labels[i]}</td>
                        <td>${Number(clientesSerie[i] ?? 0)}</td>
                        <td>${Number(propietariosSerie[i] ?? 0)}</td>
                        <td>${Number(serviciosSerie[i] ?? 0)}</td>
                        <td>${Number(citasSerie[i] ?? 0)}</td>
                    </tr>
                `;
            }
            adminSaasDailyBody.innerHTML = html;
            pintarGraficaControlSaas(labels, clientesSerie, propietariosSerie, serviciosSerie, citasSerie);
        }

        function pintarEstadisticas() {
            if (!tieneModuloEstadisticas) {
                pintarControlSaasAdmin();
                return;
            }

            // Si todavía no hay datos, dejamos la gráfica en cero.
            if (!estadisticas) {
                statsPorDia.textContent = '0';
                statsPorSemana.textContent = '0';
                statsPorMes.textContent = '0';
                statsRangoTexto.textContent = 'Sin datos de rango.';
                pintarGraficaEstadisticas(0, 0, 0);
                statsUsuariosActivos.textContent = '0';
                if (statsFacturacionMes) statsFacturacionMes.textContent = formatearDinero(0);
                statsTopServiciosBody.innerHTML = '<tr><td colspan="3" class="text-muted">Sin datos</td></tr>';
                pintarGraficasFinancieras();
                pintarControlSaasAdmin();
                return;
            }

            const dia = Number(estadisticas.por_dia ?? 0);
            const semana = Number(estadisticas.por_semana ?? 0);
            const mes = Number(estadisticas.por_mes ?? 0);

            statsPorDia.textContent = String(dia);
            statsPorSemana.textContent = String(semana);
            statsPorMes.textContent = String(mes);
            pintarGraficaEstadisticas(dia, semana, mes);

            const inicioSemana = estadisticas.semana?.inicio || '-';
            const finSemana = estadisticas.semana?.fin || '-';
            const inicioMes = estadisticas.mes?.inicio || '-';
            const semanaCorta = formatearSemanaSinMesSiRepite(inicioSemana, finSemana, inicioMes);
            const mesCorto = formatearMesCorto(inicioMes);
            statsRangoTexto.textContent = `Sem: ${semanaCorta} | Mes: ${mesCorto}`;

            statsUsuariosActivos.textContent = String(estadisticas.usuarios_activos_mes ?? 0);
            pintarGraficasFinancieras();

            // Top de servicios en formato tabla.
            const topServicios = Array.isArray(estadisticas.servicios_top_mes) ? estadisticas.servicios_top_mes : [];
            if (topServicios.length === 0) {
                statsTopServiciosBody.innerHTML = '<tr><td colspan="3" class="text-muted">Sin datos</td></tr>';
            } else {
                let htmlTop = '';
                for (let i = 0; i < topServicios.length; i++) {
                    const servicio = topServicios[i];
                    htmlTop += `
                        <tr>
                            <td>${i + 1}</td>
                            <td>${servicio.nombre}</td>
                            <td>${servicio.total_citas}</td>
                        </tr>
                    `;
                }
                statsTopServiciosBody.innerHTML = htmlTop;
            }

            pintarControlSaasAdmin();
        }

        function rellenarSelector() {
            // Rellenamos los dos selectores de negocio.
            selectorNegocios.innerHTML = '<option value="">Selecciona un negocio para cargar servicios</option>';
            selectorNegociosTop.innerHTML = '<option value="">Selecciona un negocio</option>';

            for (let i = 0; i < negocios.length; i++) {
                const opcion = document.createElement('option');
                opcion.value = negocios[i].id;
                opcion.textContent = `${negocios[i].nombre} - ID ${negocios[i].id}`;
                selectorNegocios.appendChild(opcion);

                const opcionTop = document.createElement('option');
                opcionTop.value = negocios[i].id;
                opcionTop.textContent = negocios[i].nombre;
                selectorNegociosTop.appendChild(opcionTop);
            }

            selectorNegocios.value = idNegocioSeleccionado;
            selectorNegociosTop.value = idNegocioSeleccionado;
        }

        function guardarNegocioActivo() {
            if (idNegocioSeleccionado) {
                localStorage.setItem(STORAGE_NEGOCIO_ACTIVO, idNegocioSeleccionado);
                return;
            }

            localStorage.removeItem(STORAGE_NEGOCIO_ACTIVO);
        }

        async function cambiarNegocioActivo(valor) {
            // Punto unico para cambiar negocio y recargar todo lo dependiente.
            const nuevoId = String(valor || '');
            const existe = nuevoId === '' || negocios.some(function (negocio) {
                return String(negocio.id) === nuevoId;
            });

            if (!existe) {
                mostrarAviso('El negocio seleccionado ya no esta disponible.', 'error');
                rellenarSelector();
                return;
            }

            idNegocioSeleccionado = nuevoId;
            guardarNegocioActivo();
            selectorNegocios.value = idNegocioSeleccionado;
            selectorNegociosTop.value = idNegocioSeleccionado;
            pintarNegocios();
            await cargarServicios();
            await cargarDisponibilidad();
            await cargarCitas();
            await cargarEstadisticasCitas();
            actualizarResumen();
        }

        // Dibuja la list de negocios en pantalla
        function pintarNegocios() {
            listaNegocios.innerHTML = '';

            if (negocios.length === 0) {
                listaNegocios.innerHTML = '<div class="estado-vacio"><h3 class="h5 fw-bold mb-2">Todavía no tienes negocios creados</h3><p class="mb-0">Empieza creando tu primer negocio. Cuando exista uno, podrás asociarle servicios desde el panel derecho.</p></div>';
                return;
            }

            for (let i = 0; i < negocios.length; i++) {
                const negocio = negocios[i];
                const copia = plantillaNegocio.content.cloneNode(true);
                const tarjeta = copia.querySelector('.elemento-lista');
                const titulo = copia.querySelector('.titulo-elemento');
                const subtitulo = copia.querySelector('.subtitulo-elemento');
                const insignia = copia.querySelector('.insignia-suave');
                const formulario = copia.querySelector('.formulario-editar-negocio');
                const botonGestionar = copia.querySelector('.boton-seleccionar-negocio');
                const botonEliminar = copia.querySelector('.boton-eliminar-negocio');

                if (String(negocio.id) === String(idNegocioSeleccionado)) {
                    tarjeta.classList.add('active');
                }

                titulo.textContent = negocio.nombre;
                subtitulo.textContent = `Creado el ${formatearFecha(negocio.creado_en)}`;
                insignia.textContent = `Negocio #${negocio.id}`;
                formulario.querySelector('input[name="id"]').value = negocio.id;
                formulario.querySelector('input[name="nombre"]').value = negocio.nombre;

                formulario.addEventListener('submit', async function (evento) {
                    evento.preventDefault();
                    await ejecutarCambio({
                        url: '../models/negocios.php',
                        method: 'PUT',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
                        body: new URLSearchParams(new FormData(formulario)),
                        mensajeOk: 'Negocio actualizado correctamente.',
                        mensajeError: 'No se pudo actualizar el negocio.',
                        recargar: [cargarNegocios]
                    });
                });

                botonGestionar.addEventListener('click', async function () {
                    await cambiarNegocioActivo(negocio.id);
                });

                botonEliminar.addEventListener('click', async function () {
                    const confirmar = window.confirm(`Se eliminara el negocio "${negocio.nombre}".`);

                    if (!confirmar) {
                        return;
                    }

                    const respuesta = await ejecutarCambio({
                        url: `../models/negocios.php?id=${encodeURIComponent(negocio.id)}`,
                        method: 'DELETE',
                        mensajeOk: 'Negocio eliminado correctamente.',
                        mensajeError: 'No se pudo eliminar el negocio.',
                        recargar: [cargarNegocios]
                    });
                    if (respuesta) {
                        if (String(idNegocioSeleccionado) === String(negocio.id)) {
                            idNegocioSeleccionado = '';
                            guardarNegocioActivo();
                            servicios = [];
                        }
                        pintarServicios();
                    }
                });

                listaNegocios.appendChild(copia);
            }
        }

        // Dibuja la list de servicios del negocio activo
        function actualizarResumenServicios() {
            if (!serviceKpiTotal && !serviceCatalogPreview) {
                return;
            }

            const total = servicios.length;
            const precios = servicios
                .map((servicio) => Number(servicio.precio_base))
                .filter((precio) => Number.isFinite(precio));
            const duraciones = servicios
                .map((servicio) => Number(servicio.duracion))
                .filter((duracion) => Number.isFinite(duracion) && duracion > 0);
            const precioMedio = precios.length > 0 ? precios.reduce((a, b) => a + b, 0) / precios.length : 0;
            const duracionMedia = duraciones.length > 0 ? duraciones.reduce((a, b) => a + b, 0) / duraciones.length : 0;

            if (serviceKpiTotal) serviceKpiTotal.textContent = String(total);
            if (serviceKpiAveragePrice) serviceKpiAveragePrice.textContent = formatearPrecioCorto(precioMedio);
            if (serviceKpiAverageDuration) serviceKpiAverageDuration.textContent = formatearDuracionServicio(duracionMedia);
            if (serviceKpiPriceRange) {
                if (precios.length === 0) {
                    serviceKpiPriceRange.textContent = 'Sin datos';
                } else {
                    serviceKpiPriceRange.textContent = `${formatearPrecioCorto(Math.min(...precios))} - ${formatearPrecioCorto(Math.max(...precios))}`;
                }
            }

            if (!serviceCatalogPreview) {
                return;
            }

            if (!idNegocioSeleccionado) {
                serviceCatalogPreview.innerHTML = '<div class="estado-vacio mb-0">Selecciona un negocio para previsualizar su catalogo.</div>';
                return;
            }

            if (servicios.length === 0) {
                serviceCatalogPreview.innerHTML = '<div class="estado-vacio mb-0">Crea servicios para ver aqui una previa del catalogo.</div>';
                return;
            }

            const destacados = servicios.slice(0, 4);
            serviceCatalogPreview.innerHTML = destacados.map((servicio) => {
                const precio = formatearPrecioServicio(servicio.precio_base) || 'Precio no definido';
                const duracion = formatearDuracionServicio(servicio.duracion);
                return `
                    <article class="item-vista-previa-catalogo">
                        <strong>${servicio.nombre}</strong>
                        <small>${duracion} · ${precio}</small>
                    </article>
                `;
            }).join('');
        }

        function pintarServicios() {
            listaServicios.innerHTML = '';
            inputNegocioServicio.value = idNegocioSeleccionado || '';
            actualizarResumen();
            actualizarResumenServicios();

            if (!idNegocioSeleccionado) {
                listaServicios.innerHTML = '<div class="estado-vacio"><h3 class="h5 fw-bold mb-2">Selecciona un negocio</h3><p class="mb-0">Cuando elijas un negocio, cargaremos aquí sus servicios para que puedas editarlos o crear nuevos sin escribir IDs manualmente.</p></div>';
                return;
            }

            if (servicios.length === 0) {
                listaServicios.innerHTML = '<div class="estado-vacio"><h3 class="h5 fw-bold mb-2">Sin servicios todavía</h3><p class="mb-0">Este negocio aún no tiene servicios. Usa el formulario superior para crear el primero.</p></div>';
                return;
            }

            for (let i = 0; i < servicios.length; i++) {
                const servicio = servicios[i];
                const copia = plantillaServicio.content.cloneNode(true);
                const titulo = copia.querySelector('.titulo-elemento');
                const subtitulo = copia.querySelector('.subtitulo-elemento');
                const insignia = copia.querySelector('.insignia-suave');
                const formulario = copia.querySelector('.formulario-editar-servicio');
                const botonEliminar = copia.querySelector('.boton-eliminar-servicio');

                titulo.textContent = servicio.nombre;
                subtitulo.textContent = `Creado el ${formatearFecha(servicio.creado_en)}`;
                const precioTexto = formatearPrecioServicio(servicio.precio_base);
                const duracionTexto = formatearDuracionServicio(servicio.duracion);
                insignia.textContent = precioTexto !== '' ? `${duracionTexto} | ${precioTexto}` : duracionTexto;
                formulario.querySelector('input[name="id"]').value = servicio.id;
                formulario.querySelector('input[name="negocio_id"]').value = servicio.negocio_id;
                formulario.querySelector('input[name="nombre"]').value = servicio.nombre;
                formulario.querySelector('input[name="duracion"]').value = servicio.duracion;
                const inputPrecioBase = formulario.querySelector('input[name="precio_base"]');
                if (inputPrecioBase) {
                    inputPrecioBase.value = servicio.precio_base !== null && servicio.precio_base !== undefined ? servicio.precio_base : '';
                }

                formulario.addEventListener('submit', async function (evento) {
                    evento.preventDefault();
                    await ejecutarCambio({
                        url: '../api/propietario/servicios.php',
                        method: 'PUT',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
                        body: new URLSearchParams(new FormData(formulario)),
                        mensajeOk: 'Servicio actualizado correctamente.',
                        mensajeError: 'No se pudo actualizar el servicio.',
                        recargar: [cargarServicios]
                    });
                });

                botonEliminar.addEventListener('click', async function () {
                    const confirmar = window.confirm(`Se eliminara el servicio "${servicio.nombre}".`);

                    if (!confirmar) {
                        return;
                    }

                    await ejecutarCambio({
                        url: `../api/propietario/servicios.php?id=${encodeURIComponent(servicio.id)}`,
                        method: 'DELETE',
                        mensajeOk: 'Servicio eliminado correctamente.',
                        mensajeError: 'No se pudo eliminar el servicio.',
                        recargar: [cargarServicios]
                    });
                });

                listaServicios.appendChild(copia);
            }

            rellenarSelectorServiciosCitas();
        }

        function rellenarSelectorServiciosCitas() {
            selectorServicioCita.innerHTML = '';

            if (servicios.length === 0) {
                selectorServicioCita.innerHTML = '<option value="">Sin servicios disponibles</option>';
                return;
            }

            for (let i = 0; i < servicios.length; i++) {
                const opcion = document.createElement('option');
                opcion.value = servicios[i].id;
                const precioTexto = formatearPrecioServicio(servicios[i].precio_base);
                const duracionTexto = formatearDuracionServicio(servicios[i].duracion);
                opcion.textContent = precioTexto !== ''
                    ? `${servicios[i].nombre} (${duracionTexto} | ${precioTexto})`
                    : `${servicios[i].nombre} (${duracionTexto})`;
                selectorServicioCita.appendChild(opcion);
            }
        }

        function nombreDia(numeroDia) {
            const dias = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
            return dias[numeroDia] || 'Día';
        }

        // Dibuja tramos de disponibilidad del negocio activo
        function actualizarResumenDisponibilidad() {
            if (!weeklyAvailabilitySummary && !weeklyAvailabilityHours) {
                return;
            }

            const resumen = [];
            let totalMinutos = 0;
            for (let i = 0; i < 7; i++) {
                resumen.push({ dia: i, tramos: [], minutos: 0 });
            }

            for (let i = 0; i < disponibilidades.length; i++) {
                const item = disponibilidades[i];
                const dia = Number(item.dia_semana);
                if (!Number.isInteger(dia) || dia < 0 || dia > 6) {
                    continue;
                }
                const minutos = minutosEntreHoras(item.hora_inicio, item.hora_fin);
                resumen[dia].tramos.push(`${String(item.hora_inicio || '').slice(0, 5)}-${String(item.hora_fin || '').slice(0, 5)}`);
                resumen[dia].minutos += minutos;
                totalMinutos += minutos;
            }

            if (weeklyAvailabilityHours) {
                weeklyAvailabilityHours.textContent = `${(totalMinutos / 60).toFixed(1).replace('.', ',')} h/semana`;
            }

            if (!weeklyAvailabilitySummary) {
                return;
            }

            if (!idNegocioSeleccionado) {
                weeklyAvailabilitySummary.innerHTML = '<div class="estado-vacio mb-0">Selecciona un negocio para ver su semana.</div>';
                return;
            }

            weeklyAvailabilitySummary.innerHTML = resumen.map((dia) => {
                const vacio = dia.tramos.length === 0;
                const horas = (dia.minutos / 60).toFixed(1).replace('.', ',');
                const tramos = vacio
                    ? '<span class="tramo-semanal">Sin tramos</span>'
                    : dia.tramos.map((tramo) => `<span class="tramo-semanal">${tramo}</span>`).join('');
                return `
                    <article class="dia-semanal ${vacio ? 'is-empty' : ''}">
                        <span>${nombreDia(dia.dia)}</span>
                        <strong>${horas} h</strong>
                        <div class="weekly-slots">${tramos}</div>
                    </article>
                `;
            }).join('');
        }

        function pintarDisponibilidad() {
            listaDisponibilidad.innerHTML = '';
            inputNegocioDisponibilidad.value = idNegocioSeleccionado || '';
            actualizarResumenDisponibilidad();

            if (!idNegocioSeleccionado) {
                listaDisponibilidad.innerHTML = '<div class="estado-vacio">Selecciona un negocio para ver y crear disponibilidad.</div>';
                return;
            }

            if (disponibilidades.length === 0) {
                listaDisponibilidad.innerHTML = '<div class="estado-vacio">No hay tramos de disponibilidad para este negocio.</div>';
                return;
            }

            for (let i = 0; i < disponibilidades.length; i++) {
                const bloque = document.createElement('div');
                bloque.className = 'elemento-lista';
                bloque.innerHTML = `
                    <div class="cabecera-elemento">
                        <div>
                            <h3 class="titulo-elemento">${nombreDia(Number(disponibilidades[i].dia_semana))}</h3>
                            <p class="subtitulo-elemento">${disponibilidades[i].hora_inicio} - ${disponibilidades[i].hora_fin}</p>
                        </div>
                        <span class="insignia-suave">#${disponibilidades[i].id}</span>
                    </div>
                    <div class="acciones-elemento">
                        <button type="button" class="boton-chip peligro" data-id="${disponibilidades[i].id}">Eliminar</button>
                    </div>
                `;

                const botonEliminar = bloque.querySelector('button');
                botonEliminar.addEventListener('click', async function () {
                    await ejecutarCambio({
                        url: `../models/disponibilidad.php?id=${encodeURIComponent(disponibilidades[i].id)}`,
                        method: 'DELETE',
                        mensajeOk: 'Disponibilidad eliminada.',
                        mensajeError: 'No se pudo eliminar la disponibilidad.',
                        recargar: [cargarDisponibilidad]
                    });
                });

                listaDisponibilidad.appendChild(bloque);
            }
        }

        // Dibuja citas del negocio activo (opcionalmente filtradas por fecha)
        function pintarCitas() {
            listaCitas.innerHTML = '';

            if (!idNegocioSeleccionado) {
                listaCitas.innerHTML = '<div class="estado-vacio">Selecciona un negocio para ver las citas.</div>';
                return;
            }

            if (citas.length === 0) {
                listaCitas.innerHTML = '<div class="estado-vacio">No hay citas para este filtro.</div>';
                return;
            }

            for (let i = 0; i < citas.length; i++) {
                // Estado simple para mostrar badge y color
                let estadoTexto = String(citas[i].estado || '').trim().toLowerCase();
                if (!estadoTexto) estadoTexto = 'pendiente';

                let estadoClase = 'estado-pendiente';
                if (estadoTexto === 'confirmada') {
                    estadoClase = 'estado-confirmada';
                } else if (estadoTexto === 'cancelada') {
                    estadoClase = 'estado-cancelada';
                }

                const estadoVisible = estadoTexto.charAt(0).toUpperCase() + estadoTexto.slice(1);

                const bloque = document.createElement('div');
                bloque.className = 'elemento-lista';
                const acciones = [];

                if (estadoTexto === 'pendiente') {
                    acciones.push(`<button type="button" class="boton-chip boton-confirmar-cita" data-id="${citas[i].id}">Confirmar</button>`);
                }

                acciones.push(`<button type="button" class="boton-chip peligro boton-eliminar-cita" data-id="${citas[i].id}">Eliminar</button>`);

                bloque.innerHTML = `
                    <div class="cabecera-elemento">
                        <div>
                            <h3 class="titulo-elemento">${citas[i].cliente_nombre}</h3>
                            <p class="subtitulo-elemento">${citas[i].fecha} ${citas[i].hora_inicio} - ${citas[i].hora_fin}</p>
                            <p class="subtitulo-elemento">${citas[i].cliente_email}</p>
                        </div>
                        <span class="insignia-suave ${estadoClase}">${estadoVisible}</span>
                    </div>
                    <div class="acciones-elemento">
                        ${acciones.join('')}
                    </div>
                `;

                const botonConfirmar = bloque.querySelector('.boton-confirmar-cita');
                if (botonConfirmar) {
                    botonConfirmar.addEventListener('click', async function () {
                        const citaActual = citas[i];
                        const estadoAnterior = citaActual.estado;
                        const confirmadaEnAnterior = citaActual.confirmada_en;

                        botonConfirmar.disabled = true;
                        botonConfirmar.textContent = 'Confirmando...';
                        mostrarAviso('Confirmando cita...', 'success');

                        citaActual.estado = 'confirmada';
                        citaActual.confirmada_en = new Date().toISOString().slice(0, 19).replace('T', ' ');
                        pintarCitas();

                        const datosConfirmacion = new URLSearchParams();
                        datosConfirmacion.append('id', citaActual.id);
                        datosConfirmacion.append('servicio_id', citaActual.servicio_id);
                        datosConfirmacion.append('cliente_nombre', citaActual.cliente_nombre);
                        datosConfirmacion.append('cliente_email', citaActual.cliente_email);
                        datosConfirmacion.append('fecha', citaActual.fecha);
                        datosConfirmacion.append('hora_inicio', citaActual.hora_inicio);
                        datosConfirmacion.append('estado', 'confirmada');

                        const respuesta = await ejecutarCambio({
                            url: '../api/propietario/citas.php',
                            method: 'PUT',
                            headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
                            body: datosConfirmacion,
                            mensajeOk: 'Cita confirmada correctamente.',
                            mensajeError: 'No se pudo confirmar la cita.',
                            recargar: [cargarCitas, cargarEstadisticasCitas]
                        });

                        if (!respuesta) {
                            citaActual.estado = estadoAnterior;
                            citaActual.confirmada_en = confirmadaEnAnterior;
                            pintarCitas();
                            await cargarCitas();
                        }
                    });
                }

                const botonEliminar = bloque.querySelector('.boton-eliminar-cita');
                botonEliminar.addEventListener('click', async function () {
                    await ejecutarCambio({
                        url: `../api/propietario/citas.php?id=${encodeURIComponent(citas[i].id)}`,
                        method: 'DELETE',
                        mensajeOk: 'Cita eliminada.',
                        mensajeError: 'No se pudo eliminar la cita.',
                        recargar: [cargarCitas]
                    });
                });

                listaCitas.appendChild(bloque);
            }
        }

        // Carga datos desde APIs
        async function cargarNegocios() {
            const respuesta = await pedirDatos('../models/negocios.php');
            negocios = Array.isArray(respuesta.data) ? respuesta.data : [];

            let existeSeleccion = false;

            for (let i = 0; i < negocios.length; i++) {
                if (String(negocios[i].id) === String(idNegocioSeleccionado)) {
                    existeSeleccion = true;
                }
            }

            if (!existeSeleccion) {
                idNegocioSeleccionado = negocios.length > 0 ? String(negocios[0].id) : '';
                guardarNegocioActivo();
            }

            rellenarSelector();
            pintarNegocios();
            actualizarResumen();
        }

        async function cargarServicios() {
            if (!idNegocioSeleccionado) {
                servicios = [];
                pintarServicios();
                await cargarHorasDisponiblesCita();
                return;
            }

            const respuesta = await pedirDatos(`../api/propietario/servicios.php?negocio_id=${encodeURIComponent(idNegocioSeleccionado)}`);
            servicios = Array.isArray(respuesta.data) ? respuesta.data : [];
            pintarServicios();
            await cargarHorasDisponiblesCita();
        }

        async function cargarDisponibilidad() {
            if (!idNegocioSeleccionado) {
                disponibilidades = [];
                pintarDisponibilidad();
                await cargarHorasDisponiblesCita();
                return;
            }

            const respuesta = await pedirDatos(`../models/disponibilidad.php?negocio_id=${encodeURIComponent(idNegocioSeleccionado)}`);
            disponibilidades = Array.isArray(respuesta.data) ? respuesta.data : [];
            pintarDisponibilidad();
            await cargarHorasDisponiblesCita();
        }

        async function cargarCitas() {
            if (!idNegocioSeleccionado) {
                citas = [];
                pintarCitas();
                actualizarResumen();
                return;
            }

            const params = new URLSearchParams();
            params.append('negocio_id', idNegocioSeleccionado);
            if (filtroFechaCitas.value) {
                params.append('fecha', filtroFechaCitas.value);
            }

            const respuesta = await pedirDatos(`../api/propietario/citas.php?${params.toString()}`);
            citas = Array.isArray(respuesta.data) ? respuesta.data : [];
            pintarCitas();
            actualizarResumen();
            await cargarHorasDisponiblesCita();
        }

        async function cargarHorasDisponiblesCita() {
            if (!listaHorasCita) {
                return;
            }

            listaHorasCita.innerHTML = '';

            if (!idNegocioSeleccionado) {
                listaHorasCita.textContent = 'Selecciona un negocio para ver horas disponibles.';
                return;
            }

            const servicio = obtenerServicioCitaSeleccionado();
            const fecha = String(inputFechaCita?.value || '').trim();
            if (!servicio || !fecha) {
                listaHorasCita.textContent = 'Selecciona servicio y fecha para ver horas disponibles.';
                return;
            }

            const diaSemana = obtenerDiaSemanaDesdeFecha(fecha);
            if (diaSemana === null) {
                listaHorasCita.textContent = 'La fecha debe tener formato YYYY-MM-DD.';
                return;
            }

            const duracion = Number(servicio.duracion);
            if (!Number.isFinite(duracion) || duracion <= 0) {
                listaHorasCita.textContent = 'El servicio no tiene una duracion valida.';
                return;
            }

            const tramosDia = disponibilidades.filter((item) => Number(item.dia_semana) === diaSemana);
            if (tramosDia.length === 0) {
                listaHorasCita.textContent = 'No hay disponibilidad para ese dia.';
                return;
            }

            let citasDia = [];
            try {
                const params = new URLSearchParams();
                params.append('negocio_id', idNegocioSeleccionado);
                params.append('fecha', fecha);
                const respuesta = await pedirDatos(`../api/propietario/citas.php?${params.toString()}`);
                citasDia = Array.isArray(respuesta.data) ? respuesta.data : [];
            } catch (error) {
                mostrarError('No se pudieron calcular las horas disponibles.', error);
                return;
            }

            const horas = [];
            for (let i = 0; i < tramosDia.length; i++) {
                const tramoInicio = convertirHoraAMinutos(tramosDia[i].hora_inicio);
                const tramoFin = convertirHoraAMinutos(tramosDia[i].hora_fin);
                if (tramoInicio === null || tramoFin === null) {
                    continue;
                }

                for (let inicio = tramoInicio; inicio + duracion <= tramoFin; inicio += duracion) {
                    const fin = inicio + duracion;
                    if (!haySolapamientoMinutos(inicio, fin, citasDia)) {
                        horas.push({
                            inicio: convertirMinutosAHora(inicio),
                            fin: convertirMinutosAHora(fin)
                        });
                    }
                }
            }

            if (horas.length === 0) {
                listaHorasCita.textContent = 'No quedan horas libres para ese servicio y fecha.';
                return;
            }

            for (let i = 0; i < horas.length; i++) {
                const boton = document.createElement('button');
                boton.type = 'button';
                boton.className = 'boton-chip';
                boton.textContent = `${horas[i].inicio} - ${horas[i].fin}`;
                boton.addEventListener('click', function () {
                    if (inputHoraInicioCita) {
                        inputHoraInicioCita.value = horas[i].inicio;
                    }

                    const botones = listaHorasCita.querySelectorAll('.boton-chip');
                    for (let j = 0; j < botones.length; j++) {
                        botones[j].classList.remove('active');
                    }
                    boton.classList.add('active');
                });
                listaHorasCita.appendChild(boton);
            }
        }

        const cargarEstadisticasCitas = async () => {
            if (!estadisticasPremiumActivas) {
                return;
            }
            // Pedimos a la API el resumen dia/semana/mes del usuario.
            const params = new URLSearchParams();
            params.append('accion', 'estadisticas');

            // Si hay negocio seleccionado, filtramos la estadistica a ese negocio.
            if (idNegocioSeleccionado) {
                params.append('negocio_id', idNegocioSeleccionado);
            }

            const respuesta = await pedirDatos(`../api/propietario/citas.php?${params.toString()}`);
            estadisticas = respuesta.data || null;
            pintarEstadisticas();
        };

        const cargarUsuariosAdmin = async () => {
            if (!moduloAdminUsuarios) {
                return;
            }

            await moduloAdminUsuarios.cargarUsuarios();
        };

        async function sesionSigueActiva() {
            try {
                const respuesta = await pedirDatos('../api/auth/session.php');
                sesion = respuesta.data || null;
                return Boolean(sesion);
            } catch (_error) {
                return false;
            }
        }

        // Carga sesion del usuario actual y valida acceso al panel.
        const cargarSesion = async () => {
            const respuesta = await pedirDatos('../api/auth/session.php');
            sesion = respuesta.data || null;

            if (!sesion) {
                throw new Error('No hay sesión.');
            }

            if (sesion.rol === 'cliente') {
                throw new Error('Sesión no válida para el panel completo.');
            }

            usuarioNav.textContent = sesion.nombre || sesion.username || 'Usuario';
            document.body.classList.toggle('rol-admin', sesion.rol === 'admin');
            actualizarTextoResumenPorRol();
            if (subtituloMarca) {
                subtituloMarca.textContent = sesion.rol === 'admin'
                    ? 'Panel administrador'
                    : 'Panel propietario';
            }
            botonAcceso.classList.add('d-none');
            aplicarVisibilidadUsuariosAdmin();
            if (moduloAdminUsuarios) {
                moduloAdminUsuarios.sincronizarSesionUI();
            }
        };

        if (window.ModuloAdminUsuarios) {
            moduloAdminUsuarios = window.ModuloAdminUsuarios({
                pedirDatos: pedirDatos,
                ejecutarCambio: ejecutarCambio,
                mostrarAviso: mostrarAviso,
                formatearFecha: formatearFecha,
                obtenerSesion: () => sesion,
                cuerpoUsuariosAdmin: cuerpoUsuariosAdmin,
                botonRecargarUsuarios: botonRecargarUsuarios,
                ownerActions: ownerActions
            });
        }

        window.addEventListener('users-admin:updated', function (evento) {
            if (sesion?.rol !== 'admin') {
                return;
            }
            actualizarResumenUsuariosAdmin(evento?.detail?.usuarios);
        });

        // Eventos de formularios y botones
        // Alta de negocio desde formulario.
        document.getElementById('negocioCreateForm').addEventListener('submit', async (evento) => {
            evento.preventDefault();
            const formulario = evento.currentTarget;
            // Validacion frontend antes de enviar al backend.
            const mensajeValidacion = validarFormularioNegocio(formulario);

            if (mensajeValidacion !== '') {
                mostrarAviso(mensajeValidacion, 'error');
                return;
            }

            const respuesta = await ejecutarCambio({
                url: '../models/negocios.php',
                method: 'POST',
                body: new FormData(formulario),
                mensajeOk: 'Negocio creado correctamente.',
                mensajeError: 'No se pudo crear el negocio.',
                recargar: [cargarNegocios, cargarServicios]
            });
            if (respuesta) {
                formulario.reset();
            }
        });

        // Alta de servicio del negocio activo.
        document.getElementById('servicioCreateForm').addEventListener('submit', async (evento) => {
            evento.preventDefault();
            const formulario = evento.currentTarget;

            if (!idNegocioSeleccionado) {
                mostrarAviso('Selecciona primero un negocio para crear servicios.', 'error');
                return;
            }

            inputNegocioServicio.value = idNegocioSeleccionado;
            // Validacion frontend del servicio.
            const mensajeValidacion = validarFormularioServicio(formulario);

            if (mensajeValidacion !== '') {
                mostrarAviso(mensajeValidacion, 'error');
                return;
            }

            const respuesta = await ejecutarCambio({
                url: '../api/propietario/servicios.php',
                method: 'POST',
                body: new FormData(formulario),
                mensajeOk: 'Servicio creado correctamente.',
                mensajeError: 'No se pudo crear el servicio.',
                recargar: [cargarServicios]
            });
            if (respuesta) {
                formulario.reset();
                inputNegocioServicio.value = idNegocioSeleccionado;
            }
        });

        // Cambio de negocio desde selector principal.
        selectorNegocios.addEventListener('change', async () => {
            await cambiarNegocioActivo(selectorNegocios.value);
        });

        // Cambio de negocio desde selector del resumen.
        selectorNegociosTop.addEventListener('change', async () => {
            await cambiarNegocioActivo(selectorNegociosTop.value);
        });

        // Recarga manual de servicios.
        botonRecargarServicios.addEventListener('click', async () => {
            try {
                await cargarServicios();
                mostrarAviso('Servicios actualizados.');
            } catch (error) {
                mostrarError('No se pudieron actualizar los servicios.', error);
            }
        });

        // Cierre de sesion.
        botonCerrarSesion.addEventListener('click', async () => {
            try {
                await pedirDatos('../api/auth/logout.php', { method: 'POST' });
                window.location.href = './index.html';
            } catch (error) {
                mostrarError('No se pudo cerrar la sesión.', error);
            }
        });

        document.getElementById('disponibilidadCreateForm').addEventListener('submit', async function (evento) {
            evento.preventDefault();
            const formulario = evento.currentTarget;

            if (!idNegocioSeleccionado) {
                mostrarAviso('Selecciona primero un negocio.', 'error');
                return;
            }

            inputNegocioDisponibilidad.value = idNegocioSeleccionado;
            // Validacion frontend de dia y horas.
            const mensajeValidacion = validarFormularioDisponibilidad(formulario);

            if (mensajeValidacion !== '') {
                mostrarAviso(mensajeValidacion, 'error');
                return;
            }

            const respuesta = await ejecutarCambio({
                url: '../models/disponibilidad.php',
                method: 'POST',
                body: new FormData(formulario),
                mensajeOk: 'Disponibilidad guardada.',
                mensajeError: 'No se pudo guardar la disponibilidad.',
                recargar: [cargarDisponibilidad]
            });
            if (respuesta) {
                formulario.reset();
                inputNegocioDisponibilidad.value = idNegocioSeleccionado;
            }
        });

        const botonesPlantillaDisponibilidad = document.querySelectorAll('.boton-plantilla-disponibilidad');
        for (let i = 0; i < botonesPlantillaDisponibilidad.length; i++) {
            botonesPlantillaDisponibilidad[i].addEventListener('click', function () {
                const formulario = document.getElementById('disponibilidadCreateForm');
                if (!formulario) {
                    return;
                }

                formulario.querySelector('[name="dia_semana"]').value = botonesPlantillaDisponibilidad[i].dataset.day || '0';
                formulario.querySelector('[name="hora_inicio"]').value = botonesPlantillaDisponibilidad[i].dataset.start || '09:00';
                formulario.querySelector('[name="hora_fin"]').value = botonesPlantillaDisponibilidad[i].dataset.end || '14:00';
                mostrarAviso('Plantilla aplicada. Revisa el dia y guarda la disponibilidad.');
            });
        }

        document.getElementById('citaCreateForm').addEventListener('submit', async function (evento) {
            evento.preventDefault();
            const formulario = evento.currentTarget;

            if (!idNegocioSeleccionado) {
                mostrarAviso('Selecciona primero un negocio.', 'error');
                return;
            }

            if (!selectorServicioCita.value) {
                mostrarAviso('Crea un servicio antes de registrar citas.', 'error');
                return;
            }

            const mensajeValidacion = validarFormularioReserva(formulario);
            if (mensajeValidacion !== '') {
                mostrarAviso(mensajeValidacion, 'error');
                return;
            }

            if (!horaCitaEstaEntreDisponibles()) {
                mostrarAviso('Selecciona una hora disponible para ese servicio y fecha.', 'error');
                await cargarHorasDisponiblesCita();
                return;
            }

            const respuesta = await ejecutarCambio({
                url: '../api/propietario/citas.php',
                method: 'POST',
                body: new FormData(formulario),
                mensajeOk: 'Cita creada correctamente.',
                mensajeError: 'No se pudo crear la cita.',
                recargar: [cargarCitas, cargarEstadisticasCitas]
            });
            if (respuesta) {
                formulario.reset();
            }
        });

        botonRecargarCitas.addEventListener('click', async function () {
            try {
                // Si escriben fecha manualmente, validamos formato.
                if (filtroFechaCitas.value && !validarFechaYYYYMMDD(filtroFechaCitas.value)) {
                    mostrarAviso('La fecha del filtro debe tener formato YYYY-MM-DD.', 'error');
                    return;
                }
                await cargarCitas();
                await cargarEstadisticasCitas();
            } catch (error) {
                mostrarError('No se pudieron cargar las citas.', error);
            }
        });

        if (selectorServicioCita) {
            selectorServicioCita.addEventListener('change', cargarHorasDisponiblesCita);
        }

        if (inputFechaCita) {
            inputFechaCita.addEventListener('change', cargarHorasDisponiblesCita);
        }

        if (inputHoraInicioCita) {
            inputHoraInicioCita.addEventListener('input', function () {
                if (!listaHorasCita) {
                    return;
                }

                const hora = String(inputHoraInicioCita.value || '').slice(0, 5);
                const botones = listaHorasCita.querySelectorAll('.boton-chip');
                for (let i = 0; i < botones.length; i++) {
                    botones[i].classList.toggle('active', botones[i].textContent.startsWith(hora));
                }
            });
        }

        if (upgradePlanButton) {
            upgradePlanButton.addEventListener('click', function () {
                // Lo gestiona PanelComun de forma global para todos los botones "Mejorar plan".
                if (window.PanelComun && typeof window.PanelComun.iniciarCobroPremiumComun === 'function') {
                    return;
                }
                iniciarCobroPremium().catch((error) => {
                    mostrarError('No se pudo iniciar el cobro de Stripe.', error);
                });
            });
        }
        if (cancelPlanButton) {
            cancelPlanButton.addEventListener('click', function () {
                cancelarPlanPremium().catch((error) => {
                    mostrarError('No se pudo cancelar el plan.', error);
                });
            });
        }

        async function cargarEstadoSuscripcion() {
            try {
                const respuesta = await pedirDatos('../api/pagos/suscripcion.php?accion=estado');
                estadoSuscripcion = respuesta?.data?.suscripcion || null;
            } catch (error) {
                estadoSuscripcion = null;
            }
        }

        function calcularPremiumDesdeSuscripcion() {
            const codigoPlan = String(estadoSuscripcion?.plan_codigo || 'free');
            const estadoPlan = String(estadoSuscripcion?.estado || '');
            return codigoPlan !== 'free' && ['activa', 'prueba', 'incompleta'].includes(estadoPlan);
        }

        async function iniciarCobroPremium() {
            mostrarAviso('Conectando con Stripe...', 'success');
            const planCodigo = premiumPlanSelect && premiumPlanSelect.value
                ? premiumPlanSelect.value
                : 'premium_mensual';

            const respuesta = await pedirDatos('../api/pagos/stripe_cobro.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    plan_codigo: planCodigo
                })
            });

            const checkoutUrl = respuesta?.data?.url_cobro || respuesta?.data?.checkout_url || '';
            if (!checkoutUrl) {
                throw new Error('Stripe no devolvió URL de checkout.');
            }
            // Redireccion robusta con fallback por si alguna extension/politica bloquea location.
            window.location.assign(checkoutUrl);
            setTimeout(function () {
                if (document.visibilityState === 'visible') {
                    mostrarAviso('Si no abre Stripe automaticamente, abre este enlace: ' + checkoutUrl, 'error');
                    window.open(checkoutUrl, '_self');
                }
            }, 700);
        }

        async function cancelarPlanPremium() {
            const confirmar = window.confirm('Se cancelará la renovación del plan premium. ¿Deseas continuar?');
            if (!confirmar) {
                return;
            }

            await pedirDatos('../api/pagos/suscripcion.php?accion=cancelar', {
                method: 'DELETE'
            });

            await cargarEstadoSuscripcion();
            estadisticasPremiumActivas = Boolean(
                sesion?.rol === 'admin'
                || calcularPremiumDesdeSuscripcion()
            );
            aplicarAccesoEstadisticasPremium();
            mostrarAviso('Plan cancelado correctamente.');
        }

        async function iniciarPanel() {
            try {
                // Carga inicial del panel
                await cargarSesion();
                await cargarEstadoSuscripcion();
                // admin es premium por defecto.
                // Para otros roles: premium si la suscripcion activa no es free.
                estadisticasPremiumActivas = Boolean(
                    sesion?.rol === 'admin'
                    || calcularPremiumDesdeSuscripcion()
                );
                aplicarAccesoEstadisticasPremium();
                await cargarNegocios();
                await cargarServicios();
                await cargarDisponibilidad();
                await cargarCitas();
                await cargarEstadisticasCitas();
                try {
                    await cargarUsuariosAdmin();
                } catch (errorUsuarios) {
                    mostrarError('No se pudo cargar la administración de usuarios.', errorUsuarios);
                }

                // Resaltado activo solo para enlaces internos con hash (si existen en esta pagina).
                const enlacesInternos = Array.from(document.querySelectorAll('.enlace-propietario'))
                    .filter((enlace) => enlace.getAttribute('href').startsWith('#'));

                if (enlacesInternos.length > 0) {
                    const secciones = enlacesInternos
                        .map((enlace) => document.querySelector(enlace.getAttribute('href')))
                        .filter(Boolean);

                    function activarEnlaceSegunHash(hash) {
                        const enlacesExternos = Array.from(document.querySelectorAll('.enlace-propietario'))
                            .filter((enlace) => !enlace.getAttribute('href').startsWith('#'));

                        // Restablece el navbar base por ruta antes de aplicar estado interno.
                        if (window.PanelComun && typeof window.PanelComun.iniciarNavegacionPropietario === 'function') {
                            window.PanelComun.iniciarNavegacionPropietario();
                        }

                        let hayInternoActivo = false;
                        for (let i = 0; i < enlacesInternos.length; i++) {
                            const esActivo = enlacesInternos[i].getAttribute('href') === hash;
                            enlacesInternos[i].classList.toggle('active', esActivo);
                            if (esActivo) {
                                enlacesInternos[i].setAttribute('aria-current', 'page');
                                hayInternoActivo = true;
                            } else {
                                enlacesInternos[i].removeAttribute('aria-current');
                            }
                        }

                        // Si un enlace interno queda activo (ej. #usuariosPanel),
                        // limpiamos el estado activo de enlaces por ruta.
                        if (hayInternoActivo) {
                            for (let i = 0; i < enlacesExternos.length; i++) {
                                enlacesExternos[i].classList.remove('active');
                                enlacesExternos[i].removeAttribute('aria-current');
                            }
                        }
                    }

                    function actualizarEnlaceActivoPorScroll() {
                        const punto = window.scrollY + 140;
                        let idActual = '#top';

                        for (let i = 0; i < secciones.length; i++) {
                            if (secciones[i].offsetTop <= punto) {
                                idActual = `#${secciones[i].id}`;
                            }
                        }

                        activarEnlaceSegunHash(idActual);
                    }

                    window.addEventListener('scroll', actualizarEnlaceActivoPorScroll, { passive: true });
                    actualizarEnlaceActivoPorScroll();
                }
            } catch (error) {
                const mensaje = String(error?.message || '');
                const status = Number(error?.httpStatus || 0);

                if (status === 401) {
                    if (await sesionSigueActiva()) {
                        mostrarError('No se pudo cargar el panel.', error);
                        return;
                    }

                    window.location.href = './index.html';
                    return;
                }

                if (mensaje === 'Sesión no válida para el panel completo.') {
                    window.location.href = './cliente_inicio.html';
                    return;
                }

                mostrarError('No se pudo cargar el panel.', error);
            }
        }

        iniciarPanel();
