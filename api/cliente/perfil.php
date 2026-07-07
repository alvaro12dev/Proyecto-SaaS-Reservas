<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/base_datos.php';
require_once dirname(__DIR__, 2) . '/config/rutas.php';

header('Content-Type: application/json; charset=utf-8');

function responder(int $codigo, array $payload): void
{
    http_response_code($codigo);
    echo json_encode($payload);
    exit;
}

function existeColumnaUsuarios(mysqli $conexion, string $columna): bool
{
    $permitidas = ['avatar_url', 'username', 'nombre', 'email', 'telefono'];
    if (!in_array($columna, $permitidas, true)) {
        return false;
    }
    $resultado = $conexion->query("SHOW COLUMNS FROM usuarios LIKE '{$columna}'");
    if (!$resultado) {
        return false;
    }
    $existe = $resultado->num_rows > 0;
    $resultado->free();
    return $existe;
}

function guardarAvatar(array $archivo): ?string
{
    if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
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

    $maxBytes = 4 * 1024 * 1024;
    if ((int) ($archivo['size'] ?? 0) > $maxBytes) {
        responder(422, [
            'status' => 'error',
            'message' => 'La imagen supera 4MB.'
        ]);
    }

    $directorioPublico = dirname(__DIR__, 2) . '/public/uploads/avatars';
    if (!is_dir($directorioPublico) && !mkdir($directorioPublico, 0755, true) && !is_dir($directorioPublico)) {
        responder(500, [
            'status' => 'error',
            'message' => 'No se pudo preparar el directorio de avatares.'
        ]);
    }

    $nombre = 'avatar_' . bin2hex(random_bytes(10)) . '.' . $permitidos[$mime];
    $rutaFinal = $directorioPublico . '/' . $nombre;
    if (!move_uploaded_file($tmp, $rutaFinal)) {
        responder(500, [
            'status' => 'error',
            'message' => 'No se pudo guardar el avatar.'
        ]);
    }

    return obtenerUrlPublica('uploads/avatars/' . $nombre);
}

if (!isset($_SESSION['user_id'])) {
    responder(401, [
        'status' => 'error',
        'message' => 'Debes iniciar sesion.'
    ]);
}

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$usuarioId = (int) $_SESSION['user_id'];
$tieneAvatar = existeColumnaUsuarios($conexion, 'avatar_url');
$tieneTelefono = existeColumnaUsuarios($conexion, 'telefono');

if ($metodo === 'GET') {
    if ($tieneAvatar && $tieneTelefono) {
        $sql = 'SELECT id, nombre, username, email, telefono, avatar_url FROM usuarios WHERE id = ? LIMIT 1';
    } elseif ($tieneAvatar) {
        $sql = 'SELECT id, nombre, username, email, avatar_url FROM usuarios WHERE id = ? LIMIT 1';
    } elseif ($tieneTelefono) {
        $sql = 'SELECT id, nombre, username, email, telefono FROM usuarios WHERE id = ? LIMIT 1';
    } else {
        $sql = 'SELECT id, nombre, username, email FROM usuarios WHERE id = ? LIMIT 1';
    }
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param('i', $usuarioId);
    $stmt->execute();
    $resultado = $stmt->get_result();
    $fila = $resultado->fetch_assoc();
    $stmt->close();

    if (!$fila) {
        responder(404, [
            'status' => 'error',
            'message' => 'Usuario no encontrado.'
        ]);
    }

    $fila['id'] = (int) $fila['id'];
    if (!$tieneAvatar) {
        $fila['avatar_url'] = null;
    }
    if (!$tieneTelefono) {
        $fila['telefono'] = null;
    }

    responder(200, [
        'status' => 'success',
        'message' => 'Perfil cargado.',
        'data' => $fila
    ]);
}

