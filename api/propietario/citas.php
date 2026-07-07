<?php
session_start();
require_once dirname(__DIR__, 2) . '/config/base_datos.php';
require_once dirname(__DIR__, 2) . '/models/mailer.php';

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

    if (stripos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    if ($_SERVER['REQUEST_METHOD'] === 'PUT' || $_SERVER['REQUEST_METHOD'] === 'DELETE') {
        parse_str(file_get_contents('php://input'), $data);
        return is_array($data) ? $data : [];
    }

    return $_POST;
}

function normalizarFecha(string $fecha): ?string
{
    $fecha = trim($fecha);
    $objeto = DateTime::createFromFormat('Y-m-d', $fecha);
    $errores = DateTime::getLastErrors();
    if ($errores === false) {
        $errores = ['warning_count' => 0, 'error_count' => 0];
    }

    if ($objeto !== false && $errores['warning_count'] === 0 && $errores['error_count'] === 0) {
        return $objeto->format('Y-m-d');
    }

    return null;
}

function normalizarHora(string $hora): ?string
{
    $hora = trim($hora);

    if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $hora)) {
        return null;
    }

    $formatos = ['H:i:s', 'H:i'];

    foreach ($formatos as $formato) {
        $objeto = DateTime::createFromFormat($formato, $hora);
        $errores = DateTime::getLastErrors();
        if ($errores === false) {
            $errores = ['warning_count' => 0, 'error_count' => 0];
        }

        if ($objeto !== false && $errores['warning_count'] === 0 && $errores['error_count'] === 0) {
            return $objeto->format('H:i:s');
        }
    }

    return null;
}

function sumarMinutosAHora(string $hora, int $minutos): string
{
    $timestamp = strtotime($hora) + ($minutos * 60);
    return date('H:i:s', $timestamp);
}

function obtenerServicioDelUsuario(mysqli $conexion, int $servicioId, int $usuarioId, bool $esAdminGlobal): ?array
{
    $stmt = $conexion->prepare(
        $esAdminGlobal
            ? 'SELECT s.id, s.negocio_id, s.nombre, s.duracion
               FROM servicios s
               WHERE s.id = ?
               LIMIT 1'
            : 'SELECT s.id, s.negocio_id, s.nombre, s.duracion
               FROM servicios s
               INNER JOIN negocios n ON n.id = s.negocio_id
               WHERE s.id = ? AND n.usuario_id = ?
               LIMIT 1'
    );
    if ($esAdminGlobal) {
        $stmt->bind_param('i', $servicioId);
    } else {
        $stmt->bind_param('ii', $servicioId, $usuarioId);
    }
    $stmt->execute();
    $resultado = $stmt->get_result();
    $servicio = $resultado->fetch_assoc();
    $stmt->close();

    return $servicio ?: null;
}

function estaDentroDeDisponibilidad(
    mysqli $conexion,
    int $negocioId,
    string $fecha,
    string $horaInicio,
    string $horaFin
): bool {
    $diaSemana = (int) date('N', strtotime($fecha)) - 1;

    $stmt = $conexion->prepare(
        'SELECT id
         FROM disponibilidad
         WHERE negocio_id = ?
         AND dia_semana = ?
         AND hora_inicio <= ?
         AND hora_fin >= ?
         LIMIT 1'
    );
    $stmt->bind_param('iiss', $negocioId, $diaSemana, $horaInicio, $horaFin);
    $stmt->execute();
    $stmt->store_result();
    $existe = $stmt->num_rows === 1;
    $stmt->close();

    return $existe;
}

function haySolapamientoCita(
    mysqli $conexion,
    int $negocioId,
    string $fecha,
    string $horaInicio,
    string $horaFin,
    int $idExcluir = 0
): bool {
    if ($idExcluir > 0) {
        $stmt = $conexion->prepare(
            'SELECT c.id
             FROM citas c
             WHERE c.negocio_id = ?
             AND c.fecha = ?
             AND c.estado <> "cancelada"
             AND ? < c.hora_fin
             AND ? > c.hora_inicio
             AND c.id <> ?
             LIMIT 1'
        );
        $stmt->bind_param('isssi', $negocioId, $fecha, $horaInicio, $horaFin, $idExcluir);
    } else {
        $stmt = $conexion->prepare(
            'SELECT c.id
             FROM citas c
             WHERE c.negocio_id = ?
             AND c.fecha = ?
             AND c.estado <> "cancelada"
             AND ? < c.hora_fin
             AND ? > c.hora_inicio
             LIMIT 1'
        );
        $stmt->bind_param('isss', $negocioId, $fecha, $horaInicio, $horaFin);
    }

    $stmt->execute();
    $resultado = $stmt->get_result();
    $haySolapamiento = $resultado->fetch_assoc() !== null;
    $stmt->close();

    return $haySolapamiento;
}

if (!isset($_SESSION['user_id'])) {
    responder(401, [
        'status' => 'error',
        'message' => 'Debes iniciar sesion.'
    ]);
}

$usuarioId = (int) $_SESSION['user_id'];
$rolSesion = (string) ($_SESSION['user_role'] ?? '');
$esAdminGlobal = $rolSesion === 'admin';
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$datos = obtenerDatosEntrada();

