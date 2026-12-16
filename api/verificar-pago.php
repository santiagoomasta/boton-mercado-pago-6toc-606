<?php
// Consulta el pago a Mercado Pago (GET /v1/payments/{id}) para comprobar su estado real,
// en vez de confiar solo en lo que dice la URL de vuelta.
// Si está aprobado, registra la venta para el panel del vendedor.
require __DIR__ . '/comun.php';

if ($TOKEN === '') responder(500, ['error' => 'Falta el Access Token en api/config.php']);

$id = preg_replace('/\D/', '', $_GET['id'] ?? '');
if ($id === '') responder(400, ['error' => 'Falta el número de pago']);

$ch = curl_init("https://api.mercadopago.com/v1/payments/$id");
curl_setopt_array($ch, [
    CURLOPT_HTTPHEADER => ["Authorization: Bearer $TOKEN"],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 20,
]);
$respuesta = curl_exec($ch);
$codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$datos = json_decode($respuesta ?: '', true) ?: [];
if ($codigo !== 200) responder(502, ['error' => $datos['message'] ?? 'No se pudo consultar el pago']);

// Qué se compró: primero lo que informa Mercado Pago, y si no viene, lo buscamos en productos.json
$item = $datos['additional_info']['items'][0] ?? null;
$referencia = $datos['external_reference'] ?? '';
$idProducto = $item['id'] ?? null;
if (!$idProducto && preg_match('/^mitienda-(.+)-\d+$/', $referencia, $m)) $idProducto = $m[1];
$producto = null;
foreach (productos() as $p) if ($p['id'] === $idProducto) $producto = $p;

$resultado = [
    'id' => $datos['id'] ?? null,
    'estado' => $datos['status'] ?? null,                 // approved, pending, rejected...
    'detalle' => $datos['status_detail'] ?? null,         // accredited, cc_rejected_..., etc.
    'monto' => $datos['transaction_amount'] ?? null,
    'moneda' => $datos['currency_id'] ?? null,
    'medio' => $datos['payment_method_id'] ?? null,
    'referencia' => $referencia,
    'fecha' => $datos['date_approved'] ?? ($datos['date_created'] ?? null),
    'producto' => [
        'id' => $idProducto,
        'nombre' => $item['title'] ?? ($producto['nombre'] ?? 'Producto'),
        'cantidad' => (int) ($item['quantity'] ?? 1),
        'precio' => (float) ($item['unit_price'] ?? ($producto['precio'] ?? 0)),
        'emoji' => $producto['emoji'] ?? '🛍️',
    ],
];

// Solo registramos ventas aprobadas que salieron de esta tienda
if (in_array($resultado['estado'], ['approved', 'authorized']) && strpos($referencia, 'mitienda-') === 0) {
    guardarVenta([
        'id' => $resultado['id'],
        'fecha' => $resultado['fecha'],
        'producto' => $resultado['producto']['nombre'],
        'emoji' => $resultado['producto']['emoji'],
        'cantidad' => $resultado['producto']['cantidad'],
        'monto' => $resultado['monto'],
        'moneda' => $resultado['moneda'],
        'medio' => $resultado['medio'],
        'estado' => $resultado['estado'],
    ]);
    $resultado['ventaRegistrada'] = true;
}

responder(200, $resultado);
