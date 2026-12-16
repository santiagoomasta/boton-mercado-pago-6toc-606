<?php
// Crea el cobro en Mercado Pago (Checkout Pro) y devuelve el link de pago.
require __DIR__ . '/comun.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') responder(405, ['error' => 'Método no permitido']);
if ($TOKEN === '') {
    responder(500, ['error' => 'Falta el Access Token de Mercado Pago. Pegalo en api/config.php y recargá la página.']);
}

$pedido = json_decode(file_get_contents('php://input'), true) ?: [];
$producto = null;
foreach (productos() as $p) {
    if ($p['id'] === ($pedido['id'] ?? '')) { $producto = $p; break; }
}
if (!$producto) responder(404, ['error' => 'Producto no encontrado']);
$cantidad = max(1, min(10, intval($pedido['cantidad'] ?? 1)));

// El precio sale de productos.json, no del navegador, así nadie lo puede cambiar.
$base = urlBase();
$prod = rawurlencode($producto['id']);
$preferencia = [
    'items' => [[
        'id' => $producto['id'],
        'title' => $producto['nombre'],
        'description' => $producto['descripcion'],
        'quantity' => $cantidad,
        'currency_id' => $producto['moneda'] ?? 'ARS',
        'unit_price' => (float) $producto['precio'],
    ]],
    'back_urls' => [
        'success' => "$base/resultado.html?estado=aprobado&producto=$prod",
        'failure' => "$base/resultado.html?estado=rechazado&producto=$prod",
        'pending' => "$base/resultado.html?estado=pendiente&producto=$prod",
    ],
    'statement_descriptor' => 'MI TIENDA',
    'external_reference' => 'mitienda-' . $producto['id'] . '-' . time(),
];

// Siempre pedimos que vuelva solo a la tienda después de pagar (auto_return).
// Si Mercado Pago no lo acepta (a veces pasa con http://localhost), lo intentamos sin eso.
$preferencia['auto_return'] = 'approved';
list($codigo, $respuesta, $errorRed) = llamarMercadoPago($preferencia, $TOKEN);
if ($codigo === 400) {
    unset($preferencia['auto_return']);
    list($codigo, $respuesta, $errorRed) = llamarMercadoPago($preferencia, $TOKEN);
}

if ($respuesta === false || $respuesta === '' || $codigo === 0) {
    responder(502, ['error' => 'No se pudo conectar con Mercado Pago' . ($errorRed ? " ($errorRed)" : '')]);
}
$datos = json_decode($respuesta, true) ?: [];
if ($codigo < 200 || $codigo >= 300) {
    responder(502, ['error' => $datos['message'] ?? 'Mercado Pago rechazó el pedido']);
}

$esPrueba = strpos($TOKEN, 'TEST-') === 0;
responder(200, [
    'id' => $datos['id'] ?? null,
    'vuelveSolo' => isset($preferencia['auto_return']),
    'referencia' => $preferencia['external_reference'],
    'url' => ($esPrueba && !empty($datos['sandbox_init_point'])) ? $datos['sandbox_init_point'] : ($datos['init_point'] ?? null),
]);

function llamarMercadoPago($preferencia, $token) {
    $ch = curl_init('https://api.mercadopago.com/checkout/preferences');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($preferencia),
        CURLOPT_HTTPHEADER => ["Authorization: Bearer $token", 'Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
    ]);
    $respuesta = curl_exec($ch);
    $codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    return [$codigo, $respuesta, $error];
}
