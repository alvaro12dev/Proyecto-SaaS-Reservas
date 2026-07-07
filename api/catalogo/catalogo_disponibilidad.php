<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/base_datos.php';

// Endpoint cliente: lista tramos de disponibilidad por negocio.
header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');

function responder(int $codigo, array $payload): void
{
    http_response_code($codigo);
    echo json_encode($payload);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    responder(405, [
        'status' => 'error',
        'message' => 'Metodo no permitido.'
    ]);
}

if (!isset($_SESSION['user_id'])) {
    responder(401, [
        'status' => 'error',
        'message' => 'Debes iniciar sesion.'
    ]);
}

$negocioId = isset($_GET['negocio_id']) ? (int) $_GET['negocio_id'] : 0;
if ($negocioId <= 0) {
    responder(422, [
        'status' => 'error',
        'message' => 'El negocio_id es obligatorio.'
    ]);
}

// Se usa para pintar disponibilidad semanal y marcar dias en verde en flatpickr.
$stmt = $conexion->prepare(
    'SELECT id, negocio_id, dia_semana, hora_inicio, hora_fin
     FROM disponibilidad
     WHERE negocio_id = ?
     ORDER BY dia_semana ASC, hora_inicio ASC'
);
if (!$stmt) {
    responder(500, [
        'status' => 'error',
        'message' => 'No se pudo preparar la consulta de disponibilidad.'
    ]);
}
$stmt->bind_param('i', $negocioId);
$stmt->execute();
$stmt->bind_result($id, $negocioIdRes, $diaSemana, $horaInicio, $horaFin);
$disponibilidad = [];
while ($stmt->fetch()) {
    $disponibilidad[] = [
        'id' => $id,
        'negocio_id' => $negocioIdRes,
        'dia_semana' => (int) $diaSemana,
        'hora_inicio' => $horaInicio,
        'hora_fin' => $horaFin
    ];
}
$stmt->close();

responder(200, [
    'status' => 'success',
    'message' => 'Disponibilidad del negocio obtenida.',
    'data' => $disponibilidad
]);
