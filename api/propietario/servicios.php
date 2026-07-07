<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/base_datos.php';

header('Content-Type: application/json; charset=utf-8');

function responder(int $codigo, array $payload): void
{
    http_response_code($codigo);
    echo json_encode($payload);
    exit;
}

function obtenerDatosEntrada(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

    // Permite enviar JSON cuando se pruebe desde fetch().
    if (stripos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    // Para PUT/DELETE leemos el cuerpo manualmente porque PHP no rellena $_POST.
    if ($_SERVER['REQUEST_METHOD'] === 'PUT' || $_SERVER['REQUEST_METHOD'] === 'DELETE') {
        parse_str(file_get_contents('php://input'), $data);
        return is_array($data) ? $data : [];
    }

    return $_POST;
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

function normalizarPrecioBase($valor): ?float
{
    $texto = trim((string) $valor);
    if ($texto === '') {
        return null;
    }

    $texto = str_replace(',', '.', $texto);
    if (!is_numeric($texto)) {
        responder(422, [
            'status' => 'error',
            'message' => 'El precio base debe ser numerico.'
        ]);
    }

    $precio = (float) $texto;
    if ($precio < 0 || $precio > 999999.99) {
        responder(422, [
            'status' => 'error',
            'message' => 'El precio base debe estar entre 0 y 999999.99.'
        ]);
    }

    return $precio;
}

function existeNegocioDelUsuario(mysqli $conexion, int $negocioId, int $usuarioId, bool $esAdminGlobal): bool
{
    // Este helper evita operar sobre negocios ajenos, salvo admin global.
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

if (!isset($_SESSION['user_id'])) {
    responder(401, [
        'status' => 'error',
        'message' => 'Debes iniciar sesion.'
    ]);
}

// Todo el CRUD de servicios se limita a negocios del usuario autenticado.
$usuarioId = (int) $_SESSION['user_id'];
$rolSesion = (string) ($_SESSION['user_role'] ?? '');
$esAdminGlobal = $rolSesion === 'admin';
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$datos = obtenerDatosEntrada();
$columnaPrecioDisponible = existeColumnaPrecioBaseServicio($conexion);

if (!$columnaPrecioDisponible) {
    responder(500, [
        'status' => 'error',
        'message' => 'Falta la columna precio_base en servicios.'
    ]);
}

if ($metodo === 'GET') {
    $servicioId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    $negocioId = isset($_GET['negocio_id']) ? (int) $_GET['negocio_id'] : 0;

    if ($servicioId > 0) {
        // Si llega id, devolvemos un solo servicio validando antes su propietario.
        $sqlGetUno = $columnaPrecioDisponible
            ? ($esAdminGlobal
                ? 'SELECT s.id, s.negocio_id, s.nombre, s.duracion, s.precio_base, s.creado_en
                   FROM servicios s
                   WHERE s.id = ?
                   LIMIT 1'
                : 'SELECT s.id, s.negocio_id, s.nombre, s.duracion, s.precio_base, s.creado_en
                   FROM servicios s
                   INNER JOIN negocios n ON n.id = s.negocio_id
                   WHERE s.id = ? AND n.usuario_id = ?
                   LIMIT 1')
            : ($esAdminGlobal
                ? 'SELECT s.id, s.negocio_id, s.nombre, s.duracion, s.creado_en
                   FROM servicios s
                   WHERE s.id = ?
                   LIMIT 1'
                : 'SELECT s.id, s.negocio_id, s.nombre, s.duracion, s.creado_en
                   FROM servicios s
                   INNER JOIN negocios n ON n.id = s.negocio_id
                   WHERE s.id = ? AND n.usuario_id = ?
                   LIMIT 1');
        $stmt = $conexion->prepare($sqlGetUno);
        if ($esAdminGlobal) {
            $stmt->bind_param('i', $servicioId);
        } else {
            $stmt->bind_param('ii', $servicioId, $usuarioId);
        }
        $stmt->execute();
        $resultado = $stmt->get_result();
        $servicio = $resultado->fetch_assoc();
        $stmt->close();

        if (!$servicio) {
            responder(404, [
                'status' => 'error',
                'message' => 'Servicio no encontrado.'
            ]);
        }

        responder(200, [
            'status' => 'success',
            'message' => 'Servicio obtenido correctamente.',
            'data' => array_merge([
                'precio_base' => null
            ], $servicio),
            'meta' => [
                'precio_base_disponible' => $columnaPrecioDisponible
            ]
        ]);
    }

    if ($negocioId > 0 && !existeNegocioDelUsuario($conexion, $negocioId, $usuarioId, $esAdminGlobal)) {
        responder(404, [
            'status' => 'error',
            'message' => 'Negocio no encontrado.'
        ]);
    }

    if ($negocioId > 0) {
        // Con negocio_id filtramos el listado a un negocio concreto.
        $sqlListaPorNegocio = $columnaPrecioDisponible
            ? ($esAdminGlobal
                ? 'SELECT s.id, s.negocio_id, s.nombre, s.duracion, s.precio_base, s.creado_en
                   FROM servicios s
                   WHERE s.negocio_id = ?
                   ORDER BY s.id DESC'
                : 'SELECT s.id, s.negocio_id, s.nombre, s.duracion, s.precio_base, s.creado_en
                   FROM servicios s
                   INNER JOIN negocios n ON n.id = s.negocio_id
                   WHERE s.negocio_id = ? AND n.usuario_id = ?
                   ORDER BY s.id DESC')
            : ($esAdminGlobal
                ? 'SELECT s.id, s.negocio_id, s.nombre, s.duracion, s.creado_en
                   FROM servicios s
                   WHERE s.negocio_id = ?
                   ORDER BY s.id DESC'
                : 'SELECT s.id, s.negocio_id, s.nombre, s.duracion, s.creado_en
                   FROM servicios s
                   INNER JOIN negocios n ON n.id = s.negocio_id
                   WHERE s.negocio_id = ? AND n.usuario_id = ?
                   ORDER BY s.id DESC');
        $stmt = $conexion->prepare($sqlListaPorNegocio);
        if ($esAdminGlobal) {
            $stmt->bind_param('i', $negocioId);
        } else {
            $stmt->bind_param('ii', $negocioId, $usuarioId);
        }
    } else {
        // Sin filtro, devolvemos todos los servicios de todos sus negocios.
        $sqlLista = $columnaPrecioDisponible
            ? ($esAdminGlobal
                ? 'SELECT s.id, s.negocio_id, s.nombre, s.duracion, s.precio_base, s.creado_en
                   FROM servicios s
                   ORDER BY s.id DESC'
                : 'SELECT s.id, s.negocio_id, s.nombre, s.duracion, s.precio_base, s.creado_en
                   FROM servicios s
                   INNER JOIN negocios n ON n.id = s.negocio_id
                   WHERE n.usuario_id = ?
                   ORDER BY s.id DESC')
            : ($esAdminGlobal
                ? 'SELECT s.id, s.negocio_id, s.nombre, s.duracion, s.creado_en
                   FROM servicios s
                   ORDER BY s.id DESC'
                : 'SELECT s.id, s.negocio_id, s.nombre, s.duracion, s.creado_en
                   FROM servicios s
                   INNER JOIN negocios n ON n.id = s.negocio_id
                   WHERE n.usuario_id = ?
                   ORDER BY s.id DESC');
        $stmt = $conexion->prepare($sqlLista);
        if (!$esAdminGlobal) {
            $stmt->bind_param('i', $usuarioId);
        }
    }

    $stmt->execute();
    $resultado = $stmt->get_result();
    $servicios = $resultado->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    if (!$columnaPrecioDisponible) {
        for ($i = 0; $i < count($servicios); $i++) {
            $servicios[$i]['precio_base'] = null;
        }
    }

    responder(200, [
        'status' => 'success',
        'message' => 'Listado de servicios obtenido correctamente.',
        'data' => $servicios,
        'meta' => [
            'precio_base_disponible' => $columnaPrecioDisponible
        ]
    ]);
}

if ($metodo === 'POST') {
    $negocioId = (int) ($datos['negocio_id'] ?? 0);
    $nombre = trim($datos['nombre'] ?? '');
    $duracion = (int) ($datos['duracion'] ?? 0);
    $precioBase = normalizarPrecioBase($datos['precio_base'] ?? '');

    if ($negocioId <= 0) {
        responder(422, [
            'status' => 'error',
            'message' => 'El negocio_id es obligatorio.'
        ]);
    }

    // Antes de crear, comprobamos que el negocio destino sea suyo.
    if (!existeNegocioDelUsuario($conexion, $negocioId, $usuarioId, $esAdminGlobal)) {
        responder(404, [
            'status' => 'error',
            'message' => 'Negocio no encontrado.'
        ]);
    }

    if ($nombre === '') {
        responder(422, [
            'status' => 'error',
            'message' => 'El nombre del servicio es obligatorio.'
        ]);
    }

    if (mb_strlen($nombre) < 2 || mb_strlen($nombre) > 150) {
        responder(422, [
            'status' => 'error',
            'message' => 'El nombre del servicio debe tener entre 2 y 150 caracteres.'
        ]);
    }

    if ($duracion <= 0) {
        responder(422, [
            'status' => 'error',
            'message' => 'La duracion debe ser un numero mayor que cero.'
        ]);
    }

    if ($columnaPrecioDisponible) {
        if ($precioBase === null) {
            $stmt = $conexion->prepare(
                'INSERT INTO servicios (negocio_id, nombre, duracion, precio_base)
                 VALUES (?, ?, ?, NULL)'
            );
            $stmt->bind_param('isi', $negocioId, $nombre, $duracion);
        } else {
            $stmt = $conexion->prepare(
                'INSERT INTO servicios (negocio_id, nombre, duracion, precio_base)
                 VALUES (?, ?, ?, ?)'
            );
            $stmt->bind_param('isid', $negocioId, $nombre, $duracion, $precioBase);
        }
    } else {
        $stmt = $conexion->prepare('INSERT INTO servicios (negocio_id, nombre, duracion) VALUES (?, ?, ?)');
        $stmt->bind_param('isi', $negocioId, $nombre, $duracion);
    }

    if (!$stmt->execute()) {
        $stmt->close();
        responder(500, [
            'status' => 'error',
            'message' => 'No se pudo crear el servicio.'
        ]);
    }

    $servicioId = $stmt->insert_id;
    $stmt->close();

    responder(201, [
        'status' => 'success',
        'message' => 'Servicio creado correctamente.',
        'data' => [
            'id' => $servicioId,
            'negocio_id' => $negocioId,
            'nombre' => $nombre,
            'duracion' => $duracion,
            'precio_base' => $columnaPrecioDisponible ? $precioBase : null
        ],
        'meta' => [
            'precio_base_disponible' => $columnaPrecioDisponible
        ]
    ]);
}

if ($metodo === 'PUT') {
    $servicioId = (int) ($datos['id'] ?? 0);
    $negocioId = (int) ($datos['negocio_id'] ?? 0);
    $nombre = trim($datos['nombre'] ?? '');
    $duracion = (int) ($datos['duracion'] ?? 0);
    $precioBase = normalizarPrecioBase($datos['precio_base'] ?? '');

    if ($servicioId <= 0) {
        responder(422, [
            'status' => 'error',
            'message' => 'El id del servicio es obligatorio.'
        ]);
    }

    if ($negocioId <= 0) {
        responder(422, [
            'status' => 'error',
            'message' => 'El negocio_id es obligatorio.'
        ]);
    }

    // Permite cambiar datos e incluso mover el servicio a otro negocio propio.
    if (!existeNegocioDelUsuario($conexion, $negocioId, $usuarioId, $esAdminGlobal)) {
        responder(404, [
            'status' => 'error',
            'message' => 'Negocio no encontrado.'
        ]);
    }

    if ($nombre === '') {
        responder(422, [
            'status' => 'error',
            'message' => 'El nombre del servicio es obligatorio.'
        ]);
    }

    if (mb_strlen($nombre) < 2 || mb_strlen($nombre) > 150) {
        responder(422, [
            'status' => 'error',
            'message' => 'El nombre del servicio debe tener entre 2 y 150 caracteres.'
        ]);
    }

    if ($duracion <= 0) {
        responder(422, [
            'status' => 'error',
            'message' => 'La duracion debe ser un numero mayor que cero.'
        ]);
    }

    if ($columnaPrecioDisponible) {
        if ($precioBase === null) {
            $stmt = $conexion->prepare(
                $esAdminGlobal
                    ? 'UPDATE servicios s
                       SET s.negocio_id = ?, s.nombre = ?, s.duracion = ?, s.precio_base = NULL
                       WHERE s.id = ?'
                    : 'UPDATE servicios s
                       INNER JOIN negocios n ON n.id = s.negocio_id
                       SET s.negocio_id = ?, s.nombre = ?, s.duracion = ?, s.precio_base = NULL
                       WHERE s.id = ? AND n.usuario_id = ?'
            );
            if ($esAdminGlobal) {
                $stmt->bind_param('isii', $negocioId, $nombre, $duracion, $servicioId);
            } else {
                $stmt->bind_param('isiii', $negocioId, $nombre, $duracion, $servicioId, $usuarioId);
            }
        } else {
            $stmt = $conexion->prepare(
                $esAdminGlobal
                    ? 'UPDATE servicios s
                       SET s.negocio_id = ?, s.nombre = ?, s.duracion = ?, s.precio_base = ?
                       WHERE s.id = ?'
                    : 'UPDATE servicios s
                       INNER JOIN negocios n ON n.id = s.negocio_id
                       SET s.negocio_id = ?, s.nombre = ?, s.duracion = ?, s.precio_base = ?
                       WHERE s.id = ? AND n.usuario_id = ?'
            );
            if ($esAdminGlobal) {
                $stmt->bind_param('isidi', $negocioId, $nombre, $duracion, $precioBase, $servicioId);
            } else {
                $stmt->bind_param('isidii', $negocioId, $nombre, $duracion, $precioBase, $servicioId, $usuarioId);
            }
        }
    } else {
        $stmt = $conexion->prepare(
            $esAdminGlobal
                ? 'UPDATE servicios s
                   SET s.negocio_id = ?, s.nombre = ?, s.duracion = ?
                   WHERE s.id = ?'
                : 'UPDATE servicios s
                   INNER JOIN negocios n ON n.id = s.negocio_id
                   SET s.negocio_id = ?, s.nombre = ?, s.duracion = ?
                   WHERE s.id = ? AND n.usuario_id = ?'
        );
        if ($esAdminGlobal) {
            $stmt->bind_param('isii', $negocioId, $nombre, $duracion, $servicioId);
        } else {
            $stmt->bind_param('isiii', $negocioId, $nombre, $duracion, $servicioId, $usuarioId);
        }
    }
    $stmt->execute();
    $filasAfectadas = $stmt->affected_rows;
    $stmt->close();

    if ($filasAfectadas < 1) {
        $checkStmt = $conexion->prepare(
            $esAdminGlobal
                ? 'SELECT s.id
                   FROM servicios s
                   WHERE s.id = ?
                   LIMIT 1'
                : 'SELECT s.id
                   FROM servicios s
                   INNER JOIN negocios n ON n.id = s.negocio_id
                   WHERE s.id = ? AND n.usuario_id = ?
                   LIMIT 1'
        );
        if ($esAdminGlobal) {
            $checkStmt->bind_param('i', $servicioId);
        } else {
            $checkStmt->bind_param('ii', $servicioId, $usuarioId);
        }
        $checkStmt->execute();
        $checkStmt->store_result();
        $existe = $checkStmt->num_rows === 1;
        $checkStmt->close();

        if (!$existe) {
            responder(404, [
                'status' => 'error',
                'message' => 'Servicio no encontrado.'
            ]);
        }
    }

    responder(200, [
        'status' => 'success',
        'message' => 'Servicio actualizado correctamente.',
        'data' => [
            'id' => $servicioId,
            'negocio_id' => $negocioId,
            'nombre' => $nombre,
            'duracion' => $duracion,
            'precio_base' => $columnaPrecioDisponible ? $precioBase : null
        ],
        'meta' => [
            'precio_base_disponible' => $columnaPrecioDisponible
        ]
    ]);
}

if ($metodo === 'DELETE') {
    $servicioId = isset($datos['id']) ? (int) $datos['id'] : 0;
    if ($servicioId <= 0 && isset($_GET['id'])) {
        $servicioId = (int) $_GET['id'];
    }

    if ($servicioId <= 0) {
        responder(422, [
            'status' => 'error',
            'message' => 'El id del servicio es obligatorio.'
        ]);
    }

    // Solo puede eliminar servicios colgados de sus propios negocios.
    $stmt = $conexion->prepare(
        $esAdminGlobal
            ? 'DELETE FROM servicios WHERE id = ?'
            : 'DELETE s
               FROM servicios s
               INNER JOIN negocios n ON n.id = s.negocio_id
               WHERE s.id = ? AND n.usuario_id = ?'
    );
    if ($esAdminGlobal) {
        $stmt->bind_param('i', $servicioId);
    } else {
        $stmt->bind_param('ii', $servicioId, $usuarioId);
    }
    $stmt->execute();
    $filasAfectadas = $stmt->affected_rows;
    $stmt->close();

    if ($filasAfectadas !== 1) {
        responder(404, [
            'status' => 'error',
            'message' => 'Servicio no encontrado.'
        ]);
    }

    responder(200, [
        'status' => 'success',
        'message' => 'Servicio eliminado correctamente.'
    ]);
}

responder(405, [
    'status' => 'error',
    'message' => 'Metodo no permitido.'
]);

