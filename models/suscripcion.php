<?php

function suscripcionResponder(int $codigo, array $payload): void
{
    http_response_code($codigo);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function suscripcionObtenerPlanesActivos(mysqli $conexion): array
{
    $sql = 'SELECT id, codigo, nombre, descripcion, precio, moneda, intervalo, stripe_price_id, activo
            FROM planes
            WHERE activo = 1
            ORDER BY orden ASC, id ASC';

    $resultado = $conexion->query($sql);
    if (!$resultado) {
        return [];
    }

    $planes = [];
    while ($fila = $resultado->fetch_assoc()) {
        $fila['id'] = (int) $fila['id'];
        $fila['precio'] = (float) $fila['precio'];
        $fila['activo'] = (int) $fila['activo'];
        $planes[] = $fila;
    }

    $resultado->free();
    return $planes;
}

function suscripcionBuscarPlanPorCodigo(mysqli $conexion, string $codigo): ?array
{
    $stmt = $conexion->prepare('SELECT id, codigo, nombre, descripcion, precio, moneda, intervalo, stripe_price_id, activo FROM planes WHERE codigo = ? LIMIT 1');
    $stmt->bind_param('s', $codigo);
    $stmt->execute();
    $resultado = $stmt->get_result();
    $plan = $resultado->fetch_assoc() ?: null;
    $stmt->close();

    if ($plan) {
        $plan['id'] = (int) $plan['id'];
        $plan['precio'] = (float) $plan['precio'];
        $plan['activo'] = (int) $plan['activo'];
    }

    return $plan;
}

function buscarPlanPorPrecioStripe(mysqli $conexion, string $stripePriceId): ?array
{
    $stmt = $conexion->prepare('SELECT id, codigo, nombre, descripcion, precio, moneda, intervalo, stripe_price_id, activo FROM planes WHERE stripe_price_id = ? LIMIT 1');
    $stmt->bind_param('s', $stripePriceId);
    $stmt->execute();
    $resultado = $stmt->get_result();
    $plan = $resultado->fetch_assoc() ?: null;
    $stmt->close();

    if ($plan) {
        $plan['id'] = (int) $plan['id'];
        $plan['precio'] = (float) $plan['precio'];
        $plan['activo'] = (int) $plan['activo'];
    }

    return $plan;
}

function pedirApiStripe(string $metodo, string $ruta, array $parametros = []): array
{
    $secret = getenv('STRIPE_SECRET_KEY') ?: '';
    if ($secret === '') {
        return [
            'ok' => false,
            'status' => 500,
            'data' => null,
            'error' => 'Falta STRIPE_SECRET_KEY en variables de entorno.'
        ];
    }

    $url = 'https://api.stripe.com/v1/' . ltrim($ruta, '/');
    $payload = http_build_query($parametros);

    $opciones = [
        'http' => [
            'method' => strtoupper($metodo),
            'header' => [
                'Authorization: Bearer ' . $secret,
                'Content-Type: application/x-www-form-urlencoded'
            ],
            'ignore_errors' => true,
            'timeout' => 30
        ]
    ];

    if (in_array(strtoupper($metodo), ['POST', 'PUT', 'PATCH'], true)) {
        $opciones['http']['content'] = $payload;
    } elseif ($payload !== '') {
        $url .= (strpos($url, '?') === false ? '?' : '&') . $payload;
    }

    $context = stream_context_create($opciones);
    $body = @file_get_contents($url, false, $context);
    $httpCode = 0;

    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $linea) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $linea, $m)) {
                $httpCode = (int) $m[1];
                break;
            }
        }
    }

    $data = is_string($body) ? json_decode($body, true) : null;
    $ok = $httpCode >= 200 && $httpCode < 300 && is_array($data);

    return [
        'ok' => $ok,
        'status' => $httpCode,
        'data' => is_array($data) ? $data : null,
        'error' => $ok ? null : ((is_array($data) && isset($data['error']['message'])) ? $data['error']['message'] : 'No se pudo comunicar con Stripe.')
    ];
}

function suscripcionObtenerPorUsuario(mysqli $conexion, int $usuarioId): ?array
{
    $sql = 'SELECT s.id, s.usuario_id, s.plan_id, s.proveedor, s.estado, s.stripe_customer_id, s.stripe_subscription_id,
                   s.inicio_en, s.periodo_inicio, s.periodo_fin, s.cancelada_en, s.creado_en, s.actualizado_en,
                   p.codigo AS plan_codigo, p.nombre AS plan_nombre, p.descripcion AS plan_descripcion,
                   p.precio AS plan_precio, p.moneda AS plan_moneda, p.intervalo AS plan_intervalo
            FROM suscripciones s
            INNER JOIN planes p ON p.id = s.plan_id
            WHERE s.usuario_id = ?
            LIMIT 1';

    $stmt = $conexion->prepare($sql);
    $stmt->bind_param('i', $usuarioId);
    $stmt->execute();
    $resultado = $stmt->get_result();
    $fila = $resultado->fetch_assoc() ?: null;
    $stmt->close();

    if (!$fila) {
        return null;
    }

    $fila['id'] = (int) $fila['id'];
    $fila['usuario_id'] = (int) $fila['usuario_id'];
    $fila['plan_id'] = (int) $fila['plan_id'];
    $fila['plan_precio'] = (float) $fila['plan_precio'];

    return $fila;
}

