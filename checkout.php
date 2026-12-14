<?php
require __DIR__ . '/includes/bootstrap.php';
csrf_check();

$lines = array_filter(cart_lines(), fn($l) => $l['qty'] > 0);
if (!$lines) {
    flash('warning', 'Tu carrito está vacío o los productos se agotaron.');
    redirect('carrito.php');
}
$user = current_user();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name     = trim((string)($_POST['name'] ?? ''));
    $phone    = trim((string)($_POST['phone'] ?? ''));
    $email    = trim((string)($_POST['email'] ?? ''));
    $delivery = ($_POST['delivery'] ?? '') === 'envio' ? 'envio' : 'retiro';
    $address  = trim((string)($_POST['address'] ?? ''));
    $payment  = ($_POST['payment'] ?? '') === 'efectivo' ? 'efectivo' : 'transferencia';
    $ref      = trim((string)($_POST['transfer_ref'] ?? ''));
    $notes    = trim((string)($_POST['notes'] ?? ''));

    if ($name === '')  $errors[] = 'Escribe tu nombre completo.';
    if ($phone === '') $errors[] = 'Escribe un teléfono de contacto.';
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'El correo no es válido.';
    if ($delivery === 'envio' && $address === '') $errors[] = 'Escribe la dirección de envío.';

    $receipt = null;
    if (!$errors && $payment === 'transferencia') {
        try {
            $receipt = upload_file('receipt', 'receipts', true);
        } catch (RuntimeException $ex) {
            $errors[] = $ex->getMessage();
        }
    }

    if (!$errors) {
        try {
            $items = [];
            foreach ($lines as $l) $items[$l['key']] = $l['qty'];
            $sale = create_sale($items, [
                'user_id'        => $user['id'] ?? null,
                'customer_name'  => $name,
                'customer_phone' => $phone,
                'customer_email' => $email ?: null,
                'channel'        => 'online',
                'payment_method' => $payment,
                'status'         => 'pendiente',
                'delivery'       => $delivery,
                'address'        => $delivery === 'envio' ? $address : null,
                'notes'          => $notes ?: null,
                'transfer_ref'   => $ref ?: null,
                'receipt_file'   => $receipt,
            ]);
            $_SESSION['cart'] = [];
            $_SESSION['my_orders'][] = $sale['code'];
            redirect('pedido.php?c=' . $sale['code'] . '&t=' . $sale['token']);
        } catch (RuntimeException $ex) {
            $errors[] = $ex->getMessage();
        }
    }
}

$subtotal = $total = 0;
foreach ($lines as $l) {
    $subtotal += (float)$l['p']['price'] * $l['qty'];
    $total    += $l['total'];
}
$payment = $_POST['payment'] ?? 'transferencia';
$delivery = $_POST['delivery'] ?? 'retiro';

