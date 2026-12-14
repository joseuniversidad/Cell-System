<?php
/** @var string $pageTitle */
$admin = current_user();
$script = basename($_SERVER['SCRIPT_NAME']);
$pendingCount = (int)db()->query("SELECT COUNT(*) FROM sales WHERE status = 'pendiente'")->fetchColumn();
$lowCount = (int)db()->query('SELECT COUNT(*) FROM products WHERE active = 1 AND stock <= 1')->fetchColumn();
$nav = [
    ['index.php', 'bi-speedometer2', 'Dashboard', 0],
    ['venta-fisica.php', 'bi-shop', 'Venta en tienda', 0],
    ['ventas.php', 'bi-receipt', 'Ventas y pedidos', $pendingCount],
    ['productos.php', 'bi-phone', 'Productos', $lowCount],
    ['ajustes.php', 'bi-gear', 'Ajustes', 0],
];
$activeMap = ['producto-form.php' => 'productos.php', 'venta.php' => 'ventas.php'];
$current = $activeMap[$script] ?? $script;
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title><?= e(($pageTitle ?? 'Admin') . ' · Admin ' . setting('store_name', 'CellStore')) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= url('assets/css/style.css') ?>?v=10" rel="stylesheet">
</head>
<body class="admin-body <?= e($bodyClass ?? '') ?>">

<aside class="sidebar p-3">
  <a href="<?= url('admin/') ?>" class="logo d-flex align-items-center px-2 py-2 mb-3">
    <span class="logo-mark"><i class="bi bi-phone-fill"></i></span><?= e(setting('store_name', 'CellStore')) ?>
  </a>
  <div class="nav-label">Menú</div>
  <nav class="nav flex-column">
    <?php foreach ($nav as [$file, $icon, $label, $badge]): ?>
      <a href="<?= url('admin/' . $file) ?>" class="nav-link <?= $current === $file ? 'active' : '' ?>">
        <i class="bi <?= $icon ?>"></i><span class="flex-grow-1"><?= $label ?></span>
        <?php if ($badge): ?><span class="badge rounded-pill text-bg-danger"><?= $badge ?></span><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </nav>
  <div class="mt-auto">
    <a href="<?= url() ?>" target="_blank" class="nav-link"><i class="bi bi-box-arrow-up-right"></i>Ver tienda</a>
    <a href="<?= url('logout.php') ?>" class="nav-link"><i class="bi bi-box-arrow-left"></i>Cerrar sesión</a>
  </div>
</aside>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<div class="admin-main">
  <header class="admin-top px-3 px-md-4 py-3 d-flex align-items-center gap-3">
    <button class="btn btn-dark-soft d-lg-none" id="sidebarToggle"><i class="bi bi-list"></i></button>
    <h1 class="h5 fw-800 mb-0 flex-grow-1 text-truncate"><?= e($pageTitle ?? '') ?></h1>
    <a href="<?= url('admin/venta-fisica.php') ?>" class="btn btn-brand btn-sm d-none d-sm-inline-block"><i class="bi bi-plus-lg me-1"></i>Venta en tienda</a>
    <div class="d-flex align-items-center gap-2">
      <span class="rounded-circle d-grid fw-bold" style="width:38px;height:38px;place-items:center;background:var(--accent-soft);color:var(--accent);flex-shrink:0"><?= e(mb_strtoupper(mb_substr($admin['name'], 0, 1))) ?></span>
      <span class="small fw-semibold d-none d-md-inline"><?= e($admin['name']) ?></span>
    </div>
  </header>
  <div class="p-3 p-md-4">
  <?php foreach (flashes() as $f): ?>
    <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show rounded-4 border-0 shadow-sm">
      <?= e($f['msg']) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
  <?php endforeach; ?>
