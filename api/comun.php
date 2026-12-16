<?php
header('Content-Type: application/json; charset=utf-8');

$config = require __DIR__ . '/config.php';
$TOKEN = trim($config['MP_ACCESS_TOKEN'] ?? '');

function productos() {
    return json_decode(file_get_contents(__DIR__ . '/productos.json'), true) ?: [];
}

function responder($codigo, $datos) {
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

// Dirección base de la página, por ejemplo http://localhost/mi-pagina
function urlBase() {
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $carpeta = rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME']))), '/');
    return ($https ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . $carpeta;
}

// ---- Registro de ventas (lo ve el vendedor en ventas.html) ----
// Se guarda dentro de un .php que corta al principio, así nadie lo puede leer desde el navegador.
define('ARCHIVO_VENTAS', __DIR__ . '/ventas-datos.php');

function leerVentas() {
    if (!file_exists(ARCHIVO_VENTAS)) return [];
    $txt = file_get_contents(ARCHIVO_VENTAS);
    $json = substr($txt, strpos($txt, "\n") + 1);
    return json_decode($json, true) ?: [];
}

function guardarVenta($venta) {
    $ventas = leerVentas();
    foreach ($ventas as $v) if ((string) $v['id'] === (string) $venta['id']) return; // ya estaba
    array_unshift($ventas, $venta);
    file_put_contents(ARCHIVO_VENTAS, "<?php exit; ?>\n" . json_encode($ventas, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
}
