<?php
// Historial del comprador: devuelve solo los pagos cuyos números guardó su navegador.
require __DIR__ . '/comun.php';
$ids = array_filter(array_map(fn($x) => preg_replace('/\D/', '', $x), explode(',', $_GET['ids'] ?? '')));
if (!$ids) responder(200, []);
$ventas = refrescarPendientes(leerVentas(), $TOKEN);
responder(200, array_values(array_filter($ventas, fn($v) => in_array((string) $v['id'], $ids, true))));
