<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

const UPLOAD_DIR = __DIR__ . '/../uploads';

/**
 * Restaura las imágenes de ejemplo (assets/img/{seed,photos,store}) en uploads/products
 * con el mismo nombre que usa install.php (seed-<carpeta>-<archivo>).
 * En hostings como Railway la carpeta uploads se vacía en cada despliegue;
 * esto las vuelve a copiar automáticamente. Solo trabaja si falta la marca .seed-ok.
 */
function restore_seed_images(): void
{
    $dir = UPLOAD_DIR . '/products';
    $mark = $dir . '/.seed-ok';
    if (is_file($mark)) return;
    foreach ([$dir, UPLOAD_DIR . '/receipts'] as $d) {
        if (!is_dir($d)) @mkdir($d, 0775, true);
    }
    foreach (['seed', 'photos', 'store'] as $folder) {
        foreach (glob(__DIR__ . '/../assets/img/' . $folder . '/*.{jpg,jpeg,png,webp,svg}', GLOB_BRACE) ?: [] as $src) {
            $dst = $dir . '/seed-' . $folder . '-' . basename($src);
            if (!is_file($dst)) @copy($src, $dst);
        }
    }
    @file_put_contents($mark, date('c'));
}
restore_seed_images();

// ------------------------------------------------------------
//  Base de datos
// ------------------------------------------------------------
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $ex) {
            http_response_code(500);
            echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><body style="margin:0;padding:16px">'
               . '<div style="font-family:sans-serif;max-width:640px;margin:24px auto;padding:20px;word-break:break-word;border:1px solid #f1c0c0;border-radius:12px;background:#fff5f5;box-sizing:border-box">'
               . '<h2 style="margin-top:0">No se pudo conectar a la base de datos</h2>'
               . '<p>Revisa <code>config.php</code> y ejecuta <a href="' . BASE_URL . '/install.php">install.php</a>.</p>'
               . '<small>' . htmlspecialchars($ex->getMessage()) . '</small></div>';
            exit;
        }
    }
    return $pdo;
}

// ------------------------------------------------------------
//  Utilidades generales
// ------------------------------------------------------------
function e(?string $v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . (str_starts_with($path, 'http') || str_starts_with($path, '/') ? $path : url($path)));
    exit;
}

function setting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (db()->query('SELECT k, v FROM settings') as $r) {
                $cache[$r['k']] = (string)$r['v'];
            }
        } catch (Throwable) {
        }
    }
    return $cache[$key] ?? $default;
}

function money(float|string|null $n): string
{
    return setting('currency', 'Q') . number_format((float)$n, 2, '.', ',');
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function old(string $key, string $default = ''): string
{
    return e($_POST[$key] ?? $default);
}

// ------------------------------------------------------------
//  CSRF
// ------------------------------------------------------------
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . csrf_token() . '">';
}

function csrf_check(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $t = $_POST['_csrf'] ?? '';
        if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
            http_response_code(419);
            exit('La sesión expiró. Vuelve atrás y recarga la página.');
        }
    }
}

// ------------------------------------------------------------
//  Autenticación
// ------------------------------------------------------------
function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['uid'])) {
            $st = db()->prepare('SELECT id, name, email, phone, role FROM users WHERE id = ?');
            $st->execute([$_SESSION['uid']]);
            $user = $st->fetch() ?: null;
        }
    }
    return $user;
}

function is_admin(): bool
{
    return (current_user()['role'] ?? '') === 'admin';
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        flash('warning', 'Inicia sesión para continuar.');
        redirect('login.php?next=' . urlencode($_SERVER['REQUEST_URI']));
    }
    return $u;
}

function require_admin(): array
{
    $u = current_user();
    if (!$u || $u['role'] !== 'admin') {
        flash('warning', 'Acceso solo para administradores.');
        redirect('login.php?next=' . urlencode($_SERVER['REQUEST_URI']));
    }
    return $u;
}

