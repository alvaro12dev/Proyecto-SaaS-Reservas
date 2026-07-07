function validarEmail(email) {
    const regex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    return regex.test(email);
}

function validarFechaYYYYMMDD(fecha) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(fecha)) {
        return false;
    }

    const fechaObj = new Date(`${fecha}T00:00:00`);
    return !Number.isNaN(fechaObj.getTime());
}

function validarHoraHHMM(hora) {
    return /^([01]\d|2[0-3]):([0-5]\d)$/.test(hora);
}

function validarFormularioReserva(formulario) {
    const servicioId = formulario.querySelector('[name="servicio_id"]').value.trim();
    const fecha = formulario.querySelector('[name="fecha"]').value.trim();
    const horaInicio = formulario.querySelector('[name="hora_inicio"]').value.trim();
    const clienteNombre = formulario.querySelector('[name="cliente_nombre"]').value.trim();
    const clienteEmail = formulario.querySelector('[name="cliente_email"]').value.trim();

    if (!servicioId) {
        return 'Selecciona un servicio.';
    }

    if (clienteNombre.length < 2 || clienteNombre.length > 100) {
        return 'El nombre del cliente debe tener entre 2 y 100 caracteres.';
    }

    if (!validarEmail(clienteEmail)) {
        return 'El email del cliente no es valido.';
    }

    if (!validarFechaYYYYMMDD(fecha)) {
        return 'La fecha debe tener formato YYYY-MM-DD.';
    }

    if (!validarHoraHHMM(horaInicio)) {
        return 'La hora debe tener formato HH:MM.';
    }

    const hoy = new Date();
    const hoyTexto = new Date(hoy.getFullYear(), hoy.getMonth(), hoy.getDate()).toISOString().slice(0, 10);
    if (fecha < hoyTexto) {
        return 'La fecha de la reserva no puede ser anterior a hoy.';
    }

    return '';
}

function validarTextoSimple(texto, min, max) {
    const limpio = texto.trim().replace(/\s+/g, ' ');

    if (limpio.length < min || limpio.length > max) {
        return false;
    }

    // Letras, numeros, espacios y signos comunes de nombres comerciales.
    return /^[\p{L}\p{N}\s.,\-_'()]+$/u.test(limpio);
}

function validarNumeroEnteroEnRango(valor, min, max) {
    const numero = Number(valor);

    if (!Number.isInteger(numero)) {
        return false;
    }

    return numero >= min && numero <= max;
}

function validarFormularioNegocio(formulario) {
    const nombre = (formulario.querySelector('[name="nombre"]')?.value || '').trim();

    if (!validarTextoSimple(nombre, 2, 150)) {
        return 'El nombre del negocio debe tener 2-150 caracteres y usar texto valido.';
    }

    return '';
}

function validarFormularioServicio(formulario) {
    const nombre = (formulario.querySelector('[name="nombre"]')?.value || '').trim();
    const duracion = (formulario.querySelector('[name="duracion"]')?.value || '').trim();
    const precioBase = (formulario.querySelector('[name="precio_base"]')?.value || '').trim();

    if (!validarTextoSimple(nombre, 2, 150)) {
        return 'El nombre del servicio debe tener 2-150 caracteres y usar texto valido.';
    }

    if (!validarNumeroEnteroEnRango(duracion, 1, 480)) {
        return 'La duracion debe ser un entero entre 1 y 480 minutos.';
    }

    if (precioBase !== '') {
        const numero = Number(precioBase.replace(',', '.'));
        if (!Number.isFinite(numero) || numero < 0 || numero > 999999.99) {
            return 'El precio base debe estar entre 0 y 999999.99.';
        }
    }

    return '';
}

function validarFormularioDisponibilidad(formulario) {
    const dia = (formulario.querySelector('[name="dia_semana"]')?.value || '').trim();
    const horaInicio = (formulario.querySelector('[name="hora_inicio"]')?.value || '').trim();
    const horaFin = (formulario.querySelector('[name="hora_fin"]')?.value || '').trim();

    if (!validarNumeroEnteroEnRango(dia, 0, 6)) {
        return 'El día debe estar entre 0 (lunes) y 6 (domingo).';
    }

    if (!validarHoraHHMM(horaInicio) || !validarHoraHHMM(horaFin)) {
        return 'Las horas deben tener formato HH:MM.';
    }

    if (horaFin <= horaInicio) {
        return 'La hora de fin debe ser mayor que la de inicio.';
    }

    return '';
}
