<?php
// Devuelve las ventas registradas, para el panel del vendedor.
require __DIR__ . '/comun.php';
responder(200, leerVentas());
