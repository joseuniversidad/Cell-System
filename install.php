<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';

$log = [];
$ok  = true;
try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo->exec('USE `' . DB_NAME . '`');
    $log[] = 'Base de datos «' . DB_NAME . '» lista.';

    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(__DIR__ . '/database.sql'));
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
        $pdo->exec($stmt);
    }
    $log[] = 'Tablas creadas.';

    // Actualización: columna de ficha técnica para instalaciones anteriores
    $hasSpecs = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'specs'")->fetchColumn();
    if (!$hasSpecs) {
        $pdo->exec('ALTER TABLE products ADD COLUMN specs TEXT NULL AFTER description');
        $log[] = 'Se agregó la ficha técnica a los productos.';
    }
    $hasColorId = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS
                               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sale_items' AND COLUMN_NAME = 'color_id'")->fetchColumn();
    if (!$hasColorId) {
        $pdo->exec('ALTER TABLE sale_items ADD COLUMN color_id INT NULL AFTER product_id');
        $log[] = 'Se agregaron los colores a las ventas.';
    }

    // Categorías
    if (!$pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn()) {
        $cats = [
            ['Samsung', 'samsung', 'celular', 'bi-phone', 1],
            ['iPhone', 'iphone', 'celular', 'bi-apple', 2],
            ['Cables', 'cables', 'accesorio', 'bi-usb-c', 3],
            ['Cargadores', 'cargadores', 'accesorio', 'bi-lightning-charge', 4],
            ['Auriculares', 'auriculares', 'accesorio', 'bi-earbuds', 5],
            ['Otros accesorios', 'otros', 'accesorio', 'bi-bag', 6],
        ];
        $st = $pdo->prepare('INSERT INTO categories (name, slug, type, icon, sort) VALUES (?,?,?,?,?)');
        foreach ($cats as $c) $st->execute($c);
        $log[] = 'Categorías creadas.';
    }

    // Ajustes (Guatemala)
    $defaults = [
        'store_name'     => 'CellStore',
        'store_slogan'   => 'Celulares originales, accesorios y garantía real en Guatemala',
        'currency'       => 'Q',
        'phone'          => '+502 5555-0000',
        'whatsapp'       => '50255550000',
        'address'        => '6a. Avenida 12-34, Zona 10, Ciudad de Guatemala',
        'bank_name'      => 'Banco Industrial',
        'bank_account'   => '000-000000-0',
        'bank_type'      => 'Cuenta monetaria',
        'bank_holder'    => 'CellStore, S.A.',
        'bank_id'        => 'NIT 1234567-8',
    ];
    $st = $pdo->prepare('INSERT IGNORE INTO settings (k, v) VALUES (?, ?)');
    foreach ($defaults as $k => $v) $st->execute([$k, $v]);
    $log[] = 'Ajustes de la tienda configurados (moneda: Quetzales).';

    // Administrador
    if (!$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn()) {
        $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES (?,?,?, 'admin')")
            ->execute(['Administrador', 'admin@tienda.com', password_hash('admin123', PASSWORD_DEFAULT)]);
        $log[] = 'Administrador creado: <b>admin@tienda.com</b> / <b>admin123</b> (cámbiala luego).';
    }

    foreach (['uploads', 'uploads/products', 'uploads/receipts'] as $d) {
        if (!is_dir(__DIR__ . '/' . $d)) mkdir(__DIR__ . '/' . $d, 0775, true);
    }

    // Productos de ejemplo (precios en Quetzales), con fotos reales y ficha técnica
    if (!$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn()) {
        $cat = $pdo->query('SELECT slug, id FROM categories')->fetchAll(PDO::FETCH_KEY_PAIR);
        $products = [
            [
                'cat' => 'samsung', 'name' => 'Samsung Galaxy S24 Ultra', 'brand' => 'Samsung', 'storage' => '256 GB', 'ram' => '12 GB',
                'color' => 'Titanium Gray', 'cond' => 'nuevo', 'battery' => 100, 'price' => 9499, 'disc' => 10, 'stock' => 3, 'featured' => 1,
                'includes' => "Caja original\nCable USB-C\nHerramienta SIM\nGarantía 12 meses",
                'desc' => 'El Galaxy más poderoso: cámara de 200 MP con zoom espacial 100x, S Pen integrado, marco de titanio y Galaxy AI para traducir llamadas, editar fotos y resumir textos.',
                'photos' => ['s24-ultra'],
                'colors' => [['Titanium Gray', '#8d8a84', 2, 'store/s24-ultra.jpg'], ['Titanium Black', '#2e2e30', 1, 'seed/s24-ultra.svg']],
                'specs' => [
                    'pantalla' => '6.8" Dynamic AMOLED 2X QHD+, 120 Hz, 2600 nits', 'procesador' => 'Snapdragon 8 Gen 3 for Galaxy (4 nm)',
                    'camara' => '200 MP principal + 50 MP periscopio 5x + 12 MP ultra gran angular + 10 MP teleobjetivo 3x', 'camara_frontal' => '12 MP',
                    'video' => '8K a 30 fps · 4K a 120 fps', 'bateria' => '5000 mAh', 'carga' => '45W súper rápida · 15W inalámbrica · carga inversa',
                    'sistema' => 'Android 14 · One UI 6.1 con Galaxy AI', 'red' => '5G · Wi-Fi 7 · Bluetooth 5.3 · NFC', 'sim' => 'Nano SIM + eSIM',
                    'resistencia' => 'IP68 (agua y polvo)', 'seguridad' => 'Huella ultrasónica en pantalla · reconocimiento facial',
                    'peso' => '232 g', 'dimensiones' => '162.3 × 79 × 8.6 mm',
                    '_extra' => "S Pen integrado\nMarco de titanio\nCristal Gorilla Armor antirreflejo\nZoom espacial hasta 100x\n7 años de actualizaciones",
                ],
            ],
            [
                'cat' => 'samsung', 'name' => 'Samsung Galaxy A55 5G', 'brand' => 'Samsung', 'storage' => '128 GB', 'ram' => '8 GB',
                'color' => 'Azul hielo', 'cond' => 'nuevo', 'battery' => 100, 'price' => 3299, 'disc' => 0, 'stock' => 6, 'featured' => 0,
                'includes' => "Caja original\nCable USB-C\nForro transparente",
                'desc' => 'Diseño premium, precio inteligente. Marco de metal, pantalla de 120 Hz, resistencia al agua IP67 y 5G.',
                'photos' => ['a55'],
                'colors' => [['Azul hielo', '#b9d3ee', 4, 'seed/a55.svg'], ['Azul marino', '#1f2a44', 2, null]],
                'specs' => [
                    'pantalla' => '6.6" Super AMOLED FHD+, 120 Hz', 'procesador' => 'Exynos 1480 (4 nm)',
                    'camara' => '50 MP con estabilizador OIS + 12 MP ultra gran angular + 5 MP macro', 'camara_frontal' => '32 MP',
                    'video' => '4K a 30 fps', 'bateria' => '5000 mAh', 'carga' => '25W rápida', 'sistema' => 'Android 14 · One UI 6.1',
                    'red' => '5G · Wi-Fi 6 · Bluetooth 5.3 · NFC', 'sim' => 'Dual SIM (Nano)', 'resistencia' => 'IP67 (agua y polvo)',
                    'seguridad' => 'Huella en pantalla', 'peso' => '213 g', 'dimensiones' => '161.1 × 77.4 × 8.2 mm',
                    '_extra' => "Marco de aluminio\nSamsung Knox Vault\n4 actualizaciones de Android",
                ],
            ],
            [
                'cat' => 'samsung', 'name' => 'Samsung Galaxy S23 Ultra', 'brand' => 'Samsung', 'storage' => '256 GB', 'ram' => '12 GB',
                'color' => 'Verde', 'cond' => 'seminuevo', 'battery' => 91, 'price' => 5999, 'disc' => 15, 'stock' => 2, 'featured' => 1,
                'includes' => "Cable USB-C\nS Pen\nForro de regalo\nGarantía 3 meses",
                'desc' => 'Excelente estado, sin rayones. Cámara de 200 MP con zoom 10x y S Pen integrado. Liberado para Tigo y Claro.',
                'photos' => ['s23'],
                'specs' => [
                    'pantalla' => '6.8" Dynamic AMOLED 2X QHD+, 120 Hz', 'procesador' => 'Snapdragon 8 Gen 2 for Galaxy (4 nm)',
                    'camara' => '200 MP principal + 12 MP ultra gran angular + 10 MP teleobjetivo 3x + 10 MP teleobjetivo 10x', 'camara_frontal' => '12 MP',
                    'video' => '8K a 30 fps · 4K a 60 fps', 'bateria' => '5000 mAh', 'carga' => '45W súper rápida · 15W inalámbrica · carga inversa',
                    'sistema' => 'Android 14 · One UI 6', 'red' => '5G · Wi-Fi 6E · Bluetooth 5.3 · NFC', 'sim' => 'Nano SIM + eSIM',
                    'resistencia' => 'IP68 (agua y polvo)', 'seguridad' => 'Huella ultrasónica en pantalla · reconocimiento facial', 'peso' => '234 g',
                    'dimensiones' => '163.4 × 78.1 × 8.9 mm',
                    '_extra' => "S Pen integrado\nZoom espacial hasta 100x\nCristal Gorilla Glass Victus 2\nModo noche mejorado (Nightography)",
                ],
            ],
            [
                'cat' => 'iphone', 'name' => 'iPhone 15 Pro Max', 'brand' => 'Apple', 'storage' => '256 GB', 'ram' => '8 GB',
                'color' => 'Titanio azul', 'cond' => 'nuevo', 'battery' => 100, 'price' => 10999, 'disc' => 5, 'stock' => 2, 'featured' => 1,
                'includes' => "Caja original sellada\nCable USB-C\nGarantía 12 meses",
                'desc' => 'Titanio, chip A17 Pro y zoom 5x. El sistema de cámaras más avanzado de iPhone en un diseño ligero y resistente.',
                'photos' => ['iphone-15-pro', 'iphone-15-pro-2', 'iphone-15-pro-3'],
                'colors' => [['Titanio azul', '#3f4a5a', 1, 'store/iphone-15-pro.jpg'], ['Titanio natural', '#c2bcae', 1, 'seed/iphone-15-pro.svg']],
                'specs' => [
                    'pantalla' => '6.7" Super Retina XDR OLED, ProMotion 120 Hz, Always-On', 'procesador' => 'Chip A17 Pro (3 nm)',
                    'camara' => '48 MP principal + 12 MP ultra gran angular + 12 MP teleobjetivo 5x', 'camara_frontal' => '12 MP TrueDepth',
                    'video' => '4K a 60 fps · ProRes · Video espacial', 'bateria' => '4441 mAh · hasta 29 h de video',
                    'carga' => 'Carga rápida 20W+ · MagSafe 15W', 'sistema' => 'iOS 17 (actualizable)',
                    'red' => '5G · Wi-Fi 6E · Bluetooth 5.3 · NFC', 'sim' => 'Nano SIM + eSIM', 'resistencia' => 'IP68 (agua y polvo)',
                    'seguridad' => 'Face ID', 'peso' => '221 g', 'dimensiones' => '159.9 × 76.7 × 8.25 mm',
                    '_extra' => "Estructura de titanio\nBotón de Acción\nPuerto USB-C (USB 3)\nDynamic Island",
                ],
            ],
            [
                'cat' => 'iphone', 'name' => 'iPhone 14', 'brand' => 'Apple', 'storage' => '128 GB', 'ram' => '6 GB',
                'color' => 'Medianoche', 'cond' => 'seminuevo', 'battery' => 89, 'price' => 4799, 'disc' => 0, 'stock' => 1, 'featured' => 1,
                'includes' => "Cable Lightning\nCubo 20W\nForro y mica de regalo",
                'desc' => 'Face ID perfecto, batería al 89 %. Liberado de fábrica, funciona con cualquier compañía.',
                'photos' => ['iphone-14'],
                'specs' => [
                    'pantalla' => '6.1" Super Retina XDR OLED', 'procesador' => 'Chip A15 Bionic (GPU de 5 núcleos)',
                    'camara' => '12 MP principal + 12 MP ultra gran angular', 'camara_frontal' => '12 MP TrueDepth con autoenfoque',
                    'video' => '4K a 60 fps · Modo Cine · Modo Acción', 'bateria' => '3279 mAh · hasta 20 h de video',
                    'carga' => 'Carga rápida 20W · MagSafe 15W', 'sistema' => 'iOS 17 (actualizable)',
                    'red' => '5G · Wi-Fi 6 · Bluetooth 5.3 · NFC', 'sim' => 'Nano SIM + eSIM', 'resistencia' => 'IP68 (agua y polvo)',
                    'seguridad' => 'Face ID', 'peso' => '172 g', 'dimensiones' => '146.7 × 71.5 × 7.8 mm',
                    '_extra' => "Detección de choques\nModo Acción para video estable",
                ],
            ],
            [
                'cat' => 'iphone', 'name' => 'iPhone 13', 'brand' => 'Apple', 'storage' => '128 GB', 'ram' => '4 GB',
                'color' => 'Rosado', 'cond' => 'usado', 'battery' => 84, 'price' => 3399, 'disc' => 8, 'stock' => 2, 'featured' => 0,
                'includes' => "Cable Lightning\nMica de cristal",
                'desc' => 'Detalles mínimos de uso en los bordes. Todo funciona al 100 %.',
                'photos' => ['iphone-13'],
                'specs' => [
                    'pantalla' => '6.1" Super Retina XDR OLED', 'procesador' => 'Chip A15 Bionic',
                    'camara' => '12 MP principal + 12 MP ultra gran angular', 'camara_frontal' => '12 MP TrueDepth',
                    'video' => '4K a 60 fps · Modo Cine', 'bateria' => '3240 mAh · hasta 19 h de video',
                    'carga' => 'Carga rápida 20W · MagSafe 15W', 'sistema' => 'iOS 17 (actualizable)',
                    'red' => '5G · Wi-Fi 6 · Bluetooth 5.0 · NFC', 'sim' => 'Nano SIM + eSIM', 'resistencia' => 'IP68 (agua y polvo)',
                    'seguridad' => 'Face ID', 'peso' => '173 g', 'dimensiones' => '146.7 × 71.5 × 7.65 mm',
                    '_extra' => "Estilos fotográficos\nModo noche en todas las cámaras",
                ],
            ],
            [
                'cat' => 'cables', 'name' => 'Cable USB-C a Lightning 1 m', 'brand' => 'Apple', 'color' => 'Gris trenzado', 'price' => 129, 'disc' => 0, 'stock' => 25,
                'includes' => 'Cable', 'desc' => 'Carga rápida para iPhone con cubo de 20W o más.', 'photos' => ['cable-lightning'],
                'specs' => ['compatibilidad' => 'iPhone 5 al iPhone 14, iPad con Lightning, AirPods', 'conector' => 'USB-C a Lightning',
                            'potencia' => 'Carga rápida hasta 20W', 'longitud' => '1 m', '_extra' => "Transferencia de datos\nCable trenzado resistente"],
            ],
            [
                'cat' => 'cables', 'name' => 'Cable USB-C a USB-C 25W', 'brand' => 'Samsung', 'color' => 'Blanco', 'price' => 99, 'disc' => 10, 'stock' => 18,
                'includes' => 'Cable', 'desc' => 'Carga súper rápida para Samsung Galaxy, iPhone 15/16 y cualquier equipo USB-C.', 'photos' => ['cable-usbc'],
                'specs' => ['compatibilidad' => 'Samsung Galaxy, iPhone 15/16, iPad, laptops USB-C', 'conector' => 'USB-C a USB-C',
                            'potencia' => 'Hasta 25W (3A)', 'longitud' => '1 m', '_extra' => 'Compatible con Super Fast Charging'],
            ],
            [
                'cat' => 'cargadores', 'name' => 'Cubo cargador 20W USB-C', 'brand' => 'Apple', 'color' => 'Blanco', 'price' => 229, 'disc' => 0, 'stock' => 10, 'featured' => 1,
                'includes' => "Cubo cargador\nCaja original", 'desc' => 'Adaptador de corriente de 20W: carga tu iPhone al 50 % en unos 30 minutos.', 'photos' => ['cubo-20w'],
                'specs' => ['compatibilidad' => 'iPhone 8 en adelante, iPad, AirPods', 'conector' => '1 puerto USB-C',
                            'potencia' => '20W Power Delivery', '_extra' => "50 % de carga en ~30 min (iPhone)\nCompacto, ideal para viajar"],
            ],
            [
                'cat' => 'cargadores', 'name' => 'Cubo cargador 25W Super Fast', 'brand' => 'Samsung', 'color' => 'Blanco', 'price' => 199, 'disc' => 15, 'stock' => 4,
                'includes' => "Cubo cargador\nCable USB-C", 'desc' => 'Carga súper rápida 25W para Galaxy.', 'photos' => ['cubo-25w'],
                'specs' => ['compatibilidad' => 'Galaxy S, A y Note; otros equipos USB-C PD', 'conector' => '1 puerto USB-C',
                            'potencia' => '25W Super Fast Charging (PPS)', '_extra' => 'Protección contra sobrecarga y temperatura'],
            ],
            [
                'cat' => 'auriculares', 'name' => 'AirPods Pro (2.ª generación)', 'brand' => 'Apple', 'color' => 'Blanco', 'price' => 1899, 'disc' => 12, 'stock' => 3, 'featured' => 1,
                'includes' => "Estuche de carga MagSafe\nCable USB-C\nAlmohadillas S/M/L", 'desc' => 'Cancelación activa de ruido hasta 2 veces mejor y audio espacial personalizado.', 'photos' => ['buds-apple'],
                'specs' => ['compatibilidad' => 'iPhone, iPad, Mac (también Android por Bluetooth)', 'conectividad' => 'Bluetooth 5.3 · chip H2',
                            'bateria' => 'Hasta 6 h (30 h con estuche)', 'funciones' => 'Cancelación activa de ruido, modo ambiente adaptativo, audio espacial',
                            'resistencia' => 'IP54 (audífonos y estuche)', 'conector' => 'Estuche USB-C · MagSafe · Qi',
                            '_extra' => "Control táctil de volumen\nBúsqueda con la app Encontrar\nAltavoz en el estuche"],
            ],
            [
                'cat' => 'auriculares', 'name' => 'Galaxy Buds2 Pro', 'brand' => 'Samsung', 'color' => 'Grafito', 'price' => 1299, 'disc' => 0, 'stock' => 5,
                'includes' => "Estuche de carga\nCable USB-C\nAlmohadillas", 'desc' => 'Sonido Hi-Fi de 24 bits y cancelación de ruido inteligente.', 'photos' => ['buds-samsung'],
                'colors' => [['Grafito', '#3a3a3c', 3, 'seed/buds-samsung.svg'], ['Blanco', '#f2f2f2', 2, null]],
                'specs' => ['compatibilidad' => 'Android (óptimo en Galaxy), iPhone por Bluetooth', 'conectividad' => 'Bluetooth 5.3',
                            'bateria' => 'Hasta 5 h con ANC (18 h con estuche)', 'funciones' => 'Cancelación de ruido inteligente, audio Hi-Fi 24 bits, audio 360',
                            'resistencia' => 'IPX7', 'conector' => 'Estuche USB-C · carga inalámbrica',
                            '_extra' => "Detección de voz\nCambio automático entre dispositivos Galaxy"],
            ],
        ];

        $ins = $pdo->prepare('INSERT INTO products (category_id, name, brand, storage, ram, color, item_condition, battery_health,
                              includes, description, specs, price, discount_percent, stock, featured, image) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $gal = $pdo->prepare('INSERT INTO product_images (product_id, file, sort) VALUES (?,?,?)');
        // Imagen principal: ilustración limpia (fondo blanco). Galería: fotos reales.
        $copy = function (string $file): ?string {
            $src = __DIR__ . '/assets/img/' . $file;
            $dst = 'products/seed-' . str_replace('/', '-', $file);
            return is_file($src) && copy($src, __DIR__ . '/uploads/' . $dst) ? $dst : null;
        };
        foreach ($products as $p) {
            // 1) Foto profesional elegida por la tienda (assets/img/store), si existe
            $store = glob(__DIR__ . '/assets/img/store/' . $p['photos'][0] . '.{jpg,png,webp}', GLOB_BRACE);
            if ($store) {
                $files = ['store/' . basename($store[0])];
            } else {
                // 2) Ilustración limpia + fotos de Wikimedia Commons en la galería
                $files = ['seed/' . $p['photos'][0] . '.svg'];
                foreach ($p['photos'] as $ph) $files[] = "photos/$ph.jpg";
            }
            $photos = array_map($copy, $files);
            $ins->execute([
                $cat[$p['cat']], $p['name'], $p['brand'], $p['storage'] ?? null, $p['ram'] ?? null, $p['color'], $p['cond'] ?? 'nuevo',
                $p['battery'] ?? null, $p['includes'], $p['desc'], json_encode($p['specs'], JSON_UNESCAPED_UNICODE),
                $p['price'], $p['disc'], $p['stock'], $p['featured'] ?? 0, $photos[0],
            ]);
            $pid = (int)$pdo->lastInsertId();
            // Colores con su propio stock (el stock del producto es la suma)
            if (!empty($p['colors'])) {
                $ic = $pdo->prepare('INSERT INTO product_colors (product_id, name, hex, stock, image, sort) VALUES (?,?,?,?,?,?)');
                foreach ($p['colors'] as $i => [$cn, $hex, $cs, $cimg]) {
                    $ic->execute([$pid, $cn, $hex, $cs, $cimg ? $copy($cimg) : null, $i]);
                }
                $pdo->prepare('UPDATE products SET stock = ?, color = ? WHERE id = ?')
                    ->execute([array_sum(array_column($p['colors'], 2)), implode(', ', array_column($p['colors'], 0)), $pid]);
            }
            foreach (array_slice(array_filter($photos), 1) as $i => $f) $gal->execute([$pid, $f, $i]);
        }
        $log[] = 'Productos de ejemplo agregados con fotos reales y ficha técnica.';
    }
} catch (Throwable $ex) {
    $ok = false;
    $log[] = '<span style="color:#c0392b">Error: ' . htmlspecialchars($ex->getMessage()) . '</span>';
}
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Instalación</title>
<style>
 body{font-family:system-ui,Segoe UI,sans-serif;background:#0f172a;color:#e2e8f0;display:grid;place-items:center;min-height:100vh;margin:0;padding:16px}
 .card{background:#fff;color:#0f172a;border-radius:16px;padding:32px;max-width:560px;width:100%;box-shadow:0 20px 50px rgba(0,0,0,.35)}
 li{margin:6px 0} a.btn{display:inline-block;margin-top:16px;margin-right:8px;padding:10px 18px;border-radius:10px;background:#4f46e5;color:#fff;text-decoration:none}
 a.btn.alt{background:#0f172a}
</style>
</head>
<body>
<div class="card">
  <h2 style="margin-top:0"><?= $ok ? '✅ Instalación completada' : '❌ Instalación con errores' ?></h2>
  <ul><?php foreach ($log as $l): ?><li><?= $l ?></li><?php endforeach; ?></ul>
  <?php if ($ok): ?>
    <p><b>Importante:</b> por seguridad, elimina o renombra <code>install.php</code> cuando termines.</p>
    <a class="btn" href="<?= BASE_URL ?>/">Ir a la tienda</a>
    <a class="btn alt" href="<?= BASE_URL ?>/admin/">Panel de administración</a>
  <?php else: ?>
    <p>Revisa los datos de conexión en <code>config.php</code> y recarga esta página.</p>
  <?php endif; ?>
</div>
</body>
</html>
