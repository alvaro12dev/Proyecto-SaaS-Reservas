<?php
session_start();
require_once dirname(__DIR__) . '/config/base_datos.php';
require_once dirname(__DIR__) . '/config/rutas.php';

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

function longitudTexto(string $texto): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($texto);
    }

    return strlen($texto);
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

function obtenerInfoNegocioNormalizada(array $datos): array
{
    $direccion = trim((string) ($datos['direccion'] ?? ''));
    $horarioGeneral = trim((string) ($datos['horario_general'] ?? ''));

    if ($direccion !== '' && longitudTexto($direccion) > 200) {
        responder(422, [
            'status' => 'error',
            'message' => 'La direccion no puede superar los 200 caracteres.'
        ]);
    }

    if ($horarioGeneral !== '' && longitudTexto($horarioGeneral) > 120) {
        responder(422, [
            'status' => 'error',
            'message' => 'El horario general no puede superar los 120 caracteres.'
        ]);
    }

    return [
        'direccion' => $direccion === '' ? null : $direccion,
        'horario_general' => $horarioGeneral === '' ? null : $horarioGeneral
    ];
}

function vincularParametrosDinamicos(mysqli_stmt $stmt, string $tipos, array &$parametros): void
{
    $referencias = [];
    $referencias[] = $tipos;
    for ($i = 0; $i < count($parametros); $i++) {
        $referencias[] = &$parametros[$i];
    }

    $stmt->bind_param(...$referencias);
}

function guardarImagenNegocio(array $archivo): ?string
{
    if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if (($archivo['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        responder(422, [
            'status' => 'error',
            'message' => 'No se pudo subir la imagen del negocio.'
        ]);
    }

    $tmp = (string) ($archivo['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return null;
    }

    $mime = mime_content_type($tmp) ?: '';
    $permitidos = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($permitidos[$mime])) {
        responder(422, [
            'status' => 'error',
            'message' => 'Formato de imagen no permitido. Usa JPG, PNG o WEBP.'
        ]);
    }

    if ((int) ($archivo['size'] ?? 0) > 2 * 1024 * 1024) {
        responder(422, [
            'status' => 'error',
            'message' => 'La imagen no puede superar 2 MB.'
        ]);
    }

    $directorioPublico = dirname(__DIR__) . '/public/uploads/negocios';
    if (!is_dir($directorioPublico) && !mkdir($directorioPublico, 0755, true) && !is_dir($directorioPublico)) {
        responder(500, [
            'status' => 'error',
            'message' => 'No se pudo preparar el directorio de imagenes de negocios.'
        ]);
    }

    $nombre = 'negocio_' . bin2hex(random_bytes(10)) . '.' . $permitidos[$mime];
    $rutaFinal = $directorioPublico . '/' . $nombre;
    if (!move_uploaded_file($tmp, $rutaFinal)) {
        responder(500, [
            'status' => 'error',
            'message' => 'No se pudo guardar la imagen del negocio.'
        ]);
    }

    return obtenerUrlPublica('uploads/negocios/' . $nombre);
}

if (!isset($_SESSION['user_id'])) {
    responder(401, [
        'status' => 'error',
        'message' => 'Debes iniciar sesion.'
    ]);
}

// Todo el CRUD de negocios queda restringido al usuario autenticado.
$usuarioId = (int) $_SESSION['user_id'];
$rolSesion = (string) ($_SESSION['user_role'] ?? '');
$esAdminGlobal = $rolSesion === 'admin';
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$datos = obtenerDatosEntrada();
$infoAmpliadaDisponible = existeColumnaNegocios($conexion, 'direccion')
    && existeColumnaNegocios($conexion, 'horario_general');
$imagenDisponible = existeColumnaNegocios($conexion, 'imagen_url');

