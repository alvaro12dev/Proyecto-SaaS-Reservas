<?php
require_once dirname(__DIR__, 2) . '/config/base_datos.php';

header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');
error_reporting(E_ALL);

register_shutdown_function(function () {
    $error = error_get_last();
    if ($error === null) {
        return;
    }

    $tiposFatales = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR];
    if (!in_array($error['type'], $tiposFatales, true)) {
        return;
    }

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
    }

    echo json_encode([
        'status' => 'error',
        'message' => 'Error interno en registro.',
        'error' => $error['message']
    ]);
});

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

function existeColumnaUsername(mysqli $conexion): bool
{
    $resultado = $conexion->query("SHOW COLUMNS FROM usuarios LIKE 'username'");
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

function generarPermisosIniciales(string $rol): array
{
    if ($rol === 'admin') {
        return [
            'acceso_panel' => true,
            'gestionar_negocios' => true,
            'gestionar_usuarios' => true,
            'bloquear_usuarios' => true,
            'eliminar_usuarios' => true,
            'editar_roles' => true
        ];
    }

    if ($rol === 'propietario') {
        return [
            'acceso_panel' => true,
            'gestionar_negocios' => true,
            'gestionar_usuarios' => false,
            'bloquear_usuarios' => false,
            'eliminar_usuarios' => false,
            'editar_roles' => false
        ];
    }

    return [
        'acceso_panel' => false,
        'gestionar_negocios' => false,
        'gestionar_usuarios' => false,
        'bloquear_usuarios' => false,
        'eliminar_usuarios' => false,
        'editar_roles' => false
    ];
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(405, [
        'status' => 'error',
        'message' => 'Metodo no permitido.'
    ]);
}

// Recogemos los datos del formulario.
$datos = obtenerDatosEntrada();
$nombre = trim($datos['nombre'] ?? '');
$username = trim($datos['username'] ?? '');
$rol = trim($datos['rol'] ?? 'cliente');
$email = trim($datos['email'] ?? '');
$password = $datos['password'] ?? '';

if (!existeColumnaUsername($conexion)) {
    responder(500, [
        'status' => 'error',
        'message' => 'Falta la columna username en usuarios.',
        'error' => "Ejecuta: ALTER TABLE usuarios ADD COLUMN username VARCHAR(50) NOT NULL UNIQUE AFTER nombre;"
    ]);
}

// Comprobamos que no falte ningun dato.
if ($nombre === '' || $username === '' || $email === '' || $password === '') {
    responder(422, [
        'status' => 'error',
        'message' => 'Nombre, username, email y contrasena son obligatorios.'
    ]);
}

// Comprobamos que el nombre tenga un tamaño correcto.
if (longitudTexto($nombre) < 2 || longitudTexto($nombre) > 100) {
    responder(422, [
        'status' => 'error',
        'message' => 'El nombre debe tener entre 2 y 100 caracteres.'
    ]);
}

// El username debe ser unico.
if (longitudTexto($username) < 5 || longitudTexto($username) > 50) {
    responder(422, [
        'status' => 'error',
        'message' => 'El nombre de usuario debe tener entre 5 y 50 caracteres.'
    ]);
}

if (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
    responder(422, [
        'status' => 'error',
        'message' => 'El nombre de usuario solo puede contener letras, numeros y guion bajo.'
    ]);
}

$rolesValidos = ['propietario', 'cliente'];
if (!in_array($rol, $rolesValidos, true)) {
    responder(422, [
        'status' => 'error',
        'message' => 'El rol de usuario no es valido para registro publico.'
    ]);
}

// Comprobamos que el email tenga un formato valido.
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    responder(422, [
        'status' => 'error',
        'message' => 'El email no es valido.'
    ]);
}

// Comprobamos que la contraseña tenga al menos 8 caracteres.
if (strlen($password) < 8) {
    responder(422, [
        'status' => 'error',
        'message' => 'La contraseña debe tener al menos 8 caracteres.'
    ]);
}

// Pasamos el email a minusculas para evitar diferencias por mayusculas.
$email = strtolower($email);
$username = strtolower($username);

// Comprobamos que no exista ya otra cuenta con el mismo email.
$checkEmailStmt = $conexion->prepare('SELECT id FROM usuarios WHERE email = ? LIMIT 1');
if (!$checkEmailStmt) {
    responder(500, [
        'status' => 'error',
        'message' => 'No se pudo preparar la validacion de email.'
    ]);
}

$checkEmailStmt->bind_param('s', $email);
$checkEmailStmt->execute();
$checkEmailStmt->store_result();
$emailExiste = $checkEmailStmt->num_rows > 0;
$checkEmailStmt->close();

if ($emailExiste) {
    responder(409, [
        'status' => 'error',
        'message' => 'Ya existe una cuenta con ese email.'
    ]);
}

// Comprobamos que no exista ya otra cuenta con el mismo username.
$checkUsernameStmt = $conexion->prepare('SELECT id FROM usuarios WHERE username = ? LIMIT 1');
if (!$checkUsernameStmt) {
    responder(500, [
        'status' => 'error',
        'message' => 'No se pudo preparar la validacion de username.'
    ]);
}

$checkUsernameStmt->bind_param('s', $username);
$checkUsernameStmt->execute();
$checkUsernameStmt->store_result();
$usernameExiste = $checkUsernameStmt->num_rows > 0;
$checkUsernameStmt->close();

if ($usernameExiste) {
    responder(409, [
        'status' => 'error',
        'message' => 'Ese nombre de usuario ya esta en uso.'
    ]);
}

// Guardamos la contraseña cifrada, no en texto plano.
$passwordHash = password_hash($password, PASSWORD_DEFAULT);

$columnaRolDisponible = existeColumnaRol($conexion);
$columnaEstadoDisponible = existeColumnaEstado($conexion);
$columnaPermisosDisponible = existeColumnaPermisos($conexion);
$permisosIniciales = generarPermisosIniciales($rol);
$permisosInicialesJson = json_encode($permisosIniciales, JSON_UNESCAPED_UNICODE);

if (!$columnaRolDisponible || !$columnaEstadoDisponible || !$columnaPermisosDisponible) {
    responder(500, [
        'status' => 'error',
        'message' => 'La tabla usuarios no esta actualizada. Reimporta sql/base_datos.sql con rol, estado y permisos.'
    ]);
}

$stmt = $conexion->prepare(
    'INSERT INTO usuarios (nombre, username, rol, estado, permisos, email, contrasena) VALUES (?, ?, ?, "activo", ?, ?, ?)'
);
if (!$stmt) {
    responder(500, [
        'status' => 'error',
        'message' => 'No se pudo preparar el registro.'
    ]);
}
$stmt->bind_param('ssssss', $nombre, $username, $rol, $permisosInicialesJson, $email, $passwordHash);

if (!$stmt->execute()) {
    responder(500, [
        'status' => 'error',
        'message' => 'No se pudo registrar el usuario.'
    ]);
}

$usuarioId = $stmt->insert_id;
$stmt->close();

responder(201, [
    'status' => 'success',
    // Mensaje final si el registro sale bien.
    'message' => 'Usuario registrado correctamente.',
    'data' => [
        'id' => $usuarioId,
        'nombre' => $nombre,
        'username' => $username,
        'rol' => $rol,
        'estado' => 'activo',
        'permisos' => $columnaPermisosDisponible ? $permisosIniciales : [],
        'email' => $email
    ]
]);