// ------------------------------------------------------------
//  Productos: precio, stock y batería
// ------------------------------------------------------------
function final_price(array $p): float
{
    $d = max(0, min(100, (float)$p['discount_percent']));
    return round((float)$p['price'] * (1 - $d / 100), 2);
}

/** Devuelve [texto, clase-css] según el stock disponible. */
function stock_label(int $stock): array
{
    return match (true) {
        $stock <= 0  => ['Agotado', 'stock-out'],
        $stock === 1 => ['¡Solo queda 1!', 'stock-last'],
        $stock <= 5  => ["Solo quedan $stock", 'stock-low'],
        default      => ["Disponible", 'stock-ok'],
    };
}

function battery_class(int $b): string
{
    return $b >= 85 ? 'bat-good' : ($b >= 70 ? 'bat-mid' : 'bat-low');
}

function condition_label(string $c): string
{
    return ['nuevo' => 'Nuevo', 'seminuevo' => 'Seminuevo', 'usado' => 'Usado'][$c] ?? $c;
}

function includes_list(?string $txt): array
{
    return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n|,/', (string)$txt))));
}

function product_image(array $p, string $class = ''): string
{
    if (!empty($p['image']) && is_file(UPLOAD_DIR . '/' . $p['image'])) {
        $kind = str_ends_with($p['image'], '.svg') ? 'is-art' : 'is-photo';
        return '<img src="' . e(url('uploads/' . $p['image'])) . '" alt="' . e($p['name']) . '" class="' . e(trim("$class $kind")) . '" loading="lazy">';
    }
    $icon = $p['icon'] ?? 'bi-phone';
    return '<div class="img-placeholder ' . e($class) . '"><i class="bi ' . e($icon) . '"></i></div>';
}

// ------------------------------------------------------------
//  Ficha técnica
// ------------------------------------------------------------
/** Campos de la ficha técnica según el tipo de producto: clave => [etiqueta, icono, ejemplo] */
function spec_fields(string $type): array
{
    if ($type === 'celular') {
        return [
            'pantalla'       => ['Pantalla', 'bi-phone', '6.8" Dynamic AMOLED 2X, 120 Hz'],
            'procesador'     => ['Procesador', 'bi-cpu', 'Snapdragon 8 Gen 3'],
            'camara'         => ['Cámara trasera', 'bi-camera', '200 MP + 50 MP + 12 MP'],
            'camara_frontal' => ['Cámara frontal', 'bi-person-bounding-box', '12 MP'],
            'video'          => ['Video', 'bi-camera-reels', '4K a 60 fps'],
            'bateria'        => ['Batería', 'bi-battery-full', '5000 mAh'],
            'carga'          => ['Carga', 'bi-lightning-charge', '45W rápida · 15W inalámbrica'],
            'sistema'        => ['Sistema operativo', 'bi-gear', 'Android 14 / iOS 17'],
            'red'            => ['Conectividad', 'bi-reception-4', '5G · Wi-Fi 6E · Bluetooth 5.3 · NFC'],
            'sim'            => ['SIM', 'bi-sim', 'Nano SIM + eSIM'],
            'resistencia'    => ['Resistencia', 'bi-droplet', 'IP68 agua y polvo'],
            'seguridad'      => ['Seguridad', 'bi-fingerprint', 'Face ID / huella en pantalla'],
            'peso'           => ['Peso', 'bi-feather', '221 g'],
            'dimensiones'    => ['Dimensiones', 'bi-rulers', '159.9 × 76.7 × 8.25 mm'],
        ];
    }
    return [
        'compatibilidad' => ['Compatible con', 'bi-phone', 'iPhone, Samsung Galaxy...'],
        'conector'       => ['Conector', 'bi-usb-c', 'USB-C'],
        'potencia'       => ['Potencia', 'bi-lightning-charge', '20W Power Delivery'],
        'longitud'       => ['Longitud', 'bi-rulers', '1 m'],
        'conectividad'   => ['Conectividad', 'bi-bluetooth', 'Bluetooth 5.3'],
        'bateria'        => ['Batería / autonomía', 'bi-battery-full', 'Hasta 6 h (30 h con estuche)'],
        'funciones'      => ['Funciones', 'bi-stars', 'Cancelación de ruido'],
        'resistencia'    => ['Resistencia', 'bi-droplet', 'IP54'],
    ];
}