if ($metodo === 'GET') {
    $negocioId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    $camposExtra = '';
    if ($infoAmpliadaDisponible) {
        $camposExtra .= ', direccion, horario_general';
    }
    if ($imagenDisponible) {
        $camposExtra .= ', imagen_url';
    }

    if ($negocioId > 0) {
        // Si llega un id, devolvemos solo ese negocio del propietario actual.
        $sqlGetUno = $esAdminGlobal
            ? "SELECT id, usuario_id, nombre{$camposExtra}, creado_en FROM negocios WHERE id = ? LIMIT 1"
            : "SELECT id, usuario_id, nombre{$camposExtra}, creado_en FROM negocios WHERE id = ? AND usuario_id = ? LIMIT 1";
        $stmt = $conexion->prepare($sqlGetUno);
        if ($esAdminGlobal) {
            $stmt->bind_param('i', $negocioId);
        } else {
            $stmt->bind_param('ii', $negocioId, $usuarioId);
        }
        $stmt->execute();
        $resultado = $stmt->get_result();
        $negocio = $resultado->fetch_assoc();
        $stmt->close();

        if (!$negocio) {
            responder(404, [
                'status' => 'error',
                'message' => 'Negocio no encontrado.'
            ]);
        }

        responder(200, [
            'status' => 'success',
            'message' => 'Negocio obtenido correctamente.',
            'data' => array_merge([
                'direccion' => null,
                'horario_general' => null,
                'imagen_url' => null
            ], $negocio),
            'meta' => [
                'info_ampliada_disponible' => $infoAmpliadaDisponible,
                'imagen_disponible' => $imagenDisponible
            ]
        ]);
    }

    // Si no llega id, devolvemos el listado completo de negocios del usuario.
    $sqlGetLista = $esAdminGlobal
        ? "SELECT id, usuario_id, nombre{$camposExtra}, creado_en FROM negocios ORDER BY id DESC"
        : "SELECT id, usuario_id, nombre{$camposExtra}, creado_en FROM negocios WHERE usuario_id = ? ORDER BY id DESC";
    $stmt = $conexion->prepare($sqlGetLista);
    if (!$esAdminGlobal) {
        $stmt->bind_param('i', $usuarioId);
    }
    $stmt->execute();
    $resultado = $stmt->get_result();
    $negocios = $resultado->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    if (!$infoAmpliadaDisponible) {
        for ($i = 0; $i < count($negocios); $i++) {
            $negocios[$i]['direccion'] = null;
            $negocios[$i]['horario_general'] = null;
        }
    }
    if (!$imagenDisponible) {
        for ($i = 0; $i < count($negocios); $i++) {
            $negocios[$i]['imagen_url'] = null;
        }
    }

    responder(200, [
        'status' => 'success',
        'message' => 'Listado de negocios obtenido correctamente.',
        'data' => $negocios,
        'meta' => [
            'info_ampliada_disponible' => $infoAmpliadaDisponible,
            'imagen_disponible' => $imagenDisponible
        ]
    ]);
}

