<?php
session_start();
require_once dirname(__DIR__) . '/config/base_datos.php';

header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');
error_reporting(E_ALL);

register_shutdown_function(function () {
    $error = error_get_last();
    if ($error === null) {
        return;
    }

    $tiposFatales = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR];
    if (!in_array($error['type'], $tiposFatales, true)) {
        return;
    }

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
    }

    echo json_encode([
        'status' => 'error',
        'message' => 'Error interno en disponibilidad.',
        'error' => $error['message']
    ]);
});

function responder(int $codigo, array $payload): void
{
    http_response_code($codigo);
    echo json_encode($payload);
    exit;
}

function obtenerDatosEntrada(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

    if (stripos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    if ($_SERVER['REQUEST_METHOD'] === 'PUT' || $_SERVER['REQUEST_METHOD'] === 'DELETE') {
        parse_str(file_get_contents('php://input'), $data);
        return is_array($data) ? $data : [];
    }

    return $_POST;
}

function existeNegocioDelUsuario(mysqli $conexion, int $negocioId, int $usuarioId, bool $esAdminGlobal): bool
{
    $stmt = $conexion->prepare(
        $esAdminGlobal
            ? 'SELECT id FROM negocios WHERE id = ? LIMIT 1'
            : 'SELECT id FROM negocios WHERE id = ? AND usuario_id = ? LIMIT 1'
    );
    if ($esAdminGlobal) {
        $stmt->bind_param('i', $negocioId);
    } else {
        $stmt->bind_param('ii', $negocioId, $usuarioId);
    }
    $stmt->execute();
    $stmt->store_result();
    $existe = $stmt->num_rows === 1;
    $stmt->close();

    return $existe;
}

function normalizarHora(string $hora): ?string
{
    $hora = trim($hora);

    if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $hora)) {
        return null;
    }

    $formatos = ['H:i:s', 'H:i'];

    foreach ($formatos as $formato) {
        $fecha = DateTime::createFromFormat($formato, $hora);
        $errores = DateTime::getLastErrors();
        if ($errores === false) {
            $errores = ['warning_count' => 0, 'error_count' => 0];
        }

        if ($fecha !== false && $errores['warning_count'] === 0 && $errores['error_count'] === 0) {
            return $fecha->format('H:i:s');
        }
    }

    return null;
}

function haySolapamientoDisponibilidad(
    mysqli $conexion,
    int $negocioId,
    int $diaSemana,
    string $horaInicio,
    string $horaFin,
    int $idExcluir = 0
): bool {
    $sql = 'SELECT id
            FROM disponibilidad
            WHERE negocio_id = ?
            AND dia_semana = ?
            AND ? < hora_fin
            AND ? > hora_inicio';

    if ($idExcluir > 0) {
        $sql .= ' AND id <> ?';
    }

    $sql .= ' LIMIT 1';

    $stmt = $conexion->prepare($sql);

    if ($idExcluir > 0) {
        $stmt->bind_param('iissi', $negocioId, $diaSemana, $horaInicio, $horaFin, $idExcluir);
    } else {
        $stmt->bind_param('iiss', $negocioId, $diaSemana, $horaInicio, $horaFin);
    }

    $stmt->execute();
    $stmt->store_result();
    $haySolapamiento = $stmt->num_rows > 0;
    $stmt->close();

    return $haySolapamiento;
}

if (!isset($_SESSION['user_id'])) {
    responder(401, [
        'status' => 'error',
        'message' => 'Debes iniciar sesion.'
    ]);
}

$usuarioId = (int) $_SESSION['user_id'];
$rolSesion = (string) ($_SESSION['user_role'] ?? '');
$esAdminGlobal = $rolSesion === 'admin';
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$datos = obtenerDatosEntrada();