/** Ficha técnica guardada (JSON). La clave "_extra" guarda "más características" (una por línea). */
function product_specs(array $p): array
{
    $s = json_decode((string)($p['specs'] ?? ''), true);
    return is_array($s) ? $s : [];
}

/** Datos llamativos para las tarjetas: [icono, texto]. Se sacan de la ficha técnica. */
function spec_highlights(array $p, int $max = 4): array
{
    $s = product_specs($p);
    $h = [];
    if (($p['type'] ?? '') === 'celular') {
        if (preg_match('/(\d+(?:\.\d+)?)\s*["”]/u', $s['pantalla'] ?? '', $m)) $h[] = ['bi-phone', $m[1] . '"'];
        if (preg_match('/(\d+)\s*MP/i', $s['camara'] ?? '', $m)) $h[] = ['bi-camera', $m[1] . ' MP'];
        if (preg_match('/(\d{4})\s*mAh/i', $s['bateria'] ?? '', $m)) $h[] = ['bi-battery-full', $m[1] . ' mAh'];
        if (!empty($p['storage'])) $h[] = ['bi-device-ssd', $p['storage']];
        if (stripos($s['red'] ?? '', '5G') !== false) $h[] = ['bi-reception-4', '5G'];
    } else {
        foreach (['potencia' => 'bi-lightning-charge', 'conector' => 'bi-usb-c', 'longitud' => 'bi-rulers', 'conectividad' => 'bi-bluetooth'] as $k => $icon) {
            if (!empty($s[$k])) $h[] = [$icon, mb_strimwidth($s[$k], 0, 22, '…')];
        }
    }
    return array_slice($h, 0, $max);
}

/**
 * Lista de características para la tarjeta de accesorios: [icono, texto], una por renglón.
 * Usa la ficha técnica y luego "más características" (_extra) para completar.
 */
function card_features(array $p, int $max = 4): array
{
    $s = product_specs($p);
    $order = [
        'potencia' => 'bi-lightning-charge', 'conector' => 'bi-usb-c', 'longitud' => 'bi-rulers',
        'conectividad' => 'bi-bluetooth', 'bateria' => 'bi-battery-full', 'funciones' => 'bi-stars',
        'compatibilidad' => 'bi-phone', 'resistencia' => 'bi-droplet',
    ];
    $f = [];
    foreach ($order as $k => $icon) {
        $v = trim((string)($s[$k] ?? ''));
        if ($v === '') continue;
        if ($k === 'compatibilidad') $v = 'Para ' . $v;
        if ($k === 'funciones') $v = trim(explode(',', $v)[0]);   // solo la función principal
        if ($k === 'longitud' && preg_match('/^\d/', $v)) $v = 'Largo ' . $v;
        $f[] = [$icon, $v];
    }
    foreach (preg_split('/\R/', (string)($s['_extra'] ?? '')) as $x) {
        if (trim($x) !== '') $f[] = ['bi-check2', trim($x)];
    }
    if (!$f && !empty($p['includes'])) {
        foreach (preg_split('/\R/', $p['includes']) as $x) if (trim($x) !== '') $f[] = ['bi-box-seam', 'Incluye ' . mb_strtolower(trim($x))];
    }
    return array_slice($f, 0, $max);
}

function whatsapp_link(string $text = ''): string
{
    $n = preg_replace('/\D/', '', setting('whatsapp'));
    return $n ? 'https://wa.me/' . $n . ($text !== '' ? '?text=' . rawurlencode($text) : '') : '';
}

