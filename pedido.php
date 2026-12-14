<?php
require __DIR__ . '/includes/bootstrap.php';
csrf_check();

$code  = (string)($_GET['c'] ?? '');
$token = (string)($_GET['t'] ?? '');
$st = db()->prepare('SELECT * FROM sales WHERE code = ?');
$st->execute([$code]);
$sale = $st->fetch();

$user = current_user();
$allowed = $sale && (
    hash_equals($sale['token'], $token) ||
    ($user && ((int)$sale['user_id'] === (int)$user['id'] || $user['role'] === 'admin'))
);
if (!$allowed) {
    flash('warning', 'Pedido no encontrado.');
    redirect('index.php');
}
$self = 'pedido.php?c=' . urlencode($sale['code']) . '&t=' . urlencode($sale['token']);

// Subir comprobante después
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $sale['payment_method'] === 'transferencia' && $sale['status'] === 'pendiente') {
    try {
        $file = upload_file('receipt', 'receipts', true);
        if ($file) {
            db()->prepare('UPDATE sales SET receipt_file = ?, transfer_ref = COALESCE(NULLIF(?, ""), transfer_ref) WHERE id = ?')
                ->execute([$file, trim((string)($_POST['transfer_ref'] ?? '')), $sale['id']]);
            flash('success', '¡Comprobante recibido! Verificaremos tu pago pronto.');
        } else {
            flash('warning', 'Selecciona un archivo.');
        }
    } catch (RuntimeException $ex) {
        flash('danger', $ex->getMessage());
    }
    redirect($self);
}

$items = db()->prepare('SELECT * FROM sale_items WHERE sale_id = ?');
$items->execute([$sale['id']]);
$items = $items->fetchAll();

$steps = ['pendiente' => 1, 'pagado' => 2, 'entregado' => 3];
$step = $steps[$sale['status']] ?? 0;

