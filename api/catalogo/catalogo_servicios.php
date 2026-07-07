<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/base_datos.php';

// Endpoint cliente: devuelve los servicios de un negocio concreto.
header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');

function responder(int $codigo, array $payload): void
{
    http_response_code($codigo);
    echo json_encode($payload);
    exit;
}

function existeColumnaPrecioBaseServicio(mysqli $conexion): bool
{
    $resultado = $conexion->query("SHOW COLUMNS FROM servicios LIKE 'precio_base'");
    if (!$resultado) {
        return false;
    }

    $existe = $resultado->num_rows > 0;
    $resultado->free();
    return $existe;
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

// Se usa en la vista cliente para rellenar el selector de servicio.
$columnaPrecioDisponible = existeColumnaPrecioBaseServicio($conexion);
$sql = $columnaPrecioDisponible
    ? 'SELECT id, negocio_id, nombre, duracion, precio_base, creado_en
       FROM servicios
       WHERE negocio_id = ?
       ORDER BY nombre ASC'
    : 'SELECT id, negocio_id, nombre, duracion, creado_en
       FROM servicios
       WHERE negocio_id = ?
       ORDER BY nombre ASC';

$stmt = $conexion->prepare($sql);
if (!$stmt) {
    responder(500, [
        'status' => 'error',
        'message' => 'No se pudo preparar la consulta de servicios.'
    ]);
}

$stmt->bind_param('i', $negocioId);
$stmt->execute();
$precioBase = null;
if ($columnaPrecioDisponible) {
    $stmt->bind_result($id, $negocioIdRes, $nombre, $duracion, $precioBase, $creadoEn);
} else {
    $stmt->bind_result($id, $negocioIdRes, $nombre, $duracion, $creadoEn);
}
$servicios = [];
while ($stmt->fetch()) {
    $servicios[] = [
        'id' => $id,
        'negocio_id' => $negocioIdRes,
        'nombre' => $nombre,
        'duracion' => (int) $duracion,
        'precio_base' => $precioBase !== null ? (float) $precioBase : null,
        'creado_en' => $creadoEn
    ];
}
$stmt->close();

responder(200, [
    'status' => 'success',
    'message' => 'Servicios del negocio obtenidos.',
    'data' => $servicios,
    'meta' => [
        'precio_base_disponible' => $columnaPrecioDisponible
    ]
]);
