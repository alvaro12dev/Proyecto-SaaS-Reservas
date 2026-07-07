<?php
require_once __DIR__ . '/env.php';

cargarVariablesEntorno(dirname(__DIR__));

// Datos de conexion a la base de datos.
$servidor = getenv('DB_HOST') ?: 'localhost';
$usuario = getenv('DB_USER') ?: 'root';
$contrasena = getenv('DB_PASSWORD') ?: '';
$nombreBaseDeDatos = getenv('DB_NAME') ?: 'citas_db';

// Creamos la conexion con MySQL.
$conexion = new mysqli($servidor, $usuario, $contrasena, $nombreBaseDeDatos);

// Si hay un error al conectar, detenemos la ejecucion.
if ($conexion->connect_error) {
    http_response_code(500);
    die('Error al conectar con la base de datos.');
}

// Usamos utf8mb4 para aceptar tildes, simbolos y emojis.
$conexion->set_charset('utf8mb4');