if ($metodo === 'POST') {
    $negocioId = (int) ($datos['id'] ?? 0);
    $nombre = trim($datos['nombre'] ?? '');
    $infoNegocio = obtenerInfoNegocioNormalizada($datos);
    $hayImagenNueva = isset($_FILES['imagen']) && (int) ($_FILES['imagen']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

    if ($nombre === '') {
        responder(422, [
            'status' => 'error',
            'message' => 'El nombre del negocio es obligatorio.'
        ]);
    }

    if (mb_strlen($nombre) < 2 || mb_strlen($nombre) > 150) {
        responder(422, [
            'status' => 'error',
            'message' => 'El nombre del negocio debe tener entre 2 y 150 caracteres.'
        ]);
    }

    if (!$imagenDisponible && $hayImagenNueva) {
        responder(422, [
            'status' => 'error',
            'message' => 'Falta la columna imagen_url en negocios para guardar la imagen.'
        ]);
    }

    $imagenUrl = $imagenDisponible && isset($_FILES['imagen'])
        ? guardarImagenNegocio($_FILES['imagen'])
        : null;

    if ($negocioId > 0) {
        $set = ['nombre = ?'];
        $tipos = 's';
        $parametros = [$nombre];

        if ($infoAmpliadaDisponible) {
            $set[] = 'direccion = ?';
            $set[] = 'horario_general = ?';
            $tipos .= 'ss';
            $parametros[] = $infoNegocio['direccion'];
            $parametros[] = $infoNegocio['horario_general'];
        }

        if ($imagenDisponible && $imagenUrl !== null) {
            $set[] = 'imagen_url = ?';
            $tipos .= 's';
            $parametros[] = $imagenUrl;
        }

        $sql = 'UPDATE negocios SET ' . implode(', ', $set) . ' WHERE id = ?';
        $tipos .= 'i';
        $parametros[] = $negocioId;

        if (!$esAdminGlobal) {
            $sql .= ' AND usuario_id = ?';
            $tipos .= 'i';
            $parametros[] = $usuarioId;
        }

        $stmt = $conexion->prepare($sql);
        vincularParametrosDinamicos($stmt, $tipos, $parametros);
        $stmt->execute();
        $filasAfectadas = $stmt->affected_rows;
        $stmt->close();

        if ($filasAfectadas < 1) {
            $checkStmt = $conexion->prepare(
                $esAdminGlobal
                    ? 'SELECT id FROM negocios WHERE id = ? LIMIT 1'
                    : 'SELECT id FROM negocios WHERE id = ? AND usuario_id = ? LIMIT 1'
            );
            if ($esAdminGlobal) {
                $checkStmt->bind_param('i', $negocioId);
            } else {
                $checkStmt->bind_param('ii', $negocioId, $usuarioId);
            }
            $checkStmt->execute();
            $checkStmt->store_result();
            $existe = $checkStmt->num_rows === 1;
            $checkStmt->close();

            if (!$existe) {
                responder(404, [
                    'status' => 'error',
                    'message' => 'Negocio no encontrado.'
                ]);
            }
        }

        responder(200, [
            'status' => 'success',
            'message' => 'Negocio actualizado correctamente.',
            'data' => [
                'id' => $negocioId,
                'usuario_id' => $usuarioId,
                'nombre' => $nombre,
                'direccion' => $infoAmpliadaDisponible ? $infoNegocio['direccion'] : null,
                'horario_general' => $infoAmpliadaDisponible ? $infoNegocio['horario_general'] : null,
                'imagen_url' => $imagenDisponible ? $imagenUrl : null
            ],
            'meta' => [
                'info_ampliada_disponible' => $infoAmpliadaDisponible,
                'imagen_disponible' => $imagenDisponible
            ]
        ]);
    }

    // Crear un negocio nuevo asociado al usuario logueado.
    $campos = ['usuario_id', 'nombre'];
    $marcadores = ['?', '?'];
    $tipos = 'is';
    $parametros = [$usuarioId, $nombre];

    if ($infoAmpliadaDisponible) {
        $campos[] = 'direccion';
        $campos[] = 'horario_general';
        $marcadores[] = '?';
        $marcadores[] = '?';
        $tipos .= 'ss';
        $parametros[] = $infoNegocio['direccion'];
        $parametros[] = $infoNegocio['horario_general'];
    }

    if ($imagenDisponible) {
        $campos[] = 'imagen_url';
        $marcadores[] = '?';
        $tipos .= 's';
        $parametros[] = $imagenUrl;
    }

    $stmt = $conexion->prepare(
        'INSERT INTO negocios (' . implode(', ', $campos) . ') VALUES (' . implode(', ', $marcadores) . ')'
    );
    vincularParametrosDinamicos($stmt, $tipos, $parametros);

    if (!$stmt->execute()) {
        $stmt->close();
        responder(500, [
            'status' => 'error',
            'message' => 'No se pudo crear el negocio.'
        ]);
    }

    $negocioId = $stmt->insert_id;
    $stmt->close();

    responder(201, [
        'status' => 'success',
        'message' => 'Negocio creado correctamente.',
        'data' => [
            'id' => $negocioId,
            'usuario_id' => $usuarioId,
            'nombre' => $nombre,
            'direccion' => $infoAmpliadaDisponible ? $infoNegocio['direccion'] : null,
            'horario_general' => $infoAmpliadaDisponible ? $infoNegocio['horario_general'] : null,
            'imagen_url' => $imagenDisponible ? $imagenUrl : null
        ],
        'meta' => [
            'info_ampliada_disponible' => $infoAmpliadaDisponible,
            'imagen_disponible' => $imagenDisponible
        ]
    ]);
}

if ($metodo === 'PUT') {
    $negocioId = (int) ($datos['id'] ?? 0);
    $nombre = trim($datos['nombre'] ?? '');
    $infoNegocio = obtenerInfoNegocioNormalizada($datos);

    if ($negocioId <= 0) {
        responder(422, [
            'status' => 'error',
            'message' => 'El id del negocio es obligatorio.'
        ]);
    }

    if ($nombre === '') {
        responder(422, [
            'status' => 'error',
            'message' => 'El nombre del negocio es obligatorio.'
        ]);
    }

    if (mb_strlen($nombre) < 2 || mb_strlen($nombre) > 150) {
        responder(422, [
            'status' => 'error',
            'message' => 'El nombre del negocio debe tener entre 2 y 150 caracteres.'
        ]);
    }

    // Actualizamos solo si el negocio pertenece al usuario autenticado.
    if ($infoAmpliadaDisponible) {
        if ($esAdminGlobal) {
            $stmt = $conexion->prepare(
                'UPDATE negocios
                 SET nombre = ?, direccion = ?, horario_general = ?
                 WHERE id = ?'
            );
            $stmt->bind_param(
                'sssi',
                $nombre,
                $infoNegocio['direccion'],
                $infoNegocio['horario_general'],
                $negocioId
            );
        } else {
            $stmt = $conexion->prepare(
                'UPDATE negocios
                 SET nombre = ?, direccion = ?, horario_general = ?
                 WHERE id = ? AND usuario_id = ?'
            );
            $stmt->bind_param(
                'sssii',
                $nombre,
                $infoNegocio['direccion'],
                $infoNegocio['horario_general'],
                $negocioId,
                $usuarioId
            );
        }
    } else {
        if ($esAdminGlobal) {
            $stmt = $conexion->prepare('UPDATE negocios SET nombre = ? WHERE id = ?');
            $stmt->bind_param('si', $nombre, $negocioId);
        } else {
            $stmt = $conexion->prepare('UPDATE negocios SET nombre = ? WHERE id = ? AND usuario_id = ?');
            $stmt->bind_param('sii', $nombre, $negocioId, $usuarioId);
        }
    }
    $stmt->execute();
    $filasAfectadas = $stmt->affected_rows;
    $stmt->close();

    if ($filasAfectadas < 1) {
        $checkStmt = $conexion->prepare(
            $esAdminGlobal
                ? 'SELECT id FROM negocios WHERE id = ? LIMIT 1'
                : 'SELECT id FROM negocios WHERE id = ? AND usuario_id = ? LIMIT 1'
        );
        if ($esAdminGlobal) {
            $checkStmt->bind_param('i', $negocioId);
        } else {
            $checkStmt->bind_param('ii', $negocioId, $usuarioId);
        }
        $checkStmt->execute();
        $checkStmt->store_result();
        $existe = $checkStmt->num_rows === 1;
        $checkStmt->close();

        if (!$existe) {
            responder(404, [
                'status' => 'error',
                'message' => 'Negocio no encontrado.'
            ]);
        }
    }

    responder(200, [
        'status' => 'success',
        'message' => 'Negocio actualizado correctamente.',
        'data' => [
            'id' => $negocioId,
            'usuario_id' => $usuarioId,
            'nombre' => $nombre,
            'direccion' => $infoAmpliadaDisponible ? $infoNegocio['direccion'] : null,
            'horario_general' => $infoAmpliadaDisponible ? $infoNegocio['horario_general'] : null
        ],
        'meta' => [
            'info_ampliada_disponible' => $infoAmpliadaDisponible
        ]
    ]);
}

if ($metodo === 'DELETE') {
    $negocioId = isset($datos['id']) ? (int) $datos['id'] : 0;
    if ($negocioId <= 0 && isset($_GET['id'])) {
        $negocioId = (int) $_GET['id'];
    }

    if ($negocioId <= 0) {
        responder(422, [
            'status' => 'error',
            'message' => 'El id del negocio es obligatorio.'
        ]);
    }

    // El borrado tambien verifica propiedad del recurso.
    $stmt = $conexion->prepare(
        $esAdminGlobal
            ? 'DELETE FROM negocios WHERE id = ?'
            : 'DELETE FROM negocios WHERE id = ? AND usuario_id = ?'
    );
    if ($esAdminGlobal) {
        $stmt->bind_param('i', $negocioId);
    } else {
        $stmt->bind_param('ii', $negocioId, $usuarioId);
    }
    $stmt->execute();
    $filasAfectadas = $stmt->affected_rows;
    $stmt->close();

    if ($filasAfectadas !== 1) {
        responder(404, [
            'status' => 'error',
            'message' => 'Negocio no encontrado.'
        ]);
    }

    responder(200, [
        'status' => 'success',
        'message' => 'Negocio eliminado correctamente.'
    ]);
}

responder(405, [
    'status' => 'error',
    'message' => 'Metodo no permitido.'
]);

