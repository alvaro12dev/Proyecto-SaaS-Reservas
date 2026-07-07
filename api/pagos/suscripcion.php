<?php
session_start();

require_once dirname(__DIR__, 2) . '/config/base_datos.php';
require_once dirname(__DIR__, 2) . '/models/suscripcion.php';

header('Content-Type: application/json; charset=utf-8');

function responder(int $codigo, array $payload): void
{
    http_response_code($codigo);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function obtenerJsonEntrada(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function obtenerValorDeRuta(array $array, string $path)
{
    $nodos = explode('.', $path);
    $cursor = $array;

    foreach ($nodos as $nodo) {
        if (!is_array($cursor) || !array_key_exists($nodo, $cursor)) {
            return null;
        }
        $cursor = $cursor[$nodo];
    }

    return $cursor;
}

function validarFirmaDeStripe(string $payload, string $signatureHeader, string $secreto): bool
{
    if ($signatureHeader === '' || $secreto === '') {
        return false;
    }

    $partes = explode(',', $signatureHeader);
    $timestamp = '';
    $firmas = [];

    foreach ($partes as $parte) {
        $trozo = explode('=', trim($parte), 2);
        if (count($trozo) !== 2) {
            continue;
        }

        if ($trozo[0] === 't') {
            $timestamp = $trozo[1];
        }

        if ($trozo[0] === 'v1') {
            $firmas[] = $trozo[1];
        }
    }

    if ($timestamp === '' || empty($firmas)) {
        return false;
    }

    if (abs(time() - (int) $timestamp) > 300) {
        return false;
    }

    $signedPayload = $timestamp . '.' . $payload;
    $expected = hash_hmac('sha256', $signedPayload, $secreto);

    foreach ($firmas as $firma) {
        if (hash_equals($expected, $firma)) {
            return true;
        }
    }

    return false;
}

function requiereSesionPropietarioOAdmin(): array
{
    if (!isset($_SESSION['user_id'])) {
        responder(401, [
            'status' => 'error',
            'message' => 'Debes iniciar sesión.'
        ]);
    }

    $rol = (string) ($_SESSION['user_role'] ?? 'cliente');
    if (!in_array($rol, ['propietario', 'admin'], true)) {
        responder(403, [
            'status' => 'error',
            'message' => 'No tienes permisos para gestionar suscripciones.'
        ]);
    }

    return [
        'id' => (int) $_SESSION['user_id'],
        'rol' => $rol
    ];
}

function manejarConsultaEstado(mysqli $conexion): void
{
    $sesion = requiereSesionPropietarioOAdmin();
    $usuarioId = (int) $sesion['id'];

    $suscripcion = obtenerSuscripcionOFree($conexion, $usuarioId);
    if (!$suscripcion) {
        responder(500, [
            'status' => 'error',
            'message' => 'No se pudo obtener la suscripción.'
        ]);
    }

    $planes = suscripcionObtenerPlanesActivos($conexion);

    responder(200, [
        'status' => 'success',
        'message' => 'Estado de suscripción obtenido correctamente.',
        'data' => [
            'suscripcion' => $suscripcion,
            'planes' => $planes
        ]
    ]);
}

function manejarCancelacion(mysqli $conexion): void
{
    $sesion = requiereSesionPropietarioOAdmin();
    $usuarioId = (int) $sesion['id'];

    $suscripcion = obtenerSuscripcionOFree($conexion, $usuarioId);
    if (!$suscripcion) {
        responder(404, [
            'status' => 'error',
            'message' => 'Suscripción no encontrada.'
        ]);
    }

    if (($suscripcion['plan_codigo'] ?? 'free') === 'free') {
        responder(200, [
            'status' => 'success',
            'message' => 'La cuenta ya se encuentra en plan free.',
            'data' => [
                'suscripcion' => $suscripcion
            ]
        ]);
    }

    $planFree = suscripcionBuscarPlanPorCodigo($conexion, 'free');
    if (!$planFree) {
        responder(500, [
            'status' => 'error',
            'message' => 'No existe el plan free configurado.'
        ]);
    }

    $stripeSubscriptionId = (string) ($suscripcion['stripe_subscription_id'] ?? '');
    if ($stripeSubscriptionId !== '') {
        $cancelStripe = pedirApiStripe('POST', 'subscriptions/' . rawurlencode($stripeSubscriptionId), [
            'cancel_at_period_end' => 'true'
        ]);

        if (!$cancelStripe['ok']) {
            responder(502, [
                'status' => 'error',
                'message' => 'No se pudo programar la cancelación en Stripe.',
                'detail' => $cancelStripe['error']
            ]);
        }
    }

    $ok = guardarSuscripcionUsuario(
        $conexion,
        $usuarioId,
        (int) $planFree['id'],
        'cancelada',
        $suscripcion['stripe_customer_id'] ?? null,
        $suscripcion['stripe_subscription_id'] ?? null,
        $suscripcion['periodo_inicio'] ?? null,
        $suscripcion['periodo_fin'] ?? null,
        date('Y-m-d H:i:s')
    );

    if (!$ok) {
        responder(500, [
            'status' => 'error',
            'message' => 'No se pudo cancelar la suscripción.'
        ]);
    }

    $actualizada = suscripcionObtenerPorUsuario($conexion, $usuarioId);
    responder(200, [
        'status' => 'success',
        'message' => 'Suscripción cancelada y plan cambiado a free.',
        'data' => [
            'suscripcion' => $actualizada
        ]
    ]);
}

function manejarAvisoStripe(mysqli $conexion): void
{
    $payload = file_get_contents('php://input');
    $signature = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';
    $secret = getenv('STRIPE_WEBHOOK_SECRET') ?: '';

    if (!validarFirmaDeStripe($payload, $signature, $secret)) {
        responder(400, [
            'status' => 'error',
            'message' => 'Firma de webhook inválida.'
        ]);
    }

    $evento = json_decode($payload, true);
    if (!is_array($evento)) {
        responder(400, [
            'status' => 'error',
            'message' => 'Payload inválido.'
        ]);
    }

    $tipo = (string) ($evento['type'] ?? '');
    $eventoId = (string) ($evento['id'] ?? '');
    $objeto = $evento['data']['object'] ?? [];

    if ($tipo === 'checkout.session.completed') {
        $stripeSubscriptionIdCheckout = (string) ($objeto['subscription'] ?? '');
        $stripeCustomerIdCheckout = (string) ($objeto['customer'] ?? '');
        $usuarioIdRef = (int) ($objeto['client_reference_id'] ?? 0);
        $usuarioIdMeta = (int) obtenerValorDeRuta($objeto, 'metadata.usuario_id');
        $usuarioId = $usuarioIdRef > 0 ? $usuarioIdRef : $usuarioIdMeta;

        if ($stripeSubscriptionIdCheckout !== '' && $usuarioId > 0) {
            $subStripe = pedirApiStripe('GET', 'subscriptions/' . rawurlencode($stripeSubscriptionIdCheckout));
            if ($subStripe['ok']) {
                $stripeData = $subStripe['data'];
                $stripePriceId = (string) obtenerValorDeRuta($stripeData, 'items.data.0.price.id');
                $plan = $stripePriceId !== '' ? buscarPlanPorPrecioStripe($conexion, $stripePriceId) : null;
                $planId = $plan ? (int) $plan['id'] : (int) ((suscripcionBuscarPlanPorCodigo($conexion, 'free') ?: ['id' => 0])['id'] ?? 0);
                $estadoStripe = (string) ($stripeData['status'] ?? 'active');
                $estadoLocal = 'activa';

                if ($estadoStripe === 'past_due' || $estadoStripe === 'unpaid') {
                    $estadoLocal = 'pago_fallido';
                } elseif ($estadoStripe === 'canceled' || $estadoStripe === 'incomplete_expired') {
                    $estadoLocal = 'cancelada';
                } elseif ($estadoStripe === 'incomplete' || $estadoStripe === 'trialing') {
                    $estadoLocal = 'incompleta';
                }

                $periodStartUnix = obtenerValorDeRuta($stripeData, 'current_period_start');
                $periodEndUnix = obtenerValorDeRuta($stripeData, 'current_period_end');
                $periodoInicio = is_numeric($periodStartUnix) ? date('Y-m-d H:i:s', (int) $periodStartUnix) : null;
                $periodoFin = is_numeric($periodEndUnix) ? date('Y-m-d H:i:s', (int) $periodEndUnix) : null;

                if ($planId > 0) {
                    guardarSuscripcionUsuario(
                        $conexion,
                        $usuarioId,
                        $planId,
                        $estadoLocal,
                        $stripeCustomerIdCheckout !== '' ? $stripeCustomerIdCheckout : null,
                        $stripeSubscriptionIdCheckout,
                        $periodoInicio,
                        $periodoFin,
                        $estadoLocal === 'cancelada' ? date('Y-m-d H:i:s') : null
                    );
                }
            }
        }

        responder(200, [
            'status' => 'success',
            'message' => 'Checkout completado procesado.'
        ]);
    }

    $stripeSubscriptionId = (string) ($objeto['subscription'] ?? $objeto['id'] ?? '');

    if ($stripeSubscriptionId === '') {
        responder(200, [
            'status' => 'success',
            'message' => 'Evento recibido sin suscripción asociada.'
        ]);
    }

    $suscripcion = buscarSuscripcionPorIdStripe($conexion, $stripeSubscriptionId);
    if (!$suscripcion) {
        responder(200, [
            'status' => 'success',
            'message' => 'Evento recibido para suscripción no registrada localmente.'
        ]);
    }

    $planId = (int) $suscripcion['plan_id'];
    $priceIdWebhook = (string) obtenerValorDeRuta($objeto, 'items.data.0.price.id');
    if ($priceIdWebhook !== '') {
        $planWebhook = buscarPlanPorPrecioStripe($conexion, $priceIdWebhook);
        if ($planWebhook) {
            $planId = (int) $planWebhook['id'];
        }
    }
    $usuarioId = (int) $suscripcion['usuario_id'];
    $estadoLocal = 'activa';

    if ($tipo === 'invoice.payment_failed') {
        $estadoLocal = 'pago_fallido';
    }

    if ($tipo === 'customer.subscription.deleted') {
        $estadoLocal = 'cancelada';
    }

    if ($tipo === 'customer.subscription.updated') {
        $statusStripe = (string) ($objeto['status'] ?? '');
        if ($statusStripe === 'canceled' || $statusStripe === 'unpaid') {
            $estadoLocal = 'cancelada';
        }
        if ($statusStripe === 'past_due') {
            $estadoLocal = 'pago_fallido';
        }
    }

    $periodoInicio = null;
    $periodoFin = null;

    $periodStartUnix = obtenerValorDeRuta($objeto, 'current_period_start');
    $periodEndUnix = obtenerValorDeRuta($objeto, 'current_period_end');

    if (is_numeric($periodStartUnix)) {
        $periodoInicio = date('Y-m-d H:i:s', (int) $periodStartUnix);
    }

    if (is_numeric($periodEndUnix)) {
        $periodoFin = date('Y-m-d H:i:s', (int) $periodEndUnix);
    }

    $canceladaEn = $estadoLocal === 'cancelada' ? date('Y-m-d H:i:s') : null;

    $okSub = guardarSuscripcionUsuario(
        $conexion,
        $usuarioId,
        $planId,
        $estadoLocal,
        $objeto['customer'] ?? null,
        $stripeSubscriptionId,
        $periodoInicio,
        $periodoFin,
        $canceladaEn
    );

    if (!$okSub) {
        responder(500, [
            'status' => 'error',
            'message' => 'No se pudo actualizar la suscripción local.'
        ]);
    }

    if (in_array($tipo, ['invoice.payment_succeeded', 'invoice.payment_failed'], true)) {
        $suscripcionActual = suscripcionObtenerPorUsuario($conexion, $usuarioId);
        if ($suscripcionActual) {
            $monto = ((float) ($objeto['amount_paid'] ?? $objeto['amount_due'] ?? 0)) / 100;
            $moneda = strtoupper((string) ($objeto['currency'] ?? 'EUR'));
            $estadoPago = $tipo === 'invoice.payment_succeeded' ? 'pagado' : 'fallido';
            $pagadoEn = null;

            if (isset($objeto['status_transitions']['paid_at']) && is_numeric($objeto['status_transitions']['paid_at'])) {
                $pagadoEn = date('Y-m-d H:i:s', (int) $objeto['status_transitions']['paid_at']);
            }

            suscripcionRegistrarPago(
                $conexion,
                (int) $suscripcionActual['id'],
                $usuarioId,
                (int) $suscripcionActual['plan_id'],
                $estadoPago,
                $monto,
                $moneda,
                $eventoId !== '' ? $eventoId : null,
                isset($objeto['id']) ? (string) $objeto['id'] : null,
                isset($objeto['payment_intent']) ? (string) $objeto['payment_intent'] : null,
                null,
                $pagadoEn,
                ['stripe_event_type' => $tipo]
            );
        }
    }

    responder(200, [
        'status' => 'success',
        'message' => 'Webhook procesado correctamente.'
    ]);
}

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$accion = (string) ($_GET['accion'] ?? 'estado');

if ($metodo === 'GET' && $accion === 'estado') {
    manejarConsultaEstado($conexion);
}

if ($metodo === 'DELETE' && $accion === 'cancelar') {
    manejarCancelacion($conexion);
}

if ($metodo === 'POST' && $accion === 'webhook') {
    manejarAvisoStripe($conexion);
}

if ($metodo === 'POST' && $accion === 'cancelar') {
    manejarCancelacion($conexion);
}

responder(405, [
    'status' => 'error',
    'message' => 'Método o acción no permitida.'
]);
