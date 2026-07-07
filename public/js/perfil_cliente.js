(function () {
    const API_BASE_URL = new URL('../api/', window.location.href);
    const perfilForm = document.getElementById('perfilForm');
    const perfilAvatarFile = document.getElementById('perfilAvatarFile');
    const perfilNombre = document.getElementById('perfilNombre');
    const perfilUsername = document.getElementById('perfilUsername');
    const perfilEmail = document.getElementById('perfilEmail');
    const perfilTelefono = document.getElementById('perfilTelefono');
    const avatarUsuarioImg = document.getElementById('avatarUsuarioImg');
    const usuarioInfoTop = document.getElementById('usuarioInfoTop');
    const mensaje = document.getElementById('mensaje');
    const logoutButton = document.getElementById('logoutButton');
    const themeToggleButton = document.getElementById('themeToggleButton');
    const THEME_STORAGE_KEY = 'clienteTema';

    function urlApi(path) {
        return new URL(path, API_BASE_URL).toString();
    }

    function mostrarMensaje(texto, tipo) {
        if (!mensaje) return;
        mensaje.textContent = texto;
        mensaje.className = 'alert estado ' + (tipo === 'error' ? 'alert-danger' : 'alert-success');
    }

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

    function crearAvatarComoImagen(texto) {
        const etiqueta = String(texto || '?').trim().slice(0, 2).toUpperCase();
        const svg = '<svg xmlns="http://www.w3.org/2000/svg" width="128" height="128"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#1f6f78"/><stop offset="100%" stop-color="#2f5961"/></linearGradient></defs><rect width="128" height="128" fill="url(#g)"/><text x="50%" y="54%" dominant-baseline="middle" text-anchor="middle" font-family="Segoe UI, Arial, sans-serif" font-size="52" font-weight="700" fill="#ffffff">' + etiqueta + '</text></svg>';
        return 'data:image/svg+xml;utf8,' + encodeURIComponent(svg);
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
        return new URL(url, window.location.href).toString();
    }

    async function pedirDatos(url, opciones) {
        const response = await fetch(url, Object.assign({ credentials: 'same-origin' }, opciones || {}));
        const text = await response.text();
        const data = text ? JSON.parse(text) : {};
        if (!response.ok) {
            throw new Error(data.message || 'Error');
        }
        return data;
    }

    async function cargarPerfil() {
        const data = await pedirDatos(urlApi('cliente/perfil.php'));
        const u = data.data || {};
        if (perfilNombre) perfilNombre.value = String(u.nombre || '');
        if (perfilUsername) perfilUsername.value = String(u.username || '');
        if (perfilEmail) perfilEmail.value = String(u.email || '');
        if (perfilTelefono) perfilTelefono.value = String(u.telefono || '');
        const etiqueta = String(u.username || u.nombre || 'Cliente');
        if (usuarioInfoTop) usuarioInfoTop.textContent = etiqueta;
        if (avatarUsuarioImg) {
            const src = resolverUrlRecurso(u.avatar_url || '');
            avatarUsuarioImg.src = src || crearAvatarComoImagen(etiqueta);
        }
    }

    if (perfilAvatarFile) {
        perfilAvatarFile.addEventListener('change', function () {
            const archivo = perfilAvatarFile.files && perfilAvatarFile.files[0];
            if (!archivo || !avatarUsuarioImg) return;
            avatarUsuarioImg.src = URL.createObjectURL(archivo);
        });
    }

    if (perfilForm) {
        perfilForm.addEventListener('submit', async function (e) {
            e.preventDefault();
            try {
                const formData = new FormData(perfilForm);
                const res = await pedirDatos(urlApi('cliente/perfil.php'), { method: 'POST', body: formData });
                const d = res.data || {};
                if (usuarioInfoTop) usuarioInfoTop.textContent = String(d.username || d.nombre || 'Cliente');
                if (d.avatar_url && avatarUsuarioImg) avatarUsuarioImg.src = resolverUrlRecurso(d.avatar_url);
                mostrarMensaje('Perfil actualizado correctamente.', 'success');
            } catch (error) {
                mostrarMensaje(error.message || 'No se pudo guardar el perfil.', 'error');
            }
        });
    }

    if (logoutButton) {
        logoutButton.addEventListener('click', async function () {
            try {
                await pedirDatos(urlApi('auth/logout.php'), { method: 'POST' });
                window.location.href = './index.html';
            } catch (_e) {
                mostrarMensaje('No se pudo cerrar sesion.', 'error');
            }
        });
    }

    configurarTemaCliente();

    cargarPerfil().catch(function (error) {
        if (String(error.message || '').toLowerCase().includes('sesion')) {
            window.location.href = './index.html';
            return;
        }
        mostrarMensaje(error.message || 'No se pudo cargar el perfil.', 'error');
    });
})();
