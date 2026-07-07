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

    // Si llega JSON, lo convertimos a array.
    if (stripos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw, true);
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

function existeColumnaRol(mysqli $conexion): bool
{
    $resultado = $conexion->query("SHOW COLUMNS FROM usuarios LIKE 'rol'");
    if (!$resultado) {
        return false;
    }

    $existe = $resultado->num_rows > 0;
    $resultado->free();
    return $existe;
}

function existeColumnaEstado(mysqli $conexion): bool
{
    $resultado = $conexion->query("SHOW COLUMNS FROM usuarios LIKE 'estado'");
    if (!$resultado) {
        return false;
    }

    $existe = $resultado->num_rows > 0;
    $resultado->free();
    return $existe;
}

function existeColumnaPermisos(mysqli $conexion): bool
{
    $resultado = $conexion->query("SHOW COLUMNS FROM usuarios LIKE 'permisos'");
    if (!$resultado) {
        return false;
    }

    $existe = $resultado->num_rows > 0;
    $resultado->free();
    return $existe;
}

function existeColumnaAvatar(mysqli $conexion): bool
{
    $resultado = $conexion->query("SHOW COLUMNS FROM usuarios LIKE 'avatar_url'");
    if (!$resultado) {
        return false;
    }

    $existe = $resultado->num_rows > 0;
    $resultado->free();
    return $existe;
}

function existeColumnaEliminado(mysqli $conexion): bool
{
    $resultado = $conexion->query("SHOW COLUMNS FROM usuarios LIKE 'eliminado_en'");
    if (!$resultado) {
        return false;
    }

    $existe = $resultado->num_rows > 0;
    $resultado->free();
    return $existe;
}

function decodificarPermisos(?string $permisosRaw): array
{
    if ($permisosRaw === null || trim($permisosRaw) === '') {
        return [];
    }

    $permisos = json_decode($permisosRaw, true);
    return is_array($permisos) ? $permisos : [];
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(405, [
        'status' => 'error',
        'message' => 'Metodo no permitido.'
    ]);
}

// Recogemos los datos del formulario.
$datos = obtenerDatosEntrada();
$email = trim($datos['email'] ?? '');
$password = $datos['password'] ?? '';

if ($email === '' || $password === '') {
    responder(422, [
        'status' => 'error',
        'message' => 'Email y contrasena son obligatorios.'
    ]);
}

// Comprobamos que el email no sea demasiado largo.
if (longitudTexto($email) > 255) {
    responder(422, [
        'status' => 'error',
        'message' => 'El email no puede superar los 255 caracteres.'
    ]);
}

// Comprobamos que el email tenga formato valido.
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    responder(422, [
        'status' => 'error',
        'message' => 'El email no es valido.'
    ]);
}

// Comprobamos que la contrasena tenga al menos 8 caracteres.
if (strlen($password) < 8) {
    responder(422, [
        'status' => 'error',
        'message' => 'La contrasena debe tener al menos 8 caracteres.'
    ]);
}

// Pasamos el email a minusculas para evitar diferencias por mayusculas.
$email = strtolower($email);

// Buscamos al usuario por su email.
$columnaRolDisponible = existeColumnaRol($conexion);
$columnaEstadoDisponible = existeColumnaEstado($conexion);
$columnaPermisosDisponible = existeColumnaPermisos($conexion);
$columnaAvatarDisponible = existeColumnaAvatar($conexion);
$columnaEliminadoDisponible = existeColumnaEliminado($conexion);

if (!$columnaRolDisponible || !$columnaEstadoDisponible || !$columnaPermisosDisponible) {
    responder(500, [
        'status' => 'error',
        'message' => 'La tabla usuarios no esta actualizada. Reimporta sql/base_datos.sql con rol, estado y permisos.'
    ]);
}

$columnasLogin = 'id, nombre, username, rol, estado, permisos, contrasena';
if ($columnaAvatarDisponible) {
    $columnasLogin .= ', avatar_url';
}
if ($columnaEliminadoDisponible) {
    $columnasLogin .= ', eliminado_en';
}
$sqlLogin = 'SELECT ' . $columnasLogin . ' FROM usuarios WHERE email = ? LIMIT 1';

$stmt = $conexion->prepare($sqlLogin);
$stmt or responder(500, [
    'status' => 'error',
    'message' => 'No se pudo preparar la consulta de login.'
]);
$stmt->bind_param('s', $email);
$stmt->execute();

