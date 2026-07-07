<?php

function generarHorariosDisponibles(mysqli $conexion, int $negocioId, int $servicioId, string $fecha): array
{
    $horariosLibres = [];

    // Buscamos la duracion del servicio para saber de cuanto sera cada bloque.
    $stmtServicio = $conexion->prepare(
        'SELECT duracion
         FROM servicios
         WHERE id = ? AND negocio_id = ?
         LIMIT 1'
    );
    $stmtServicio->bind_param('ii', $servicioId, $negocioId);
    $stmtServicio->execute();
    $resultadoServicio = $stmtServicio->get_result();
    $servicio = $resultadoServicio->fetch_assoc();
    $stmtServicio->close();

    if (!$servicio) {
        return [];
    }

    $duracion = (int) $servicio['duracion'];
    $diaSemana = (int) date('N', strtotime($fecha)) - 1;

    // Sacamos los tramos de disponibilidad del negocio para ese dia.
    $stmtDisponibilidad = $conexion->prepare(
        'SELECT hora_inicio, hora_fin
         FROM disponibilidad
         WHERE negocio_id = ? AND dia_semana = ?
         ORDER BY hora_inicio ASC'
    );
    $stmtDisponibilidad->bind_param('ii', $negocioId, $diaSemana);
    $stmtDisponibilidad->execute();
    $resultadoDisponibilidad = $stmtDisponibilidad->get_result();

    // Recogemos las citas ocupadas de ese dia para evitar solapamientos.
    $stmtCitas = $conexion->prepare(
        'SELECT c.hora_inicio, c.hora_fin
         FROM citas c
         WHERE c.negocio_id = ? AND c.fecha = ? AND c.estado <> "cancelada"'
    );
    $stmtCitas->bind_param('is', $negocioId, $fecha);
    $stmtCitas->execute();
    $resultadoCitas = $stmtCitas->get_result();

    $citasOcupadas = [];
    while ($cita = $resultadoCitas->fetch_assoc()) {
        $citasOcupadas[] = $cita;
    }
    $stmtCitas->close();

    // Generamos bloques simples sumando la duracion del servicio.
    while ($fila = $resultadoDisponibilidad->fetch_assoc()) {
        $inicio = strtotime($fila['hora_inicio']);
        $fin = strtotime($fila['hora_fin']);

        while (($inicio + ($duracion * 60)) <= $fin) {
            $bloqueInicio = date('H:i:s', $inicio);
            $bloqueFin = date('H:i:s', $inicio + ($duracion * 60));
            $estaOcupado = false;

            foreach ($citasOcupadas as $cita) {
                if ($bloqueInicio < $cita['hora_fin'] && $bloqueFin > $cita['hora_inicio']) {
                    $estaOcupado = true;
                    break;
                }
            }

            if (!$estaOcupado) {
                $horariosLibres[] = [
                    'hora_inicio' => date('H:i', $inicio),
                    'hora_fin' => date('H:i', $inicio + ($duracion * 60))
                ];
            }

            $inicio += $duracion * 60;
        }
    }

    $stmtDisponibilidad->close();

    return $horariosLibres;
}
