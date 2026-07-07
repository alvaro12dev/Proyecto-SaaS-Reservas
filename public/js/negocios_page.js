// Gestión dedicada de la pagina negocios.html (sin servicios/disponibilidad/citas).
(function () {
    const STORAGE_NEGOCIO_ACTIVO = 'negocio_activo_id';

    let sesion = null;
    let negocios = [];
    let idNegocioSeleccionado = localStorage.getItem(STORAGE_NEGOCIO_ACTIVO) || '';
    let filtroNombre = '';
    let ordenActual = 'recent';

    const usuarioNav = document.getElementById('navbarUser');
    const botonAcceso = document.getElementById('accessButton');
    const botonCerrarSesion = document.getElementById('logoutButton');
    const adminGlobalNavItem = document.getElementById('adminGlobalNavItem');
    const usuariosNavItem = document.getElementById('usuariosNavItem');
    const aviso = document.getElementById('statusBanner');
    const listaNegocios = document.getElementById('businessList');
    const selectorNegociosTop = document.getElementById('businessSelectorTop');
    const totalNegocios = document.getElementById('businessCount');
    const totalNegociosFiltrados = document.getElementById('businessFilteredCount');
    const nombreNegocioSeleccionado = document.getElementById('selectedBusinessName');
    const textoNegocioSeleccionado = document.getElementById('selectedBusinessMeta');
    const inputBusqueda = document.getElementById('businessSearchInput');
    const selectOrden = document.getElementById('businessSortSelect');
    const plantillaNegocio = document.getElementById('businessCardTemplate');
    const formularioCrearNegocio = document.getElementById('negocioCreateForm');
    const activeBusinessImage = document.getElementById('activeBusinessImage');
    const activeBusinessBadge = document.getElementById('activeBusinessBadge');
    const activeBusinessProfileName = document.getElementById('activeBusinessProfileName');
    const activeBusinessProfileMeta = document.getElementById('activeBusinessProfileMeta');
    const activeBusinessAddress = document.getElementById('activeBusinessAddress');
    const activeBusinessHours = document.getElementById('activeBusinessHours');

    function mostrarAviso(mensaje, tipo) {
        aviso.textContent = mensaje;
        aviso.className = `aviso show ${tipo || 'success'}`;
    }

    function mostrarError(mensaje, error) {
        const textoExtra = error && error.message ? ` ${error.message}` : '';
        mostrarAviso(`${mensaje}${textoExtra}`, 'error');
    }

    async function pedirDatos(url, opciones) {
        const respuesta = await fetch(url, {
            credentials: 'same-origin',
            ...(opciones || {})
        });

        const texto = await respuesta.text();
        let datos = {};

        try {
            datos = texto ? JSON.parse(texto) : {};
        } catch (_error) {
            throw new Error('La respuesta no es valida.');
        }

        if (!respuesta.ok) {
            throw new Error(datos.message || 'Ha ocurrido un error.');
        }

        return datos;
    }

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

    function crearImagenNegocioComoDato(texto) {
        const etiqueta = String(texto || 'NG').trim().slice(0, 2).toUpperCase();
        const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="160" height="160"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#8b5cf6"/><stop offset="100%" stop-color="#4f46e5"/></linearGradient></defs><rect width="160" height="160" fill="url(#g)"/><text x="50%" y="54%" dominant-baseline="middle" text-anchor="middle" font-family="Segoe UI, Arial, sans-serif" font-size="58" font-weight="800" fill="#ffffff">${etiqueta}</text></svg>`;
        return `data:image/svg+xml;utf8,${encodeURIComponent(svg)}`;
    }

    function resolverUrlRecurso(urlRaw) {
        const url = String(urlRaw || '').trim();
        if (!url) return '';
        if (url.startsWith('data:')) return url;
        if (/^https?:\/\//i.test(url)) return url;
        if (url.startsWith('/uploads/')) {
            const publicIndex = window.location.pathname.toLowerCase().indexOf('/public/');
            const publicBase = publicIndex >= 0
                ? window.location.pathname.slice(0, publicIndex + '/public/'.length)
                : '/';
            return new URL(publicBase + url.replace(/^\//, ''), window.location.origin).toString();
        }
        return new URL(url, window.location.href).toString();
    }

    function configurarPreviewImagen(formulario) {
        const input = formulario.querySelector('input[type="file"][name="imagen"]');
        const preview = formulario.querySelector('.imagen-vista-negocio');
        const nombreArchivo = formulario.querySelector('.archivo-imagen-negocio');
        if (!input || !preview) {
            if (input && nombreArchivo) {
                input.addEventListener('change', function () {
                    const archivo = input.files && input.files[0];
                    nombreArchivo.textContent = archivo ? archivo.name : 'Ningún archivo seleccionado';
                });
            }
            return;
        }

        preview.src = crearImagenNegocioComoDato('NG');
        input.addEventListener('change', function () {
            const archivo = input.files && input.files[0];
            if (!archivo) {
                preview.src = crearImagenNegocioComoDato('NG');
                if (nombreArchivo) nombreArchivo.textContent = 'Ningún archivo seleccionado';
                return;
            }
            preview.src = URL.createObjectURL(archivo);
            if (nombreArchivo) nombreArchivo.textContent = archivo.name;
        });
    }

    function validarFormularioNegocioCompleto(formulario) {
        const mensajeBase = validarFormularioNegocio(formulario);
        if (mensajeBase !== '') {
            return mensajeBase;
        }

        const direccion = String(formulario.querySelector('[name="direccion"]')?.value || '').trim();
        const horarioGeneral = String(formulario.querySelector('[name="horario_general"]')?.value || '').trim();

        if (direccion.length > 200) {
            return 'La dirección no puede superar 200 caracteres.';
        }

        if (horarioGeneral.length > 120) {
            return 'El horario general no puede superar 120 caracteres.';
        }

        const imagen = formulario.querySelector('[name="imagen"]')?.files?.[0] || null;
        if (imagen) {
            const tiposPermitidos = ['image/jpeg', 'image/png', 'image/webp'];
            if (!tiposPermitidos.includes(imagen.type)) {
                return 'La imagen debe ser JPG, PNG o WEBP.';
            }
            if (imagen.size > 2 * 1024 * 1024) {
                return 'La imagen no puede superar 2 MB.';
            }
        }

        return '';
    }

    function obtenerNegocioSeleccionado() {
        for (let i = 0; i < negocios.length; i++) {
            if (String(negocios[i].id) === String(idNegocioSeleccionado)) {
                return negocios[i];
            }
        }

        return null;
    }

    function obtenerNegociosFiltradosYOrdenados() {
        const textoFiltro = filtroNombre.trim().toLowerCase();
        let resultado = negocios.filter((negocio) => negocio.nombre.toLowerCase().includes(textoFiltro));

        resultado = resultado.sort((a, b) => {
            if (ordenActual === 'oldest') {
                return Number(a.id) - Number(b.id);
            }

            if (ordenActual === 'name_asc') {
                return a.nombre.localeCompare(b.nombre, 'es', { sensitivity: 'base' });
            }

            if (ordenActual === 'name_desc') {
                return b.nombre.localeCompare(a.nombre, 'es', { sensitivity: 'base' });
            }

            return Number(b.id) - Number(a.id);
        });

        return resultado;
    }

    function actualizarResumen(cantidadFiltrada) {
        const negocio = obtenerNegocioSeleccionado();

        totalNegocios.textContent = String(negocios.length);
        totalNegociosFiltrados.textContent = String(cantidadFiltrada);
        nombreNegocioSeleccionado.textContent = negocio ? negocio.nombre : 'Ninguno';
        textoNegocioSeleccionado.textContent = negocio
            ? `ID ${negocio.id} listo para usar en Servicios, Disponibilidad y Citas.`
            : 'Selecciona un negocio para usarlo como activo en las otras pestanas.';

        if (activeBusinessImage) {
            activeBusinessImage.src = negocio
                ? (resolverUrlRecurso(negocio.imagen_url) || crearImagenNegocioComoDato(negocio.nombre))
                : crearImagenNegocioComoDato('NG');
        }
        if (activeBusinessBadge) {
            activeBusinessBadge.textContent = negocio ? `Negocio #${negocio.id}` : 'Sin negocio activo';
        }
        if (activeBusinessProfileName) {
            activeBusinessProfileName.textContent = negocio ? negocio.nombre : 'Selecciona un negocio';
        }
        if (activeBusinessProfileMeta) {
            if (negocio) {
                const pendientes = [];
                if (!negocio.imagen_url) pendientes.push('imagen');
                if (!negocio.direccion) pendientes.push('direccion');
                if (!negocio.horario_general) pendientes.push('horario');

                activeBusinessProfileMeta.textContent = pendientes.length > 0
                    ? `Completa ${pendientes.join(', ')} para que el cliente identifique mejor el negocio antes de reservar.`
                    : 'Perfil completo: el cliente vera imagen, dirección y horario al elegir este negocio.';
            } else {
                activeBusinessProfileMeta.textContent = 'El perfil se actualizara cuando marques un negocio como activo.';
            }
        }
        if (activeBusinessAddress) {
            activeBusinessAddress.textContent = negocio && negocio.direccion ? negocio.direccion : 'Sin dirección';
        }
        if (activeBusinessHours) {
            activeBusinessHours.textContent = negocio && negocio.horario_general ? negocio.horario_general : 'Sin horario';
        }
    }

    function rellenarSelectorSuperior() {
        selectorNegociosTop.innerHTML = '<option value="">Selecciona un negocio</option>';

        for (let i = 0; i < negocios.length; i++) {
            const opcion = document.createElement('option');
            opcion.value = String(negocios[i].id);
            opcion.textContent = negocios[i].nombre;
            selectorNegociosTop.appendChild(opcion);
        }

        selectorNegociosTop.value = idNegocioSeleccionado;
    }

    function guardarNegocioActivo() {
        if (idNegocioSeleccionado) {
            localStorage.setItem(STORAGE_NEGOCIO_ACTIVO, idNegocioSeleccionado);
            return;
        }

        localStorage.removeItem(STORAGE_NEGOCIO_ACTIVO);
    }

    function seleccionarNegocioActivo(idNegocio) {
        idNegocioSeleccionado = String(idNegocio || '');
        guardarNegocioActivo();
        rellenarSelectorSuperior();
        pintarNegocios();
    }

    function pintarNegocios() {
        listaNegocios.innerHTML = '';
        const visibles = obtenerNegociosFiltradosYOrdenados();
        actualizarResumen(visibles.length);

        if (negocios.length === 0) {
            listaNegocios.innerHTML = '<div class="estado-vacio"><h3 class="h5 fw-bold mb-2">Todavia no tienes negocios</h3><p class="mb-0">Crea tu primer negocio para empezar a organizar tu panel.</p></div>';
            return;
        }

        if (visibles.length === 0) {
            listaNegocios.innerHTML = '<div class="estado-vacio"><h3 class="h5 fw-bold mb-2">Sin resultados</h3><p class="mb-0">Prueba con otro texto de busqueda o cambia el orden.</p></div>';
            return;
        }

        for (let i = 0; i < visibles.length; i++) {
            const negocio = visibles[i];
            const copia = plantillaNegocio.content.cloneNode(true);
            const tarjeta = copia.querySelector('.elemento-lista');
            const imagen = copia.querySelector('.miniatura-negocio');
            const titulo = copia.querySelector('.titulo-elemento');
            const subtitulo = copia.querySelector('.subtitulo-elemento');
            const insignia = copia.querySelector('.insignia-suave');
            const formulario = copia.querySelector('.formulario-editar-negocio');
            const botonActivo = copia.querySelector('.boton-seleccionar-negocio');
            const botonEliminar = copia.querySelector('.boton-eliminar-negocio');

            if (String(negocio.id) === String(idNegocioSeleccionado)) {
                tarjeta.classList.add('active');
                botonActivo.textContent = 'Negocio activo';
                botonActivo.setAttribute('disabled', 'disabled');
            }

            titulo.textContent = negocio.nombre;
            imagen.src = resolverUrlRecurso(negocio.imagen_url) || crearImagenNegocioComoDato(negocio.nombre);
            subtitulo.textContent = `Creado el ${formatearFecha(negocio.creado_en)} | ${negocio.direccion || 'Sin dirección'} | ${negocio.horario_general || 'Sin horario general'}`;
            insignia.textContent = `Negocio #${negocio.id}`;
            formulario.querySelector('input[name="id"]').value = negocio.id;
            formulario.querySelector('input[name="nombre"]').value = negocio.nombre;
            formulario.querySelector('input[name="direccion"]').value = negocio.direccion || '';
            formulario.querySelector('input[name="horario_general"]').value = negocio.horario_general || '';
            configurarPreviewImagen(formulario);

            formulario.addEventListener('submit', async function (evento) {
                evento.preventDefault();
                const mensajeValidacion = validarFormularioNegocioCompleto(formulario);

                if (mensajeValidacion !== '') {
                    mostrarAviso(mensajeValidacion, 'error');
                    return;
                }

                try {
                    await pedirDatos('../models/negocios.php', {
                        method: 'POST',
                        body: new FormData(formulario)
                    });

                    mostrarAviso('Negocio actualizado correctamente.');
                    await cargarNegocios();
                } catch (error) {
                    mostrarError('No se pudo actualizar el negocio.', error);
                }
            });

            botonActivo.addEventListener('click', function () {
                seleccionarNegocioActivo(String(negocio.id));
                mostrarAviso('Negocio activo actualizado.');
            });

            botonEliminar.addEventListener('click', async function () {
                const confirmar = window.confirm(`Se eliminara el negocio "${negocio.nombre}".`);
                if (!confirmar) {
                    return;
                }

                try {
                    await pedirDatos(`../models/negocios.php?id=${encodeURIComponent(negocio.id)}`, {
                        method: 'DELETE'
                    });

                    if (String(idNegocioSeleccionado) === String(negocio.id)) {
                        idNegocioSeleccionado = '';
                        guardarNegocioActivo();
                    }

                    mostrarAviso('Negocio eliminado correctamente.');
                    await cargarNegocios();
                } catch (error) {
                    mostrarError('No se pudo eliminar el negocio.', error);
                }
            });

            listaNegocios.appendChild(copia);
        }
    }

    async function cargarNegocios() {
        const respuesta = await pedirDatos('../models/negocios.php');
        negocios = Array.isArray(respuesta.data) ? respuesta.data : [];

        let existeSeleccion = false;
        for (let i = 0; i < negocios.length; i++) {
            if (String(negocios[i].id) === String(idNegocioSeleccionado)) {
                existeSeleccion = true;
                break;
            }
        }

        if (!existeSeleccion) {
            idNegocioSeleccionado = negocios.length > 0 ? String(negocios[0].id) : '';
            guardarNegocioActivo();
        }

        rellenarSelectorSuperior();
        pintarNegocios();
    }

    async function cargarSesion() {
        const respuesta = await pedirDatos('../api/auth/session.php');
        sesion = respuesta.data || null;

        if (!sesion || sesion.rol === 'cliente') {
            throw new Error('Sesión no válida para este panel.');
        }

        usuarioNav.textContent = sesion.nombre || sesion.username || 'Usuario';
        botonAcceso.classList.add('d-none');

        if (adminGlobalNavItem) {
            adminGlobalNavItem.classList.toggle('d-none', sesion.rol !== 'admin');
        }

        const permisos = sesion && sesion.permisos ? sesion.permisos : {};
        const puedeVerUsuarios = Boolean(sesion.rol === 'admin' || permisos.gestionar_usuarios);
        if (usuariosNavItem) {
            usuariosNavItem.classList.toggle('d-none', !puedeVerUsuarios);
        }
    }

    formularioCrearNegocio.addEventListener('submit', async function (evento) {
        evento.preventDefault();
        const formulario = evento.currentTarget;
        const mensajeValidacion = validarFormularioNegocioCompleto(formulario);

        if (mensajeValidacion !== '') {
            mostrarAviso(mensajeValidacion, 'error');
            return;
        }

        try {
            await pedirDatos('../models/negocios.php', {
                method: 'POST',
                body: new FormData(formulario)
            });

            formulario.reset();
            const preview = formulario.querySelector('.imagen-vista-negocio');
            if (preview) {
                preview.src = crearImagenNegocioComoDato('NG');
            }
            const nombreArchivo = formulario.querySelector('.archivo-imagen-negocio');
            if (nombreArchivo) {
                nombreArchivo.textContent = 'Ningún archivo seleccionado';
            }
            mostrarAviso('Negocio creado correctamente.');
            await cargarNegocios();
        } catch (error) {
            mostrarError('No se pudo crear el negocio.', error);
        }
    });

    configurarPreviewImagen(formularioCrearNegocio);

    inputBusqueda.addEventListener('input', function () {
        filtroNombre = inputBusqueda.value || '';
        pintarNegocios();
    });

    selectOrden.addEventListener('change', function () {
        ordenActual = selectOrden.value || 'recent';
        pintarNegocios();
    });

    selectorNegociosTop.addEventListener('change', function () {
        seleccionarNegocioActivo(selectorNegociosTop.value);
    });

    botonCerrarSesion.addEventListener('click', async function () {
        try {
            await pedirDatos('../api/auth/logout.php', { method: 'POST' });
            window.location.href = './index.html';
        } catch (error) {
            mostrarError('No se pudo cerrar la sesión.', error);
        }
    });

    async function iniciar() {
        try {
            await cargarSesion();
            await cargarNegocios();
        } catch (_error) {
            window.location.href = './index.html';
        }
    }

    iniciar();
})();
