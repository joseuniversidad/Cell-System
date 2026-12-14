<?php
require __DIR__ . '/../includes/bootstrap.php';
require_admin();
csrf_check();

$id = (int)($_GET['id'] ?? 0);
$p = [
    'category_id' => '', 'name' => '', 'brand' => '', 'storage' => '', 'ram' => '', 'color' => '',
    'item_condition' => 'nuevo', 'battery_health' => '', 'includes' => '', 'description' => '',
    'price' => '', 'discount_percent' => '0', 'stock' => '1', 'image' => null, 'featured' => 0, 'active' => 1,
];
if ($id) {
    $st = db()->prepare('SELECT * FROM products WHERE id = ?');
    $st->execute([$id]);
    $p = $st->fetch();
    if (!$p) {
        flash('danger', 'Producto no encontrado.');
        redirect('admin/productos.php');
    }
}
$cats = categories();
$catTypes = array_column($cats, 'type', 'id');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = fn(string $k) => trim((string)($_POST[$k] ?? ''));
    $data = [
        'category_id'      => (int)$in('category_id'),
        'name'             => $in('name'),
        'brand'            => $in('brand') ?: null,
        'storage'          => $in('storage') ?: null,
        'ram'              => $in('ram') ?: null,
        'color'            => $in('color') ?: null,
        'item_condition'   => in_array($in('item_condition'), ['nuevo', 'seminuevo', 'usado'], true) ? $in('item_condition') : 'nuevo',
        'battery_health'   => $in('battery_health') === '' ? null : (int)$in('battery_health'),
        'includes'         => $in('includes') ?: null,
        'description'      => $in('description') ?: null,
        'price'            => (float)str_replace(',', '', $in('price')),
        'discount_percent' => (float)$in('discount_percent'),
        'stock'            => (int)$in('stock'),
        'featured'         => isset($_POST['featured']) ? 1 : 0,
        'active'           => isset($_POST['active']) ? 1 : 0,
    ];
    $isPhone = ($catTypes[$data['category_id']] ?? '') === 'celular';

    // Ficha técnica: solo los campos del tipo elegido
    $group = $isPhone ? 'celular' : 'accesorio';
    $specs = [];
    foreach (spec_fields($group) as $k => $_) {
        $v = trim((string)($_POST['specs'][$group][$k] ?? ''));
        if ($v !== '') $specs[$k] = mb_substr($v, 0, 250);
    }
    $extra = trim((string)($_POST['specs_extra'] ?? ''));
    if ($extra !== '') $specs['_extra'] = mb_substr($extra, 0, 2000);
    $data['specs'] = $specs ? json_encode($specs, JSON_UNESCAPED_UNICODE) : null;
    if (!$isPhone) {
        $data['battery_health'] = null;
        $data['ram'] = null;
    }

    if (!isset($catTypes[$data['category_id']])) $errors[] = 'Selecciona una categoría.';
    if ($data['name'] === '') $errors[] = 'El nombre es obligatorio.';
    if ($data['price'] <= 0) $errors[] = 'El precio debe ser mayor que 0.';
    if ($data['discount_percent'] < 0 || $data['discount_percent'] > 90) $errors[] = 'El descuento debe estar entre 0 % y 90 %.';
    if ($data['stock'] < 0) $errors[] = 'El stock no puede ser negativo.';
    if ($data['battery_health'] !== null && ($data['battery_health'] < 1 || $data['battery_health'] > 100)) $errors[] = 'La batería debe estar entre 1 % y 100 %.';

    // Colores disponibles (cada uno con su stock y foto opcional)
    $colorRows = [];
    foreach ((array)($_POST['colors'] ?? []) as $idx => $c) {
        $cname = trim((string)($c['name'] ?? ''));
        $cidOld = (int)($c['id'] ?? 0);
        if (!empty($c['remove'])) { if ($cidOld) $colorRows[] = ['id' => $cidOld, 'remove' => true]; continue; }
        if ($cname === '') continue;
        $hex = preg_match('/^#[0-9a-f]{6}$/i', (string)($c['hex'] ?? '')) ? strtolower($c['hex']) : '#cccccc';
        $cstock = (int)($c['stock'] ?? 0);
        if ($cstock < 0) $errors[] = "El stock del color «{$cname}» no puede ser negativo.";
        $colorRows[] = ['id' => $cidOld, 'idx' => (string)$idx, 'name' => mb_substr($cname, 0, 60), 'hex' => $hex, 'stock' => max(0, $cstock)];
    }
    $activeColors = array_filter($colorRows, fn($r) => empty($r['remove']));
    if ($activeColors) {
        $data['stock'] = array_sum(array_column($activeColors, 'stock'));
        $data['color'] = mb_substr(implode(', ', array_column($activeColors, 'name')), 0, 60);
    }

    $galleryNew = [];
    if (!$errors) {
        $urlImgs = [];
        try {
            $newImg = upload_file('image', 'products');
            $galleryNew = upload_files('gallery', 'products');

            // Fotos desde enlaces (Google Imágenes: clic derecho > Copiar dirección de imagen)
            $links = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)($_POST['image_urls'] ?? ''))));
            foreach (array_slice($links, 0, 10) as $link) {
                $urlImgs[] = download_image($link, 'products');
            }

            if (!$newImg && $urlImgs && isset($_POST['url_as_main'])) {
                // La primera foto del enlace pasa a ser la principal; la anterior se conserva en la galería
                $newImg = array_shift($urlImgs);
                if (!empty($p['image']) && !isset($_POST['remove_image'])) {
                    array_unshift($urlImgs, $p['image']);
                    $p['image'] = null;
                }
            }
            $galleryNew = array_merge($galleryNew, $urlImgs);

            if ($newImg) {
                delete_upload($p['image'] ?? null);
                $data['image'] = $newImg;
            } elseif (isset($_POST['remove_image']) && !empty($p['image'])) {
                delete_upload($p['image']);
                $data['image'] = null;
            }
        } catch (RuntimeException $ex) {
            $errors[] = $ex->getMessage();
            foreach (array_merge($galleryNew, $urlImgs) as $g) {
                if ($g !== ($p['image'] ?? null)) delete_upload($g);
            }
            if (!empty($newImg)) delete_upload($newImg);
        }
    }

    if (!$errors) {
        $cols = array_keys($data);
        if ($id) {
            $set = implode(', ', array_map(fn($c) => "$c = ?", $cols));
            db()->prepare("UPDATE products SET $set WHERE id = ?")->execute([...array_values($data), $id]);
            flash('success', 'Producto actualizado.');
        } else {
            $ph = implode(',', array_fill(0, count($cols), '?'));
            db()->prepare('INSERT INTO products (' . implode(',', $cols) . ") VALUES ($ph)")->execute(array_values($data));
            $id = (int)db()->lastInsertId();
            flash('success', 'Producto publicado en la tienda.');
        }

        // Galería: quitar las marcadas y agregar las nuevas
        $remove = array_map('intval', (array)($_POST['remove_gallery'] ?? []));
        if ($remove) {
            $in = implode(',', $remove);
            $st = db()->prepare("SELECT file FROM product_images WHERE product_id = ? AND id IN ($in)");
            $st->execute([$id]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $file) delete_upload($file);
            db()->prepare("DELETE FROM product_images WHERE product_id = ? AND id IN ($in)")->execute([$id]);
        }
        $ins = db()->prepare('INSERT INTO product_images (product_id, file, sort) VALUES (?, ?, ?)');
        foreach ($galleryNew as $i => $file) $ins->execute([$id, $file, time() + $i]);

        // Si no hay foto principal, usar la primera de la galería
        // Guardar colores
        $colorImgErrors = [];
        foreach ($colorRows as $r) {
            if (!empty($r['remove'])) {
                $old = db()->prepare('SELECT image FROM product_colors WHERE id = ? AND product_id = ?');
                $old->execute([$r['id'], $id]);
                $oldImg = $old->fetchColumn();
                // Solo borrar el archivo si no lo usa también la foto principal o la galería
                if ($oldImg && $oldImg !== ($data['image'] ?? $p['image'] ?? null)) {
                    $inGal = db()->prepare('SELECT COUNT(*) FROM product_images WHERE file = ?');
                    $inGal->execute([$oldImg]);
                    if (!$inGal->fetchColumn()) delete_upload($oldImg);
                }
                db()->prepare('DELETE FROM product_colors WHERE id = ? AND product_id = ?')->execute([$r['id'], $id]);
                continue;
            }
            $img = null;
            try {
                $f = $_FILES['color_image'] ?? null;
                if ($f && isset($f['error'][$r['idx']]) && $f['error'][$r['idx']] !== UPLOAD_ERR_NO_FILE) {
                    $img = store_upload([
                        'name' => $f['name'][$r['idx']], 'tmp_name' => $f['tmp_name'][$r['idx']],
                        'error' => $f['error'][$r['idx']], 'size' => $f['size'][$r['idx']],
                    ], 'products');
                }
            } catch (RuntimeException $ex) {
                $colorImgErrors[] = "Foto del color «{$r['name']}»: " . $ex->getMessage();
            }
            if ($r['id']) {
                $sql = 'UPDATE product_colors SET name = ?, hex = ?, stock = ?' . ($img ? ', image = ?' : '') . ' WHERE id = ? AND product_id = ?';
                $args = [$r['name'], $r['hex'], $r['stock']];
                if ($img) $args[] = $img;
                array_push($args, $r['id'], $id);
                db()->prepare($sql)->execute($args);
            } else {
                db()->prepare('INSERT INTO product_colors (product_id, name, hex, stock, image, sort) VALUES (?,?,?,?,?,?)')
                    ->execute([$id, $r['name'], $r['hex'], $r['stock'], $img, (int)$r['idx'] + 100]);
            }
        }
        sync_color_stock($id);
        foreach ($colorImgErrors as $ce) flash('warning', $ce);

        $currentImg = array_key_exists('image', $data) ? $data['image'] : ($p['image'] ?? null);
        if (empty($currentImg)) {
            $st = db()->prepare('SELECT id, file FROM product_images WHERE product_id = ? ORDER BY sort, id LIMIT 1');
            $st->execute([$id]);
            if ($first = $st->fetch()) {
                db()->prepare('UPDATE products SET image = ? WHERE id = ?')->execute([$first['file'], $id]);
                db()->prepare('DELETE FROM product_images WHERE id = ?')->execute([$first['id']]);
            } else {
                // Sin foto principal: usar la foto del primer color que tenga
                $st = db()->prepare('SELECT image FROM product_colors WHERE product_id = ? AND image IS NOT NULL ORDER BY sort, id LIMIT 1');
                $st->execute([$id]);
                if ($ci = $st->fetchColumn()) db()->prepare('UPDATE products SET image = ? WHERE id = ?')->execute([$ci, $id]);
            }
        }
        redirect('admin/productos.php');
    }
    $p = array_merge($p, $data, ['image' => $p['image']]);
}