function guardarSuscripcionUsuario(
    mysqli $conexion,
    int $usuarioId,
    int $planId,
    string $estado,
    ?string $stripeCustomerId,
    ?string $stripeSubscriptionId,
    ?string $periodoInicio,
    ?string $periodoFin,
    ?string $canceladaEn,
    string $proveedor = 'stripe'
): bool {
    $actual = suscripcionObtenerPorUsuario($conexion, $usuarioId);

    if ($actual) {
        $stmt = $conexion->prepare(
            'UPDATE suscripciones
             SET plan_id = ?, proveedor = ?, estado = ?, stripe_customer_id = ?, stripe_subscription_id = ?,
                 periodo_inicio = ?, periodo_fin = ?, cancelada_en = ?, actualizado_en = NOW()
             WHERE usuario_id = ?'
        );
        $stmt->bind_param(
            'isssssssi',
            $planId,
            $proveedor,
            $estado,
            $stripeCustomerId,
            $stripeSubscriptionId,
            $periodoInicio,
            $periodoFin,
            $canceladaEn,
            $usuarioId
        );
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    $stmt = $conexion->prepare(
        'INSERT INTO suscripciones (usuario_id, plan_id, proveedor, estado, stripe_customer_id, stripe_subscription_id, inicio_en, periodo_inicio, periodo_fin, cancelada_en)
         VALUES (?, ?, ?, ?, ?, ?, NOW(), ?, ?, ?)'
    );
    $stmt->bind_param(
        'iisssssss',
        $usuarioId,
        $planId,
        $proveedor,
        $estado,
        $stripeCustomerId,
        $stripeSubscriptionId,
        $periodoInicio,
        $periodoFin,
        $canceladaEn
    );
    $ok = $stmt->execute();
    $stmt->close();

    return $ok;
}

function suscripcionRegistrarPago(
    mysqli $conexion,
    int $suscripcionId,
    int $usuarioId,
    int $planId,
    string $estado,
    float $monto,
    string $moneda,
    ?string $stripeEventId,
    ?string $stripeInvoiceId,
    ?string $stripePaymentIntentId,
    ?string $stripeChargeId,
    ?string $pagadoEn,
    ?array $metadata
): bool {
    $metadataJson = $metadata ? json_encode($metadata, JSON_UNESCAPED_UNICODE) : null;

    $stmt = $conexion->prepare(
        'INSERT INTO pagos (
            suscripcion_id, usuario_id, plan_id, estado, monto, moneda,
            stripe_event_id, stripe_invoice_id, stripe_payment_intent_id, stripe_charge_id,
            pagado_en, metadata
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );

    $stmt->bind_param(
        'iiisdsssssss',
        $suscripcionId,
        $usuarioId,
        $planId,
        $estado,
        $monto,
        $moneda,
        $stripeEventId,
        $stripeInvoiceId,
        $stripePaymentIntentId,
        $stripeChargeId,
        $pagadoEn,
        $metadataJson
    );

    $ok = $stmt->execute();
    $stmt->close();

    return $ok;
}

function buscarSuscripcionPorIdStripe(mysqli $conexion, string $stripeSubscriptionId): ?array
{
    $sql = 'SELECT s.id, s.usuario_id, s.plan_id
            FROM suscripciones s
            WHERE s.stripe_subscription_id = ?
            LIMIT 1';
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param('s', $stripeSubscriptionId);
    $stmt->execute();
    $resultado = $stmt->get_result();
    $fila = $resultado->fetch_assoc() ?: null;
    $stmt->close();

    if ($fila) {
        $fila['id'] = (int) $fila['id'];
        $fila['usuario_id'] = (int) $fila['usuario_id'];
        $fila['plan_id'] = (int) $fila['plan_id'];
    }

    return $fila;
}

function obtenerSuscripcionOFree(mysqli $conexion, int $usuarioId): ?array
{
    $actual = suscripcionObtenerPorUsuario($conexion, $usuarioId);
    if ($actual) {
        return $actual;
    }

    $planFree = suscripcionBuscarPlanPorCodigo($conexion, 'free');
    if (!$planFree) {
        return null;
    }

    $ok = guardarSuscripcionUsuario(
        $conexion,
        $usuarioId,
        (int) $planFree['id'],
        'activa',
        null,
        null,
        null,
        null,
        null
    );

    if (!$ok) {
        return null;
    }

    return suscripcionObtenerPorUsuario($conexion, $usuarioId);
}
