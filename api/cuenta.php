<?php
// Muestra con qué cuenta de Mercado Pago está conectada la página (sin mostrar el token).
require __DIR__ . '/comun.php';
if ($TOKEN === '') responder(200, ['conectado' => false]);
$ch = curl_init('https://api.mercadopago.com/users/me');
curl_setopt_array($ch, [CURLOPT_HTTPHEADER => ["Authorization: Bearer $TOKEN"], CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]);
$d = json_decode(curl_exec($ch) ?: '', true) ?: [];
curl_close($ch);
$nick = $d['nickname'] ?? '';
responder(200, [
    'conectado' => isset($d['id']),
    'usuario' => $nick,
    'esCuentaDePrueba' => stripos($nick, 'TEST') === 0 || in_array('test_user', $d['tags'] ?? []),
]);
