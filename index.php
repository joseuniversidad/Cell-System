<?php
require __DIR__ . '/includes/bootstrap.php';

$cat  = (string)($_GET['cat'] ?? '');
$q    = trim((string)($_GET['q'] ?? ''));
$sort = (string)($_GET['sort'] ?? 'recientes');
$isHome = $cat === '' && $q === '' && !isset($_GET['sort']);

// ---------- Catálogo filtrado ----------
$where  = ['p.active = 1'];
$params = [];
if ($cat === 'accesorios') {
    $where[] = "c.type = 'accesorio'";
} elseif ($cat === 'celulares') {
    $where[] = "c.type = 'celular'";
} elseif ($cat === 'ofertas') {
    $where[] = 'p.discount_percent > 0';
} elseif ($cat !== '') {
    $where[] = 'c.slug = ?';
    $params[] = $cat;
}
if ($q !== '') {
    $where[] = '(p.name LIKE ? OR p.brand LIKE ? OR p.color LIKE ? OR p.storage LIKE ? OR p.specs LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%", "%$q%");
}
$order = match ($sort) {
    'precio_asc'  => 'p.price * (1 - p.discount_percent/100) ASC',
    'precio_desc' => 'p.price * (1 - p.discount_percent/100) DESC',
    'descuento'   => 'p.discount_percent DESC',
    default       => 'p.featured DESC, p.created_at DESC',
};
$base = 'SELECT p.*, c.icon, c.type, c.name AS cat_name FROM products p JOIN categories c ON c.id = p.category_id';
$st = db()->prepare("$base WHERE " . implode(' AND ', $where) . " ORDER BY (p.stock > 0) DESC, $order");
$st->execute($params);
$products = $st->fetchAll();

