<?php
require __DIR__ . '/includes/bootstrap.php';

$credits = json_decode((string)@file_get_contents(__DIR__ . '/assets/img/photos/credits.json'), true) ?: [];
// Mostrar solo las fotos de Wikimedia que siguen usándose en la tienda
$used = db()->query('SELECT image FROM products WHERE image IS NOT NULL UNION SELECT file FROM product_images')->fetchAll(PDO::FETCH_COLUMN);
$used = array_flip(array_map('basename', $used));
$credits = array_filter($credits, fn($k) => isset($used["seed-photos-$k.jpg"]), ARRAY_FILTER_USE_KEY);

$pageTitle = 'Créditos de fotografías';
require __DIR__ . '/includes/header.php';
?>
<div class="container mt-4" style="max-width:900px">
  <h1 class="section-title h3 mb-2">Créditos de fotografías</h1>
  <p class="text-muted">Las fotos de ejemplo provienen de <a href="https://commons.wikimedia.org" target="_blank" rel="noopener">Wikimedia Commons</a>
    y se usan bajo licencias Creative Commons. Fueron recortadas en formato cuadrado.</p>
  <div class="panel overflow-hidden">
    <?php foreach ($credits as $file => $c): ?>
      <div class="d-flex gap-3 align-items-center p-3 border-bottom">
        <img src="<?= e(url('assets/img/photos/' . $file . '.jpg')) ?>" alt="" width="64" height="64" class="rounded-3" style="object-fit:cover">
        <div class="small">
          <div class="fw-bold"><?= e(preg_replace('/^File:/', '', $c['title'])) ?></div>
          <div class="text-muted">Autor: <?= e($c['author'] ?: 'Desconocido') ?> · Licencia: <?= e($c['license']) ?></div>
          <a href="<?= e($c['source']) ?>" target="_blank" rel="noopener">Ver original</a>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