$pageTitle = 'Finalizar compra';
require __DIR__ . '/includes/header.php';
?>
<div class="container mt-4">
  <h1 class="section-title h3 mb-4"><i class="bi bi-shield-lock me-2"></i>Finalizar compra</h1>

  <?php if ($errors): ?>
    <div class="alert alert-danger rounded-4 border-0"><ul class="mb-0"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <form method="post" enctype="multipart/form-data" class="row g-4">
    <?= csrf_field() ?>
    <div class="col-lg-7">
      <div class="panel p-4 mb-4">
        <h5 class="fw-bold mb-3"><span class="badge badge-soft-primary me-2">1</span>Tus datos</h5>
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label">Nombre completo *</label><input name="name" class="form-control" required value="<?= old('name', $user['name'] ?? '') ?>"></div>
          <div class="col-md-6"><label class="form-label">Teléfono / WhatsApp *</label><input name="phone" class="form-control" required value="<?= old('phone', $user['phone'] ?? '') ?>"></div>
          <div class="col-12"><label class="form-label">Correo electrónico</label><input type="email" name="email" class="form-control" value="<?= old('email', $user['email'] ?? '') ?>"></div>
        </div>
        <?php if (!$user): ?>
          <div class="small text-muted mt-3"><i class="bi bi-info-circle me-1"></i>¿Tienes cuenta? <a href="<?= url('login.php?next=' . urlencode(url('checkout.php'))) ?>">Inicia sesión</a> para ver tus pedidos luego.</div>
        <?php endif; ?>
      </div>

      <div class="panel p-4 mb-4">
        <h5 class="fw-bold mb-3"><span class="badge badge-soft-primary me-2">2</span>Entrega</h5>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="pay-option"><input type="radio" name="delivery" value="retiro" <?= $delivery !== 'envio' ? 'checked' : '' ?>>
              <span class="box"><i class="bi bi-shop"></i><span><b>Retiro en tienda</b><br><small class="text-muted"><?= e(setting('address')) ?></small></span></span></label>
          </div>
          <div class="col-md-6">
            <label class="pay-option"><input type="radio" name="delivery" value="envio" <?= $delivery === 'envio' ? 'checked' : '' ?>>
              <span class="box"><i class="bi bi-truck"></i><span><b>Envío a domicilio</b><br><small class="text-muted">Coordinamos por WhatsApp</small></span></span></label>
          </div>
          <div class="col-12" id="addressBox" style="<?= $delivery === 'envio' ? '' : 'display:none' ?>">
            <label class="form-label">Dirección de envío *</label>
            <textarea name="address" rows="2" class="form-control" placeholder="Dirección, zona, municipio, departamento y una referencia"><?= old('address') ?></textarea>
          </div>
        </div>
      </div>

      <div class="panel p-4">
        <h5 class="fw-bold mb-3"><span class="badge badge-soft-primary me-2">3</span>Método de pago</h5>
        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <label class="pay-option"><input type="radio" name="payment" value="transferencia" <?= $payment !== 'efectivo' ? 'checked' : '' ?>>
              <span class="box"><i class="bi bi-bank"></i><span><b>Transferencia bancaria</b><br><small class="text-muted">Sube tu comprobante</small></span></span></label>
          </div>
          <div class="col-md-6">
            <label class="pay-option"><input type="radio" name="payment" value="efectivo" <?= $payment === 'efectivo' ? 'checked' : '' ?>>
              <span class="box"><i class="bi bi-cash-coin"></i><span><b>Efectivo</b><br><small class="text-muted">Pagas al retirar o recibir</small></span></span></label>
          </div>
        </div>

        <div id="transferBox" style="<?= $payment === 'efectivo' ? 'display:none' : '' ?>">
          <div class="bank-card mb-3">
            <small>Banco</small><div class="fw-bold mb-2"><?= e(setting('bank_name')) ?> · <?= e(setting('bank_type')) ?></div>
            <small>Número de cuenta</small>
            <div class="acc mb-2 d-flex align-items-center gap-2"><?= e(setting('bank_account')) ?>
              <button type="button" class="btn btn-sm btn-outline-light py-0 px-2" data-copy="<?= e(setting('bank_account')) ?>"><i class="bi bi-clipboard"></i></button></div>
            <div class="row">
              <div class="col"><small>Titular</small><div class="fw-semibold"><?= e(setting('bank_holder')) ?></div></div>
              <div class="col"><small>Identificación</small><div class="fw-semibold"><?= e(setting('bank_id')) ?></div></div>
            </div>
            <div class="mt-3"><small>Monto a transferir</small><div class="acc"><?= money($total) ?></div></div>
          </div>
          <div class="row g-3">
            <div class="col-md-6"><label class="form-label">No. de referencia (opcional)</label><input name="transfer_ref" class="form-control" value="<?= old('transfer_ref') ?>"></div>
            <div class="col-md-6"><label class="form-label">Comprobante (JPG, PNG o PDF)</label><input type="file" name="receipt" class="form-control" accept="image/*,application/pdf"></div>
          </div>
          <div class="small text-muted mt-2"><i class="bi bi-info-circle me-1"></i>Si aún no has transferido, puedes subir el comprobante después desde la página de tu pedido.</div>
        </div>
        <div id="cashBox" class="alert alert-success border-0 rounded-4 mb-0" style="<?= $payment === 'efectivo' ? '' : 'display:none' ?>">
          <i class="bi bi-cash-stack me-1"></i> Pagarás <b><?= money($total) ?></b> en efectivo al momento de retirar o recibir tu pedido. Reservamos los productos para ti.
        </div>

        <div class="mt-3"><label class="form-label">Notas (opcional)</label><textarea name="notes" rows="2" class="form-control" placeholder="Horario preferido, preguntas, etc."><?= old('notes') ?></textarea></div>
      </div>
    </div>

    <div class="col-lg-5">
      <div class="panel p-4 sticky-lg">
        <h5 class="fw-bold mb-3">Tu pedido</h5>
        <?php foreach ($lines as $l): $p = $l['p']; ?>
          <div class="d-flex gap-3 align-items-center mb-3">
            <div class="cart-thumb" style="width:56px;height:56px"><?= product_image($p) ?></div>
            <div class="flex-grow-1"><div class="fw-semibold small"><?= e($p['name']) ?></div><div class="small text-muted"><?= $l['color'] ? e($l['color']['name']) . ' · ' : '' ?>Cant: <?= $l['qty'] ?></div></div>
            <div class="fw-bold small"><?= money($l['total']) ?></div>
          </div>
        <?php endforeach; ?>
        <hr>
        <div class="summary-row"><span class="text-muted">Subtotal</span><span><?= money($subtotal) ?></span></div>
        <?php if ($subtotal > $total): ?><div class="summary-row text-danger"><span>Descuentos</span><span>- <?= money($subtotal - $total) ?></span></div><?php endif; ?>
        <div class="summary-row summary-total"><span>Total</span><span><?= money($total) ?></span></div>
        <button class="btn btn-brand btn-lg w-100 mt-3"><i class="bi bi-check2-circle me-1"></i>Confirmar pedido</button>
        <div class="small text-muted text-center mt-2">Al confirmar, reservamos tu(s) producto(s).</div>
      </div>
    </div>
  </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