/** Todas las fotos del producto: principal primero y luego la galería. */
function product_gallery(array $p): array
{
    $imgs = [];
    if (!empty($p['image']) && is_file(UPLOAD_DIR . '/' . $p['image'])) {
        $imgs[] = ['id' => 0, 'file' => $p['image']];
    }
    $st = db()->prepare('SELECT id, file FROM product_images WHERE product_id = ? ORDER BY sort, id');
    $st->execute([$p['id']]);
    foreach ($st as $r) {
        if (is_file(UPLOAD_DIR . '/' . $r['file'])) $imgs[] = $r;
    }
    return $imgs;
}

function delete_upload(?string $file): void
{
    if ($file && !str_contains($file, '..') && is_file(UPLOAD_DIR . '/' . $file)) {
        @unlink(UPLOAD_DIR . '/' . $file);
    }
}

function categories(): array
{
    static $c = null;
    return $c ??= db()->query('SELECT * FROM categories ORDER BY sort, name')->fetchAll();
}

// ------------------------------------------------------------
//  Estados de venta
// ------------------------------------------------------------
function status_badge(string $s): string
{
    $map = [
        'pendiente' => ['Pendiente', 'badge-soft-warning'],
        'pagado'    => ['Pagado', 'badge-soft-info'],
        'entregado' => ['Entregado', 'badge-soft-success'],
        'cancelado' => ['Cancelado', 'badge-soft-danger'],
    ];
    [$t, $c] = $map[$s] ?? [$s, 'badge-soft-secondary'];
    return '<span class="badge ' . $c . '">' . $t . '</span>';
}

function channel_badge(string $c): string
{
    return $c === 'online'
        ? '<span class="badge badge-soft-primary"><i class="bi bi-globe2 me-1"></i>En línea</span>'
        : '<span class="badge badge-soft-dark"><i class="bi bi-shop me-1"></i>Física</span>';
}

function payment_label(string $m): string
{
    return $m === 'transferencia'
        ? '<i class="bi bi-bank me-1"></i>Transferencia'
        : '<i class="bi bi-cash-coin me-1"></i>Efectivo';
}

// ------------------------------------------------------------
//  Ventas: crea la venta y descuenta stock de forma atómica
// ------------------------------------------------------------
/**
 * @param array<string,int> $items  "productoId:colorId" => cantidad (colorId 0 = sin color)
 * @param array $data               datos de la venta (cliente, canal, pago...)
 * @return array                    la venta creada (id, code, token)
 * @throws RuntimeException         si no hay stock suficiente o falta elegir color
 */