$pageTitle = $id ? 'Editar producto' : 'Nuevo producto';
require __DIR__ . '/partials/header.php';
$v = fn(string $k) => e((string)($p[$k] ?? ''));
?>
<?php if ($errors): ?>
  <div class="alert alert-danger rounded-4 border-0"><ul class="mb-0"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="row g-4">
  <?= csrf_field() ?>
  <div class="col-xl-8">
    <div class="panel p-4 mb-4">
      <h6 class="fw-bold mb-3">Información general</h6>
      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label">Categoría *</label>
          <select name="category_id" id="category_id" class="form-select" required>
            <option value="">Selecciona...</option>
            <?php foreach ($cats as $c): ?>
              <option value="<?= $c['id'] ?>" data-type="<?= e($c['type']) ?>" <?= (int)$p['category_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-6"><label class="form-label">Marca</label><input name="brand" class="form-control" value="<?= $v('brand') ?>" placeholder="Samsung, Apple..."></div>
        <div class="col-12"><label class="form-label">Nombre del producto *</label><input name="name" class="form-control" required value="<?= $v('name') ?>" placeholder="Ej. iPhone 14 Pro 128 GB"></div>
        <div class="col-md-4"><label class="form-label">Almacenamiento</label><input name="storage" class="form-control" value="<?= $v('storage') ?>" placeholder="128 GB"></div>
        <div class="col-md-4 phone-only"><label class="form-label">RAM</label><input name="ram" class="form-control" value="<?= $v('ram') ?>" placeholder="8 GB"></div>
        <div class="col-md-4"><label class="form-label">Color</label><input name="color" class="form-control" value="<?= $v('color') ?>"></div>
        <div class="col-md-4">
          <label class="form-label">Condición</label>
          <select name="item_condition" class="form-select">
            <?php foreach (['nuevo' => 'Nuevo', 'seminuevo' => 'Seminuevo', 'usado' => 'Usado'] as $k => $l): ?>
              <option value="<?= $k ?>" <?= $p['item_condition'] === $k ? 'selected' : '' ?>><?= $l ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12"><label class="form-label">Descripción</label><textarea name="description" rows="3" class="form-control"><?= $v('description') ?></textarea></div>
      </div>
    </div>

    <div class="panel p-4 mb-4 phone-only">
      <h6 class="fw-bold mb-3"><i class="bi bi-battery-half me-1"></i>Salud de la batería</h6>
      <div class="row g-3 align-items-center">
        <div class="col-md-5">
          <div class="input-group">
            <input type="number" name="battery_health" id="battery_health" min="1" max="100" class="form-control" value="<?= $v('battery_health') ?>" placeholder="Ej. 89">
            <span class="input-group-text">%</span>
          </div>
          <div class="small text-muted mt-1">Déjalo vacío si no aplica.</div>
        </div>
        <div class="col-md-7">
          <div id="batteryPreview" class="battery battery-lg bat-good"><span class="bar"><span class="fill d-block" style="width:0"></span></span><span class="val">—</span></div>
        </div>
      </div>
    </div>

    <?php
      // Colores: los guardados, o los enviados si hubo un error de validación
      $formColors = $_SERVER['REQUEST_METHOD'] === 'POST'
          ? array_values(array_filter($colorRows ?? [], fn($r) => empty($r['remove'])))
          : ($id ? product_colors($id) : []);
      $presets = ['Negro' => '#1d1d1f', 'Blanco' => '#f5f5f7', 'Azul' => '#3d5a80', 'Titanio natural' => '#c2bcae',
                  'Titanio azul' => '#3f4a5a', 'Gris' => '#8d8a84', 'Verde' => '#4b5d45', 'Rosado' => '#f4c7cd',
                  'Morado' => '#b8a6d9', 'Dorado' => '#e3cfa6', 'Rojo' => '#b3202a', 'Crema' => '#efe6d6'];
    ?>
    <div class="panel p-4 mb-4" id="colorsPanel">
      <h6 class="fw-bold mb-1"><i class="bi bi-palette me-1"></i>Colores disponibles</h6>
      <div class="small text-muted mb-3">Agrega cada color con sus unidades. El cliente elegirá el color al comprar y el
        «¡Solo queda 1!» se calcula por color. Si no agregas colores, se usa el stock general.</div>
      <div id="colorRows" class="d-grid gap-2">
        <?php foreach ($formColors as $i => $c): $key = $c['id'] ? 'e' . (int)$c['id'] : 'n' . $i; ?>
          <div class="color-row" data-row>
            <input type="hidden" name="colors[<?= $key ?>][id]" value="<?= (int)$c['id'] ?>">
            <input type="color" name="colors[<?= $key ?>][hex]" value="<?= e($c['hex']) ?>" class="form-control form-control-color" title="Tono">
            <input name="colors[<?= $key ?>][name]" value="<?= e($c['name']) ?>" class="form-control" placeholder="Nombre del color" list="colorPresets" required>
            <input type="number" name="colors[<?= $key ?>][stock]" value="<?= (int)$c['stock'] ?>" min="0" class="form-control" title="Unidades" data-color-stock>
            <label class="btn btn-dark-soft btn-sm mb-0 color-photo" title="Foto de este color">
              <?php if (!empty($c['image'])): ?><img src="<?= e(url('uploads/' . $c['image'])) ?>" alt=""><?php else: ?><i class="bi bi-camera"></i><?php endif; ?>
              <input type="file" name="color_image[<?= $key ?>]" accept="image/jpeg,image/png,image/webp" hidden>
            </label>
            <label class="btn btn-dark-soft btn-sm mb-0 text-danger" title="Quitar color">
              <input type="checkbox" name="colors[<?= $key ?>][remove]" value="1" hidden data-remove><i class="bi bi-trash3"></i>
            </label>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="d-flex flex-wrap gap-2 mt-3 align-items-center">
        <button type="button" class="btn btn-soft btn-sm" id="addColor"><i class="bi bi-plus-lg me-1"></i>Agregar color</button>
        <span class="small text-muted" id="colorTotal"></span>
      </div>
      <datalist id="colorPresets">
        <?php foreach ($presets as $n => $h): ?><option value="<?= e($n) ?>" data-hex="<?= $h ?>"></option><?php endforeach; ?>
      </datalist>
      <template id="colorTpl">
        <div class="color-row" data-row>
          <input type="hidden" name="colors[__K__][id]" value="0">
          <input type="color" name="colors[__K__][hex]" value="#1d1d1f" class="form-control form-control-color" title="Tono">
          <input name="colors[__K__][name]" class="form-control" placeholder="Nombre del color" list="colorPresets" required>
          <input type="number" name="colors[__K__][stock]" value="1" min="0" class="form-control" title="Unidades" data-color-stock>
          <label class="btn btn-dark-soft btn-sm mb-0 color-photo" title="Foto de este color"><i class="bi bi-camera"></i>
            <input type="file" name="color_image[__K__]" accept="image/jpeg,image/png,image/webp" hidden></label>
          <button type="button" class="btn btn-dark-soft btn-sm text-danger" data-del title="Quitar color"><i class="bi bi-trash3"></i></button>
        </div>
      </template>
    </div>

    <?php $sp = product_specs($p); ?>
    <div class="panel p-4 mb-4">
      <h6 class="fw-bold mb-1"><i class="bi bi-list-check me-1"></i>Ficha técnica (características)</h6>
      <div class="small text-muted mb-3">Llena lo que aplique; lo que dejes vacío no se muestra. Los datos de pantalla, cámara, batería y 5G aparecen destacados en la tarjeta del producto.</div>
      <?php foreach (['celular' => 'phone-only', 'accesorio' => 'acc-only'] as $grp => $cls): ?>
        <div class="row g-3 <?= $cls ?>">
          <?php foreach (spec_fields($grp) as $k => [$label, $icon, $ph]): ?>
            <div class="col-md-6">
              <label class="form-label"><i class="bi <?= $icon ?> me-1 text-muted"></i><?= e($label) ?></label>
              <input name="specs[<?= $grp ?>][<?= $k ?>]" class="form-control" placeholder="<?= e($ph) ?>" value="<?= e($sp[$k] ?? '') ?>">
            </div>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
      <label class="form-label mt-3">Más características <span class="text-muted fw-normal">(una por línea)</span></label>
      <textarea name="specs_extra" rows="4" class="form-control" placeholder="S Pen integrado&#10;Marco de titanio&#10;Carga inversa"><?= e($sp['_extra'] ?? '') ?></textarea>
    </div>

    <div class="panel p-4">
      <h6 class="fw-bold mb-1"><i class="bi bi-box-seam me-1"></i>¿Qué incluye?</h6>
      <div class="small text-muted mb-2">Escribe un elemento por línea (ej. Cargador, Cable, Caja original, Forro, Garantía 6 meses).</div>
      <textarea name="includes" rows="5" class="form-control" placeholder="Caja original&#10;Cable USB-C&#10;Cubo 20W&#10;Garantía 6 meses"><?= $v('includes') ?></textarea>
      <div class="d-flex flex-wrap gap-2 mt-2">
        <?php foreach (['Caja original', 'Cargador', 'Cable', 'Cubo', 'Forro', 'Mica', 'Auriculares', 'Garantía'] as $chip): ?>
          <button type="button" class="btn btn-sm btn-dark-soft" onclick="const t=document.querySelector('[name=includes]');t.value=(t.value.trim()?t.value.trim()+'\n':'')+'<?= $chip ?>';"><i class="bi bi-plus"></i> <?= $chip ?></button>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="col-xl-4">
    <div class="panel p-4 mb-4">
      <h6 class="fw-bold mb-3">Precio y descuento</h6>
      <label class="form-label">Precio (<?= e(setting('currency', 'Q')) ?>) *</label>
      <input type="number" step="0.01" min="0" name="price" id="price" class="form-control mb-3" required value="<?= $v('price') ?>">
      <label class="form-label d-flex justify-content-between">Descuento <span class="text-muted fw-normal">opcional</span></label>
      <div class="input-group mb-2">
        <input type="number" step="0.01" min="0" max="90" name="discount_percent" id="discount_percent" class="form-control" value="<?= $v('discount_percent') ?>">
        <span class="input-group-text">%</span>
      </div>
      <input type="range" class="form-range" id="discountRange" min="0" max="90" step="1">
      <div class="p-3 rounded-4 mt-2" style="background:var(--brand-soft)">
        <div class="small text-muted">Precio final para el cliente</div>
        <div class="price fs-4" id="finalPreview" data-currency="<?= e(setting('currency', 'Q')) ?>">—</div>
      </div>
    </div>

    <div class="panel p-4 mb-4">
      <h6 class="fw-bold mb-3">Inventario</h6>
      <label class="form-label">Unidades disponibles *</label>
      <input type="number" min="0" name="stock" class="form-control" required value="<?= $v('stock') ?>">
      <div class="small text-muted mt-1">Se descuenta automáticamente con cada venta en línea o en tienda.</div>
      <div class="form-check form-switch mt-3"><input class="form-check-input" type="checkbox" name="active" id="active" <?= $p['active'] ? 'checked' : '' ?>><label class="form-check-label" for="active">Visible en la tienda</label></div>
      <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="featured" id="featured" <?= $p['featured'] ? 'checked' : '' ?>><label class="form-check-label" for="featured">Destacado en portada</label></div>
    </div>

    <div class="panel p-4 mb-4">
      <h6 class="fw-bold mb-3"><i class="bi bi-image me-1"></i>Foto principal</h6>
      <?php if (!empty($p['image'])): ?>
        <img src="<?= e(url('uploads/' . $p['image'])) ?>" class="preview-img mb-2 d-block" alt="">
        <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="remove_image" id="remove_image"><label class="form-check-label small" for="remove_image">Quitar foto principal</label></div>
      <?php endif; ?>
      <img id="imagePreview" class="preview-img mb-2 d-none" alt="">
      <input type="file" name="image" id="image" class="form-control" accept="image/jpeg,image/png,image/webp">
      <div class="small text-muted mt-1">JPG, PNG o WEBP · máx. 5 MB. Puedes tomarla con la cámara del celular.</div>
    </div>

    <div class="panel p-4 mb-4">
      <h6 class="fw-bold mb-1"><i class="bi bi-images me-1"></i>Más fotos (galería)</h6>
      <div class="small text-muted mb-3">Muestra el equipo por todos lados: frente, reverso, bordes, detalles.</div>
      <?php $gallery = $id ? db()->prepare('SELECT * FROM product_images WHERE product_id = ? ORDER BY sort, id') : null;
            if ($gallery) { $gallery->execute([$id]); $gallery = $gallery->fetchAll(); } ?>
      <?php if ($gallery): ?>
        <div class="gallery-admin mb-3">
          <?php foreach ($gallery as $g): ?>
            <label class="gallery-admin-item" title="Marcar para quitar">
              <img src="<?= e(url('uploads/' . $g['file'])) ?>" alt="">
              <input type="checkbox" name="remove_gallery[]" value="<?= (int)$g['id'] ?>">
              <span><i class="bi bi-trash3"></i></span>
            </label>
          <?php endforeach; ?>
        </div>
        <div class="small text-muted mb-2">Toca una foto para marcarla y quitarla al guardar.</div>
      <?php endif; ?>
      <div id="galleryPreview" class="gallery-admin mb-2"></div>
      <input type="file" name="gallery[]" id="gallery" class="form-control" accept="image/jpeg,image/png,image/webp" multiple>
    </div>

    <div class="panel p-4 mb-4">
      <h6 class="fw-bold mb-1"><i class="bi bi-google me-1"></i>Agregar fotos desde Google</h6>
      <ol class="small text-muted ps-3 mb-2">
        <li>Busca el modelo en <a href="https://www.google.com/search?tbm=isch&q=<?= urlencode(trim(($p['name'] ?? '') . ' ' . ($p['color'] ?? '') . ' fondo blanco')) ?>" target="_blank" rel="noopener">Google Imágenes</a>.</li>
        <li>Abre la foto, dale <b>clic derecho → Copiar dirección de imagen</b>.</li>
        <li>Pégala aquí (una por línea, hasta 10).</li>
      </ol>
      <textarea name="image_urls" id="image_urls" rows="3" class="form-control" placeholder="https://..."><?= e((string)($_POST['image_urls'] ?? '')) ?></textarea>
      <div id="urlPreview" class="gallery-admin mt-2"></div>
      <div class="form-check mt-2">
        <input class="form-check-input" type="checkbox" name="url_as_main" id="url_as_main" checked>
        <label class="form-check-label small" for="url_as_main">Usar la primera como foto principal (la actual pasa a la galería)</label>
      </div>
      <div class="small text-muted mt-2"><i class="bi bi-lightbulb me-1"></i>Se ven mejor las fotos con fondo blanco. Usa imágenes que tengas permiso de usar
        (por ejemplo, las que te da tu proveedor) o filtra en Google: <i>Herramientas → Derechos de uso → Licencias Creative Commons</i>.</div>
    </div>

    <div class="d-grid gap-2">
      <button class="btn btn-brand btn-lg"><i class="bi bi-check2 me-1"></i><?= $id ? 'Guardar cambios' : 'Publicar producto' ?></button>
      <a href="productos.php" class="btn btn-dark-soft">Cancelar</a>
    </div>
  </div>
</form>
<?php require __DIR__ . '/partials/footer.php'; ?>
