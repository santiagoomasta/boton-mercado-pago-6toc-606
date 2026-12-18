<?php
// Devuelve todos los pagos de la tienda (aprobados, pendientes y rechazados), para el panel del vendedor.
// Primero trae de Mercado Pago los pagos recientes, así también aparecen los que nadie vio en el comprobante,
// y vuelve a consultar los pendientes por si ya se aprobaron o rechazaron.
require __DIR__ . '/comun.php';
sincronizarPagos($TOKEN);
$ventas = refrescarPendientes(leerVentas(), $TOKEN);
usort($ventas, fn($a, $b) => strcmp($b['fecha'] ?? '', $a['fecha'] ?? ''));
responder(200, $ventas);
