<?php
require __DIR__ . '/includes/bootstrap.php';

$st = db()->prepare('SELECT p.*, c.icon, c.type, c.name AS cat_name, c.slug AS cat_slug
                     FROM products p JOIN categories c ON c.id = p.category_id WHERE p.id = ? AND p.active = 1');
$st->execute([(int)($_GET['id'] ?? 0)]);
$p = $st->fetch();
if (!$p) {
    http_response_code(404);
    flash('warning', 'El producto no existe o ya no está disponible.');
    redirect('index.php');
}

$fp       = final_price($p);
$disc     = (float)$p['discount_percent'];
$stock    = (int)$p['stock'];
[$stockText, $stockClass] = stock_label($stock);
$includes = includes_list($p['includes']);
$gallery  = product_gallery($p);
$specs    = product_specs($p);
$fields   = spec_fields($p['type']);
$extra    = includes_list($specs['_extra'] ?? '');
$isPhone  = $p['type'] === 'celular';
$colors   = product_colors((int)$p['id']);
// Color preseleccionado: el primero con stock
$selColor = null;
foreach ($colors as $c) { if ((int)$c['stock'] > 0) { $selColor = $c; break; } }
if ($selColor) {
    [$stockText, $stockClass] = stock_label((int)$selColor['stock']);
}
// Las fotos de cada color también van en la galería; la del color elegido va primero
$inGallery = array_column($gallery, 'file');
foreach ($colors as $c) {
    if ($c['image'] && !in_array($c['image'], $inGallery, true)) {
        $gallery[] = ['id' => 0, 'file' => $c['image']];
        $inGallery[] = $c['image'];
    }
}
if (!empty($selColor['image'])) {
    usort($gallery, fn($a, $b) => ($b['file'] === $selColor['image']) <=> ($a['file'] === $selColor['image']));
}

// Destacados y ficha técnica completa
$hlKeys = $isPhone ? ['pantalla', 'procesador', 'camara', 'bateria', 'carga', 'red'] : array_keys($fields);
$highlights = [];
foreach ($hlKeys as $k) {
    if (!empty($specs[$k])) $highlights[] = [$fields[$k][1], $fields[$k][0], $specs[$k]];
}
$highlights = array_slice($highlights, 0, 6);
$table = [];
if ($p['storage']) $table[] = ['bi-device-ssd', 'Almacenamiento', $p['storage']];
if ($p['ram'] && $isPhone) $table[] = ['bi-memory', 'Memoria RAM', $p['ram']];
foreach ($fields as $k => [$label, $icon]) {
    if (!empty($specs[$k])) $table[] = [$icon, $label, $specs[$k]];
}
if ($colors) $table[] = ['bi-palette', 'Colores', implode(', ', array_column($colors, 'name'))];
elseif ($p['color']) $table[] = ['bi-palette', 'Color', $p['color']];
$table[] = ['bi-patch-check', 'Condición', condition_label($p['item_condition'])];
if ($isPhone && $p['battery_health'] !== null) $table[] = ['bi-battery-half', 'Salud de batería', $p['battery_health'] . ' %'];
if ($includes) $table[] = ['bi-box-seam', 'En la caja', implode(', ', $includes)];

$rel = db()->prepare('SELECT p.*, c.icon, c.type FROM products p JOIN categories c ON c.id = p.category_id
                      WHERE p.active = 1 AND p.id <> ? AND p.stock > 0 AND c.type = ? ORDER BY (p.category_id = ?) DESC, RAND() LIMIT 4');
$rel->execute([$p['id'], $p['type'], $p['category_id']]);
$related = $rel->fetchAll();

$pageTitle = $p['name'];
$bodyClass = $stock > 0 ? 'has-buy-bar' : '';
require __DIR__ . '/includes/header.php';
$waText = 'Hola, me interesa el ' . $p['name'] . ($p['storage'] ? ' de ' . $p['storage'] : '') . ' (' . money($fp) . '). ¿Está disponible?';
$isPhotoFile = fn(string $f) => !str_ends_with($f, '.svg');
?>
<div class="container mt-3 mt-md-4">
  <nav aria-label="breadcrumb" class="d-none d-md-block">
    <ol class="breadcrumb small">
      <li class="breadcrumb-item"><a href="<?= url() ?>">Inicio</a></li>
      <li class="breadcrumb-item"><a href="<?= url('index.php?cat=' . urlencode($p['cat_slug']) . '#catalogo') ?>"><?= e($p['cat_name']) ?></a></li>
      <li class="breadcrumb-item active"><?= e($p['name']) ?></li>
    </ol>
  </nav>

  <div class="row g-4 g-xl-5">
    <!-- Fotos -->
    <div class="col-lg-7">
      <div class="sticky-lg">
        <div class="detail-media">
          <?php if ($gallery): ?>
            <img src="<?= e(url('uploads/' . $gallery[0]['file'])) ?>" alt="<?= e($p['name']) ?>" id="mainImg" class="<?= $isPhotoFile($gallery[0]['file']) ? 'is-photo' : '' ?>">
          <?php else: ?>
            <?= product_image($p) ?>
          <?php endif; ?>
          <?php if ($disc > 0): ?><span class="badge-discount">-<?= rtrim(rtrim(number_format($disc, 2), '0'), '.') ?>%</span><?php endif; ?>
          <?php if ($stock <= 0): ?><div class="sold-out-overlay"><span>Agotado</span></div><?php endif; ?>
          <?php if (count($gallery) > 1): ?>
            <button type="button" class="gal-nav prev" data-gal="-1" aria-label="Anterior"><i class="bi bi-chevron-left"></i></button>
            <button type="button" class="gal-nav next" data-gal="1" aria-label="Siguiente"><i class="bi bi-chevron-right"></i></button>
            <span class="gal-count"><span id="galIdx">1</span>/<?= count($gallery) ?></span>
          <?php endif; ?>
        </div>
        <?php if (count($gallery) > 1): ?>
          <div class="gallery-thumbs mt-3">
            <?php foreach ($gallery as $i => $g): ?>
              <button type="button" class="thumb <?= $i === 0 ? 'active' : '' ?>" data-src="<?= e(url('uploads/' . $g['file'])) ?>" data-photo="<?= $isPhotoFile($g['file']) ? '1' : '0' ?>">
                <img src="<?= e(url('uploads/' . $g['file'])) ?>" alt="Foto <?= $i + 1 ?>" loading="lazy">
              </button>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Compra -->
    <div class="col-lg-5">
      <div class="text-promo fw-semibold mb-1">
        <?= $disc > 0 ? 'Ahorra ' . money((float)$p['price'] - $fp) : condition_label($p['item_condition']) ?>
      </div>
      <h1 class="detail-title mb-2"><?= e($p['name']) ?></h1>
      <div class="price-box mb-1">
        <span class="price"><?= money($fp) ?></span>
        <?php if ($disc > 0): ?><span class="price-old ms-2 fs-6"><?= money($p['price']) ?></span><?php endif; ?>
      </div>
      <div class="mb-4"><span class="stock <?= $stockClass ?>" data-stock-label><?= $stockText ?></span></div>

      <div class="mb-4">
        <?php if ($p['storage']): ?><div class="option-row"><span class="lbl">Almacenamiento</span><span class="val"><?= e($p['storage']) ?></span></div><?php endif; ?>
        <?php if ($colors): ?>
          <div class="option-row d-block" id="colores" style="scroll-margin-top:90px">
            <div class="d-flex justify-content-between mb-2"><span class="lbl">Color</span><span class="val" id="colorName"><?= e($selColor['name'] ?? 'Elige un color') ?></span></div>
            <div class="swatches">
              <?php foreach ($colors as $c): $cs = (int)$c['stock']; [$ct, $cc] = stock_label($cs); ?>
                <label class="swatch <?= $cs <= 0 ? 'out' : '' ?>" title="<?= e($c['name']) ?><?= $cs <= 0 ? ' (agotado)' : '' ?>">
                  <input type="radio" name="color_id" form="buyForm" value="<?= (int)$c['id'] ?>" <?= $cs <= 0 ? 'disabled' : '' ?> <?= $selColor && (int)$selColor['id'] === (int)$c['id'] ? 'checked' : '' ?>
                         data-name="<?= e($c['name']) ?>" data-stock="<?= $cs ?>" data-stock-text="<?= e($ct) ?>" data-stock-class="<?= $cc ?>"
                         data-image="<?= $c['image'] ? e(url('uploads/' . $c['image'])) : '' ?>" data-photo="<?= $c['image'] && !str_ends_with($c['image'], '.svg') ? '1' : '0' ?>">
                  <span class="ring"><span style="background:<?= e($c['hex']) ?>"></span></span>
                </label>
              <?php endforeach; ?>
            </div>
            <div class="color-pick-note mt-2" id="colorNote">Elige un color para continuar.</div>
          </div>
        <?php elseif ($p['color']): ?><div class="option-row"><span class="lbl">Color</span><span class="val"><?= e($p['color']) ?></span></div><?php endif; ?>
        <div class="option-row"><span class="lbl">Condición</span><span class="val"><?= condition_label($p['item_condition']) ?></span></div>
        <?php if ($isPhone && $p['battery_health'] !== null): $b = (int)$p['battery_health']; ?>
          <div class="option-row">
            <span class="lbl">Salud de la batería<br><small><?= $b >= 85 ? 'Excelente estado' : ($b >= 70 ? 'Buen estado' : 'Se recomienda cambio') ?></small></span>
            <span class="val battery battery-lg <?= battery_class($b) ?>"><span class="bar"><span class="fill d-block" style="width:<?= $b ?>%"></span></span><?= $b ?>%</span>
          </div>
        <?php endif; ?>
      </div>

      <?php if ($includes): ?>
        <div class="mb-4">
          <div class="fw-semibold mb-2">En la caja</div>
          <ul class="includes-list"><?php foreach ($includes as $inc): ?><li><i class="bi bi-check-circle-fill"></i><?= e($inc) ?></li><?php endforeach; ?></ul>
        </div>
      <?php endif; ?>

      <?php if ($stock > 0): ?>
        <form method="post" action="<?= url('carrito.php') ?>" id="buyForm">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add">
          <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
          <div class="d-flex gap-2 mb-2">
            <input type="number" name="qty" value="1" min="1" max="<?= $selColor ? (int)$selColor['stock'] : $stock ?>" class="form-control qty-input" aria-label="Cantidad">
            <button class="btn btn-brand btn-lg flex-grow-1" name="buy_now" value="1">Comprar</button>
          </div>
          <button class="btn btn-outline btn-lg w-100"><i class="bi bi-bag me-1"></i>Agregar al carrito</button>
        </form>
      <?php else: ?>
        <button class="btn btn-dark-soft btn-lg w-100" disabled>Agotado</button>
      <?php endif; ?>
      <?php if ($wa = whatsapp_link($stock > 0 ? $waText : 'Hola, ¿cuándo vuelve a estar disponible ' . $p['name'] . '?')): ?>
        <a class="btn btn-wa btn-lg w-100 mt-2" target="_blank" rel="noopener" href="<?= e($wa) ?>">
          <i class="bi bi-whatsapp me-1"></i><?= $stock > 0 ? 'Pedir fotos o video del equipo' : 'Avísame cuando llegue' ?>
        </a>
      <?php endif; ?>

      <div class="trust-line mt-4">
        <span><i class="bi bi-bank"></i>Transferencia</span>
        <span><i class="bi bi-cash"></i>Efectivo</span>
        <span><i class="bi bi-truck"></i>Envío o retiro</span>
        <?php if ($isPhone): ?><span><i class="bi bi-shield-check"></i>Garantía</span><?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Destacados -->
  <?php if ($highlights): ?>
    <section class="mt-5 pt-3">
      <h2 class="h2 mb-4">Lo esencial.</h2>
      <div class="hl-grid">
        <?php foreach ($highlights as [$icon, $label, $val]): ?>
          <div class="hl"><i class="bi <?= $icon ?>"></i><small><?= e($label) ?></small><b><?= e($val) ?></b></div>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>

  <!-- Lo mejor -->
  <?php if ($extra || $p['description']): ?>
    <section class="mt-5 pt-3">
      <h2 class="h2 mb-3">Lo que lo hace especial.</h2>
      <?php if ($p['description']): ?><p class="fs-5 text-muted mb-4" style="max-width:780px"><?= e($p['description']) ?></p><?php endif; ?>
      <?php if ($extra): ?>
        <ul class="feature-list"><?php foreach ($extra as $x): ?><li><i class="bi bi-check-circle-fill"></i><?= e($x) ?></li><?php endforeach; ?></ul>
      <?php endif; ?>
    </section>
  <?php endif; ?>

  <!-- Ficha técnica -->
  <section class="mt-5 pt-3" id="ficha" style="scroll-margin-top:80px">
    <h2 class="h2 mb-4">Especificaciones técnicas.</h2>
    <div class="techspecs">
      <?php foreach ($table as [$icon, $label, $val]): ?>
        <div class="row-spec"><div class="k"><i class="bi <?= $icon ?>"></i><?= e($label) ?></div><div class="v"><?= e($val) ?></div></div>
      <?php endforeach; ?>
    </div>
  </section>

  <?php if ($stock > 0): ?>
    <div class="mobile-buy-bar d-lg-none">
      <div class="lh-sm">
        <div class="price"><?= money($fp) ?></div>
        <span class="stock <?= $stockClass ?> small" data-stock-label><?= $stockText ?></span>
      </div>
      <button type="submit" form="buyForm" name="buy_now" value="1" class="btn btn-brand px-4">Comprar</button>
    </div>
  <?php endif; ?>

  <?php if ($related): ?>
    <section class="mt-5 pt-3">
      <div class="section-head"><h2>También te puede interesar.</h2></div>
      <div class="row g-3 g-md-4">
        <?php foreach ($related as $p): ?>
          <div class="col-6 col-lg-3"><?php include __DIR__ . '/includes/product-card.php'; ?></div>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
