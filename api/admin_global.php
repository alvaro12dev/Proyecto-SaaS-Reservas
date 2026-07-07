<?php
session_start();
require_once __DIR__ . '/../config/base_datos.php';

header('Content-Type: application/json; charset=utf-8');

// API sencilla para el dashboard global del admin.
// Devuelve contadores generales y una lista de pagos recientes.

function responder(int $codigo, array $payload): void
{
    http_response_code($codigo);
    echo json_encode($payload);
    exit;
}

function existeColumnaAdminGlobal(string $tabla, string $columna, mysqli $conexion): bool
{
    $tabla = preg_replace('/[^a-z_]/i', '', $tabla);
    $columna = preg_replace('/[^a-z_]/i', '', $columna);
    $resultado = $conexion->query("SHOW COLUMNS FROM {$tabla} LIKE '{$columna}'");
    if (!$resultado) {
        return false;
    }
    $existe = $resultado->num_rows > 0;
    $resultado->free();
    return $existe;
}

function contar(mysqli $conexion, string $sql, string $tipos = '', array $parametros = []): int
{
    $stmt = $conexion->prepare($sql);
    if ($tipos !== '') {
        $stmt->bind_param($tipos, ...$parametros);
    }
    $stmt->execute();
    $fila = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int) ($fila['total'] ?? 0);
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

if (($_SESSION['user_role'] ?? '') !== 'admin') {
    responder(403, [
        'status' => 'error',
        'message' => 'Solo un admin global puede ver este panel.'
    ]);
}

$tieneEliminado = existeColumnaAdminGlobal('usuarios', 'eliminado_en', $conexion);
$filtroNoEliminados = $tieneEliminado ? ' AND eliminado_en IS NULL' : '';
$inicioMes = date('Y-m-01 00:00:00');
$finMes = date('Y-m-t 23:59:59');
$hoy = date('Y-m-d');

$metricas = [
    'usuarios_totales' => contar($conexion, 'SELECT COUNT(*) AS total FROM usuarios'),
    'clientes_registrados' => contar($conexion, 'SELECT COUNT(*) AS total FROM usuarios WHERE rol = "cliente"' . $filtroNoEliminados),
    'propietarios_registrados' => contar($conexion, 'SELECT COUNT(*) AS total FROM usuarios WHERE rol = "propietario"' . $filtroNoEliminados),
    'negocios_activos' => contar($conexion, 'SELECT COUNT(*) AS total FROM negocios'),
    'citas_totales' => contar($conexion, 'SELECT COUNT(*) AS total FROM citas'),
    'citas_hoy' => contar($conexion, 'SELECT COUNT(*) AS total FROM citas WHERE fecha = ?', 's', [$hoy]),
    'ingresos_mes' => 0.0,
    'suscripciones_activas' => 0,
    'usuarios_bloqueados' => contar($conexion, 'SELECT COUNT(*) AS total FROM usuarios WHERE estado = "bloqueado"' . $filtroNoEliminados),
    'usuarios_eliminados' => $tieneEliminado ? contar($conexion, 'SELECT COUNT(*) AS total FROM usuarios WHERE eliminado_en IS NOT NULL') : 0
];

$metricas['suscripciones_activas'] = contar(
    $conexion,
    'SELECT COUNT(*) AS total FROM suscripciones WHERE estado IN ("activa", "prueba", "incompleta")'
);

$stmtIngresos = $conexion->prepare(
    'SELECT COALESCE(SUM(monto), 0) AS total
     FROM pagos
     WHERE estado = "pagado"
       AND COALESCE(pagado_en, creado_en) BETWEEN ? AND ?'
);
$stmtIngresos->bind_param('ss', $inicioMes, $finMes);
$stmtIngresos->execute();
$metricas['ingresos_mes'] = (float) ($stmtIngresos->get_result()->fetch_assoc()['total'] ?? 0);
$stmtIngresos->close();

$stmtPagos = $conexion->prepare(
    'SELECT p.id, p.usuario_id, p.plan_id, p.estado, p.monto, p.moneda, p.pagado_en, p.creado_en,
            u.nombre AS usuario_nombre, u.email AS usuario_email, pl.nombre AS plan_nombre
     FROM pagos p
     INNER JOIN usuarios u ON u.id = p.usuario_id
     INNER JOIN planes pl ON pl.id = p.plan_id
     ORDER BY COALESCE(p.pagado_en, p.creado_en) DESC, p.id DESC
     LIMIT 8'
);
$stmtPagos->execute();
$pagos = $stmtPagos->get_result()->fetch_all(MYSQLI_ASSOC);
$stmtPagos->close();

for ($i = 0; $i < count($pagos); $i++) {
    $pagos[$i]['id'] = (int) $pagos[$i]['id'];
    $pagos[$i]['usuario_id'] = (int) $pagos[$i]['usuario_id'];
    $pagos[$i]['plan_id'] = (int) $pagos[$i]['plan_id'];
    $pagos[$i]['monto'] = (float) $pagos[$i]['monto'];
}

responder(200, [
    'status' => 'success',
    'message' => 'Metricas globales obtenidas correctamente.',
    'data' => [
        'metricas' => $metricas,
        'pagos_recientes' => $pagos
    ]
]);
