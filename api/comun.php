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

// ---- Registro de pagos (aprobados, pendientes y rechazados) ----
// Lo ve el vendedor en ventas.html y el comprador en historial.html.
// Se guarda dentro de un .php que corta al principio, así nadie lo puede leer desde el navegador.
define('ARCHIVO_VENTAS', __DIR__ . '/ventas-datos.php');

function leerVentas() {
    if (!file_exists(ARCHIVO_VENTAS)) return [];
    $txt = file_get_contents(ARCHIVO_VENTAS);
    $json = substr($txt, strpos($txt, "\n") + 1);
    return json_decode($json, true) ?: [];
}

function escribirVentas($ventas) {
    file_put_contents(ARCHIVO_VENTAS, "<?php exit; ?>\n" . json_encode($ventas, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
}

// Guarda un pago nuevo, o actualiza su estado si ya estaba (por ejemplo, pendiente -> aprobado)
function guardarVenta($venta) {
    $ventas = leerVentas();
    foreach ($ventas as $i => $v) {
        if ((string) $v['id'] === (string) $venta['id']) {
            $ventas[$i] = array_merge($v, $venta);
            escribirVentas($ventas);
            return;
        }
    }
    array_unshift($ventas, $venta);
    escribirVentas($ventas);
}

// Le pregunta a Mercado Pago por un pago (GET /v1/payments/{id}) y devuelve los datos que usamos
function consultarPago($id, $token) {
    $id = preg_replace('/\D/', '', (string) $id);
    if ($id === '') return null;
    $ch = curl_init("https://api.mercadopago.com/v1/payments/$id");
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => ["Authorization: Bearer $token"],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
    ]);
    $respuesta = curl_exec($ch);
    $codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $datos = json_decode($respuesta ?: '', true) ?: [];
    if ($codigo !== 200) return ['error' => $datos['message'] ?? 'No se pudo consultar el pago'];
    return normalizarPago($datos);
}

// Pasa un pago tal como lo devuelve Mercado Pago a los datos que usamos en la tienda
function normalizarPago($datos) {
    // Qué se compró: la lista de productos que informa Mercado Pago (additional_info.items).
    // Si no viene, lo deducimos del código de compra (solo sirve para un producto).
    $referencia = $datos['external_reference'] ?? '';
    $catalogo = [];
    foreach (productos() as $p) $catalogo[$p['id']] = $p;
    $items = [];
    foreach ($datos['additional_info']['items'] ?? [] as $it) {
        $p = $catalogo[$it['id'] ?? ''] ?? null;
        $items[] = [
            'id' => $it['id'] ?? null,
            'nombre' => $it['title'] ?? ($p['nombre'] ?? 'Producto'),
            'cantidad' => (int) ($it['quantity'] ?? 1),
            'precio' => (float) ($it['unit_price'] ?? ($p['precio'] ?? 0)),
            'emoji' => $p['emoji'] ?? '🛍️',
        ];
    }
    if (!$items && preg_match('/^mitienda-(.+)-\d+$/', $referencia, $m) && isset($catalogo[$m[1]])) {
        $p = $catalogo[$m[1]];
        $items[] = ['id' => $p['id'], 'nombre' => $p['nombre'], 'cantidad' => 1, 'precio' => (float) $p['precio'], 'emoji' => $p['emoji']];
    }
    if (!$items) $items[] = ['id' => null, 'nombre' => 'Producto', 'cantidad' => 1, 'precio' => 0, 'emoji' => '🛍️'];

    // Resumen para mostrar en una línea: "Producto Estrella × 2 · Pack Premium × 1"
    $resumen = implode(' · ', array_map(fn($i) => "{$i['nombre']} × {$i['cantidad']}", $items));
    $unico = count($items) === 1;

    return [
        'id' => $datos['id'] ?? null,
        'estado' => $datos['status'] ?? null,               // approved, pending, in_process, rejected...
        'detalle' => $datos['status_detail'] ?? null,       // accredited, pending_contingency, cc_rejected_...
        'monto' => $datos['transaction_amount'] ?? null,
        'moneda' => $datos['currency_id'] ?? null,
        'medio' => $datos['payment_method_id'] ?? null,
        'titular' => $datos['card']['cardholder']['name'] ?? null, // en pruebas: APRO, CONT, OTHE...
        'referencia' => $referencia,
        'fecha' => $datos['date_approved'] ?? ($datos['date_created'] ?? null),
        'items' => $items,
        'resumen' => $resumen,
        'producto' => [
            'id' => $unico ? $items[0]['id'] : 'carrito',
            'nombre' => $unico ? $items[0]['nombre'] : 'Carrito',
            'cantidad' => array_sum(array_column($items, 'cantidad')),
            'emoji' => $unico ? $items[0]['emoji'] : '🛒',
        ],
    ];
}

// Trae de Mercado Pago los últimos pagos de la cuenta (GET /v1/payments/search)
// y registra los que salieron de esta tienda, con cualquier estado.
// Así aparecen también los pendientes y rechazados aunque nadie haya visto su comprobante.
function sincronizarPagos($token) {
    if ($token === '') return;
    $ch = curl_init('https://api.mercadopago.com/v1/payments/search?' . http_build_query([
        'sort' => 'date_created', 'criteria' => 'desc', 'limit' => 100,
    ]));
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => ["Authorization: Bearer $token"],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
    ]);
    $datos = json_decode(curl_exec($ch) ?: '', true) ?: [];
    curl_close($ch);
    foreach ($datos['results'] ?? [] as $pago) {
        if (strpos($pago['external_reference'] ?? '', 'mitienda-') === 0) {
            guardarVenta(filaVenta(normalizarPago($pago)));
        }
    }
}

// Arma la fila que se guarda en el registro a partir de lo que devolvió consultarPago()
function filaVenta($pago) {
    return [
        'id' => $pago['id'],
        'fecha' => $pago['fecha'],
        'producto' => $pago['producto']['nombre'],
        'resumen' => $pago['resumen'],
        'items' => $pago['items'],
        'emoji' => $pago['producto']['emoji'],
        'cantidad' => $pago['producto']['cantidad'],
        'monto' => $pago['monto'],
        'moneda' => $pago['moneda'],
        'medio' => $pago['medio'],
        'titular' => $pago['titular'],
        'estado' => $pago['estado'],
        'detalle' => $pago['detalle'],
    ];
}

// Los pagos pendientes pueden cambiar (aprobarse o rechazarse): los volvemos a consultar
function refrescarPendientes($ventas, $token) {
    $cambio = false;
    foreach ($ventas as $i => $v) {
        if (in_array($v['estado'] ?? '', ['pending', 'in_process', 'authorized']) && $token !== '') {
            $pago = consultarPago($v['id'], $token);
            if ($pago && empty($pago['error']) && $pago['estado'] !== $v['estado']) {
                $ventas[$i] = array_merge($v, filaVenta($pago));
                $cambio = true;
            }
        }
    }
    if ($cambio) escribirVentas($ventas);
    return $ventas;
}
