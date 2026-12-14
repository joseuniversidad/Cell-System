<?php
require __DIR__ . '/../includes/bootstrap.php';
require_admin();
csrf_check();

$id = (int)($_GET['id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        change_sale_status($id, (string)($_POST['status'] ?? ''));
        flash('success', 'Estado actualizado.' . (($_POST['status'] ?? '') === 'cancelado' ? ' El stock fue devuelto al inventario.' : ''));
    } catch (RuntimeException $ex) {
        flash('danger', $ex->getMessage());
    }
    redirect('admin/venta.php?id=' . $id);
}

$st = db()->prepare('SELECT s.*, u.name seller FROM sales s LEFT JOIN users u ON u.id = s.created_by WHERE s.id = ?');
$st->execute([$id]);
$s = $st->fetch();
if (!$s) {
    flash('danger', 'Venta no encontrada.');
    redirect('admin/ventas.php');
}
$items = db()->prepare('SELECT i.*, p.stock FROM sale_items i LEFT JOIN products p ON p.id = i.product_id WHERE i.sale_id = ?');
$items->execute([$id]);
$items = $items->fetchAll();

$pageTitle = 'Venta ' . $s['code'];
require __DIR__ . '/partials/header.php';
$isPdf = $s['receipt_file'] && str_ends_with($s['receipt_file'], '.pdf');
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3 no-print">
  <a href="ventas.php" class="btn btn-dark-soft btn-sm"><i class="bi bi-arrow-left me-1"></i>Volver</a>
  <button onclick="print()" class="btn btn-dark-soft btn-sm"><i class="bi bi-printer me-1"></i>Imprimir recibo</button>
</div>

