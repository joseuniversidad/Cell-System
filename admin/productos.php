<?php
require __DIR__ . '/../includes/bootstrap.php';
require_admin();
csrf_check();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';
    if ($action === 'toggle') {
        db()->prepare('UPDATE products SET active = 1 - active WHERE id = ?')->execute([$id]);
        flash('success', 'Visibilidad actualizada.');
    } elseif ($action === 'stock') {
        $delta = (int)($_POST['delta'] ?? 0);
        if (product_colors($id)) {
            flash('info', 'Este producto maneja stock por color: edítalo para cambiar las unidades de cada color.');
        } else {
            db()->prepare('UPDATE products SET stock = GREATEST(0, stock + ?) WHERE id = ?')->execute([$delta, $id]);
        }
    } elseif ($action === 'delete') {
        $st = db()->prepare('SELECT COUNT(*) FROM sale_items WHERE product_id = ?');
        $st->execute([$id]);
        if ($st->fetchColumn()) {
            db()->prepare('UPDATE products SET active = 0 WHERE id = ?')->execute([$id]);
            flash('info', 'El producto tiene ventas registradas; se ocultó de la tienda en lugar de eliminarse.');
        } else {
            $img = db()->prepare('SELECT image FROM products WHERE id = ? UNION ALL SELECT file FROM product_images WHERE product_id = ?');
            $img->execute([$id, $id]);
            $files = $img->fetchAll(PDO::FETCH_COLUMN);
            db()->prepare('DELETE FROM products WHERE id = ?')->execute([$id]);
            foreach ($files as $file) delete_upload($file);
            flash('success', 'Producto eliminado.');
        }
    }
    redirect('admin/productos.php?' . http_build_query(array_intersect_key($_GET, array_flip(['q', 'cat', 'f']))));
}

$q   = trim((string)($_GET['q'] ?? ''));
$cat = (int)($_GET['cat'] ?? 0);
$f   = (string)($_GET['f'] ?? '');
$where = ['1=1'];
$params = [];
if ($q !== '') { $where[] = '(p.name LIKE ? OR p.brand LIKE ? OR p.color LIKE ?)'; array_push($params, "%$q%", "%$q%", "%$q%"); }
if ($cat)      { $where[] = 'p.category_id = ?'; $params[] = $cat; }
if ($f === 'agotados')   $where[] = 'p.stock = 0';
if ($f === 'bajo')       $where[] = 'p.stock BETWEEN 1 AND 2';
if ($f === 'descuento')  $where[] = 'p.discount_percent > 0';
if ($f === 'ocultos')    $where[] = 'p.active = 0';