if ($metodo === 'GET') {
    $disponibilidadId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    $negocioId = isset($_GET['negocio_id']) ? (int) $_GET['negocio_id'] : 0;

    if ($disponibilidadId > 0) {
        $stmt = $conexion->prepare(
            $esAdminGlobal
                ? 'SELECT d.id, d.negocio_id, d.dia_semana, d.hora_inicio, d.hora_fin
                   FROM disponibilidad d
                   WHERE d.id = ?
                   LIMIT 1'
                : 'SELECT d.id, d.negocio_id, d.dia_semana, d.hora_inicio, d.hora_fin
                   FROM disponibilidad d
                   INNER JOIN negocios n ON n.id = d.negocio_id
                   WHERE d.id = ? AND n.usuario_id = ?
                   LIMIT 1'
        );
        if ($esAdminGlobal) {
            $stmt->bind_param('i', $disponibilidadId);
        } else {
            $stmt->bind_param('ii', $disponibilidadId, $usuarioId);
        }
        $stmt->execute();
        $resultado = $stmt->get_result();
        $disponibilidad = $resultado->fetch_assoc();
        $stmt->close();

        if (!$disponibilidad) {
            responder(404, [
                'status' => 'error',
                'message' => 'Disponibilidad no encontrada.'
            ]);
        }

        responder(200, [
            'status' => 'success',
            'message' => 'Disponibilidad obtenida correctamente.',
            'data' => $disponibilidad
        ]);
    }

    if ($negocioId > 0 && !existeNegocioDelUsuario($conexion, $negocioId, $usuarioId, $esAdminGlobal)) {
        responder(404, [
            'status' => 'error',
            'message' => 'Negocio no encontrado.'
        ]);
    }

    if ($negocioId > 0) {
        $stmt = $conexion->prepare(
            $esAdminGlobal
                ? 'SELECT d.id, d.negocio_id, d.dia_semana, d.hora_inicio, d.hora_fin
                   FROM disponibilidad d
                   WHERE d.negocio_id = ?
                   ORDER BY d.dia_semana ASC, d.hora_inicio ASC'
                : 'SELECT d.id, d.negocio_id, d.dia_semana, d.hora_inicio, d.hora_fin
                   FROM disponibilidad d
                   INNER JOIN negocios n ON n.id = d.negocio_id
                   WHERE d.negocio_id = ? AND n.usuario_id = ?
                   ORDER BY d.dia_semana ASC, d.hora_inicio ASC'
        );
        if ($esAdminGlobal) {
            $stmt->bind_param('i', $negocioId);
        } else {
            $stmt->bind_param('ii', $negocioId, $usuarioId);
        }
    } else {
        $stmt = $conexion->prepare(
            $esAdminGlobal
                ? 'SELECT d.id, d.negocio_id, d.dia_semana, d.hora_inicio, d.hora_fin
                   FROM disponibilidad d
                   ORDER BY d.negocio_id ASC, d.dia_semana ASC, d.hora_inicio ASC'
                : 'SELECT d.id, d.negocio_id, d.dia_semana, d.hora_inicio, d.hora_fin
                   FROM disponibilidad d
                   INNER JOIN negocios n ON n.id = d.negocio_id
                   WHERE n.usuario_id = ?
                   ORDER BY d.negocio_id ASC, d.dia_semana ASC, d.hora_inicio ASC'
        );
        if (!$esAdminGlobal) {
            $stmt->bind_param('i', $usuarioId);
        }
    }

    $stmt->execute();
    $resultado = $stmt->get_result();
    $disponibilidades = $resultado->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    responder(200, [
        'status' => 'success',
        'message' => 'Listado de disponibilidad obtenido correctamente.',
        'data' => $disponibilidades
    ]);
}