if ($metodo === 'POST') {
    $nombre = trim((string) ($_POST['nombre'] ?? ''));
    $username = trim((string) ($_POST['username'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $telefono = trim((string) ($_POST['telefono'] ?? ''));

    if ($nombre === '' || $username === '' || $email === '') {
        responder(422, [
            'status' => 'error',
            'message' => 'Nombre, username y email son obligatorios.'
        ]);
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        responder(422, [
            'status' => 'error',
            'message' => 'Email no valido.'
        ]);
    }

    if (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
        responder(422, [
            'status' => 'error',
            'message' => 'El username solo admite letras, numeros y guion bajo.'
        ]);
    }

    if ($telefono !== '' && !preg_match('/^[0-9+\-\s()]{7,25}$/', $telefono)) {
        responder(422, [
            'status' => 'error',
            'message' => 'Telefono no valido.'
        ]);
    }

    $stmtUsername = $conexion->prepare('SELECT id FROM usuarios WHERE username = ? AND id <> ? LIMIT 1');
    $stmtUsername->bind_param('si', $username, $usuarioId);
    $stmtUsername->execute();
    $stmtUsername->store_result();
    if ($stmtUsername->num_rows > 0) {
        $stmtUsername->close();
        responder(422, [
            'status' => 'error',
            'message' => 'Ese username ya esta en uso.'
        ]);
    }
    $stmtUsername->close();

    $stmtEmail = $conexion->prepare('SELECT id FROM usuarios WHERE email = ? AND id <> ? LIMIT 1');
    $stmtEmail->bind_param('si', $email, $usuarioId);
    $stmtEmail->execute();
    $stmtEmail->store_result();
    if ($stmtEmail->num_rows > 0) {
        $stmtEmail->close();
        responder(422, [
            'status' => 'error',
            'message' => 'Ese email ya esta en uso.'
        ]);
    }
    $stmtEmail->close();

    $avatarUrl = null;
    if (!$tieneAvatar && isset($_FILES['avatar']) && (int) ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        responder(422, [
            'status' => 'error',
            'message' => 'Falta la columna avatar_url en usuarios para guardar la foto.'
        ]);
    }
    if ($tieneAvatar && isset($_FILES['avatar'])) {
        $avatarUrl = guardarAvatar($_FILES['avatar']);
    }

    if (!$tieneTelefono && $telefono !== '') {
        responder(422, [
            'status' => 'error',
            'message' => 'Falta la columna telefono en usuarios para guardar el telefono.'
        ]);
    }

    if ($tieneAvatar && $avatarUrl !== null && $tieneTelefono) {
        $stmt = $conexion->prepare('UPDATE usuarios SET nombre = ?, username = ?, email = ?, telefono = ?, avatar_url = ? WHERE id = ?');
        $stmt->bind_param('sssssi', $nombre, $username, $email, $telefono, $avatarUrl, $usuarioId);
    } elseif ($tieneAvatar && $avatarUrl !== null) {
        $stmt = $conexion->prepare('UPDATE usuarios SET nombre = ?, username = ?, email = ?, avatar_url = ? WHERE id = ?');
        $stmt->bind_param('ssssi', $nombre, $username, $email, $avatarUrl, $usuarioId);
    } elseif ($tieneTelefono) {
        $stmt = $conexion->prepare('UPDATE usuarios SET nombre = ?, username = ?, email = ?, telefono = ? WHERE id = ?');
        $stmt->bind_param('ssssi', $nombre, $username, $email, $telefono, $usuarioId);
    } else {
        $stmt = $conexion->prepare('UPDATE usuarios SET nombre = ?, username = ?, email = ? WHERE id = ?');
        $stmt->bind_param('sssi', $nombre, $username, $email, $usuarioId);
    }
    $stmt->execute();
    $stmt->close();

    $_SESSION['user_name'] = $nombre;
    $_SESSION['user_username'] = $username;
    $_SESSION['user_email'] = $email;
    if ($tieneTelefono) {
        $_SESSION['user_phone'] = $telefono;
    }
    if ($tieneAvatar && $avatarUrl !== null) {
        $_SESSION['user_avatar_url'] = $avatarUrl;
    }

    responder(200, [
        'status' => 'success',
        'message' => 'Perfil actualizado correctamente.',
        'data' => [
            'nombre' => $nombre,
            'username' => $username,
            'email' => $email,
            'telefono' => $telefono,
            'avatar_url' => $avatarUrl
        ]
    ]);
}

responder(405, [
    'status' => 'error',
    'message' => 'Metodo no permitido.'
]);