$st = db()->prepare('SELECT p.*, c.name cat_name, c.icon, c.type,
                       (SELECT COALESCE(SUM(i.qty),0) FROM sale_items i JOIN sales s ON s.id = i.sale_id
                          WHERE i.product_id = p.id AND s.status <> "cancelado" AND s.channel = "online") sold_online,
                       (SELECT COALESCE(SUM(i.qty),0) FROM sale_items i JOIN sales s ON s.id = i.sale_id
                          WHERE i.product_id = p.id AND s.status <> "cancelado" AND s.channel = "fisico") sold_fisico
                     FROM products p JOIN categories c ON c.id = p.category_id
                     WHERE ' . implode(' AND ', $where) . ' ORDER BY p.created_at DESC');
$st->execute($params);
$products = $st->fetchAll();

$pageTitle = 'Productos';
require __DIR__ . '/partials/header.php';
?>
<div class="panel p-3 mb-3">
  <form class="row g-2 align-items-center">
    <div class="col-md-4"><input type="search" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Buscar producto..."></div>
    <div class="col-6 col-md-3">
      <select name="cat" class="form-select"><option value="">Todas las categorías</option>
        <?php foreach (categories() as $c): ?><option value="<?= $c['id'] ?>" <?= $cat === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <select name="f" class="form-select">
        <option value="">Todos</option>
        <option value="bajo" <?= $f === 'bajo' ? 'selected' : '' ?>>Stock bajo</option>
        <option value="agotados" <?= $f === 'agotados' ? 'selected' : '' ?>>Agotados</option>
        <option value="descuento" <?= $f === 'descuento' ? 'selected' : '' ?>>Con descuento</option>
        <option value="ocultos" <?= $f === 'ocultos' ? 'selected' : '' ?>>Ocultos</option>
      </select>
    </div>
    <div class="col-6 col-md-1 d-grid"><button class="btn btn-dark-soft"><i class="bi bi-funnel"></i></button></div>
    <div class="col-6 col-md-2 d-grid"><a href="producto-form.php" class="btn btn-brand"><i class="bi bi-plus-lg me-1"></i>Nuevo</a></div>
  </form>
</div>

<div class="panel overflow-hidden">
  <div class="table-responsive">
    <table class="table table-modern table-stack">
      <thead><tr><th>Producto</th><th>Batería</th><th>Precio</th><th>Desc.</th><th>Stock</th><th>Vendidos</th><th>Estado</th><th class="text-end">Acciones</th></tr></thead>
      <tbody>
      <?php foreach ($products as $p): $fp = final_price($p); [$sText, $sClass] = stock_label((int)$p['stock']); ?>
        <tr>
          <td data-label="Producto">
            <div class="d-flex align-items-center gap-3">
              <div class="tbl-thumb"><?= product_image($p) ?></div>
              <div>
                <a href="producto-form.php?id=<?= (int)$p['id'] ?>" class="fw-bold text-dark"><?= e($p['name']) ?></a>
                <div class="small text-muted"><?= e($p['cat_name']) ?><?= $p['storage'] ? ' · ' . e($p['storage']) : '' ?><?= $p['color'] ? ' · ' . e($p['color']) : '' ?> · <?= condition_label($p['item_condition']) ?></div>
              </div>
            </div>
          </td>
          <td data-label="Batería">
            <?php if ($p['battery_health'] !== null && $p['type'] === 'celular'): $b = (int)$p['battery_health']; ?>
              <span class="battery <?= battery_class($b) ?>"><span class="bar"><span class="fill d-block" style="width:<?= $b ?>%"></span></span><?= $b ?>%</span>
            <?php else: ?><span class="text-muted">—</span><?php endif; ?>
          </td>
          <td data-label="Precio" class="text-nowrap">
            <b><?= money($fp) ?></b>
            <?php if ((float)$p['discount_percent'] > 0): ?><div class="price-old small"><?= money($p['price']) ?></div><?php endif; ?>
          </td>
          <td data-label="Desc."><?= (float)$p['discount_percent'] > 0 ? '<span class="badge badge-soft-danger">-' . rtrim(rtrim(number_format((float)$p['discount_percent'], 2), '0'), '.') . '%</span>' : '<span class="text-muted">—</span>' ?></td>
          <td data-label="Stock" class="text-nowrap">
            <?php if ($pc = product_colors((int)$p['id'])): ?>
              <div class="fw-bold"><?= (int)$p['stock'] ?> en total</div>
              <?php foreach ($pc as $c): [$ct, $cc] = stock_label((int)$c['stock']); ?>
                <div class="small d-flex align-items-center gap-1 justify-content-end justify-content-md-start">
                  <span class="dot-c" style="background:<?= e($c['hex']) ?>"></span><?= e($c['name']) ?>: <b><?= (int)$c['stock'] ?></b>
                  <?php if ((int)$c['stock'] <= 1): ?><span class="stock <?= $cc ?>"></span><?php endif; ?>
                </div>
              <?php endforeach; ?>
            <?php else: ?>
            <div class="d-flex align-items-center gap-1">
              <form method="post" class="m-0"><?= csrf_field() ?><input type="hidden" name="action" value="stock"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="delta" value="-1">
                <button class="btn btn-sm btn-dark-soft px-2 py-0" <?= $p['stock'] <= 0 ? 'disabled' : '' ?>>−</button></form>
              <b class="px-1"><?= (int)$p['stock'] ?></b>
              <form method="post" class="m-0"><?= csrf_field() ?><input type="hidden" name="action" value="stock"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="delta" value="1">
                <button class="btn btn-sm btn-dark-soft px-2 py-0">+</button></form>
            </div>
            <span class="stock <?= $sClass ?> small"><?= $sText ?></span>
            <?php endif; ?>
          </td>
          <td data-label="Vendidos" class="small text-nowrap">
            <div title="Vendidos en línea"><i class="bi bi-globe2 text-primary me-1"></i><?= (int)$p['sold_online'] ?> en línea</div>
            <div title="Vendidos en tienda"><i class="bi bi-shop me-1"></i><?= (int)$p['sold_fisico'] ?> en físico</div>
          </td>
          <td data-label="Estado"><?= $p['active'] ? '<span class="badge badge-soft-success">Visible</span>' : '<span class="badge badge-soft-secondary">Oculto</span>' ?>
            <?= $p['featured'] ? '<span class="badge badge-soft-warning"><i class="bi bi-star-fill"></i></span>' : '' ?></td>
          <td data-label="Acciones" class="text-end text-nowrap">
            <a href="producto-form.php?id=<?= (int)$p['id'] ?>" class="btn btn-sm btn-soft" title="Editar"><i class="bi bi-pencil"></i></a>
            <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <button class="btn btn-sm btn-dark-soft" title="<?= $p['active'] ? 'Ocultar' : 'Mostrar' ?>"><i class="bi <?= $p['active'] ? 'bi-eye-slash' : 'bi-eye' ?>"></i></button></form>
            <form method="post" class="d-inline" data-confirm="¿Eliminar «<?= e($p['name']) ?>»?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <button class="btn btn-sm btn-dark-soft text-danger" title="Eliminar"><i class="bi bi-trash3"></i></button></form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$products): ?><tr><td colspan="8" class="text-center text-muted py-5">No hay productos con esos filtros.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