<div class="row g-4">
  <div class="col-xl-8">
    <div class="panel p-4 mb-4">
      <div class="d-flex justify-content-between flex-wrap gap-3 mb-4">
        <div>
          <div class="small text-muted">Venta</div>
          <div class="h4 fw-800 mb-1"><?= e($s['code']) ?></div>
          <div class="small text-muted"><?= date('d/m/Y h:i A', strtotime($s['created_at'])) ?></div>
        </div>
        <div class="text-end">
          <div class="mb-2"><?= channel_badge($s['channel']) ?> <?= status_badge($s['status']) ?></div>
          <div class="small"><?= payment_label($s['payment_method']) ?></div>
          <?php if ($s['seller']): ?><div class="small text-muted">Registrada por <?= e($s['seller']) ?></div><?php endif; ?>
        </div>
      </div>

      <div class="alert <?= $s['channel'] === 'online' ? 'alert-primary' : 'alert-secondary' ?> border-0 rounded-4 small">
        <?php if ($s['channel'] === 'online'): ?>
          <i class="bi bi-globe2 me-1"></i>Esta venta se realizó <b>en línea</b> desde la tienda web.
        <?php else: ?>
          <i class="bi bi-shop me-1"></i>Esta venta se realizó <b>en la tienda física</b>.
        <?php endif; ?>
      </div>

      <div class="table-responsive">
        <table class="table table-modern table-stack">
          <thead><tr><th>Producto</th><th class="text-center">Cant.</th><th class="text-end">Precio</th><th class="text-end">Desc.</th><th class="text-end">Total</th><th class="no-print">Stock actual</th></tr></thead>
          <tbody>
          <?php foreach ($items as $it): ?>
            <tr>
              <td data-label="Producto" class="fw-semibold"><?= e($it['product_name']) ?></td>
              <td data-label="Cant." class="text-center"><?= (int)$it['qty'] ?></td>
              <td data-label="Precio" class="text-end"><?= money($it['unit_price']) ?></td>
              <td data-label="Desc." class="text-end"><?= (float)$it['discount_percent'] > 0 ? '-' . (float)$it['discount_percent'] . '%' : '—' ?></td>
              <td data-label="Total" class="text-end fw-bold"><?= money($it['final_price'] * $it['qty']) ?></td>
              <td data-label="Stock actual" class="no-print">
                <?php if ($it['stock'] !== null): [$t, $c] = stock_label((int)$it['stock']); ?><span class="stock <?= $c ?> small"><?= $t ?></span><?php else: ?>—<?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="ms-auto summary-box">
        <div class="summary-row"><span class="text-muted">Subtotal</span><span><?= money($s['subtotal']) ?></span></div>
        <?php if ((float)$s['discount_total'] > 0): ?><div class="summary-row text-danger"><span>Descuentos</span><span>- <?= money($s['discount_total']) ?></span></div><?php endif; ?>
        <div class="summary-row summary-total"><span>Total</span><span><?= money($s['total']) ?></span></div>
      </div>
    </div>
  </div>

  <div class="col-xl-4">
    <div class="panel p-4 mb-4 no-print">
      <h6 class="fw-bold mb-3">Cambiar estado</h6>
      <form method="post" class="d-grid gap-2" data-confirm="¿Confirmas el cambio de estado?">
        <?= csrf_field() ?>
        <?php
          $actions = [
            'pagado'    => ['btn-soft', 'bi-check2-circle', 'Marcar como pagado'],
            'entregado' => ['btn-brand', 'bi-box-seam', 'Marcar como entregado'],
            'pendiente' => ['btn-dark-soft', 'bi-hourglass', 'Volver a pendiente'],
            'cancelado' => ['btn-outline-danger', 'bi-x-circle', 'Cancelar (devuelve stock)'],
          ];
          foreach ($actions as $k => [$cls, $ic, $lbl]): if ($k === $s['status']) continue; ?>
          <button name="status" value="<?= $k ?>" class="btn <?= $cls ?>"><i class="bi <?= $ic ?> me-1"></i><?= $lbl ?></button>
        <?php endforeach; ?>
      </form>
    </div>

    <div class="panel p-4 mb-4">
      <h6 class="fw-bold mb-3">Cliente</h6>
      <div class="fw-semibold"><?= e($s['customer_name']) ?></div>
      <?php if ($s['customer_phone']): ?>
        <div class="small"><i class="bi bi-telephone me-1"></i><?= e($s['customer_phone']) ?>
          <a class="ms-2 text-success no-print" target="_blank" rel="noopener" href="https://wa.me/<?= e(preg_replace('/\D/', '', $s['customer_phone'])) ?>?text=<?= urlencode('Hola ' . $s['customer_name'] . ', te escribimos de ' . setting('store_name') . ' sobre tu pedido ' . $s['code']) ?>"><i class="bi bi-whatsapp"></i></a></div>
      <?php endif; ?>
      <?php if ($s['customer_email']): ?><div class="small"><i class="bi bi-envelope me-1"></i><?= e($s['customer_email']) ?></div><?php endif; ?>
      <?php if ($s['channel'] === 'online'): ?>
        <hr><div class="small"><b>Entrega:</b> <?= $s['delivery'] === 'envio' ? 'Envío a domicilio' : 'Retiro en tienda' ?></div>
        <?php if ($s['address']): ?><div class="small text-muted"><?= e($s['address']) ?></div><?php endif; ?>
      <?php endif; ?>
      <?php if ($s['notes']): ?><hr><div class="small"><b>Nota:</b> <?= e($s['notes']) ?></div><?php endif; ?>
    </div>

    <?php if ($s['payment_method'] === 'transferencia'): ?>
      <div class="panel p-4">
        <h6 class="fw-bold mb-3"><i class="bi bi-bank me-1"></i>Transferencia</h6>
        <div class="small mb-2"><b>Referencia:</b> <?= e($s['transfer_ref'] ?: '—') ?></div>
        <?php if ($s['receipt_file']): ?>
          <?php if ($isPdf): ?>
            <a href="<?= e(url('uploads/' . $s['receipt_file'])) ?>" target="_blank" class="btn btn-soft w-100"><i class="bi bi-file-earmark-pdf me-1"></i>Ver comprobante (PDF)</a>
          <?php else: ?>
            <a href="<?= e(url('uploads/' . $s['receipt_file'])) ?>" target="_blank"><img src="<?= e(url('uploads/' . $s['receipt_file'])) ?>" class="img-fluid rounded-4 border" alt="Comprobante"></a>
          <?php endif; ?>
        <?php else: ?>
          <div class="small text-muted">El cliente aún no ha subido comprobante.</div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
