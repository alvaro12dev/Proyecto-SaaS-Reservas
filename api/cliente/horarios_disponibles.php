<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/base_datos.php';
require_once dirname(__DIR__, 2) . '/models/horarios.php';

header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');

function responder(int $codigo, array $payload): void
{
    http_response_code($codigo);
    echo json_encode($payload);
    exit;
}

function normalizarFecha(string $fecha): ?string
{
    $fecha = trim($fecha);
    $objeto = DateTime::createFromFormat('Y-m-d', $fecha);
    $errores = DateTime::getLastErrors();

    if ($errores === false) {
        $errores = ['warning_count' => 0, 'error_count' => 0];
    }

    if ($objeto !== false && $errores['warning_count'] === 0 && $errores['error_count'] === 0) {
        return $objeto->format('Y-m-d');
    }

    return null;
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

$rol = $_SESSION['user_role'] ?? '';
if (!in_array($rol, ['cliente', 'admin'], true)) {
    responder(403, [
        'status' => 'error',
        'message' => 'Solo clientes y admin pueden consultar horas disponibles.'
    ]);
}

$negocioId = isset($_GET['negocio_id']) ? (int) $_GET['negocio_id'] : 0;
$servicioId = isset($_GET['servicio_id']) ? (int) $_GET['servicio_id'] : 0;
$fecha = isset($_GET['fecha']) ? normalizarFecha((string) $_GET['fecha']) : null;

if ($negocioId <= 0 || $servicioId <= 0 || $fecha === null) {
    responder(422, [
        'status' => 'error',
        'message' => 'negocio_id, servicio_id y fecha son obligatorios.'
    ]);
}

$horarios = generarHorariosDisponibles($conexion, $negocioId, $servicioId, $fecha);

responder(200, [
    'status' => 'success',
    'message' => 'Horarios disponibles obtenidos.',
    'data' => $horarios
]);