if ($metodo === 'GET') {
    $accion = trim((string) ($_GET['accion'] ?? ''));
    $citaId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    $servicioId = isset($_GET['servicio_id']) ? (int) $_GET['servicio_id'] : 0;
    $negocioId = isset($_GET['negocio_id']) ? (int) $_GET['negocio_id'] : 0;
    $fecha = isset($_GET['fecha']) ? normalizarFecha((string) $_GET['fecha']) : null;
    $estado = trim((string) ($_GET['estado'] ?? ''));

    if (isset($_GET['negocio_id']) && $negocioId <= 0) {
        responder(422, [
            'status' => 'error',
            'message' => 'El negocio_id debe ser un entero positivo.'
        ]);
    }

    if ($accion !== '' && $accion !== 'estadisticas') {
        responder(422, [
            'status' => 'error',
            'message' => 'La accion indicada no es valida.'
        ]);
    }

    // Endpoint sencillo para dashboard: devuelve resumen de citas por dia/semana/mes.
    if ($accion === 'estadisticas') {
        // Rangos de fecha del periodo actual.
        $hoy = date('Y-m-d');
        $inicioSemana = date('Y-m-d', strtotime('monday this week'));
        $finSemana = date('Y-m-d', strtotime('sunday this week'));
        $inicioMes = date('Y-m-01');
        $finMes = date('Y-m-t');

        $filtroNegocio = '';
        $filtroPropietario = $esAdminGlobal ? '' : ' n.usuario_id = ?';
        $tiposNegocio = $esAdminGlobal ? '' : 'i';
        $parametrosNegocio = $esAdminGlobal ? [] : [$usuarioId];

        if ($negocioId > 0) {
            // Filtro opcional por negocio seleccionado en el dashboard.
            $filtroNegocio = ' AND c.negocio_id = ?';
            $tiposNegocio .= 'i';
            $parametrosNegocio[] = $negocioId;
        }

        // Total historico (puede servir para ampliar graficas en el futuro).
        $sqlTotal = 'SELECT COUNT(*) AS total
                     FROM citas c
                     INNER JOIN negocios n ON n.id = c.negocio_id
                     WHERE ' . ($filtroPropietario === '' ? '1=1' : $filtroPropietario) . $filtroNegocio;
        $stmtTotal = $conexion->prepare($sqlTotal);
        if ($tiposNegocio !== '') {
            $stmtTotal->bind_param($tiposNegocio, ...$parametrosNegocio);
        }
        $stmtTotal->execute();
        $total = (int) ($stmtTotal->get_result()->fetch_assoc()['total'] ?? 0);
        $stmtTotal->close();

        // Total de citas del dia actual.
        $sqlDia = 'SELECT COUNT(*) AS total
                   FROM citas c
                   INNER JOIN negocios n ON n.id = c.negocio_id
                   WHERE ' . ($filtroPropietario === '' ? '1=1' : $filtroPropietario) . '
                   AND c.fecha = ?' . $filtroNegocio;
        $tiposDia = ($esAdminGlobal ? '' : 'i') . 's' . ($negocioId > 0 ? 'i' : '');
        $parametrosDia = array_merge($esAdminGlobal ? [] : [$usuarioId], [$hoy], $negocioId > 0 ? [$negocioId] : []);
        $stmtDia = $conexion->prepare($sqlDia);
        if ($tiposDia !== '') {
            $stmtDia->bind_param($tiposDia, ...$parametrosDia);
        }
        $stmtDia->execute();
        $porDia = (int) ($stmtDia->get_result()->fetch_assoc()['total'] ?? 0);
        $stmtDia->close();

        // Total de citas entre lunes y domingo de la semana actual.
        $sqlSemana = 'SELECT COUNT(*) AS total
                      FROM citas c
                      INNER JOIN negocios n ON n.id = c.negocio_id
                      WHERE ' . ($filtroPropietario === '' ? '1=1' : $filtroPropietario) . '
                      AND c.fecha BETWEEN ? AND ?' . $filtroNegocio;
        $tiposSemana = ($esAdminGlobal ? '' : 'i') . 'ss' . ($negocioId > 0 ? 'i' : '');
        $parametrosSemana = array_merge($esAdminGlobal ? [] : [$usuarioId], [$inicioSemana, $finSemana], $negocioId > 0 ? [$negocioId] : []);
        $stmtSemana = $conexion->prepare($sqlSemana);
        if ($tiposSemana !== '') {
            $stmtSemana->bind_param($tiposSemana, ...$parametrosSemana);
        }
        $stmtSemana->execute();
        $porSemana = (int) ($stmtSemana->get_result()->fetch_assoc()['total'] ?? 0);
        $stmtSemana->close();

        // Total de citas del mes actual.
        $sqlMes = 'SELECT COUNT(*) AS total
                   FROM citas c
                   INNER JOIN negocios n ON n.id = c.negocio_id
                   WHERE ' . ($filtroPropietario === '' ? '1=1' : $filtroPropietario) . '
                   AND c.fecha BETWEEN ? AND ?' . $filtroNegocio;
        $tiposMes = ($esAdminGlobal ? '' : 'i') . 'ss' . ($negocioId > 0 ? 'i' : '');
        $parametrosMes = array_merge($esAdminGlobal ? [] : [$usuarioId], [$inicioMes, $finMes], $negocioId > 0 ? [$negocioId] : []);
        $stmtMes = $conexion->prepare($sqlMes);
        if ($tiposMes !== '') {
            $stmtMes->bind_param($tiposMes, ...$parametrosMes);
        }
        $stmtMes->execute();
        $porMes = (int) ($stmtMes->get_result()->fetch_assoc()['total'] ?? 0);
        $stmtMes->close();

        // Usuarios activos: clientes unicos con al menos una cita en el mes actual.
        $sqlUsuariosActivos = 'SELECT COUNT(DISTINCT c.cliente_email) AS total
                               FROM citas c
                               INNER JOIN negocios n ON n.id = c.negocio_id
                               WHERE ' . ($filtroPropietario === '' ? '1=1' : $filtroPropietario) . '
                               AND c.fecha BETWEEN ? AND ?
                               AND c.estado <> "cancelada"' . $filtroNegocio;
        $tiposUsuariosActivos = ($esAdminGlobal ? '' : 'i') . 'ss' . ($negocioId > 0 ? 'i' : '');
        $parametrosUsuariosActivos = array_merge($esAdminGlobal ? [] : [$usuarioId], [$inicioMes, $finMes], $negocioId > 0 ? [$negocioId] : []);
        $stmtUsuariosActivos = $conexion->prepare($sqlUsuariosActivos);
        if ($tiposUsuariosActivos !== '') {
            $stmtUsuariosActivos->bind_param($tiposUsuariosActivos, ...$parametrosUsuariosActivos);
        }
        $stmtUsuariosActivos->execute();
        $usuariosActivos = (int) ($stmtUsuariosActivos->get_result()->fetch_assoc()['total'] ?? 0);
        $stmtUsuariosActivos->close();

        // Servicios mas solicitados en el mes actual (top 3).
        $sqlServiciosTop = 'SELECT s.id, s.nombre, COUNT(*) AS total_citas
                            FROM citas c
                            INNER JOIN servicios s ON s.id = c.servicio_id
                            INNER JOIN negocios n ON n.id = c.negocio_id
                            WHERE ' . ($filtroPropietario === '' ? '1=1' : $filtroPropietario) . '
                            AND c.fecha BETWEEN ? AND ?
                            AND c.estado <> "cancelada"' . $filtroNegocio . '
                            GROUP BY s.id, s.nombre
                            ORDER BY total_citas DESC, s.nombre ASC
                            LIMIT 3';
        $tiposServiciosTop = ($esAdminGlobal ? '' : 'i') . 'ss' . ($negocioId > 0 ? 'i' : '');
        $parametrosServiciosTop = array_merge($esAdminGlobal ? [] : [$usuarioId], [$inicioMes, $finMes], $negocioId > 0 ? [$negocioId] : []);
        $stmtServiciosTop = $conexion->prepare($sqlServiciosTop);
        if ($tiposServiciosTop !== '') {
            $stmtServiciosTop->bind_param($tiposServiciosTop, ...$parametrosServiciosTop);
        }
        $stmtServiciosTop->execute();
        $serviciosTop = $stmtServiciosTop->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtServiciosTop->close();

        // Facturacion estimada por servicio en el mes actual, usando precio_base del servicio.
        $sqlFacturacionServicios = 'SELECT s.id, s.nombre,
                                           COUNT(*) AS total_citas,
                                           COALESCE(SUM(COALESCE(s.precio_base, 0)), 0) AS total_facturado
                                    FROM citas c
                                    INNER JOIN servicios s ON s.id = c.servicio_id
                                    INNER JOIN negocios n ON n.id = c.negocio_id
                                    WHERE ' . ($filtroPropietario === '' ? '1=1' : $filtroPropietario) . '
                                    AND c.fecha BETWEEN ? AND ?
                                    AND c.estado <> "cancelada"' . $filtroNegocio . '
                                    GROUP BY s.id, s.nombre
                                    ORDER BY total_facturado DESC, total_citas DESC, s.nombre ASC
                                    LIMIT 6';
        $tiposFacturacionServicios = ($esAdminGlobal ? '' : 'i') . 'ss' . ($negocioId > 0 ? 'i' : '');
        $parametrosFacturacionServicios = array_merge($esAdminGlobal ? [] : [$usuarioId], [$inicioMes, $finMes], $negocioId > 0 ? [$negocioId] : []);
        $stmtFacturacionServicios = $conexion->prepare($sqlFacturacionServicios);
        if ($tiposFacturacionServicios !== '') {
            $stmtFacturacionServicios->bind_param($tiposFacturacionServicios, ...$parametrosFacturacionServicios);
        }
        $stmtFacturacionServicios->execute();
        $facturacionServicios = $stmtFacturacionServicios->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtFacturacionServicios->close();

        $labelsFacturacionDiaria = [];
        $facturacionDiaria = [];
        $indiceFacturacionDiaria = [];
        $diasMes = (int) date('t', strtotime($inicioMes));
        for ($i = 1; $i <= $diasMes; $i++) {
            $fechaSerie = date('Y-m-d', strtotime($inicioMes . ' +' . ($i - 1) . ' days'));
            $indice = count($labelsFacturacionDiaria);
            $labelsFacturacionDiaria[] = date('d/m', strtotime($fechaSerie));
            $facturacionDiaria[] = 0.0;
            $indiceFacturacionDiaria[$fechaSerie] = $indice;
        }

        // Facturacion diaria del mes actual.
        $sqlFacturacionDiaria = 'SELECT c.fecha, COALESCE(SUM(COALESCE(s.precio_base, 0)), 0) AS total_facturado
                                 FROM citas c
                                 INNER JOIN servicios s ON s.id = c.servicio_id
                                 INNER JOIN negocios n ON n.id = c.negocio_id
                                 WHERE ' . ($filtroPropietario === '' ? '1=1' : $filtroPropietario) . '
                                 AND c.fecha BETWEEN ? AND ?
                                 AND c.estado <> "cancelada"' . $filtroNegocio . '
                                 GROUP BY c.fecha
                                 ORDER BY c.fecha ASC';
        $tiposFacturacionDiaria = ($esAdminGlobal ? '' : 'i') . 'ss' . ($negocioId > 0 ? 'i' : '');
        $parametrosFacturacionDiaria = array_merge($esAdminGlobal ? [] : [$usuarioId], [$inicioMes, $finMes], $negocioId > 0 ? [$negocioId] : []);
        $stmtFacturacionDiaria = $conexion->prepare($sqlFacturacionDiaria);
        if ($tiposFacturacionDiaria !== '') {
            $stmtFacturacionDiaria->bind_param($tiposFacturacionDiaria, ...$parametrosFacturacionDiaria);
        }
        $stmtFacturacionDiaria->execute();
        $filasFacturacionDiaria = $stmtFacturacionDiaria->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtFacturacionDiaria->close();

        for ($i = 0; $i < count($filasFacturacionDiaria); $i++) {
            $fila = $filasFacturacionDiaria[$i];
            $fechaFila = (string) ($fila['fecha'] ?? '');
            if (!array_key_exists($fechaFila, $indiceFacturacionDiaria)) {
                continue;
            }
            $facturacionDiaria[$indiceFacturacionDiaria[$fechaFila]] = round((float) ($fila['total_facturado'] ?? 0), 2);
        }

        // Distribucion de estados del mes actual para detectar carga pendiente/cancelada.
        $sqlEstadosMes = 'SELECT c.estado, COUNT(*) AS total
                          FROM citas c
                          INNER JOIN negocios n ON n.id = c.negocio_id
                          WHERE ' . ($filtroPropietario === '' ? '1=1' : $filtroPropietario) . '
                          AND c.fecha BETWEEN ? AND ?' . $filtroNegocio . '
                          GROUP BY c.estado';
        $tiposEstadosMes = ($esAdminGlobal ? '' : 'i') . 'ss' . ($negocioId > 0 ? 'i' : '');
        $parametrosEstadosMes = array_merge($esAdminGlobal ? [] : [$usuarioId], [$inicioMes, $finMes], $negocioId > 0 ? [$negocioId] : []);
        $stmtEstadosMes = $conexion->prepare($sqlEstadosMes);
        if ($tiposEstadosMes !== '') {
            $stmtEstadosMes->bind_param($tiposEstadosMes, ...$parametrosEstadosMes);
        }
        $stmtEstadosMes->execute();
        $filasEstadosMes = $stmtEstadosMes->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtEstadosMes->close();

        $estadosMes = [
            'pendiente' => 0,
            'confirmada' => 0,
            'cancelada' => 0
        ];
        for ($i = 0; $i < count($filasEstadosMes); $i++) {
            $estadoFila = (string) ($filasEstadosMes[$i]['estado'] ?? '');
            if (array_key_exists($estadoFila, $estadosMes)) {
                $estadosMes[$estadoFila] = (int) ($filasEstadosMes[$i]['total'] ?? 0);
            }
        }

        // Control SaaS para admin:
        // nuevos usuarios/clientes, nuevos propietarios, nuevos servicios y nuevas citas por dia (ultimos 7 dias).
        $adminControl = null;
        if ($esAdminGlobal) {
            $inicioSerieFecha = date('Y-m-d', strtotime('-6 days'));
            $finSerieFecha = $hoy;
            $inicioSerieDateTime = $inicioSerieFecha . ' 00:00:00';
            $finSerieExclusivo = date('Y-m-d 00:00:00', strtotime($hoy . ' +1 day'));

            $labels = [];
            $clientesPorDia = [];
            $propietariosPorDia = [];
            $serviciosPorDia = [];
            $citasPorDia = [];
            $indicePorFecha = [];

            for ($i = 6; $i >= 0; $i--) {
                $fecha = date('Y-m-d', strtotime("-{$i} days"));
                $indice = count($labels);
                $labels[] = date('d/m', strtotime($fecha));
                $clientesPorDia[] = 0;
                $propietariosPorDia[] = 0;
                $serviciosPorDia[] = 0;
                $citasPorDia[] = 0;
                $indicePorFecha[$fecha] = $indice;
            }

            // Usuarios nuevos por dia separados por rol.
            $sqlUsuariosSerie = 'SELECT DATE(creado_en) AS fecha,
                                        COUNT(*) AS usuarios_nuevos,
                                        SUM(CASE WHEN rol = "cliente" THEN 1 ELSE 0 END) AS clientes_nuevos,
                                        SUM(CASE WHEN rol = "propietario" THEN 1 ELSE 0 END) AS propietarios_nuevos
                                 FROM usuarios
                                 WHERE creado_en >= ? AND creado_en < ?
                                 GROUP BY DATE(creado_en)';
            $stmtUsuariosSerie = $conexion->prepare($sqlUsuariosSerie);
            $stmtUsuariosSerie->bind_param('ss', $inicioSerieDateTime, $finSerieExclusivo);
            $stmtUsuariosSerie->execute();
            $filasUsuariosSerie = $stmtUsuariosSerie->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmtUsuariosSerie->close();

            for ($i = 0; $i < count($filasUsuariosSerie); $i++) {
                $fila = $filasUsuariosSerie[$i];
                $fechaFila = (string) ($fila['fecha'] ?? '');
                if (!array_key_exists($fechaFila, $indicePorFecha)) {
                    continue;
                }
                $idx = $indicePorFecha[$fechaFila];
                $clientesPorDia[$idx] = (int) ($fila['clientes_nuevos'] ?? 0);
                $propietariosPorDia[$idx] = (int) ($fila['propietarios_nuevos'] ?? 0);
            }

            // Total global de negocios del SaaS.
            $sqlTotalNegocios = 'SELECT COUNT(*) AS total FROM negocios';
            $stmtTotalNegocios = $conexion->prepare($sqlTotalNegocios);
            $stmtTotalNegocios->execute();
            $totalNegocios = (int) ($stmtTotalNegocios->get_result()->fetch_assoc()['total'] ?? 0);
            $stmtTotalNegocios->close();

            // Servicios nuevos por dia.
            $sqlServiciosSerie = 'SELECT DATE(creado_en) AS fecha, COUNT(*) AS total
                                  FROM servicios
                                  WHERE creado_en >= ? AND creado_en < ?
                                  GROUP BY DATE(creado_en)';
            $stmtServiciosSerie = $conexion->prepare($sqlServiciosSerie);
            $stmtServiciosSerie->bind_param('ss', $inicioSerieDateTime, $finSerieExclusivo);
            $stmtServiciosSerie->execute();
            $filasServiciosSerie = $stmtServiciosSerie->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmtServiciosSerie->close();

            for ($i = 0; $i < count($filasServiciosSerie); $i++) {
                $fila = $filasServiciosSerie[$i];
                $fechaFila = (string) ($fila['fecha'] ?? '');
                if (!array_key_exists($fechaFila, $indicePorFecha)) {
                    continue;
                }
                $idx = $indicePorFecha[$fechaFila];
                $serviciosPorDia[$idx] = (int) ($fila['total'] ?? 0);
            }

            // Citas nuevas por dia (creadas).
            $sqlCitasSerie = 'SELECT DATE(creado_en) AS fecha, COUNT(*) AS total
                              FROM citas
                              WHERE creado_en >= ? AND creado_en < ?
                              GROUP BY DATE(creado_en)';
            $stmtCitasSerie = $conexion->prepare($sqlCitasSerie);
            $stmtCitasSerie->bind_param('ss', $inicioSerieDateTime, $finSerieExclusivo);
            $stmtCitasSerie->execute();
            $filasCitasSerie = $stmtCitasSerie->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmtCitasSerie->close();

            for ($i = 0; $i < count($filasCitasSerie); $i++) {
                $fila = $filasCitasSerie[$i];
                $fechaFila = (string) ($fila['fecha'] ?? '');
                if (!array_key_exists($fechaFila, $indicePorFecha)) {
                    continue;
                }
                $idx = $indicePorFecha[$fechaFila];
                $citasPorDia[$idx] = (int) ($fila['total'] ?? 0);
            }

            $ultimoIndice = count($labels) - 1;
            $adminControl = [
                'rango' => [
                    'inicio' => $inicioSerieFecha,
                    'fin' => $finSerieFecha
                ],
                'totales' => [
                    'negocios' => $totalNegocios
                ],
                'labels' => $labels,
                'clientes_nuevos_por_dia' => $clientesPorDia,
                'propietarios_nuevos_por_dia' => $propietariosPorDia,
                'servicios_nuevos_por_dia' => $serviciosPorDia,
                'citas_nuevas_por_dia' => $citasPorDia,
                'hoy' => [
                    'clientes' => $ultimoIndice >= 0 ? (int) $clientesPorDia[$ultimoIndice] : 0,
                    'propietarios' => $ultimoIndice >= 0 ? (int) $propietariosPorDia[$ultimoIndice] : 0,
                    'servicios' => $ultimoIndice >= 0 ? (int) $serviciosPorDia[$ultimoIndice] : 0,
                    'citas' => $ultimoIndice >= 0 ? (int) $citasPorDia[$ultimoIndice] : 0
                ]
            ];
        }

        responder(200, [
            'status' => 'success',
            'message' => 'Estadisticas obtenidas correctamente.',
            'data' => [
                'hoy' => $hoy,
                'semana' => [
                    'inicio' => $inicioSemana,
                    'fin' => $finSemana
                ],
                'mes' => [
                    'inicio' => $inicioMes,
                    'fin' => $finMes
                ],
                'total' => $total,
                'por_dia' => $porDia,
                'por_semana' => $porSemana,
                'por_mes' => $porMes,
                'usuarios_activos_mes' => $usuariosActivos,
                'servicios_top_mes' => $serviciosTop,
                'facturacion_servicios_mes' => $facturacionServicios,
                'facturacion_diaria_mes' => [
                    'labels' => $labelsFacturacionDiaria,
                    'valores' => $facturacionDiaria
                ],
                'estados_mes' => $estadosMes,
                'admin_control' => $adminControl
            ]
        ]);
    }

    if ($citaId > 0) {
        $stmt = $conexion->prepare(
            $esAdminGlobal
                ? 'SELECT c.id, c.servicio_id, c.negocio_id, c.cliente_nombre, c.cliente_email,
                        c.fecha, c.hora_inicio, c.hora_fin, c.estado, c.confirmada_en,
                        c.recordatorio_en, c.creado_en
                   FROM citas c
                   WHERE c.id = ?
                   LIMIT 1'
                : 'SELECT c.id, c.servicio_id, c.negocio_id, c.cliente_nombre, c.cliente_email,
                        c.fecha, c.hora_inicio, c.hora_fin, c.estado, c.confirmada_en,
                        c.recordatorio_en, c.creado_en
                   FROM citas c
                   INNER JOIN servicios s ON s.id = c.servicio_id
                   INNER JOIN negocios n ON n.id = c.negocio_id
                   WHERE c.id = ? AND n.usuario_id = ?
                   LIMIT 1'
        );
        if ($esAdminGlobal) {
            $stmt->bind_param('i', $citaId);
        } else {
            $stmt->bind_param('ii', $citaId, $usuarioId);
        }
        $stmt->execute();
        $resultado = $stmt->get_result();
        $cita = $resultado->fetch_assoc();
        $stmt->close();

        if (!$cita) {
            responder(404, [
                'status' => 'error',
                'message' => 'Cita no encontrada.'
            ]);
        }

        responder(200, [
            'status' => 'success',
            'message' => 'Cita obtenida correctamente.',
            'data' => $cita
        ]);
    }

    $sql = 'SELECT c.id, c.servicio_id, c.negocio_id, c.cliente_nombre, c.cliente_email,
                   c.fecha, c.hora_inicio, c.hora_fin, c.estado, c.confirmada_en,
                   c.recordatorio_en, c.creado_en
            FROM citas c';
    if (!$esAdminGlobal) {
        $sql .= ' INNER JOIN servicios s ON s.id = c.servicio_id
                  INNER JOIN negocios n ON n.id = c.negocio_id
                  WHERE n.usuario_id = ?';
    } else {
        $sql .= ' WHERE 1=1';
    }
    $tipos = $esAdminGlobal ? '' : 'i';
    $parametros = $esAdminGlobal ? [] : [$usuarioId];

    if ($servicioId > 0) {
        $sql .= ' AND c.servicio_id = ?';
        $tipos .= 'i';
        $parametros[] = $servicioId;
    }

    if ($negocioId > 0) {
        $sql .= ' AND c.negocio_id = ?';
        $tipos .= 'i';
        $parametros[] = $negocioId;
    }

    if ($fecha !== null) {
        $sql .= ' AND c.fecha = ?';
        $tipos .= 's';
        $parametros[] = $fecha;
    }

    if ($estado !== '') {
        $sql .= ' AND c.estado = ?';
        $tipos .= 's';
        $parametros[] = $estado;
    }

    $sql .= ' ORDER BY c.fecha ASC, c.hora_inicio ASC, c.id DESC';
    $stmt = $conexion->prepare($sql);
    if ($tipos !== '') {
        $stmt->bind_param($tipos, ...$parametros);
    }
    $stmt->execute();
    $resultado = $stmt->get_result();
    $citas = $resultado->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    responder(200, [
        'status' => 'success',
        'message' => 'Listado de citas obtenido correctamente.',
        'data' => $citas
    ]);
}

