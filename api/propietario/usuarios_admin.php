<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/base_datos.php';
require_once dirname(__DIR__, 2) . '/models/suscripcion.php';

header('Content-Type: application/json; charset=utf-8');

// Respuesta JSON basica para todas las salidas.
function responder(int $codigo, array $datos): void
{
    http_response_code($codigo);
    echo json_encode($datos);
    exit;
}

// Lee JSON o formulario normal.
function leerDatos(): array
{
    $raw = file_get_contents('php://input');
    $json = json_decode($raw, true);

    if (is_array($json)) {
        return $json;
    }

    if (!empty($_POST)) {
        return $_POST;
    }

    $datos = [];
    parse_str($raw, $datos);
    return is_array($datos) ? $datos : [];
}

// Los permisos se guardan como JSON en la tabla usuarios.
function permisosLimpios(array $permisos): array
{
    return [
        'acceso_panel' => (bool) ($permisos['acceso_panel'] ?? false),
        'gestionar_negocios' => (bool) ($permisos['gestionar_negocios'] ?? false),
        'gestionar_usuarios' => (bool) ($permisos['gestionar_usuarios'] ?? false),
        'bloquear_usuarios' => (bool) ($permisos['bloquear_usuarios'] ?? false),
        'eliminar_usuarios' => (bool) ($permisos['eliminar_usuarios'] ?? false),
        'editar_roles' => (bool) ($permisos['editar_roles'] ?? false)
    ];
}

function puedeGestionarUsuarios(): bool
{
    if (($_SESSION['user_role'] ?? '') === 'admin') {
        return true;
    }

    $permisos = $_SESSION['user_permissions'] ?? [];
    return is_array($permisos) && !empty($permisos['gestionar_usuarios']);
}

function esAdminGlobal(): bool
{
    return ($_SESSION['user_role'] ?? '') === 'admin';
}

