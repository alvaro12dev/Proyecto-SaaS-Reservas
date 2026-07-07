<?php
session_start();

require_once dirname(__DIR__, 2) . '/config/base_datos.php';
require_once dirname(__DIR__, 2) . '/config/rutas.php';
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

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    responder(405, [
        'status' => 'error',
        'message' => 'Método no permitido.'
    ]);
}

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
        'message' => 'Solo propietarios o admin pueden contratar planes.'
    ]);
}

$input = obtenerJsonEntrada();
$planCodigo = trim((string) ($input['plan_codigo'] ?? 'premium_mensual'));
$plan = suscripcionBuscarPlanPorCodigo($conexion, $planCodigo);

if (!$plan || (int) $plan['activo'] !== 1) {
    responder(404, [
        'status' => 'error',
        'message' => 'Plan no disponible.'
    ]);
}

if (($plan['codigo'] ?? '') === 'free') {
    responder(422, [
        'status' => 'error',
        'message' => 'El plan free no requiere cobro.'
    ]);
}

$stripePriceId = trim((string) ($plan['stripe_price_id'] ?? ''));

$usuarioId = (int) $_SESSION['user_id'];
$email = (string) ($_SESSION['user_email'] ?? '');

$successUrl = obtenerUrlPublica('dashboard.html?stripe=success');
$cancelUrl = obtenerUrlPublica('dashboard.html?stripe=cancel');

$params = [
    'mode' => 'subscription',
    'success_url' => $successUrl,
    'cancel_url' => $cancelUrl,
    'client_reference_id' => (string) $usuarioId,
    'line_items[0][quantity]' => '1',
    'metadata[usuario_id]' => (string) $usuarioId,
    'metadata[plan_codigo]' => (string) $plan['codigo']
];

if ($stripePriceId !== '') {
    $params['line_items[0][price]'] = $stripePriceId;
} else {
    $intervaloPlan = (string) ($plan['intervalo'] ?? '');
    $intervaloStripe = $intervaloPlan === 'anual' ? 'year' : ($intervaloPlan === 'mensual' ? 'month' : '');
    $precio = (float) ($plan['precio'] ?? 0);
    $montoCentimos = (int) round($precio * 100);
    $moneda = strtolower(trim((string) ($plan['moneda'] ?? 'eur')));

    if ($intervaloStripe === '' || $montoCentimos <= 0) {
        responder(422, [
            'status' => 'error',
            'message' => 'El plan no tiene stripe_price_id y no se puede construir precio automatico.',
            'detail' => 'Configura stripe_price_id o revisa precio/intervalo del plan.'
        ]);
    }

    $params['line_items[0][price_data][currency]'] = $moneda;
    $params['line_items[0][price_data][unit_amount]'] = (string) $montoCentimos;
    $params['line_items[0][price_data][product_data][name]'] = (string) ($plan['nombre'] ?? 'Plan premium');
    $params['line_items[0][price_data][product_data][description]'] = (string) ($plan['descripcion'] ?? '');
    $params['line_items[0][price_data][recurring][interval]'] = $intervaloStripe;
}

if ($email !== '') {
    $params['customer_email'] = $email;
}

$resStripe = pedirApiStripe('POST', 'checkout/sessions', $params);
if (!$resStripe['ok']) {
    responder(502, [
        'status' => 'error',
        'message' => 'No se pudo crear la sesión de pago en Stripe.',
        'detail' => $resStripe['error']
    ]);
}

$data = $resStripe['data'];
responder(200, [
    'status' => 'success',
    'message' => 'Checkout creado correctamente.',
    'data' => [
        'url_cobro' => $data['url'] ?? null,
        'checkout_url' => $data['url'] ?? null,
        'session_id' => $data['id'] ?? null
    ]
]);
