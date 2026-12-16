<?php
require __DIR__ . '/comun.php';
responder(200, ['mercadoPagoConfigurado' => $TOKEN !== '']);