function create_sale(array $items, array $data): array
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $subtotal = 0.0;
        $total    = 0.0;
        $lines    = [];

        foreach ($items as $key => $qty) {
            $qty = (int)$qty;
            if ($qty <= 0) continue;
            [$pid, $cid] = item_key_parts((string)$key);
            $st = $pdo->prepare('SELECT * FROM products WHERE id = ? FOR UPDATE');
            $st->execute([$pid]);
            $p = $st->fetch();
            if (!$p || !$p['active']) {
                throw new RuntimeException('Un producto ya no está disponible.');
            }
            $color = null;
            $hasColors = (int)$pdo->query('SELECT COUNT(*) FROM product_colors WHERE product_id = ' . $pid)->fetchColumn() > 0;
            if ($hasColors) {
                if (!$cid) throw new RuntimeException("Elige un color para «{$p['name']}».");
                $sc = $pdo->prepare('SELECT * FROM product_colors WHERE id = ? AND product_id = ? FOR UPDATE');
                $sc->execute([$cid, $pid]);
                $color = $sc->fetch();
                if (!$color) throw new RuntimeException("El color elegido de «{$p['name']}» ya no existe.");
                $available = (int)$color['stock'];
            } else {
                $available = (int)$p['stock'];
            }
            $label = $p['name'] . ($color ? ' — ' . $color['name'] : '');
            if ($available < $qty) {
                throw new RuntimeException("«{$label}»: " . ($available > 0 ? "solo queda(n) $available unidad(es)." : 'está agotado.'));
            }
            $fp = final_price($p);
            $subtotal += (float)$p['price'] * $qty;
            $total    += $fp * $qty;
            $lines[] = [$p, $qty, $fp, $color, $label];
        }
        if (!$lines) {
            throw new RuntimeException('No hay productos en la venta.');
        }

        $code  = 'V' . date('ymd') . strtoupper(bin2hex(random_bytes(3)));
        $token = bin2hex(random_bytes(16));

        $pdo->prepare('INSERT INTO sales (code, token, user_id, customer_name, customer_phone, customer_email, channel,
                payment_method, status, delivery, address, notes, transfer_ref, receipt_file, subtotal, discount_total, total, created_by)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([
                $code, $token, $data['user_id'] ?? null, $data['customer_name'], $data['customer_phone'] ?? null,
                $data['customer_email'] ?? null, $data['channel'], $data['payment_method'], $data['status'] ?? 'pendiente',
                $data['delivery'] ?? 'retiro', $data['address'] ?? null, $data['notes'] ?? null,
                $data['transfer_ref'] ?? null, $data['receipt_file'] ?? null,
                $subtotal, $subtotal - $total, $total, $data['created_by'] ?? null,
            ]);
        $saleId = (int)$pdo->lastInsertId();

        $ins = $pdo->prepare('INSERT INTO sale_items (sale_id, product_id, color_id, product_name, unit_price, discount_percent, final_price, qty)
                              VALUES (?,?,?,?,?,?,?,?)');
        $upd = $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ?');
        $updColor = $pdo->prepare('UPDATE product_colors SET stock = stock - ? WHERE id = ?');
        foreach ($lines as [$p, $qty, $fp, $color, $label]) {
            $ins->execute([$saleId, $p['id'], $color['id'] ?? null, $label, $p['price'], $p['discount_percent'], $fp, $qty]);
            $upd->execute([$qty, $p['id']]);
            if ($color) $updColor->execute([$qty, $color['id']]);
        }

        $pdo->commit();
        return ['id' => $saleId, 'code' => $code, 'token' => $token];
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

/** Cambia el estado de una venta; si se cancela, devuelve el stock. */
function change_sale_status(int $saleId, string $status): void
{
    if (!in_array($status, ['pendiente', 'pagado', 'entregado', 'cancelado'], true)) return;
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT status FROM sales WHERE id = ? FOR UPDATE');
        $st->execute([$saleId]);
        $current = $st->fetchColumn();
        if ($current === false || $current === $status) {
            $pdo->commit();
            return;
        }
        if ($current === 'cancelado') {
            // Reactivar: vuelve a descontar stock (si hay)
            $items = $pdo->prepare('SELECT product_id, color_id, qty, product_name FROM sale_items WHERE sale_id = ? AND product_id IS NOT NULL');
            $items->execute([$saleId]);
            foreach ($items->fetchAll() as $it) {
                if ($it['color_id']) {
                    $s = $pdo->prepare('SELECT stock FROM product_colors WHERE id = ? FOR UPDATE');
                    $s->execute([$it['color_id']]);
                } else {
                    $s = $pdo->prepare('SELECT stock FROM products WHERE id = ? FOR UPDATE');
                    $s->execute([$it['product_id']]);
                }
                $left = $s->fetchColumn();
                if ($left !== false && (int)$left < (int)$it['qty']) {
                    throw new RuntimeException("No hay stock suficiente de «{$it['product_name']}» para reactivar la venta.");
                }
                $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ?')->execute([$it['qty'], $it['product_id']]);
                if ($it['color_id']) {
                    $pdo->prepare('UPDATE product_colors SET stock = stock - ? WHERE id = ?')->execute([$it['qty'], $it['color_id']]);
                }
            }
        } elseif ($status === 'cancelado') {
            $pdo->prepare('UPDATE products p JOIN sale_items i ON i.product_id = p.id
                           SET p.stock = p.stock + i.qty WHERE i.sale_id = ?')->execute([$saleId]);
            $pdo->prepare('UPDATE product_colors c JOIN sale_items i ON i.color_id = c.id
                           SET c.stock = c.stock + i.qty WHERE i.sale_id = ?')->execute([$saleId]);
        }
        $pdo->prepare('UPDATE sales SET status = ? WHERE id = ?')->execute([$status, $saleId]);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

// ------------------------------------------------------------
//  Subida de archivos (imágenes / comprobantes)
// ------------------------------------------------------------
function upload_file(string $field, string $subdir, bool $allowPdf = false): ?string
{
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    return store_upload($_FILES[$field], $subdir, $allowPdf);
}

/** Sube varios archivos de un input <input type="file" name="x[]" multiple>. */
function upload_files(string $field, string $subdir): array
{
    $saved = [];
    if (empty($_FILES[$field]['name']) || !is_array($_FILES[$field]['name'])) {
        return $saved;
    }
    foreach ($_FILES[$field]['name'] as $i => $_) {
        if ($_FILES[$field]['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
        $saved[] = store_upload([
            'name' => $_FILES[$field]['name'][$i], 'tmp_name' => $_FILES[$field]['tmp_name'][$i],
            'error' => $_FILES[$field]['error'][$i], 'size' => $_FILES[$field]['size'][$i],
        ], $subdir);
    }
    return $saved;
}

function store_upload(array $f, string $subdir, bool $allowPdf = false): string
{
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('La imagen es muy pesada (máx. 5 MB).');
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Error al subir el archivo.');
    }
    if ($f['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException('El archivo no debe superar 5 MB.');
    }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if ($allowPdf) {
        $allowed['application/pdf'] = 'pdf';
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Formato no permitido. Usa JPG, PNG, WEBP' . ($allowPdf ? ' o PDF' : '') . '.');
    }
    $dir = UPLOAD_DIR . '/' . $subdir;
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $name = bin2hex(random_bytes(10)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
        throw new RuntimeException('No se pudo guardar el archivo.');
    }
    return $subdir . '/' . $name;
}

/**
 * Descarga una imagen desde un enlace (por ejemplo, "Copiar dirección de imagen" en Google Imágenes)
 * y la guarda en uploads. Acepta enlaces http/https y también imágenes "data:image/...;base64,".
 */
function download_image(string $url, string $subdir): string
{
    $max = 5 * 1024 * 1024;
    $url = trim($url);
    $short = mb_strimwidth($url, 0, 60, '…');

    if (preg_match('#^data:image/[a-z+.-]+;base64,(.+)$#is', $url, $m)) {
        $data = base64_decode(preg_replace('/\s+/', '', $m[1]), true);
        if ($data === false) throw new RuntimeException('La imagen copiada no es válida.');
    } else {
        $data = '';
        $current = $url;
        for ($hop = 0; ; $hop++) {
            $parts = parse_url($current);
            if (!in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])) {
                throw new RuntimeException("Enlace no válido: $short");
            }
            // No permitir direcciones internas de la red (seguridad)
            $ips = gethostbynamel($parts['host']) ?: [];
            if (!$ips) throw new RuntimeException("No se encontró el sitio de la imagen: $short");
            foreach ($ips as $ip) {
                if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    throw new RuntimeException("Enlace no permitido: $short");
                }
            }
            $data = '';
            $ch = curl_init($current);
            curl_setopt_array($ch, [
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT        => 25,
                CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36',
                CURLOPT_HTTPHEADER     => ['Accept: image/avif,image/webp,image/png,image/jpeg,*/*;q=0.8'],
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_WRITEFUNCTION  => function ($ch, $chunk) use (&$data, $max) {
                    $data .= $chunk;
                    return strlen($data) > $max ? 0 : strlen($chunk);
                },
            ]);
            curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $redirect = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            $err = curl_errno($ch);
            curl_close($ch);

            if ($code >= 300 && $code < 400 && $redirect !== '' && $hop < 4) {
                $current = $redirect;
                continue;
            }
            if (strlen($data) > $max) throw new RuntimeException("La imagen pesa más de 5 MB: $short");
            if ($err || $code !== 200 || $data === '') {
                throw new RuntimeException("No se pudo descargar la imagen (el sitio no la permite o el enlace no es directo): $short");
            }
            break;
        }
    }

    if (strlen($data) > $max) throw new RuntimeException('La imagen pesa más de 5 MB.');
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($data);
    if (!isset($allowed[$mime])) {
        throw new RuntimeException("El enlace no es una imagen JPG, PNG o WEBP (copia la dirección de la imagen, no de la página): $short");
    }
    $dir = UPLOAD_DIR . '/' . $subdir;
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $name = bin2hex(random_bytes(10)) . '.' . $allowed[$mime];
    if (file_put_contents("$dir/$name", $data) === false) {
        throw new RuntimeException('No se pudo guardar la imagen.');
    }
    return "$subdir/$name";
}

// ------------------------------------------------------------
//  Carrito (en sesión): product_id => cantidad
// ------------------------------------------------------------
function cart(): array
{
    return $_SESSION['cart'] ?? [];
}

function cart_count(): int
{
    return array_sum(cart());
}

/** Clave de carrito/venta: "productoId:colorId" (colorId 0 = sin color). */
function item_key(int $pid, int $cid = 0): string
{
    return $pid . ':' . $cid;
}

/** @return array{0:int,1:int} [productoId, colorId] */
function item_key_parts(string $key): array
{
    $parts = explode(':', $key, 2);
    return [(int)$parts[0], (int)($parts[1] ?? 0)];
}

/** Productos del carrito con datos actuales y cantidades ajustadas al stock (del color, si aplica). */
function cart_lines(): array
{
    $lines = [];
    foreach (cart() as $key => $wanted) {
        [$pid, $cid] = item_key_parts((string)$key);
        $st = db()->prepare('SELECT p.*, c.icon, c.type FROM products p JOIN categories c ON c.id = p.category_id WHERE p.id = ?');
        $st->execute([$pid]);
        $p = $st->fetch();
        if (!$p) continue;
        $color = null;
        if ($cid) {
            $sc = db()->prepare('SELECT * FROM product_colors WHERE id = ? AND product_id = ?');
            $sc->execute([$cid, $pid]);
            $color = $sc->fetch() ?: null;
            if (!$color) continue;
            if ($color['image']) $p['image'] = $color['image'];
        }
        $available = $color ? (int)$color['stock'] : (int)$p['stock'];
        $qty = min((int)$wanted, max(0, $available));
        $fp  = final_price($p);
        $lines[] = ['key' => (string)$key, 'p' => $p, 'color' => $color, 'stock' => $available, 'qty' => $qty,
                    'wanted' => (int)$wanted, 'price' => $fp, 'total' => $fp * $qty];
    }
    return $lines;
}

// ------------------------------------------------------------
//  Colores
// ------------------------------------------------------------
/** Colores de un producto (con caché de todos los colores del catálogo). */
function product_colors(int $pid): array
{
    static $all = null;
    if ($all === null) {
        $all = [];
        foreach (db()->query('SELECT * FROM product_colors ORDER BY sort, id') as $c) {
            $all[(int)$c['product_id']][] = $c;
        }
    }
    return $all[$pid] ?? [];
}

/** El stock del producto es la suma del stock de sus colores (si tiene colores). */
function sync_color_stock(int $pid): void
{
    db()->prepare('UPDATE products SET stock = (SELECT COALESCE(SUM(stock),0) FROM product_colors WHERE product_id = ?)
                   WHERE id = ? AND EXISTS (SELECT 1 FROM product_colors WHERE product_id = ?)')->execute([$pid, $pid, $pid]);
}

/** Puntos de color para mostrar en tarjetas. */
/** Tono aproximado a partir del nombre del color (español o inglés). */
function color_hex_guess(string $name): string
{
    $n = mb_strtolower($name);
    $map = [
        'medianoche' => '#232a35', 'midnight' => '#232a35', 'grafito' => '#3a3a3c', 'graphite' => '#3a3a3c',
        'titanio natural' => '#c2bcae', 'natural' => '#c2bcae', 'titanio azul' => '#3f4a5a', 'blue titanium' => '#3f4a5a',
        'titanio negro' => '#2e2e30', 'titanium black' => '#2e2e30', 'titanio blanco' => '#e8e6e1', 'titanium gray' => '#8d8a84',
        'azul hielo' => '#b9d3ee', 'azul marino' => '#1f2a44', 'celeste' => '#b9d3ee', 'lavanda' => '#c9bfe6', 'lavender' => '#c9bfe6',
        'estelar' => '#f0ebe0', 'starlight' => '#f0ebe0', 'crema' => '#efe6d6', 'cream' => '#efe6d6', 'beige' => '#e8dcc6',
        'negro' => '#1d1d1f', 'black' => '#1d1d1f', 'blanco' => '#f5f5f7', 'white' => '#f5f5f7',
        'gris' => '#8d8a84', 'gray' => '#8d8a84', 'grey' => '#8d8a84', 'plata' => '#d9d9dc', 'silver' => '#d9d9dc', 'plateado' => '#d9d9dc',
        'azul' => '#3d5a80', 'blue' => '#3d5a80', 'verde' => '#4b5d45', 'green' => '#4b5d45', 'menta' => '#bfe3cf', 'mint' => '#bfe3cf',
        'rosado' => '#f4c7cd', 'rosa' => '#f4c7cd', 'pink' => '#f4c7cd', 'morado' => '#b8a6d9', 'violeta' => '#9b7fd1', 'purple' => '#b8a6d9',
        'dorado' => '#e3cfa6', 'oro' => '#e3cfa6', 'gold' => '#e3cfa6', 'rojo' => '#b3202a', 'red' => '#b3202a',
        'fucsia' => '#d6336c', 'coral' => '#f08070', 'turquesa' => '#3fb8af', 'teal' => '#3fb8af',
        'amarillo' => '#f4d35e', 'yellow' => '#f4d35e', 'naranja' => '#f08a3c', 'orange' => '#f08a3c', 'cafe' => '#6f4e37', 'café' => '#6f4e37',
    ];
    foreach ($map as $k => $hex) {          // las claves de 2 palabras van primero en el arreglo
        if (str_contains($n, $k)) return $hex;
    }
    return '#c7c7cc';
}

/**
 * Colores para mostrar en la tarjeta: los registrados por color o, si no hay,
 * los del campo de texto "color" (ej. "Negro" o "Negro, Blanco") con tono aproximado.
 */
function display_colors(array $p, array $dbColors): array
{
    if ($dbColors) return $dbColors;
    $out = [];
    foreach (preg_split('/\s*[,\/]\s*|\s+y\s+/u', trim((string)($p['color'] ?? ''))) as $name) {
        if ($name === '') continue;
        $out[] = ['name' => $name, 'hex' => color_hex_guess($name), 'stock' => (int)($p['stock'] ?? 1)];
    }
    return $out;
}

function color_dots(array $colors, int $max = 5): string
{
    if (!$colors) return '';
    $html = '<span class="color-dots">';
    foreach (array_slice($colors, 0, $max) as $c) {
        $html .= '<span class="dot-c' . ((int)$c['stock'] <= 0 ? ' out' : '') . '" style="background:' . e($c['hex']) . '" title="' . e($c['name']) . '"></span>';
    }
    if (count($colors) > $max) $html .= '<span class="more">+' . (count($colors) - $max) . '</span>';
    return $html . '</span>';
}
