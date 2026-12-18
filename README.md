# Integración de Mercado Pago – Checkout Pro

Tienda de prueba en PHP (XAMPP) que hace el flujo completo de Checkout Pro:

1. **Inicio de la operación**: el usuario agrega productos al carrito y toca "Pagar con Mercado Pago" (`index.html` + `app.js`).
2. **Creación de la preferencia**: `api/crear-pago.php` hace `POST https://api.mercadopago.com/checkout/preferences` con todos los ítems del carrito (título, cantidad, precio, moneda; el precio sale de `productos.json`), las `back_urls` y una `external_reference`.
3. **Generación del enlace**: Mercado Pago devuelve la preferencia con su `init_point`.
4. **Redirección**: el navegador va al `init_point` (entorno de Checkout Pro).
5. **Operación de prueba**: se paga con un usuario comprador de prueba y una tarjeta de prueba.
6. **Comprobación del resultado**: la tienda busca el pago con `api/buscar-pago.php` (`GET /v1/payments/search` por `external_reference`) y `api/verificar-pago.php` consulta `GET https://api.mercadopago.com/v1/payments/{id}` para confirmar el `status` real del pago. `resultado.html` muestra qué se compró y el comprobante.

Extras:
- `ventas.html`: panel del vendedor (botón "Soy vendedor") con todos los pagos: aprobados, pendientes y rechazados, con el motivo (`status_detail`). Trae los pagos recientes con `GET /v1/payments/search` y vuelve a consultar los pendientes.
- `historial.html`: historial de compras del comprador (botón "Mis compras"), con los mismos estados.
- `estados.js`: textos y colores de cada estado y motivo de pago.

## Credenciales
- Copiar `api/config.example.php` como `api/config.php` y pegar el **Access Token** del usuario **vendedor** de prueba.
- `api/config.php` está excluido del repositorio en `.gitignore`. Nunca se suben tokens ni contraseñas.
- El precio se toma del servidor (`api/productos.json`), no del navegador.

## Cómo correrlo
1. Copiar la carpeta en `C:\xampp\htdocs\mi-pagina` y prender Apache en XAMPP.
2. Abrir http://localhost/mi-pagina/

## Documentación usada
- Checkout Pro: https://www.mercadopago.com.ar/developers/es/docs/checkout-pro/landing
- Crear preferencia: https://www.mercadopago.com.ar/developers/es/reference/preferences/_checkout_preferences/post
- Obtener pago: https://www.mercadopago.com.ar/developers/es/reference/payments/_payments_id/get
- Buscar pagos: https://www.mercadopago.com.ar/developers/es/reference/payments/_payments_search/get
- Cuentas y tarjetas de prueba: https://www.mercadopago.com.ar/developers/es/docs/checkout-pro/additional-content/your-integrations/test/accounts