if ($metodo === 'POST') {
    $servicioId = (int) ($datos['servicio_id'] ?? 0);
    $clienteNombre = trim($datos['cliente_nombre'] ?? '');
    $clienteEmail = trim($datos['cliente_email'] ?? '');
    $fecha = normalizarFecha((string) ($datos['fecha'] ?? ''));
    $horaInicio = normalizarHora((string) ($datos['hora_inicio'] ?? ''));
    $estado = trim((string) ($datos['estado'] ?? 'pendiente'));

    if ($servicioId <= 0) {
        responder(422, [
            'status' => 'error',
            'message' => 'El servicio_id es obligatorio.'
        ]);
    }

    $servicio = obtenerServicioDelUsuario($conexion, $servicioId, $usuarioId, $esAdminGlobal);
    if (!$servicio) {
        responder(404, [
            'status' => 'error',
            'message' => 'Servicio no encontrado.'
        ]);
    }

    if ($clienteNombre === '') {
        responder(422, [
            'status' => 'error',
            'message' => 'El nombre del cliente es obligatorio.'
        ]);
    }

    if (mb_strlen($clienteNombre) < 2 || mb_strlen($clienteNombre) > 100) {
        responder(422, [
            'status' => 'error',
            'message' => 'El nombre del cliente debe tener entre 2 y 100 caracteres.'
        ]);
    }

    if (!filter_var($clienteEmail, FILTER_VALIDATE_EMAIL)) {
        responder(422, [
            'status' => 'error',
            'message' => 'El email del cliente no es valido.'
        ]);
    }

    if ($fecha === null) {
        responder(422, [
            'status' => 'error',
            'message' => 'La fecha debe tener formato YYYY-MM-DD.'
        ]);
    }

    if ($horaInicio === null) {
        responder(422, [
            'status' => 'error',
            'message' => 'La hora_inicio debe tener formato HH:MM o HH:MM:SS.'
        ]);
    }

    $estadosValidos = ['pendiente', 'confirmada', 'cancelada'];
    if (!in_array($estado, $estadosValidos, true)) {
        responder(422, [
            'status' => 'error',
            'message' => 'El estado no es valido.'
        ]);
    }

    $horaFin = sumarMinutosAHora($horaInicio, (int) $servicio['duracion']);

    // Primero comprobamos que la cita entre en un tramo de disponibilidad.
    if (!estaDentroDeDisponibilidad($conexion, (int) $servicio['negocio_id'], $fecha, $horaInicio, $horaFin)) {
        responder(422, [
            'status' => 'error',
            'message' => 'La cita queda fuera de la disponibilidad del negocio.'
        ]);
    }

    // Despues miramos si ya existe otra cita ocupando ese hueco.
    if (haySolapamientoCita($conexion, (int) $servicio['negocio_id'], $fecha, $horaInicio, $horaFin)) {
        responder(422, [
            'status' => 'error',
            'message' => 'Ese horario ya esta ocupado por otra cita.'
        ]);
    }

    $confirmadaEn = $estado === 'confirmada' ? date('Y-m-d H:i:s') : null;

    $stmt = $conexion->prepare(
        'INSERT INTO citas (
            servicio_id, negocio_id, cliente_nombre, cliente_email, fecha, hora_inicio, hora_fin, estado, confirmada_en
         ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->bind_param(
        'iisssssss',
        $servicioId,
        $servicio['negocio_id'],
        $clienteNombre,
        $clienteEmail,
        $fecha,
        $horaInicio,
        $horaFin,
        $estado,
        $confirmadaEn
    );

    if (!$stmt->execute()) {
        $stmt->close();
        responder(500, [
            'status' => 'error',
            'message' => 'No se pudo crear la cita.'
        ]);
    }

    $citaId = $stmt->insert_id;
    $stmt->close();

    $datosCorreo = [
        'fecha' => $fecha,
        'hora_inicio' => $horaInicio,
        'hora_fin' => $horaFin,
        'estado' => $estado
    ];
    $correoEnviado = enviarCorreoCita($clienteEmail, $clienteNombre, $datosCorreo);

    if (!$correoEnviado) {
        error_log('Error enviando correo');
    }

    responder(201, [
        'status' => 'success',
        'message' => 'Cita creada correctamente.',
        'data' => [
            'id' => $citaId,
            'servicio_id' => $servicioId,
            'negocio_id' => (int) $servicio['negocio_id'],
            'cliente_nombre' => $clienteNombre,
            'cliente_email' => $clienteEmail,
            'fecha' => $fecha,
            'hora_inicio' => $horaInicio,
            'hora_fin' => $horaFin,
            'estado' => $estado,
            'confirmada_en' => $confirmadaEn,
            'correo_enviado' => $correoEnviado
        ]
    ]);
}

if ($metodo === 'PUT') {
    $citaId = (int) ($datos['id'] ?? 0);
    $servicioId = (int) ($datos['servicio_id'] ?? 0);
    $clienteNombre = trim($datos['cliente_nombre'] ?? '');
    $clienteEmail = trim($datos['cliente_email'] ?? '');
    $fecha = normalizarFecha((string) ($datos['fecha'] ?? ''));
    $horaInicio = normalizarHora((string) ($datos['hora_inicio'] ?? ''));
    $estado = trim((string) ($datos['estado'] ?? 'pendiente'));

    if ($citaId <= 0) {
        responder(422, [
            'status' => 'error',
            'message' => 'El id de la cita es obligatorio.'
        ]);
    }

    if ($servicioId <= 0) {
        responder(422, [
            'status' => 'error',
            'message' => 'El servicio_id es obligatorio.'
        ]);
    }

    $servicio = obtenerServicioDelUsuario($conexion, $servicioId, $usuarioId, $esAdminGlobal);
    if (!$servicio) {
        responder(404, [
            'status' => 'error',
            'message' => 'Servicio no encontrado.'
        ]);
    }

    if ($clienteNombre === '') {
        responder(422, [
            'status' => 'error',
            'message' => 'El nombre del cliente es obligatorio.'
        ]);
    }

    if (mb_strlen($clienteNombre) < 2 || mb_strlen($clienteNombre) > 100) {
        responder(422, [
            'status' => 'error',
            'message' => 'El nombre del cliente debe tener entre 2 y 100 caracteres.'
        ]);
    }

    if (!filter_var($clienteEmail, FILTER_VALIDATE_EMAIL)) {
        responder(422, [
            'status' => 'error',
            'message' => 'El email del cliente no es valido.'
        ]);
    }

    if ($fecha === null) {
        responder(422, [
            'status' => 'error',
            'message' => 'La fecha debe tener formato YYYY-MM-DD.'
        ]);
    }

    if ($horaInicio === null) {
        responder(422, [
            'status' => 'error',
            'message' => 'La hora_inicio debe tener formato HH:MM o HH:MM:SS.'
        ]);
    }

    $estadosValidos = ['pendiente', 'confirmada', 'cancelada'];
    if (!in_array($estado, $estadosValidos, true)) {
        responder(422, [
            'status' => 'error',
            'message' => 'El estado no es valido.'
        ]);
    }

    $horaFin = sumarMinutosAHora($horaInicio, (int) $servicio['duracion']);

    // La cita editada tambien debe seguir dentro del horario disponible.
    if (!estaDentroDeDisponibilidad($conexion, (int) $servicio['negocio_id'], $fecha, $horaInicio, $horaFin)) {
        responder(422, [
            'status' => 'error',
            'message' => 'La cita queda fuera de la disponibilidad del negocio.'
        ]);
    }

    // Excluimos la propia cita para no detectarla como choque consigo misma.
    if (haySolapamientoCita($conexion, (int) $servicio['negocio_id'], $fecha, $horaInicio, $horaFin, $citaId)) {
        responder(422, [
            'status' => 'error',
            'message' => 'Ese horario ya esta ocupado por otra cita.'
        ]);
    }

    $stmtCitaAnterior = $conexion->prepare(
        $esAdminGlobal
            ? 'SELECT c.estado
               FROM citas c
               WHERE c.id = ?
               LIMIT 1'
            : 'SELECT c.estado
               FROM citas c
               INNER JOIN servicios s ON s.id = c.servicio_id
               INNER JOIN negocios n ON n.id = c.negocio_id
               WHERE c.id = ? AND n.usuario_id = ?
               LIMIT 1'
    );
    if ($esAdminGlobal) {
        $stmtCitaAnterior->bind_param('i', $citaId);
    } else {
        $stmtCitaAnterior->bind_param('ii', $citaId, $usuarioId);
    }
    $stmtCitaAnterior->execute();
    $citaAnterior = $stmtCitaAnterior->get_result()->fetch_assoc();
    $stmtCitaAnterior->close();

    if (!$citaAnterior) {
        responder(404, [
            'status' => 'error',
            'message' => 'Cita no encontrada.'
        ]);
    }

    $estadoAnterior = (string) ($citaAnterior['estado'] ?? '');
    $confirmadaEn = $estado === 'confirmada' ? date('Y-m-d H:i:s') : null;

    $stmt = $conexion->prepare(
        $esAdminGlobal
            ? 'UPDATE citas c
               SET c.servicio_id = ?, c.negocio_id = ?, c.cliente_nombre = ?, c.cliente_email = ?, c.fecha = ?,
                   c.hora_inicio = ?, c.hora_fin = ?, c.estado = ?, c.confirmada_en = ?
               WHERE c.id = ?'
            : 'UPDATE citas c
               INNER JOIN servicios s ON s.id = c.servicio_id
               INNER JOIN negocios n ON n.id = c.negocio_id
               SET c.servicio_id = ?, c.negocio_id = ?, c.cliente_nombre = ?, c.cliente_email = ?, c.fecha = ?,
                   c.hora_inicio = ?, c.hora_fin = ?, c.estado = ?, c.confirmada_en = ?
               WHERE c.id = ? AND n.usuario_id = ?'
    );
    if ($esAdminGlobal) {
        $stmt->bind_param(
            'iisssssssi',
            $servicioId,
            $servicio['negocio_id'],
            $clienteNombre,
            $clienteEmail,
            $fecha,
            $horaInicio,
            $horaFin,
            $estado,
            $confirmadaEn,
            $citaId
        );
    } else {
        $stmt->bind_param(
            'iisssssssii',
            $servicioId,
            $servicio['negocio_id'],
            $clienteNombre,
            $clienteEmail,
            $fecha,
            $horaInicio,
            $horaFin,
            $estado,
            $confirmadaEn,
            $citaId,
            $usuarioId
        );
    }
    $stmt->execute();
    $filasAfectadas = $stmt->affected_rows;
    $stmt->close();

    if ($filasAfectadas < 1) {
        $checkStmt = $conexion->prepare(
            $esAdminGlobal
                ? 'SELECT c.id
                   FROM citas c
                   WHERE c.id = ?
                   LIMIT 1'
                : 'SELECT c.id
                   FROM citas c
                   INNER JOIN servicios s ON s.id = c.servicio_id
                   INNER JOIN negocios n ON n.id = c.negocio_id
                   WHERE c.id = ? AND n.usuario_id = ?
                   LIMIT 1'
        );
        if ($esAdminGlobal) {
            $checkStmt->bind_param('i', $citaId);
        } else {
            $checkStmt->bind_param('ii', $citaId, $usuarioId);
        }
        $checkStmt->execute();
        $checkStmt->store_result();
        $existe = $checkStmt->num_rows === 1;
        $checkStmt->close();

        if (!$existe) {
            responder(404, [
                'status' => 'error',
                'message' => 'Cita no encontrada.'
            ]);
        }
    }

    $correoEnviado = null;
    if ($estado === 'confirmada' && $estadoAnterior !== 'confirmada') {
        $datosCorreo = [
            'fecha' => $fecha,
            'hora_inicio' => $horaInicio,
            'hora_fin' => $horaFin,
            'estado' => $estado
        ];
        $correoEnviado = enviarCorreoCitaConfirmada($clienteEmail, $clienteNombre, $datosCorreo);

        if (!$correoEnviado) {
            error_log('Error enviando correo de cita confirmada');
        }
    }

    responder(200, [
        'status' => 'success',
        'message' => 'Cita actualizada correctamente.',
        'data' => [
            'id' => $citaId,
            'servicio_id' => $servicioId,
            'negocio_id' => (int) $servicio['negocio_id'],
            'cliente_nombre' => $clienteNombre,
            'cliente_email' => $clienteEmail,
            'fecha' => $fecha,
            'hora_inicio' => $horaInicio,
            'hora_fin' => $horaFin,
            'estado' => $estado,
            'confirmada_en' => $confirmadaEn,
            'correo_enviado' => $correoEnviado
        ]
    ]);
}

if ($metodo === 'DELETE') {
    $citaId = isset($datos['id']) ? (int) $datos['id'] : 0;
    if ($citaId <= 0 && isset($_GET['id'])) {
        $citaId = (int) $_GET['id'];
    }

    if ($citaId <= 0) {
        responder(422, [
            'status' => 'error',
            'message' => 'El id de la cita es obligatorio.'
        ]);
    }

    $stmt = $conexion->prepare(
        $esAdminGlobal
            ? 'DELETE FROM citas WHERE id = ?'
            : 'DELETE c
               FROM citas c
               INNER JOIN servicios s ON s.id = c.servicio_id
               INNER JOIN negocios n ON n.id = c.negocio_id
               WHERE c.id = ? AND n.usuario_id = ?'
    );
    if ($esAdminGlobal) {
        $stmt->bind_param('i', $citaId);
    } else {
        $stmt->bind_param('ii', $citaId, $usuarioId);
    }
    $stmt->execute();
    $filasAfectadas = $stmt->affected_rows;
    $stmt->close();

    if ($filasAfectadas !== 1) {
        responder(404, [
            'status' => 'error',
            'message' => 'Cita no encontrada.'
        ]);
    }

    responder(200, [
        'status' => 'success',
        'message' => 'Cita eliminada correctamente.'
    ]);
}

responder(405, [
    'status' => 'error',
    'message' => 'Metodo no permitido.'
]);

