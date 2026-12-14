<?php
/** @var array $p  producto con columnas de categories (icon, type) */
$fp = final_price($p);
$stockN = (int)$p['stock'];
[$stockText, $stockClass] = stock_label($stockN);
$disc = (float)$p['discount_percent'];
$specLine = implode(' · ', array_column(spec_highlights($p, 4), 1));
$link = url('producto.php?id=' . $p['id']);
$pColors = product_colors((int)$p['id']);
$eyebrow = $disc > 0 ? 'Ahorra ' . money((float)$p['price'] - $fp)
         : ($p['type'] === 'celular' ? condition_label($p['item_condition']) : '');
if ($disc > 0 && $p['type'] === 'celular' && $p['item_condition'] !== 'nuevo') {
    $eyebrow = condition_label($p['item_condition']) . ' · ' . $eyebrow;
}
?>
<div class="product-card">
  <a href="<?= $link ?>" class="media" aria-label="<?= e($p['name']) ?>">
    <?= product_image($p) ?>
    <?php if ($disc > 0): ?><span class="badge-discount">-<?= rtrim(rtrim(number_format($disc, 2), '0'), '.') ?>%</span><?php endif; ?>
    <?php if ($stockN <= 0): ?><div class="sold-out-overlay"><span>Agotado</span></div><?php endif; ?>
  </a>
  <div class="body">
    <div class="eyebrow"><?= e($eyebrow) ?></div>
    <a href="<?= $link ?>" class="title mt-1"><?= e($p['name']) ?></a>
    <?php $showColors = display_colors($p, $pColors); if ($showColors): ?>
      <div class="colors-slot mt-1"><?= color_dots($showColors) . '<span class="small text-muted ms-1">'
        . (count($showColors) > 1 ? count($showColors) . ' colores' : e($showColors[0]['name'])) . '</span>' ?></div>
    <?php endif; ?>
    <?php if ($p['type'] !== 'celular' && ($feats = card_features($p, $showColors ? 3 : 4))): ?>
      <ul class="feat-mini mt-2">
        <?php foreach ($feats as [$fi, $ft]): ?>
          <li title="<?= e($ft) ?>"><i class="bi <?= e($fi) ?>"></i><span><?= e($ft) ?></span></li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <div class="specs-line mt-1"><?= e($specLine ?: trim(($p['storage'] ?? '') . ' ' . ($p['color'] ?? ''))) ?></div>
    <?php endif; ?>
    <?php if ($p['type'] === 'celular'): ?>
      <div class="battery-slot mt-1">
        <?php if ($p['battery_health'] !== null && (int)$p['battery_health'] < 100): $b = (int)$p['battery_health']; ?>
          <span class="battery <?= battery_class($b) ?>" title="Salud de la batería">
            <span class="bar"><span class="fill d-block" style="width:<?= $b ?>%"></span></span>Batería <?= $b ?>%
          </span>
        <?php else: ?>
          <span class="battery bat-good"><span class="bar"><span class="fill d-block" style="width:100%"></span></span>Batería 100%</span>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <div class="mt-auto pt-3">
      <div class="price-row">
        <span class="price"><?= money($fp) ?></span>
        <?php if ($disc > 0): ?><span class="price-old"><?= money($p['price']) ?></span><?php endif; ?>
      </div>
      <div class="foot">
        <span class="stock <?= $stockClass ?>"><?= $stockText ?></span>
        <?php if ($stockN > 0 && $pColors): ?>
          <a href="<?= $link ?>#colores" class="btn btn-brand btn-sm add-btn">Elegir</a>
        <?php elseif ($stockN > 0): ?>
          <form method="post" action="<?= url('carrito.php') ?>" class="m-0">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
            <button class="btn btn-brand btn-sm add-btn">Agregar</button>
          </form>
        <?php else: ?>
          <a href="<?= $link ?>" class="btn btn-dark-soft btn-sm add-btn">Ver</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
