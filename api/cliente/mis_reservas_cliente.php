<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/base_datos.php';

// Endpoint cliente: listar sus reservas y cancelar una reserva propia.
header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');

function responder(int $codigo, array $payload): void
{
    http_response_code($codigo);
    echo json_encode($payload);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    responder(401, [
        'status' => 'error',
        'message' => 'Debes iniciar sesion.'
    ]);
}

$rol = $_SESSION['user_role'] ?? '';
if (!in_array($rol, ['cliente', 'admin'], true)) {
    responder(403, [
        'status' => 'error',
        'message' => 'Solo clientes y admin pueden acceder a sus reservas.'
    ]);
}

$clienteEmail = trim((string) ($_SESSION['user_email'] ?? ''));
if ($clienteEmail === '') {
    responder(401, [
        'status' => 'error',
        'message' => 'Sesion invalida.'
    ]);
}

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($metodo === 'GET') {
    // Devuelve solo reservas del email de la sesion.
    $stmt = $conexion->prepare(
        'SELECT c.id, c.servicio_id, c.negocio_id, n.nombre AS negocio_nombre, s.nombre AS servicio_nombre,
                c.fecha, c.hora_inicio, c.hora_fin, c.estado, c.creado_en
         FROM citas c
         INNER JOIN servicios s ON s.id = c.servicio_id
         INNER JOIN negocios n ON n.id = c.negocio_id
         WHERE c.cliente_email = ?
         ORDER BY c.fecha ASC, c.hora_inicio ASC, c.id ASC'
    );
    $stmt->bind_param('s', $clienteEmail);
    $stmt->execute();
    $resultado = $stmt->get_result();
    $reservas = $resultado->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    responder(200, [
        'status' => 'success',
        'message' => 'Reservas del cliente obtenidas.',
        'data' => $reservas
    ]);
}

if ($metodo === 'DELETE') {
    // Cancelacion simple cambiando estado a "cancelada".
    $citaId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    if ($citaId <= 0) {
        responder(422, [
            'status' => 'error',
            'message' => 'El id de la reserva es obligatorio.'
        ]);
    }

    $stmt = $conexion->prepare(
        'UPDATE citas
         SET estado = "cancelada"
         WHERE id = ? AND cliente_email = ?'
    );
    $stmt->bind_param('is', $citaId, $clienteEmail);
    $stmt->execute();
    $filas = $stmt->affected_rows;
    $stmt->close();

    if ($filas < 1) {
        responder(404, [
            'status' => 'error',
            'message' => 'Reserva no encontrada o ya cancelada.'
        ]);
    }

    responder(200, [
        'status' => 'success',
        'message' => 'Reserva cancelada correctamente.'
    ]);
}

responder(405, [
    'status' => 'error',
    'message' => 'Metodo no permitido.'
]);

