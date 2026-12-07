<?php
// Configuración de SIGAU. Los valores por defecto sirven para XAMPP recién instalado.
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Acceso denegado.');
}
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'sigau');
define('DB_USER', 'root');
define('DB_PASS', '');            // XAMPP trae root sin contraseña
define('PRECIO_CREDITO', 45.00);  // costo por crédito (USD)
define('NOTA_APROBACION', 70);
define('MAX_INTENTOS', 5);        // intentos fallidos antes de bloquear la cuenta
