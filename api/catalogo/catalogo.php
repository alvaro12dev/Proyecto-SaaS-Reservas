<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/base_datos.php';

// Endpoint cliente: lista negocios publicos con conteo de servicios.
header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');

function responder(int $codigo, array $payload): void
{
    http_response_code($codigo);
    echo json_encode($payload);
    exit;
}

function existeColumnaNegocios(mysqli $conexion, string $columna): bool
{
    $permitidas = ['direccion', 'horario_general', 'imagen_url'];
    if (!in_array($columna, $permitidas, true)) {
        return false;
    }

    $resultado = $conexion->query("SHOW COLUMNS FROM negocios LIKE '{$columna}'");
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

// Consulta simple para que el cliente pueda elegir negocio antes de reservar.
$infoNegocioDisponible = existeColumnaNegocios($conexion, 'direccion')
    && existeColumnaNegocios($conexion, 'horario_general');
$imagenDisponible = existeColumnaNegocios($conexion, 'imagen_url');
$campoImagen = $imagenDisponible ? ', n.imagen_url' : '';
$grupoImagen = $imagenDisponible ? ', n.imagen_url' : '';

$sql = $infoNegocioDisponible
    ? "SELECT n.id, n.nombre, n.direccion, n.horario_general{$campoImagen}, COUNT(s.id) AS total_servicios
       FROM negocios n
       LEFT JOIN servicios s ON s.negocio_id = n.id
       GROUP BY n.id, n.nombre, n.direccion, n.horario_general{$grupoImagen}
       ORDER BY n.nombre ASC"
    : "SELECT n.id, n.nombre{$campoImagen}, COUNT(s.id) AS total_servicios
       FROM negocios n
       LEFT JOIN servicios s ON s.negocio_id = n.id
       GROUP BY n.id, n.nombre{$grupoImagen}
       ORDER BY n.nombre ASC";

$stmt = $conexion->prepare($sql);
if (!$stmt) {
    responder(500, [
        'status' => 'error',
        'message' => 'No se pudo preparar la consulta de catalogo.'
    ]);
}
$stmt->execute();
$direccion = null;
$horarioGeneral = null;
$imagenUrl = null;
if ($infoNegocioDisponible) {
    if ($imagenDisponible) {
        $stmt->bind_result($id, $nombre, $direccion, $horarioGeneral, $imagenUrl, $totalServicios);
    } else {
        $stmt->bind_result($id, $nombre, $direccion, $horarioGeneral, $totalServicios);
    }
} else {
    if ($imagenDisponible) {
        $stmt->bind_result($id, $nombre, $imagenUrl, $totalServicios);
    } else {
        $stmt->bind_result($id, $nombre, $totalServicios);
    }
}
$negocios = [];
while ($stmt->fetch()) {
    $negocios[] = [
        'id' => $id,
        'nombre' => $nombre,
        'direccion' => $infoNegocioDisponible ? ($direccion !== null ? $direccion : null) : null,
        'horario_general' => $infoNegocioDisponible ? ($horarioGeneral !== null ? $horarioGeneral : null) : null,
        'imagen_url' => $imagenDisponible ? ($imagenUrl !== null ? $imagenUrl : null) : null,
        'total_servicios' => (int) $totalServicios
    ];
}
$stmt->close();

responder(200, [
    'status' => 'success',
    'message' => 'Catalogo de negocios obtenido.',
    'data' => $negocios,
    'meta' => [
        'info_negocio_disponible' => $infoNegocioDisponible,
        'imagen_disponible' => $imagenDisponible
    ]
]);