$pageTitle = 'Pedido ' . $sale['code'];
require __DIR__ . '/includes/header.php';
?>
<div class="container mt-4" style="max-width:920px">
  <div class="panel p-3 p-md-5 text-center mb-4">
    <?php if ($sale['status'] === 'cancelado'): ?>
      <div class="display-5 text-danger"><i class="bi bi-x-circle"></i></div>
      <h1 class="h3 fw-800 mt-2">Pedido cancelado</h1>
    <?php else: ?>
      <div class="display-5" style="color:var(--ok)"><i class="bi bi-check-circle-fill"></i></div>
      <h1 class="h3 fw-800 mt-2">¡Gracias por tu compra, <?= e(explode(' ', $sale['customer_name'])[0]) ?>!</h1>
    <?php endif; ?>
    <p class="text-muted mb-1">Número de pedido</p>
    <div class="h4 fw-800 mb-3"><?= e($sale['code']) ?></div>
    <div class="d-flex justify-content-center gap-2 flex-wrap"><?= status_badge($sale['status']) ?> <?= channel_badge($sale['channel']) ?></div>

    <?php if ($sale['status'] !== 'cancelado'): ?>
      <div class="row text-center mt-4 g-0 small">
        <?php foreach (['Pedido recibido', 'Pago confirmado', 'Entregado'] as $i => $label): $done = $step >= $i + 1; ?>
          <div class="col">
            <div class="mx-auto rounded-circle d-grid mb-1" style="width:38px;height:38px;place-items:center;background:<?= $done ? 'var(--accent)' : 'var(--line-soft)' ?>;color:<?= $done ? '#fff' : 'var(--muted)' ?>">
              <i class="bi <?= $done ? 'bi-check-lg' : 'bi-circle' ?>"></i>
            </div>
            <span class="<?= $done ? 'fw-bold' : 'text-muted' ?>"><?= $label ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="row g-4">
    <div class="col-md-7">
      <?php if ($sale['payment_method'] === 'transferencia' && $sale['status'] === 'pendiente'): ?>
        <div class="panel p-3 p-md-4 mb-4">
          <h5 class="fw-bold mb-3"><i class="bi bi-bank me-2"></i>Datos para la transferencia</h5>
          <div class="bank-card mb-3">
            <small>Banco</small><div class="fw-bold mb-2"><?= e(setting('bank_name')) ?> · <?= e(setting('bank_type')) ?></div>
            <small>Número de cuenta</small><div class="acc mb-2"><?= e(setting('bank_account')) ?></div>
            <div class="row"><div class="col"><small>Titular</small><div class="fw-semibold"><?= e(setting('bank_holder')) ?></div></div>
              <div class="col"><small>Identificación</small><div class="fw-semibold"><?= e(setting('bank_id')) ?></div></div></div>
            <div class="mt-3"><small>Monto</small><div class="acc"><?= money($sale['total']) ?></div></div>
          </div>
          <?php if ($sale['receipt_file']): ?>
            <div class="alert alert-info border-0 rounded-4 mb-0"><i class="bi bi-hourglass-split me-1"></i>Recibimos tu comprobante. Estamos verificando el pago.</div>
          <?php else: ?>
            <form method="post" enctype="multipart/form-data" class="row g-2">
              <?= csrf_field() ?>
              <div class="col-12 small text-muted">¿Ya transferiste? Sube tu comprobante:</div>
              <div class="col-md-5"><input name="transfer_ref" class="form-control" placeholder="No. de referencia"></div>
              <div class="col-md-7"><input type="file" name="receipt" class="form-control" accept="image/*,application/pdf" required></div>
              <div class="col-12 d-grid"><button class="btn btn-brand"><i class="bi bi-upload me-1"></i>Enviar comprobante</button></div>
            </form>
          <?php endif; ?>
        </div>
      <?php elseif ($sale['payment_method'] === 'efectivo' && $sale['status'] === 'pendiente'): ?>
        <div class="panel p-3 p-md-4 mb-4">
          <h5 class="fw-bold mb-2"><i class="bi bi-cash-coin me-2"></i>Pago en efectivo</h5>
          <p class="mb-0 text-muted">Paga <b class="text-dark"><?= money($sale['total']) ?></b> al <?= $sale['delivery'] === 'envio' ? 'recibir tu pedido' : 'retirarlo en ' . e(setting('address')) ?>. Te contactaremos al <?= e($sale['customer_phone']) ?>.</p>
        </div>
      <?php endif; ?>

      <div class="panel p-3 p-md-4">
        <h5 class="fw-bold mb-3">Detalles</h5>
        <div class="summary-row"><span class="text-muted">Fecha</span><span><?= date('d/m/Y h:i A', strtotime($sale['created_at'])) ?></span></div>
        <div class="summary-row"><span class="text-muted">Pago</span><span><?= payment_label($sale['payment_method']) ?></span></div>
        <div class="summary-row"><span class="text-muted">Entrega</span><span><?= $sale['delivery'] === 'envio' ? 'Envío a domicilio' : 'Retiro en tienda' ?></span></div>
        <?php if ($sale['address']): ?><div class="summary-row"><span class="text-muted">Dirección</span><span class="text-end"><?= e($sale['address']) ?></span></div><?php endif; ?>
        <?php if (setting('whatsapp')): ?>
          <a class="btn btn-success w-100 mt-3" target="_blank" rel="noopener"
             href="https://wa.me/<?= e(setting('whatsapp')) ?>?text=<?= urlencode('Hola, tengo una consulta sobre mi pedido ' . $sale['code']) ?>"><i class="bi bi-whatsapp me-1"></i>Escríbenos por WhatsApp</a>
        <?php endif; ?>
      </div>
    </div>

    <div class="col-md-5">
      <div class="panel p-3 p-md-4">
        <h5 class="fw-bold mb-3">Productos</h5>
        <?php foreach ($items as $it): ?>
          <div class="d-flex justify-content-between mb-2 small">
            <span class="me-2"><?= (int)$it['qty'] ?> × <?= e($it['product_name']) ?></span>
            <b><?= money($it['final_price'] * $it['qty']) ?></b>
          </div>
        <?php endforeach; ?>
        <hr>
        <div class="summary-row"><span class="text-muted">Subtotal</span><span><?= money($sale['subtotal']) ?></span></div>
        <?php if ((float)$sale['discount_total'] > 0): ?><div class="summary-row text-danger"><span>Descuentos</span><span>- <?= money($sale['discount_total']) ?></span></div><?php endif; ?>
        <div class="summary-row summary-total"><span>Total</span><span><?= money($sale['total']) ?></span></div>
      </div>
      <a href="<?= url() ?>" class="btn btn-dark-soft w-100 mt-3"><i class="bi bi-arrow-left me-1"></i>Volver a la tienda</a>
    </div>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
