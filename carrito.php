<?php
require __DIR__ . '/includes/bootstrap.php';
csrf_check();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['id'] ?? 0);
    $cid    = (int)($_POST['color_id'] ?? 0);
    $qty    = max(1, (int)($_POST['qty'] ?? 1));
    $cart   = cart();
    // En "update" y "remove" llega la clave exacta de la línea (producto:color)
    if (!empty($_POST['key'])) {
        [$id, $cid] = item_key_parts((string)$_POST['key']);
    }
    $key = item_key($id, $cid);
    if (isset($cart[$id]) && !isset($cart[$key])) {      // carritos antiguos (sin color)
        $cart[$key] = $cart[$id];
        unset($cart[$id]);
    }

    if ($action === 'add' || $action === 'update') {
        $st = db()->prepare('SELECT name, stock FROM products WHERE id = ? AND active = 1');
        $st->execute([$id]);
        $p = $st->fetch();
        $colors = $p ? product_colors($id) : [];
        $color = null;
        foreach ($colors as $c) if ((int)$c['id'] === $cid) $color = $c;

        if (!$p) {
            flash('danger', 'Producto no disponible.');
        } elseif ($colors && !$color) {
            // Tiene colores y no eligió uno: llevarlo a la página para elegir
            flash('info', "Elige el color de «{$p['name']}».");
            redirect('producto.php?id=' . $id . '#colores');
        } else {
            $label = $p['name'] . ($color ? " ({$color['name']})" : '');
            $stock = $color ? (int)$color['stock'] : (int)$p['stock'];
            $new   = $action === 'add' ? ($cart[$key] ?? 0) + $qty : $qty;
            if ($stock <= 0) {
                flash('danger', "«{$label}» está agotado.");
                unset($cart[$key]);
            } elseif ($new > $stock) {
                $cart[$key] = $stock;
                flash('warning', "Solo " . ($stock === 1 ? 'queda 1 unidad' : "quedan $stock unidades") . " de «{$label}».");
            } else {
                $cart[$key] = $new;
                if ($action === 'add') flash('success', "«{$label}» se agregó al carrito.");
            }
        }
    } elseif ($action === 'remove') {
        unset($cart[$key]);
    } elseif ($action === 'clear') {
        $cart = [];
    }
    $_SESSION['cart'] = $cart;

    if (!empty($_POST['buy_now']) && $cart) {
        redirect('checkout.php');
    }
    // Volver a la página anterior (solo rutas internas)
    $back = 'carrito.php';
    if ($action === 'add' && !empty($_SERVER['HTTP_REFERER'])) {
        $ref = parse_url($_SERVER['HTTP_REFERER']);
        if (($ref['host'] ?? '') === ($_SERVER['HTTP_HOST'] ?? '') || !isset($ref['host'])) {
            $path = '/' . ltrim($ref['path'] ?? '', '/');
            $back = $path . (isset($ref['query']) ? '?' . $ref['query'] : '');
        }
    }
    redirect($back);
}

$lines = cart_lines();
$subtotal = $total = 0;
foreach ($lines as $l) {
    $subtotal += (float)$l['p']['price'] * $l['qty'];
    $total    += $l['total'];
}

$pageTitle = 'Carrito';
require __DIR__ . '/includes/header.php';
?>
<div class="container mt-4">
  <h1 class="section-title h3 mb-4"><i class="bi bi-bag me-2"></i>Tu carrito</h1>

  <?php if (!$lines): ?>
    <div class="panel empty-state">
      <i class="bi bi-bag-x"></i>
      <h5 class="mt-3">Tu carrito está vacío</h5>
      <p>Explora nuestros celulares y accesorios.</p>
      <a href="<?= url('index.php#catalogo') ?>" class="btn btn-brand">Ir al catálogo</a>
    </div>
  <?php else: ?>
  <div class="row g-4">
    <div class="col-lg-8">
      <div class="panel p-2 p-md-3">
        <?php foreach ($lines as $l): $p = $l['p']; $col = $l['color']; [$stockText, $stockClass] = stock_label($l['stock']); ?>
          <div class="cart-line p-2 p-md-3 border-bottom">
            <a href="<?= url('producto.php?id=' . $p['id']) ?>" class="cart-thumb"><?= product_image($p) ?></a>
            <div class="cart-info">
              <a href="<?= url('producto.php?id=' . $p['id']) ?>" class="fw-bold text-dark d-block"><?= e($p['name']) ?></a>
              <div class="small text-muted d-flex align-items-center gap-1">
                <?php if ($col): ?><span class="dot-c" style="background:<?= e($col['hex']) ?>"></span><?= e($col['name']) ?><?= $p['storage'] ? ' · ' . e($p['storage']) : '' ?>
                <?php else: ?><?= e(trim(($p['storage'] ?? '') . ' ' . ($p['color'] ?? ''))) ?><?php endif; ?>
              </div>
              <div class="stock <?= $stockClass ?> small"><?= $stockText ?></div>
              <?php if ($l['wanted'] > $l['qty']): ?>
                <div class="small text-danger">Ajustamos la cantidad al stock disponible.</div>
              <?php endif; ?>
            </div>
            <div class="cart-actions">
            <form method="post" class="d-flex align-items-center gap-1">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="update">
              <input type="hidden" name="key" value="<?= e($l['key']) ?>">
              <input type="number" name="qty" min="1" max="<?= max(1, $l['stock']) ?>" value="<?= max(1, $l['qty']) ?>"
                     class="form-control form-control-sm" style="width:72px" onchange="this.form.submit()" <?= $l['stock'] <= 0 ? 'disabled' : '' ?>>
            </form>
            <div class="text-end flex-grow-1">
              <div class="fw-bold"><?= money($l['total']) ?></div>
              <?php if ((float)$p['discount_percent'] > 0): ?><div class="price-old small"><?= money((float)$p['price'] * $l['qty']) ?></div><?php endif; ?>
            </div>
            <form method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="remove">
              <input type="hidden" name="key" value="<?= e($l['key']) ?>">
              <button class="btn btn-sm btn-link text-danger" title="Quitar"><i class="bi bi-trash3"></i></button>
            </form>
            </div>
          </div>
        <?php endforeach; ?>
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 p-3">
          <a href="<?= url('index.php#catalogo') ?>" class="btn btn-dark-soft"><i class="bi bi-arrow-left me-1"></i>Seguir comprando</a>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="clear"><button class="btn btn-link text-muted">Vaciar carrito</button></form>
        </div>
      </div>
    </div>
    <div class="col-lg-4">
      <div class="panel p-4 sticky-lg">
        <h5 class="fw-bold mb-3">Resumen</h5>
        <div class="summary-row"><span class="text-muted">Subtotal</span><span><?= money($subtotal) ?></span></div>
        <?php if ($subtotal > $total): ?>
          <div class="summary-row text-danger"><span>Descuentos</span><span>- <?= money($subtotal - $total) ?></span></div>
        <?php endif; ?>
        <div class="summary-row summary-total"><span>Total</span><span><?= money($total) ?></span></div>
        <a href="<?= url('checkout.php') ?>" class="btn btn-brand w-100 btn-lg mt-3 <?= $total <= 0 ? 'disabled' : '' ?>">Continuar al pago <i class="bi bi-arrow-right ms-1"></i></a>
        <div class="small text-muted text-center mt-3"><i class="bi bi-bank me-1"></i>Transferencia · <i class="bi bi-cash-coin me-1"></i>Efectivo</div>
      </div>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