if ($metodo === 'POST') {
    $negocioId = (int) ($datos['negocio_id'] ?? 0);
    $diaSemana = isset($datos['dia_semana']) ? (int) $datos['dia_semana'] : -1;
    $horaInicio = normalizarHora((string) ($datos['hora_inicio'] ?? ''));
    $horaFin = normalizarHora((string) ($datos['hora_fin'] ?? ''));

    if ($negocioId <= 0) {
        responder(422, [
            'status' => 'error',
            'message' => 'El negocio_id es obligatorio.'
        ]);
    }

    if (!existeNegocioDelUsuario($conexion, $negocioId, $usuarioId, $esAdminGlobal)) {
        responder(404, [
            'status' => 'error',
            'message' => 'Negocio no encontrado.'
        ]);
    }

    if ($diaSemana < 0 || $diaSemana > 6) {
        responder(422, [
            'status' => 'error',
            'message' => 'El dia_semana debe estar entre 0 y 6.'
        ]);
    }

    if ($horaInicio === null || $horaFin === null) {
        responder(422, [
            'status' => 'error',
            'message' => 'Las horas deben tener formato HH:MM o HH:MM:SS.'
        ]);
    }

    if ($horaFin <= $horaInicio) {
        responder(422, [
            'status' => 'error',
            'message' => 'La hora_fin debe ser mayor que la hora_inicio.'
        ]);
    }

    if (haySolapamientoDisponibilidad($conexion, $negocioId, $diaSemana, $horaInicio, $horaFin)) {
        responder(422, [
            'status' => 'error',
            'message' => 'Ese horario se solapa con otro ya guardado.'
        ]);
    }

    $stmt = $conexion->prepare(
        'INSERT INTO disponibilidad (negocio_id, dia_semana, hora_inicio, hora_fin)
         VALUES (?, ?, ?, ?)'
    );
    $stmt->bind_param('iiss', $negocioId, $diaSemana, $horaInicio, $horaFin);

    if (!$stmt->execute()) {
        $stmt->close();
        responder(500, [
            'status' => 'error',
            'message' => 'No se pudo crear la disponibilidad.'
        ]);
    }

    $disponibilidadId = $stmt->insert_id;
    $stmt->close();

    responder(201, [
        'status' => 'success',
        'message' => 'Disponibilidad creada correctamente.',
        'data' => [
            'id' => $disponibilidadId,
            'negocio_id' => $negocioId,
            'dia_semana' => $diaSemana,
            'hora_inicio' => $horaInicio,
            'hora_fin' => $horaFin
        ]
    ]);
}

