<?php
// ============================================================
//  Configuración
//  - En Laragon (local) usa los valores por defecto de abajo.
//  - En Railway / otro hosting toma las variables de entorno:
//      MYSQL_URL  (mysql://usuario:clave@host:puerto/base)
//    o bien MYSQLHOST, MYSQLPORT, MYSQLDATABASE, MYSQLUSER, MYSQLPASSWORD
//    y opcionalmente BASE_URL.
// ============================================================

$env = static function (string ...$keys): ?string {
    foreach ($keys as $k) {
        $v = getenv($k);
        if ($v !== false && $v !== '') return $v;
    }
    return null;
};

$db = [
    'host' => $env('MYSQLHOST', 'DB_HOST') ?? '127.0.0.1',
    'port' => $env('MYSQLPORT', 'DB_PORT') ?? '3306',
    'name' => $env('MYSQLDATABASE', 'DB_NAME') ?? 'cell_system',
    'user' => $env('MYSQLUSER', 'DB_USER') ?? 'root',
    'pass' => $env('MYSQLPASSWORD', 'DB_PASS') ?? '',   // <-- contraseña de MySQL local si tiene
];

// Si existe una URL de conexión completa, tiene prioridad.
if ($dbUrl = $env('MYSQL_URL', 'DATABASE_URL')) {
    $u = parse_url($dbUrl);
    if ($u && !empty($u['host'])) {
        $db['host'] = $u['host'];
        $db['port'] = (string)($u['port'] ?? 3306);
        $db['user'] = isset($u['user']) ? urldecode($u['user']) : $db['user'];
        $db['pass'] = isset($u['pass']) ? urldecode($u['pass']) : $db['pass'];
        $db['name'] = isset($u['path']) && trim($u['path'], '/') !== '' ? trim($u['path'], '/') : $db['name'];
    }
}

define('DB_HOST', $db['host']);
define('DB_PORT', $db['port']);
define('DB_NAME', $db['name']);
define('DB_USER', $db['user']);
define('DB_PASS', $db['pass']);

// URL base del proyecto (sin barra final).
// Se detecta sola: "/cell-system" en Laragon y "" en Railway.
// Puedes forzarla con la variable de entorno BASE_URL.
$baseUrl = $env('BASE_URL');
if ($baseUrl === null) {
    $root = str_replace('\\', '/', (string)realpath(__DIR__));
    $doc  = empty($_SERVER['DOCUMENT_ROOT']) ? '' : str_replace('\\', '/', (string)realpath($_SERVER['DOCUMENT_ROOT']));
    $onCloud = $env('RAILWAY_PROJECT_ID', 'RAILWAY_ENVIRONMENT_NAME', 'RAILWAY_ENVIRONMENT') !== null;
    $baseUrl = ($doc !== '' && stripos($root, $doc) === 0) ? substr($root, strlen($doc)) : ($onCloud ? '' : '/cell-system');
}
define('BASE_URL', rtrim($baseUrl, '/'));

unset($env, $db, $dbUrl, $u, $baseUrl, $root, $doc, $onCloud);

date_default_timezone_set('America/Guatemala');
