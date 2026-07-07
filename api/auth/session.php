<?php
session_start();

header('Content-Type: application/json; charset=utf-8');

function responder(int $codigo, array $payload): void
{
    http_response_code($codigo);
    echo json_encode($payload);
    exit;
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
        'message' => 'No hay una sesion activa.'
    ]);
}

responder(200, [
    'status' => 'success',
    'message' => 'Sesion activa.',
    'data' => [
        'id' => (int) $_SESSION['user_id'],
        'nombre' => $_SESSION['user_name'] ?? '',
        'username' => $_SESSION['user_username'] ?? '',
        'rol' => $_SESSION['user_role'] ?? 'propietario',
        'estado' => $_SESSION['user_status'] ?? 'activo',
        'permisos' => is_array($_SESSION['user_permissions'] ?? null) ? $_SESSION['user_permissions'] : [],
        'email' => $_SESSION['user_email'] ?? '',
        'avatar_url' => $_SESSION['user_avatar_url'] ?? null
    ]
]);