if ($metodo === 'PUT') {
    $disponibilidadId = (int) ($datos['id'] ?? 0);
    $negocioId = (int) ($datos['negocio_id'] ?? 0);
    $diaSemana = isset($datos['dia_semana']) ? (int) $datos['dia_semana'] : -1;
    $horaInicio = normalizarHora((string) ($datos['hora_inicio'] ?? ''));
    $horaFin = normalizarHora((string) ($datos['hora_fin'] ?? ''));

    if ($disponibilidadId <= 0) {
        responder(422, [
            'status' => 'error',
            'message' => 'El id de la disponibilidad es obligatorio.'
        ]);
    }

    if ($negocioId <= 0) {
        responder(422, [
            'status' => 'error',
            'message' => 'El negocio_id es obligatorio.'
        ]);
    }

    if (!existeNegocioDelUsuario($conexion, $negocioId, $usuarioId, $esAdminGlobal)) {
        responder(404, [
            'status' => 'error',
            'message' => 'Negocio no encontrado.'
        ]);
    }

    if ($diaSemana < 0 || $diaSemana > 6) {
        responder(422, [
            'status' => 'error',
            'message' => 'El dia_semana debe estar entre 0 y 6.'
        ]);
    }

    if ($horaInicio === null || $horaFin === null) {
        responder(422, [
            'status' => 'error',
            'message' => 'Las horas deben tener formato HH:MM o HH:MM:SS.'
        ]);
    }

    if ($horaFin <= $horaInicio) {
        responder(422, [
            'status' => 'error',
            'message' => 'La hora_fin debe ser mayor que la hora_inicio.'
        ]);
    }

    if (haySolapamientoDisponibilidad($conexion, $negocioId, $diaSemana, $horaInicio, $horaFin, $disponibilidadId)) {
        responder(422, [
            'status' => 'error',
            'message' => 'Ese horario se solapa con otro ya guardado.'
        ]);
    }

    $stmt = $conexion->prepare(
        $esAdminGlobal
            ? 'UPDATE disponibilidad d
               SET d.negocio_id = ?, d.dia_semana = ?, d.hora_inicio = ?, d.hora_fin = ?
               WHERE d.id = ?'
            : 'UPDATE disponibilidad d
               INNER JOIN negocios n ON n.id = d.negocio_id
               SET d.negocio_id = ?, d.dia_semana = ?, d.hora_inicio = ?, d.hora_fin = ?
               WHERE d.id = ? AND n.usuario_id = ?'
    );
    if ($esAdminGlobal) {
        $stmt->bind_param('iissi', $negocioId, $diaSemana, $horaInicio, $horaFin, $disponibilidadId);
    } else {
        $stmt->bind_param('iissii', $negocioId, $diaSemana, $horaInicio, $horaFin, $disponibilidadId, $usuarioId);
    }
    $stmt->execute();
    $filasAfectadas = $stmt->affected_rows;
    $stmt->close();

    if ($filasAfectadas < 1) {
        $checkStmt = $conexion->prepare(
            $esAdminGlobal
                ? 'SELECT d.id
                   FROM disponibilidad d
                   WHERE d.id = ?
                   LIMIT 1'
                : 'SELECT d.id
                   FROM disponibilidad d
                   INNER JOIN negocios n ON n.id = d.negocio_id
                   WHERE d.id = ? AND n.usuario_id = ?
                   LIMIT 1'
        );
        if ($esAdminGlobal) {
            $checkStmt->bind_param('i', $disponibilidadId);
        } else {
            $checkStmt->bind_param('ii', $disponibilidadId, $usuarioId);
        }
        $checkStmt->execute();
        $checkStmt->store_result();
        $existe = $checkStmt->num_rows === 1;
        $checkStmt->close();

        if (!$existe) {
            responder(404, [
                'status' => 'error',
                'message' => 'Disponibilidad no encontrada.'
            ]);
        }
    }

    responder(200, [
        'status' => 'success',
        'message' => 'Disponibilidad actualizada correctamente.',
        'data' => [
            'id' => $disponibilidadId,
            'negocio_id' => $negocioId,
            'dia_semana' => $diaSemana,
            'hora_inicio' => $horaInicio,
            'hora_fin' => $horaFin
        ]
    ]);
}

if ($metodo === 'DELETE') {
    $disponibilidadId = isset($datos['id']) ? (int) $datos['id'] : 0;
    if ($disponibilidadId <= 0 && isset($_GET['id'])) {
        $disponibilidadId = (int) $_GET['id'];
    }

    if ($disponibilidadId <= 0) {
        responder(422, [
            'status' => 'error',
            'message' => 'El id de la disponibilidad es obligatorio.'
        ]);
    }

    $stmt = $conexion->prepare(
        $esAdminGlobal
            ? 'DELETE FROM disponibilidad WHERE id = ?'
            : 'DELETE d
               FROM disponibilidad d
               INNER JOIN negocios n ON n.id = d.negocio_id
               WHERE d.id = ? AND n.usuario_id = ?'
    );
    if ($esAdminGlobal) {
        $stmt->bind_param('i', $disponibilidadId);
    } else {
        $stmt->bind_param('ii', $disponibilidadId, $usuarioId);
    }
    $stmt->execute();
    $filasAfectadas = $stmt->affected_rows;
    $stmt->close();

    if ($filasAfectadas !== 1) {
        responder(404, [
            'status' => 'error',
            'message' => 'Disponibilidad no encontrada.'
        ]);
    }

    responder(200, [
        'status' => 'success',
        'message' => 'Disponibilidad eliminada correctamente.'
    ]);
}

responder(405, [
    'status' => 'error',
    'message' => 'Metodo no permitido.'
]);