$avatarDb = null;
$eliminadoEnDb = null;
if ($columnaAvatarDisponible && $columnaEliminadoDisponible) {
    $stmt->bind_result($idDb, $nombreDb, $usernameDb, $rolDb, $estadoDb, $permisosDb, $contrasenaDb, $avatarDb, $eliminadoEnDb);
} elseif ($columnaAvatarDisponible) {
    $stmt->bind_result($idDb, $nombreDb, $usernameDb, $rolDb, $estadoDb, $permisosDb, $contrasenaDb, $avatarDb);
} elseif ($columnaEliminadoDisponible) {
    $stmt->bind_result($idDb, $nombreDb, $usernameDb, $rolDb, $estadoDb, $permisosDb, $contrasenaDb, $eliminadoEnDb);
} else {
    $stmt->bind_result($idDb, $nombreDb, $usernameDb, $rolDb, $estadoDb, $permisosDb, $contrasenaDb);
}
$usuario = null;
if ($stmt->fetch()) {
    $usuario = [
        'id' => $idDb,
        'nombre' => $nombreDb,
        'username' => $usernameDb,
        'rol' => $rolDb,
        'estado' => $estadoDb,
        'permisos' => $permisosDb,
        'contrasena' => $contrasenaDb,
        'avatar_url' => $columnaAvatarDisponible ? $avatarDb : null,
        'eliminado_en' => $columnaEliminadoDisponible ? $eliminadoEnDb : null
    ];
}
$stmt->close();

// Si no existe un usuario con ese email, devolvemos error.
if (!is_array($usuario)) {
    responder(401, [
        'status' => 'error',
        'message' => 'Credenciales invalidas.'
    ]);
}

$hashGuardado = (string) ($usuario['contrasena'] ?? '');
if ($hashGuardado === '') {
    responder(500, [
        'status' => 'error',
        'message' => 'La cuenta no tiene contrasena valida.'
    ]);
}

$id = (int) ($usuario['id'] ?? 0);
$nombre = (string) ($usuario['nombre'] ?? '');
$username = (string) ($usuario['username'] ?? '');
$rol = (string) ($usuario['rol'] ?? 'propietario');
$estado = (string) ($usuario['estado'] ?? 'activo');
$permisos = decodificarPermisos($usuario['permisos'] ?? null);
$avatarUrl = (string) ($usuario['avatar_url'] ?? '');

// Verificamos contraseña.
if (!password_verify($password, $hashGuardado)) {
    responder(401, [
        'status' => 'error',
        'message' => 'Credenciales invalidas.'
    ]);
}

if ($estado === 'bloqueado') {
    responder(403, [
        'status' => 'error',
        'message' => 'Tu usuario esta bloqueado. Contacta con administracion.'
    ]);
}

if (!empty($usuario['eliminado_en'])) {
    responder(403, [
        'status' => 'error',
        'message' => 'Tu usuario esta eliminado. Contacta con administracion.'
    ]);
}

// Si todo esta bien, guardamos los datos del usuario en la sesion.
session_regenerate_id(true);
$_SESSION['user_id'] = $id;
$_SESSION['user_name'] = $nombre;
$_SESSION['user_username'] = $username;
$_SESSION['user_email'] = $email;
$_SESSION['user_role'] = $rol;
$_SESSION['user_status'] = $estado;
$_SESSION['user_permissions'] = $permisos;
$_SESSION['user_avatar_url'] = $avatarUrl;

$sessionId = session_id();
session_write_close();

header_remove('Set-Cookie');
$cookieParams = session_get_cookie_params();
setcookie(
    session_name(),
    $sessionId,
    [
        'expires' => 0,
        'path' => $cookieParams['path'] ?: '/',
        'domain' => $cookieParams['domain'] ?: '',
        'secure' => (bool) $cookieParams['secure'],
        'httponly' => (bool) $cookieParams['httponly'],
        'samesite' => $cookieParams['samesite'] ?? 'Lax'
    ]
);

responder(200, [
    'status' => 'success',
    // Mensaje final si el login sale bien.
    'message' => 'Login correcto.',
    'data' => [
        'id' => $id,
        'nombre' => $nombre,
        'username' => $username,
        'rol' => $rol,
        'estado' => $estado,
        'permisos' => $permisos,
        'email' => $email,
        'avatar_url' => $avatarUrl,
        'session_id' => $sessionId
    ]
]);
