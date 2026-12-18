<?php
// Consulta el pago a Mercado Pago (GET /v1/payments/{id}) para comprobar su estado real,
// en vez de confiar solo en lo que dice la URL de vuelta.
// Registra el pago (aprobado, pendiente o rechazado) para el panel del vendedor y el historial.
require __DIR__ . '/comun.php';

if ($TOKEN === '') responder(500, ['error' => 'Falta el Access Token en api/config.php']);
if (preg_replace('/\D/', '', $_GET['id'] ?? '') === '') responder(400, ['error' => 'Falta el número de pago']);

$pago = consultarPago($_GET['id'], $TOKEN);
if (!$pago || !empty($pago['error'])) responder(502, ['error' => $pago['error'] ?? 'No se pudo consultar el pago']);

// Solo registramos pagos que salieron de esta tienda (los de otros alumnos no)
if (strpos($pago['referencia'], 'mitienda-') === 0) {
    guardarVenta(filaVenta($pago));
    $pago['ventaRegistrada'] = true;
}

responder(200, $pago);
