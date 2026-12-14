<?php
/** @var string $pageTitle */
$pageTitle = $pageTitle ?? '';
$storeName = setting('store_name', 'CellStore');
$user = current_user();
$activeCat = (string)($_GET['cat'] ?? '');
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#ffffff">
  <title><?= e($pageTitle ? "$pageTitle · $storeName" : $storeName) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= url('assets/css/style.css') ?>?v=12" rel="stylesheet">
</head>
<body class="<?= e($bodyClass ?? '') ?>">

<div class="announce">
  Paga por transferencia o en efectivo. Envíos a todo Guatemala.
  <a href="<?= url('index.php?cat=ofertas#catalogo') ?>" class="ms-1 link-more">Ver ofertas</a>
</div>

<nav class="navbar navbar-expand-lg site-nav sticky-top py-2">
  <div class="container">
    <a class="logo navbar-brand d-flex align-items-center me-0 me-lg-4" href="<?= url() ?>">
      <span class="logo-mark"><i class="bi bi-phone"></i></span><?= e($storeName) ?>
    </a>

    <div class="collapse navbar-collapse" id="mainNav">
      <ul class="navbar-nav">
        <li class="nav-item"><a class="nav-link <?= $activeCat === 'iphone' ? 'active' : '' ?>" href="<?= url('index.php?cat=iphone#catalogo') ?>">iPhone</a></li>
        <li class="nav-item"><a class="nav-link <?= $activeCat === 'samsung' ? 'active' : '' ?>" href="<?= url('index.php?cat=samsung#catalogo') ?>">Samsung</a></li>
        <li class="nav-item"><a class="nav-link <?= $activeCat === 'auriculares' ? 'active' : '' ?>" href="<?= url('index.php?cat=auriculares#catalogo') ?>">Audífonos</a></li>
        <li class="nav-item"><a class="nav-link <?= $activeCat === 'accesorios' ? 'active' : '' ?>" href="<?= url('index.php?cat=accesorios#catalogo') ?>">Accesorios</a></li>
        <li class="nav-item"><a class="nav-link hot <?= $activeCat === 'ofertas' ? 'active' : '' ?>" href="<?= url('index.php?cat=ofertas#catalogo') ?>">Ofertas</a></li>
      </ul>
      <form class="nav-search ms-auto me-2 flex-grow-1" action="<?= url('index.php') ?>" method="get">
        <i class="bi bi-search"></i>
        <input type="search" name="q" class="form-control" placeholder="Buscar" value="<?= e((string)($_GET['q'] ?? '')) ?>">
      </form>
    </div>

    <div class="d-flex align-items-center gap-1">
      <a href="<?= url('index.php#catalogo') ?>" class="icon-btn d-lg-none" title="Buscar"><i class="bi bi-search"></i></a>
      <a href="<?= url('carrito.php') ?>" class="icon-btn cart-btn d-none d-lg-inline-grid" title="Carrito">
        <i class="bi bi-bag"></i>
        <?php if (cart_count()): ?><span class="cart-count"><?= cart_count() ?></span><?php endif; ?>
      </a>
      <?php if ($user): ?>
        <div class="dropdown">
          <button class="icon-btn" data-bs-toggle="dropdown" title="<?= e($user['name']) ?>"><i class="bi bi-person-circle"></i></button>
          <ul class="dropdown-menu dropdown-menu-end shadow border-0 rounded-4 p-2">
            <li><span class="dropdown-item-text small text-muted"><?= e($user['name']) ?></span></li>
            <?php if ($user['role'] === 'admin'): ?>
              <li><a class="dropdown-item rounded-3" href="<?= url('admin/') ?>"><i class="bi bi-speedometer2 me-2"></i>Panel admin</a></li>
            <?php endif; ?>
            <li><a class="dropdown-item rounded-3" href="<?= url('mis-pedidos.php') ?>"><i class="bi bi-receipt me-2"></i>Mis pedidos</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item rounded-3 text-danger" href="<?= url('logout.php') ?>"><i class="bi bi-box-arrow-right me-2"></i>Salir</a></li>
          </ul>
        </div>
      <?php else: ?>
        <a href="<?= url('login.php') ?>" class="icon-btn" title="Ingresar"><i class="bi bi-person-circle"></i></a>
      <?php endif; ?>
    </div>
  </div>
</nav>

<main>
<?php $fl = flashes(); if ($fl): ?>
  <div class="container mt-3">
    <?php foreach ($fl as $f): ?>
      <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show rounded-4 border-0">
        <?= e($f['msg']) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