function existeUsuario(mysqli $conexion, int $id): bool
{
    $stmt = $conexion->prepare('SELECT id FROM usuarios WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->store_result();
    $existe = $stmt->num_rows === 1;
    $stmt->close();
    return $existe;
}

function valorDuplicado(mysqli $conexion, string $campo, string $valor, int $idUsuario): bool
{
    $sql = "SELECT id FROM usuarios WHERE {$campo} = ? AND id <> ? LIMIT 1";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param('si', $valor, $idUsuario);
    $stmt->execute();
    $stmt->store_result();
    $duplicado = $stmt->num_rows > 0;
    $stmt->close();
    return $duplicado;
}

if (!isset($_SESSION['user_id'])) {
    responder(401, [
        'status' => 'error',
        'message' => 'Debes iniciar sesion.'
    ]);
}

if (!puedeGestionarUsuarios()) {
    responder(403, [
        'status' => 'error',
        'message' => 'No tienes permisos para administrar usuarios.'
    ]);
}

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$usuarioSesionId = (int) $_SESSION['user_id'];

// ============================================================
// LISTAR USUARIOS
// ============================================================
if ($metodo === 'GET') {
    $busqueda = trim((string) ($_GET['q'] ?? ''));
    $rol = trim((string) ($_GET['rol'] ?? ''));
    $estado = trim((string) ($_GET['estado'] ?? ''));

    $where = [];
    $tipos = '';
    $params = [];

    if ($busqueda !== '') {
        $where[] = '(u.nombre LIKE ? OR u.username LIKE ? OR u.email LIKE ?)';
        $like = '%' . $busqueda . '%';
        $tipos .= 'sss';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    if (in_array($rol, ['cliente', 'propietario', 'admin'], true)) {
        $where[] = 'u.rol = ?';
        $tipos .= 's';
        $params[] = $rol;
    }

    if ($estado === 'eliminado') {
        $where[] = 'u.eliminado_en IS NOT NULL';
    } elseif (in_array($estado, ['activo', 'bloqueado'], true)) {
        $where[] = 'u.estado = ? AND u.eliminado_en IS NULL';
        $tipos .= 's';
        $params[] = $estado;
    }

    $sql = 'SELECT u.id, u.nombre, u.username, u.rol, u.estado, u.email, u.telefono, u.permisos,
                   u.email_verificado, u.email_verificado_en, u.eliminado_en, u.creado_en,
                   s.proveedor AS suscripcion_proveedor, s.estado AS suscripcion_estado,
                   s.periodo_inicio AS suscripcion_periodo_inicio, s.periodo_fin AS suscripcion_periodo_fin,
                   p.codigo AS plan_codigo, p.nombre AS plan_nombre
            FROM usuarios u
            LEFT JOIN suscripciones s ON s.usuario_id = u.id
            LEFT JOIN planes p ON p.id = s.plan_id';

    if (count($where) > 0) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $sql .= ' ORDER BY u.creado_en DESC, u.id DESC';

    $stmt = $conexion->prepare($sql);
    if ($tipos !== '') {
        $stmt->bind_param($tipos, ...$params);
    }
    $stmt->execute();
    $resultado = $stmt->get_result();

    $usuarios = [];
    while ($fila = $resultado->fetch_assoc()) {
        $permisos = json_decode((string) ($fila['permisos'] ?? ''), true);

        $fila['id'] = (int) $fila['id'];
        $fila['email_verificado'] = (int) $fila['email_verificado'];
        $fila['permisos'] = is_array($permisos) ? permisosLimpios($permisos) : permisosLimpios([]);
        $fila['suscripcion'] = [
            'plan_codigo' => $fila['plan_codigo'] ?: 'free',
            'plan_nombre' => $fila['plan_nombre'] ?: 'Free',
            'proveedor' => $fila['suscripcion_proveedor'] ?: null,
            'estado' => $fila['suscripcion_estado'] ?: null,
            'periodo_inicio' => $fila['suscripcion_periodo_inicio'] ?: null,
            'periodo_fin' => $fila['suscripcion_periodo_fin'] ?: null
        ];
        unset(
            $fila['plan_codigo'],
            $fila['plan_nombre'],
            $fila['suscripcion_proveedor'],
            $fila['suscripcion_estado'],
            $fila['suscripcion_periodo_inicio'],
            $fila['suscripcion_periodo_fin']
        );

        // Si tiene eliminado_en, en pantalla se vera como eliminado.
        if (!empty($fila['eliminado_en'])) {
            $fila['estado'] = 'eliminado';
        }

        $usuarios[] = $fila;
    }
    $stmt->close();

    responder(200, [
        'status' => 'success',
        'data' => $usuarios
    ]);
}

// ============================================================
// ASIGNAR PLAN MANUAL A PROPIETARIO
// ============================================================
if ($metodo === 'POST' && (string) ($_GET['accion'] ?? '') === 'suscripcion_manual') {
    if (!esAdminGlobal()) {
        responder(403, [
            'status' => 'error',
            'message' => 'Solo el admin global puede asignar planes manualmente.'
        ]);
    }

    $datos = leerDatos();
    $id = (int) ($datos['usuario_id'] ?? 0);
    $planCodigo = trim((string) ($datos['plan_codigo'] ?? 'premium_mensual'));
    $duracionDias = (int) ($datos['duracion_dias'] ?? 30);

    if ($id <= 0) {
        responder(422, [
            'status' => 'error',
            'message' => 'El usuario es obligatorio.'
        ]);
    }

    $stmtUsuario = $conexion->prepare('SELECT id, rol FROM usuarios WHERE id = ? AND eliminado_en IS NULL LIMIT 1');
    $stmtUsuario->bind_param('i', $id);
    $stmtUsuario->execute();
    $usuario = $stmtUsuario->get_result()->fetch_assoc() ?: null;
    $stmtUsuario->close();

    if (!$usuario || ($usuario['rol'] ?? '') !== 'propietario') {
        responder(422, [
            'status' => 'error',
            'message' => 'Solo puedes asignar premium manual a usuarios propietarios activos.'
        ]);
    }

    if (!in_array($planCodigo, ['free', 'premium_mensual', 'premium_anual'], true)) {
        responder(422, [
            'status' => 'error',
            'message' => 'Plan no valido.'
        ]);
    }

    $plan = suscripcionBuscarPlanPorCodigo($conexion, $planCodigo);
    if (!$plan) {
        responder(404, [
            'status' => 'error',
            'message' => 'Plan no encontrado.'
        ]);
    }

    $ahora = date('Y-m-d H:i:s');
    $periodoFin = null;
    $estado = 'activa';
    $canceladaEn = null;

    if ($planCodigo === 'free') {
        $canceladaEn = $ahora;
    } else {
        if ($duracionDias < 1 || $duracionDias > 366) {
            responder(422, [
                'status' => 'error',
                'message' => 'La duracion manual debe estar entre 1 y 366 dias.'
            ]);
        }
        $periodoFin = date('Y-m-d H:i:s', strtotime('+' . $duracionDias . ' days'));
    }

    $ok = guardarSuscripcionUsuario(
        $conexion,
        $id,
        (int) $plan['id'],
        $estado,
        null,
        null,
        $ahora,
        $periodoFin,
        $canceladaEn,
        'manual'
    );

    if (!$ok) {
        responder(500, [
            'status' => 'error',
            'message' => 'No se pudo actualizar la suscripcion manual.'
        ]);
    }

    responder(200, [
        'status' => 'success',
        'message' => $planCodigo === 'free' ? 'Propietario cambiado a Free.' : 'Premium manual asignado correctamente.',
        'data' => [
            'suscripcion' => suscripcionObtenerPorUsuario($conexion, $id)
        ]
    ]);
}

// ============================================================
// EDITAR USUARIO
// ============================================================
if ($metodo === 'PUT') {
    $datos = leerDatos();
    $id = (int) ($datos['id'] ?? 0);

    if ($id <= 0 || !existeUsuario($conexion, $id)) {
        responder(404, [
            'status' => 'error',
            'message' => 'Usuario no encontrado.'
        ]);
    }

    $nombre = trim((string) ($datos['nombre'] ?? ''));
    $username = trim((string) ($datos['username'] ?? ''));
    $email = trim((string) ($datos['email'] ?? ''));
    $telefono = trim((string) ($datos['telefono'] ?? ''));
    $rol = trim((string) ($datos['rol'] ?? ''));
    $estado = trim((string) ($datos['estado'] ?? ''));
    $emailVerificado = !empty($datos['email_verificado']) ? 1 : 0;
    $permisos = is_array($datos['permisos'] ?? null) ? permisosLimpios($datos['permisos']) : permisosLimpios([]);

    if ($nombre !== '' && (strlen($nombre) < 2 || strlen($nombre) > 100)) {
        responder(422, ['status' => 'error', 'message' => 'Nombre no valido.']);
    }

    if ($username !== '' && !preg_match('/^[a-zA-Z0-9_.-]{3,50}$/', $username)) {
        responder(422, ['status' => 'error', 'message' => 'Username no valido.']);
    }

    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        responder(422, ['status' => 'error', 'message' => 'Email no valido.']);
    }

    if ($username !== '' && valorDuplicado($conexion, 'username', $username, $id)) {
        responder(422, ['status' => 'error', 'message' => 'Ese username ya existe.']);
    }

    if ($email !== '' && valorDuplicado($conexion, 'email', $email, $id)) {
        responder(422, ['status' => 'error', 'message' => 'Ese email ya existe.']);
    }

    if (!in_array($rol, ['cliente', 'propietario', 'admin'], true)) {
        responder(422, ['status' => 'error', 'message' => 'Rol no valido.']);
    }

    if (!in_array($estado, ['activo', 'bloqueado', 'eliminado'], true)) {
        responder(422, ['status' => 'error', 'message' => 'Estado no valido.']);
    }

    if ($id === $usuarioSesionId && ($estado === 'bloqueado' || $estado === 'eliminado')) {
        responder(422, [
            'status' => 'error',
            'message' => 'No puedes bloquear ni eliminar tu propio usuario.'
        ]);
    }

    $permisosJson = json_encode($permisos, JSON_UNESCAPED_UNICODE);
    $emailVerificadoEn = $emailVerificado === 1 ? date('Y-m-d H:i:s') : null;
    $eliminadoEn = $estado === 'eliminado' ? date('Y-m-d H:i:s') : null;
    $estadoGuardar = $estado === 'eliminado' ? 'activo' : $estado;

    $stmt = $conexion->prepare(
        'UPDATE usuarios
         SET nombre = ?, username = ?, rol = ?, estado = ?, permisos = ?, email = ?,
             telefono = ?, email_verificado = ?, email_verificado_en = ?, eliminado_en = ?
         WHERE id = ?'
    );

    $stmt->bind_param(
        'sssssssissi',
        $nombre,
        $username,
        $rol,
        $estadoGuardar,
        $permisosJson,
        $email,
        $telefono,
        $emailVerificado,
        $emailVerificadoEn,
        $eliminadoEn,
        $id
    );
    $stmt->execute();
    $stmt->close();

    responder(200, [
        'status' => 'success',
        'message' => 'Usuario actualizado correctamente.'
    ]);
}

// ============================================================
// ELIMINAR USUARIO (SOFT DELETE)
// ============================================================
if ($metodo === 'DELETE') {
    $datos = leerDatos();
    $id = isset($_GET['id']) ? (int) $_GET['id'] : (int) ($datos['id'] ?? 0);

    if ($id <= 0 || !existeUsuario($conexion, $id)) {
        responder(404, [
            'status' => 'error',
            'message' => 'Usuario no encontrado.'
        ]);
    }

    if ($id === $usuarioSesionId) {
        responder(422, [
            'status' => 'error',
            'message' => 'No puedes eliminar tu propio usuario.'
        ]);
    }

    $stmt = $conexion->prepare('UPDATE usuarios SET eliminado_en = NOW() WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();

    responder(200, [
        'status' => 'success',
        'message' => 'Usuario eliminado correctamente.'
    ]);
}

responder(405, [
    'status' => 'error',
    'message' => 'Metodo no permitido.'
]);
