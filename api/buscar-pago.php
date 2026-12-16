<?php
// Busca en Mercado Pago si ya hay un pago para una compra (por external_reference).
// Lo usa la tienda mientras espera que el comprador termine de pagar en la otra pestaña.
require __DIR__ . '/comun.php';

if ($TOKEN === '') responder(500, ['error' => 'Falta el Access Token en api/config.php']);
$ref = $_GET['ref'] ?? '';
if (!preg_match('/^mitienda-[a-z0-9\-]+$/i', $ref)) responder(400, ['error' => 'Referencia inválida']);

$url = 'https://api.mercadopago.com/v1/payments/search?' . http_build_query([
    'external_reference' => $ref,
    'sort' => 'date_created',
    'criteria' => 'desc',
]);
$ch = curl_init($url);
curl_setopt_array($ch, [CURLOPT_HTTPHEADER => ["Authorization: Bearer $TOKEN"], CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]);
$datos = json_decode(curl_exec($ch) ?: '', true) ?: [];
$codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
if ($codigo !== 200) responder(502, ['error' => $datos['message'] ?? 'No se pudo buscar el pago']);

$pago = $datos['results'][0] ?? null;
responder(200, $pago ? ['encontrado' => true, 'id' => $pago['id'], 'estado' => $pago['status']] : ['encontrado' => false]);
