<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();

$st = db()->prepare('SELECT s.*, (SELECT SUM(qty) FROM sale_items WHERE sale_id = s.id) AS items
                     FROM sales s WHERE s.user_id = ? ORDER BY s.created_at DESC');
$st->execute([$user['id']]);
$orders = $st->fetchAll();

$pageTitle = 'Mis pedidos';
require __DIR__ . '/includes/header.php';
?>
<div class="container mt-4">
  <h1 class="section-title h3 mb-4"><i class="bi bi-receipt me-2"></i>Mis pedidos</h1>
  <?php if (!$orders): ?>
    <div class="panel empty-state"><i class="bi bi-receipt"></i><h5 class="mt-3">Aún no tienes pedidos</h5>
      <a href="<?= url('index.php#catalogo') ?>" class="btn btn-brand mt-2">Comprar ahora</a></div>
  <?php else: ?>
    <div class="panel overflow-hidden">
      <div class="table-responsive">
        <table class="table table-modern table-stack">
          <thead><tr><th>Pedido</th><th>Fecha</th><th>Artículos</th><th>Pago</th><th>Estado</th><th class="text-end">Total</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($orders as $o): ?>
            <tr>
              <td data-label="Pedido" class="fw-bold"><?= e($o['code']) ?></td>
              <td data-label="Fecha"><?= date('d/m/Y', strtotime($o['created_at'])) ?></td>
              <td data-label="Artículos"><?= (int)$o['items'] ?></td>
              <td data-label="Pago" class="small"><?= payment_label($o['payment_method']) ?></td>
              <td data-label="Estado"><?= status_badge($o['status']) ?></td>
              <td data-label="Total" class="text-end fw-bold"><?= money($o['total']) ?></td>
              <td data-label="" class="text-end"><a class="btn btn-sm btn-soft" href="<?= url('pedido.php?c=' . urlencode($o['code']) . '&t=' . urlencode($o['token'])) ?>">Ver</a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
