<?php
// ============================================================
//  Configuración de la base de datos (ajusta según tu Laragon)
// ============================================================
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'cell_system');
define('DB_USER', 'root');
define('DB_PASS', '');          // <-- pon aquí la contraseña de MySQL si tiene

// URL base del proyecto (sin barra final). En Laragon normalmente:
// http://localhost/cell-system  o  http://cell-system.test
define('BASE_URL', '/cell-system');

date_default_timezone_set('America/Guatemala');
