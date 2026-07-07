// Utilidades comunes del navbar del panel propietario.
(function () {
    var eventosRegistrados = false;
    var cobroEnCurso = false;
    var themeStorageKey = 'saasCitasTheme';

    function obtenerTemaGuardado() {
        try {
            return window.localStorage.getItem(themeStorageKey) || 'light';
        } catch (_error) {
            return 'light';
        }
    }

    function guardarTema(tema) {
        try {
            window.localStorage.setItem(themeStorageKey, tema);
        } catch (_error) {
            // Si el navegador bloquea localStorage, el cambio queda solo en la sesion actual.
        }
    }

    function aplicarTema(tema) {
        var temaNormalizado = tema === 'dark' ? 'dark' : 'light';
        document.body.dataset.theme = temaNormalizado;

        var boton = document.getElementById('themeToggleButton');
        if (boton) {
            var esOscuro = temaNormalizado === 'dark';
            boton.textContent = esOscuro ? 'Tema claro' : 'Tema oscuro';
            boton.setAttribute('aria-pressed', esOscuro ? 'true' : 'false');
            boton.title = esOscuro ? 'Cambiar a tema claro' : 'Cambiar a tema oscuro';
            boton.setAttribute('aria-label', boton.title);
        }
    }

    function alternarTema() {
        var temaActual = document.body.dataset.theme === 'dark' ? 'dark' : 'light';
        var temaNuevo = temaActual === 'dark' ? 'light' : 'dark';
        aplicarTema(temaNuevo);
        guardarTema(temaNuevo);
    }

    function prepararControlTema() {
        var marca = document.querySelector('.barra-superior .navbar-brand');
        if (!marca || document.getElementById('themeToggleButton')) {
            return;
        }

        var contenedor = document.createElement('div');
        contenedor.className = 'espacio-cambio-tema';

        var boton = document.createElement('button');
        boton.type = 'button';
        boton.id = 'themeToggleButton';
        boton.className = 'boton-cambio-tema';
        boton.addEventListener('click', alternarTema);
        contenedor.appendChild(boton);

        marca.insertAdjacentElement('afterend', contenedor);

        aplicarTema(document.body.dataset.theme || obtenerTemaGuardado());
    }

    function obtenerRutaActual() {
        return window.location.pathname.split('/').pop() || 'dashboard.html';
    }

    function extraerInfoHref(href) {
        if (!href) {
            return { path: '', hash: '' };
        }

        if (href.charAt(0) === '#') {
            return {
                path: obtenerRutaActual(),
                hash: href
            };
        }

        try {
            var url = new URL(href, window.location.href);
            return {
                path: url.pathname.split('/').pop() || 'dashboard.html',
                hash: url.hash || ''
            };
        } catch (_error) {
            return {
                path: href.replace('./', ''),
                hash: ''
            };
        }
    }

    function prepararEnlacesNavegacion() {
        var links = Array.from(document.querySelectorAll('.enlace-propietario'));

        for (var i = 0; i < links.length; i++) {
            // Guardamos el HTML original una sola vez (texto + icono).
            if (!links[i].dataset.navHtmlOriginal) {
                links[i].dataset.navHtmlOriginal = links[i].innerHTML;
            }

            // Si por algun motivo desaparece el icono, restauramos el HTML original.
            if (!links[i].querySelector('svg') && links[i].dataset.navHtmlOriginal.indexOf('<svg') !== -1) {
                links[i].innerHTML = links[i].dataset.navHtmlOriginal;
            }

            links[i].classList.add('d-flex', 'align-items-center', 'gap-2');
        }
    }

    function marcarActivo(link, activo) {
        link.classList.toggle('active', activo);
        if (activo) {
            link.setAttribute('aria-current', 'page');
        } else {
            link.removeAttribute('aria-current');
        }
    }

    function iniciarNavegacionPropietario() {
        prepararEnlacesNavegacion();

        var links = Array.from(document.querySelectorAll('.enlace-propietario'));
        if (links.length === 0) {
            return;
        }

        var rutaActual = obtenerRutaActual();
        var hashActual = window.location.hash || '';
        var hayActivo = false;
        var enlaceMismaRuta = null;

        for (var i = 0; i < links.length; i++) {
            var href = links[i].getAttribute('href') || '';
            var info = extraerInfoHref(href);
            var mismaRuta = info.path === rutaActual;
            var activo = false;

            if (mismaRuta && !info.hash && !enlaceMismaRuta) {
                enlaceMismaRuta = links[i];
            }

            if (mismaRuta) {
                if (info.hash) {
                    activo = info.hash === hashActual;
                } else {
                    activo = hashActual === '';
                }
            }

            marcarActivo(links[i], activo);
            if (activo) {
                hayActivo = true;
            }
        }

        // Si no hubo coincidencia exacta, dejamos activa la opcion principal de la ruta.
        if (!hayActivo && enlaceMismaRuta) {
            marcarActivo(enlaceMismaRuta, true);
        }
    }

    function registrarEventosNavbar() {
        if (eventosRegistrados) {
            return;
        }
        eventosRegistrados = true;

        window.addEventListener('hashchange', iniciarNavegacionPropietario);

        // En movil, cerrar el menu al pulsar cualquier enlace del navbar.
        document.addEventListener('click', function (event) {
            var botonMejorar = event.target.closest('#upgradePlanButton, [data-action="mejorar-plan"]');
            if (botonMejorar) {
                event.preventDefault();
                iniciarCobroPremiumComun();
                return;
            }

            var link = event.target.closest('.enlace-propietario');
            if (!link) {
                return;
            }

            var menuColapsable = document.getElementById('dashboardNav');
            if (!menuColapsable || !window.bootstrap || !menuColapsable.classList.contains('show')) {
                return;
            }

            var instancia = window.bootstrap.Collapse.getOrCreateInstance(menuColapsable);
            instancia.hide();
        });
    }

    function ponerTextoSeguro(selector, text) {
        var el = document.querySelector(selector);
        if (el) {
            el.textContent = text;
        }
    }

    function mostrarAvisoGlobal(mensaje, tipo) {
        var aviso = document.getElementById('statusBanner');
        if (!aviso) {
            return;
        }
        aviso.textContent = mensaje;
        aviso.className = 'aviso show ' + (tipo || 'success');
    }

    async function pedirDatosGlobal(url, opciones) {
        var respuesta = await fetch(url, Object.assign({
            credentials: 'same-origin'
        }, opciones || {}));

        var texto = await respuesta.text();
        var textoNormalizado = (texto || '').replace(/^\uFEFF/, '').trim();
        var datos = {};

        try {
            datos = textoNormalizado ? JSON.parse(textoNormalizado) : {};
        } catch (_error) {
            throw new Error('La respuesta no es válida.');
        }

        if (!respuesta.ok) {
            throw new Error((datos && datos.message) || 'No se pudo iniciar el cobro.');
        }

        return datos;
    }

    async function iniciarCobroPremiumComun() {
        if (cobroEnCurso) {
            return;
        }
        cobroEnCurso = true;

        try {
            mostrarAvisoGlobal('Conectando con Stripe...', 'success');
            var selectorPlan = document.getElementById('premiumPlanSelect');
            var planCodigo = selectorPlan && selectorPlan.value ? selectorPlan.value : 'premium_mensual';

            var respuesta = await pedirDatosGlobal('../api/pagos/stripe_cobro.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    plan_codigo: planCodigo
                })
            });

            var urlCobro = (respuesta && respuesta.data && (respuesta.data.url_cobro || respuesta.data.checkout_url)) || '';
            if (!urlCobro) {
                throw new Error('Stripe no devolvió URL de cobro.');
            }

            window.location.assign(urlCobro);
        } catch (error) {
            mostrarAvisoGlobal(error && error.message ? error.message : 'No se pudo iniciar el cobro.', 'error');
        } finally {
            cobroEnCurso = false;
        }
    }

    window.PanelComun = {
        iniciarNavegacionPropietario: iniciarNavegacionPropietario,
        ponerTextoSeguro: ponerTextoSeguro,
        aplicarTema: aplicarTema,
        iniciarCobroPremiumComun: iniciarCobroPremiumComun
    };

    aplicarTema(obtenerTemaGuardado());
    registrarEventosNavbar();
    prepararControlTema();
    iniciarNavegacionPropietario();
})();