// ---------- Portada ----------
$hero = $deals = $latest = [];
if ($isHome) {
    $hero = db()->query("$base WHERE p.active = 1 AND p.featured = 1 AND p.stock > 0 AND c.type = 'celular'
                         ORDER BY p.price DESC LIMIT 4")->fetchAll();
    $latest = db()->query("$base WHERE p.active = 1 AND p.stock > 0 ORDER BY p.created_at DESC, p.id DESC LIMIT 8")->fetchAll();
    $deals = db()->query("$base WHERE p.active = 1 AND p.stock > 0 AND p.discount_percent > 0
                          ORDER BY p.discount_percent DESC, p.price DESC LIMIT 8")->fetchAll();
}

/** Frase corta para la vitrina a partir de la descripción. */
$tagline = function (array $p): string {
    $d = trim((string)$p['description']);
    $first = preg_split('/[:.]\s/u', $d)[0] ?? '';
    return mb_strimwidth($first, 0, 70, '…');
};
$img = fn(array $p) => !empty($p['image']) ? url('uploads/' . $p['image']) : null;
$seed = fn(string $n) => url('assets/img/seed/' . $n . '.svg');

$titles = ['celulares' => 'Celulares', 'accesorios' => 'Accesorios', 'ofertas' => 'Ofertas'];
foreach (categories() as $c) $titles[$c['slug']] = $c['name'];

$pageTitle = $isHome ? 'Celulares y accesorios en Guatemala' : ($titles[$cat] ?? 'Catálogo');
require __DIR__ . '/includes/header.php';

/** Bloque de vitrina reutilizable */
$showcase = function (array $p, string $style, bool $half = false) use ($tagline, $img) {
    $fp = final_price($p);
    $d = (float)$p['discount_percent'];
    $eyebrow = $d > 0 ? 'Ahorra ' . money((float)$p['price'] - $fp) : condition_label($p['item_condition']);
    $chips = spec_highlights($p, 4);
    // Las fotos reales traen fondo blanco: se funden en fondo gris; en el negro se ve un recuadro, así que se usa fondo blanco
    $isPhoto = !empty($p['image']) && !str_ends_with($p['image'], '.svg');
    if ($isPhoto && $style === 'dark') $style = 'white';
    ?>
    <div class="showcase <?= $style ?> <?= $half ? 'half h-100' : '' ?>">
      <div class="eyebrow"><?= e($eyebrow) ?></div>
      <?= $half ? '<h2>' : '<h1>' ?><?= e($p['name']) ?><?= $half ? '</h2>' : '</h1>' ?>
      <div class="tagline"><?= e($tagline($p)) ?></div>
      <div class="from"><?= money($fp) ?><?php if ($d > 0): ?><s><?= money($p['price']) ?></s><?php endif; ?></div>
      <?php if (!$half && $chips): ?>
        <div class="chips"><?php foreach ($chips as [$ic, $t]): ?><span><i class="bi <?= $ic ?>"></i><?= e($t) ?></span><?php endforeach; ?></div>
      <?php endif; ?>
      <div class="ctas">
        <form method="post" action="<?= url('carrito.php') ?>" class="m-0">
          <?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
          <button class="btn btn-brand <?= $half ? '' : 'btn-lg' ?>" name="buy_now" value="1">Comprar</button>
        </form>
        <a href="<?= url('producto.php?id=' . $p['id']) ?>" class="link-more">Más información</a>
      </div>
      <a href="<?= url('producto.php?id=' . $p['id']) ?>" class="visual d-block">
        <?php if ($src = $img($p)): ?><img src="<?= e($src) ?>" alt="<?= e($p['name']) ?>" class="<?= $isPhoto ? 'is-photo' : '' ?>"><?php else: ?><?= product_image($p) ?><?php endif; ?>
      </a>
    </div>
    <?php
};
?>

<?php if ($isHome): ?>

<?php if (!empty($hero[0])): ?>
  <section class="container mt-3"><?php $showcase($hero[0], 'light'); ?></section>
<?php endif; ?>
<?php if (!empty($hero[1])): ?>
  <section class="container mt-3"><?php $showcase($hero[1], 'dark'); ?></section>
<?php endif; ?>
<?php if (!empty($hero[2])): ?>
  <section class="container mt-3">
    <div class="row g-3">
      <div class="col-md-6"><?php $showcase($hero[2], 'light', true); ?></div>
      <?php if (!empty($hero[3])): ?><div class="col-md-6"><?php $showcase($hero[3], 'light', true); ?></div><?php endif; ?>
    </div>
  </section>
<?php endif; ?>

<!-- Categorías -->
<section class="container mt-5 pt-2">
  <div class="chiclets">
    <a class="chiclet" href="<?= url('index.php?cat=iphone#catalogo') ?>"><span class="pic"><img src="<?= $seed('iphone-15-pro') ?>" alt=""></span>iPhone</a>
    <a class="chiclet" href="<?= url('index.php?cat=samsung#catalogo') ?>"><span class="pic"><img src="<?= $seed('s24-ultra') ?>" alt=""></span>Samsung</a>
    <a class="chiclet" href="<?= url('index.php?cat=auriculares#catalogo') ?>"><span class="pic"><img src="<?= $seed('buds-apple') ?>" alt=""></span>Audífonos</a>
    <a class="chiclet" href="<?= url('index.php?cat=cargadores#catalogo') ?>"><span class="pic"><img src="<?= $seed('cubo-20w') ?>" alt=""></span>Cargadores</a>
    <a class="chiclet" href="<?= url('index.php?cat=cables#catalogo') ?>"><span class="pic"><img src="<?= $seed('cable-lightning') ?>" alt=""></span>Cables</a>
    <a class="chiclet" href="<?= url('index.php?cat=ofertas#catalogo') ?>"><span class="pic"><i class="bi bi-tag"></i></span>Ofertas</a>
  </div>
</section>

<!-- Lo último -->
<?php if ($latest): ?>
<section class="container mt-5">
  <div class="section-head"><h2>Lo último. <span>Recién llegados a la tienda.</span></h2></div>
  <div class="shelf">
    <?php foreach ($latest as $p): ?><div><?php include __DIR__ . '/includes/product-card.php'; ?></div><?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<!-- Ofertas -->
<?php if ($deals): ?>
<section class="mt-4 py-5 bg-alt">
  <div class="container">
    <div class="section-head">
      <h2>Ofertas. <span>Precios rebajados mientras haya existencias.</span></h2>
      <a href="<?= url('index.php?cat=ofertas#catalogo') ?>" class="link-more d-none d-md-inline">Ver todas</a>
    </div>
    <div class="shelf">
      <?php foreach ($deals as $p): ?><div><?php include __DIR__ . '/includes/product-card.php'; ?></div><?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- Por qué comprar aquí -->
<section class="container my-5 py-3">
  <div class="section-head justify-content-center text-center"><h2>Por qué comprar con nosotros.</h2></div>
  <div class="perks">
    <div class="perk"><i class="bi bi-patch-check"></i><b>Equipos originales</b><small>Revisados uno por uno antes de venderse.</small></div>
    <div class="perk"><i class="bi bi-battery-half"></i><b>Batería transparente</b><small>Te decimos la salud real de la batería.</small></div>
    <div class="perk"><i class="bi bi-credit-card-2-front"></i><b>Paga como prefieras</b><small>Transferencia bancaria o efectivo.</small></div>
    <div class="perk"><i class="bi bi-truck"></i><b>Envío o retiro</b><small>Enviamos a todo Guatemala.</small></div>
  </div>
</section>
<?php endif; ?>

<!-- Catálogo -->
<section class="container mt-5" id="catalogo" style="scroll-margin-top:80px">
  <div class="section-head flex-wrap">
    <h2><?= e($q !== '' ? "Resultados para «{$q}»." : ($titles[$cat] ?? 'Todos los productos') . '.') ?>
      <span><?= count($products) ?> producto<?= count($products) === 1 ? '' : 's' ?>.</span></h2>
    <form method="get" action="<?= url('index.php') ?>#catalogo" class="d-flex gap-2 sort-form">
      <?php if ($cat !== ''): ?><input type="hidden" name="cat" value="<?= e($cat) ?>"><?php endif; ?>
      <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
      <select name="sort" class="form-select form-select-sm rounded-pill sort-select" onchange="this.form.submit()" aria-label="Ordenar">
        <option value="recientes">Ordenar: destacados</option>
        <option value="precio_asc" <?= $sort === 'precio_asc' ? 'selected' : '' ?>>Precio: menor a mayor</option>
        <option value="precio_desc" <?= $sort === 'precio_desc' ? 'selected' : '' ?>>Precio: mayor a menor</option>
        <option value="descuento" <?= $sort === 'descuento' ? 'selected' : '' ?>>Mayor descuento</option>
      </select>
    </form>
  </div>

  <form class="d-lg-none mb-3" method="get" action="<?= url('index.php') ?>">
    <div class="nav-search" style="max-width:none"><i class="bi bi-search"></i>
      <input type="search" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Buscar: iPhone, 256 GB, 5G, cubo..."></div>
  </form>

  <div class="cat-scroll mb-4">
    <a href="<?= url('index.php#catalogo') ?>" class="cat-chip <?= $cat === '' ? 'active' : '' ?>">Todo</a>
    <a href="<?= url('index.php?cat=celulares#catalogo') ?>" class="cat-chip <?= $cat === 'celulares' ? 'active' : '' ?>">Celulares</a>
    <?php foreach (categories() as $c): ?>
      <a href="<?= url('index.php?cat=' . urlencode($c['slug']) . '#catalogo') ?>" class="cat-chip <?= $cat === $c['slug'] ? 'active' : '' ?>"><?= e($c['name']) ?></a>
    <?php endforeach; ?>
    <a href="<?= url('index.php?cat=ofertas#catalogo') ?>" class="cat-chip <?= $cat === 'ofertas' ? 'active' : '' ?>">Ofertas</a>
  </div>

  <?php if (!$products): ?>
    <div class="empty-state"><i class="bi bi-search"></i><h5 class="mt-3 text-dark">No encontramos productos</h5><p>Prueba con otra búsqueda o categoría.</p>
      <a href="<?= url('index.php#catalogo') ?>" class="btn btn-brand">Ver todo</a></div>
  <?php else: ?>
    <div class="row g-3 g-md-4">
      <?php foreach ($products as $p): ?>
        <div class="col-6 col-md-4 col-xl-3"><?php include __DIR__ . '/includes/product-card.php'; ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
