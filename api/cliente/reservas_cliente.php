<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/base_datos.php';
require_once dirname(__DIR__, 2) . '/models/mailer.php';

// Endpoint cliente para crear reservas desde la vista cliente_inicio.html.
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

function normalizarHora(string $hora): ?string
{
    $hora = trim($hora);

    if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $hora)) {
        return null;
    }

    $formatos = ['H:i:s', 'H:i'];
    foreach ($formatos as $formato) {
        $objeto = DateTime::createFromFormat($formato, $hora);
        $errores = DateTime::getLastErrors();
        if ($errores === false) {
            $errores = ['warning_count' => 0, 'error_count' => 0];
        }

        if ($objeto !== false && $errores['warning_count'] === 0 && $errores['error_count'] === 0) {
            return $objeto->format('H:i:s');
        }
    }

    return null;
}

function sumarMinutosAHora(string $hora, int $minutos): string
{
    $timestamp = strtotime($hora) + ($minutos * 60);
    return date('H:i:s', $timestamp);
}

// Verifica que la reserva cae dentro de un tramo de disponibilidad del negocio.
function estaDentroDeDisponibilidad(
    mysqli $conexion,
    int $negocioId,
    string $fecha,
    string $horaInicio,
    string $horaFin
): bool {
    $diaSemana = (int) date('N', strtotime($fecha)) - 1;

    $stmt = $conexion->prepare(
        'SELECT id
         FROM disponibilidad
         WHERE negocio_id = ?
         AND dia_semana = ?
         AND hora_inicio <= ?
         AND hora_fin >= ?
         LIMIT 1'
    );
    $stmt->bind_param('iiss', $negocioId, $diaSemana, $horaInicio, $horaFin);
    $stmt->execute();
    $stmt->store_result();
    $existe = $stmt->num_rows === 1;
    $stmt->close();

    return $existe;
}

// Evita doble reserva en el mismo horario.
function haySolapamientoCita(
    mysqli $conexion,
    int $negocioId,
    string $fecha,
    string $horaInicio,
    string $horaFin
): bool {
    $stmt = $conexion->prepare(
        'SELECT c.id
         FROM citas c
         WHERE c.negocio_id = ?
         AND c.fecha = ?
         AND c.estado <> "cancelada"
         AND ? < c.hora_fin
         AND ? > c.hora_inicio
         LIMIT 1'
    );
    $stmt->bind_param('isss', $negocioId, $fecha, $horaInicio, $horaFin);
    $stmt->execute();
    $stmt->store_result();
    $hay = $stmt->num_rows > 0;
    $stmt->close();

    return $hay;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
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
        'message' => 'Solo clientes y admin pueden reservar desde esta vista.'
    ]);
}

// Datos basicos de entrada para reservar.
$servicioId = (int) ($_POST['servicio_id'] ?? 0);
$fecha = normalizarFecha((string) ($_POST['fecha'] ?? ''));
$horaInicio = normalizarHora((string) ($_POST['hora_inicio'] ?? ''));

if ($servicioId <= 0 || $fecha === null || $horaInicio === null) {
    responder(422, [
        'status' => 'error',
        'message' => 'servicio_id, fecha y hora_inicio son obligatorios.'
    ]);
}

// Se toma duracion del servicio para calcular hora_fin automaticamente.
$stmtServicio = $conexion->prepare(
    'SELECT s.id, s.negocio_id, s.duracion
     FROM servicios s
     WHERE s.id = ?
     LIMIT 1'
);
$stmtServicio->bind_param('i', $servicioId);
$stmtServicio->execute();
$stmtServicio->bind_result($servicioIdRes, $negocioIdRes, $duracionRes);
$existeServicio = $stmtServicio->fetch();
$stmtServicio->close();

if (!$existeServicio) {
    responder(404, [
        'status' => 'error',
        'message' => 'Servicio no encontrado.'
    ]);
}

$horaFin = sumarMinutosAHora($horaInicio, (int) $duracionRes);
$negocioId = (int) $negocioIdRes;

if (!estaDentroDeDisponibilidad($conexion, $negocioId, $fecha, $horaInicio, $horaFin)) {
    responder(422, [
        'status' => 'error',
        'message' => 'La reserva queda fuera de la disponibilidad del negocio.'
    ]);
}

if (haySolapamientoCita($conexion, $negocioId, $fecha, $horaInicio, $horaFin)) {
    responder(422, [
        'status' => 'error',
        'message' => 'Ese horario ya esta ocupado.'
    ]);
}

$clienteNombre = trim((string) ($_SESSION['user_name'] ?? 'Cliente'));
$clienteEmail = trim((string) ($_SESSION['user_email'] ?? ''));

// Se guarda como pendiente por defecto.
$stmt = $conexion->prepare(
    'INSERT INTO citas (
        servicio_id, negocio_id, cliente_nombre, cliente_email, fecha, hora_inicio, hora_fin, estado, confirmada_en
    ) VALUES (?, ?, ?, ?, ?, ?, ?, "pendiente", NULL)'
);
$stmt->bind_param('iisssss', $servicioId, $negocioId, $clienteNombre, $clienteEmail, $fecha, $horaInicio, $horaFin);

if (!$stmt->execute()) {
    $stmt->close();
    responder(500, [
        'status' => 'error',
        'message' => 'No se pudo crear la reserva.'
    ]);
}

$citaId = $stmt->insert_id;
$stmt->close();

$datosCorreo = [
    'fecha' => $fecha,
    'hora_inicio' => $horaInicio,
    'hora_fin' => $horaFin,
    'estado' => 'pendiente'
];
$correoEnviado = enviarCorreoReservaRecibida($clienteEmail, $clienteNombre, $datosCorreo);

if (!$correoEnviado) {
    error_log('Error enviando correo de reserva recibida');
}

responder(201, [
    'status' => 'success',
    'message' => 'Reserva creada correctamente.',
    'data' => [
        'id' => $citaId,
        'servicio_id' => $servicioId,
        'negocio_id' => $negocioId,
        'fecha' => $fecha,
        'hora_inicio' => $horaInicio,
        'hora_fin' => $horaFin,
        'correo_enviado' => $correoEnviado
    ]
]);

