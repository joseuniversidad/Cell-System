<?php
require __DIR__ . '/../includes/bootstrap.php';
$admin = require_admin();
csrf_check();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $items = [];
    foreach ((array)($_POST['items'] ?? []) as $key => $qty) {
        [$pid, $cid] = item_key_parts((string)$key);
        if ((int)$qty > 0 && $pid) $items[item_key($pid, $cid)] = (int)$qty;
    }
    $payment = ($_POST['payment'] ?? '') === 'transferencia' ? 'transferencia' : 'efectivo';
    if (!$items) $errors[] = 'Agrega al menos un producto.';
    if (!$errors) {
        try {
            $sale = create_sale($items, [
                'customer_name'  => trim((string)($_POST['customer_name'] ?? '')) ?: 'Cliente en tienda',
                'customer_phone' => trim((string)($_POST['customer_phone'] ?? '')) ?: null,
                'channel'        => 'fisico',
                'payment_method' => $payment,
                'status'         => 'entregado',
                'transfer_ref'   => $payment === 'transferencia' ? (trim((string)($_POST['transfer_ref'] ?? '')) ?: null) : null,
                'notes'          => trim((string)($_POST['notes'] ?? '')) ?: null,
                'created_by'     => $admin['id'],
            ]);
            flash('success', "Venta {$sale['code']} registrada en tienda física. El inventario se actualizó.");
            redirect('admin/venta.php?id=' . $sale['id']);
        } catch (RuntimeException $ex) {
            $errors[] = $ex->getMessage();
        }
    }
}

$products = db()->query('SELECT p.*, c.icon, c.type, c.name cat_name FROM products p JOIN categories c ON c.id = p.category_id
                         WHERE p.active = 1 ORDER BY p.stock = 0, c.sort, p.name')->fetchAll();
// Cada color es una opción aparte, con su propio stock
$variants = [];
foreach ($products as $p) {
    $cols = product_colors((int)$p['id']);
    if (!$cols) {
        $variants[] = ['key' => item_key((int)$p['id']), 'p' => $p, 'stock' => (int)$p['stock'], 'name' => $p['name'],
                       'sub' => trim(($p['storage'] ?? '') . ' ' . ($p['color'] ?? '')), 'hex' => null];
        continue;
    }
    foreach ($cols as $c) {
        $pv = $p;
        if ($c['image']) $pv['image'] = $c['image'];
        $variants[] = ['key' => item_key((int)$p['id'], (int)$c['id']), 'p' => $pv, 'stock' => (int)$c['stock'],
                       'name' => $p['name'] . ' — ' . $c['name'], 'sub' => trim(($p['storage'] ?? '') . ' ' . $c['name']), 'hex' => $c['hex']];
    }
}
usort($variants, fn($a, $b) => ($a['stock'] <= 0) <=> ($b['stock'] <= 0));
$catalog = array_map(fn($v) => [
    'id' => $v['key'], 'name' => $v['name'], 'stock' => $v['stock'],
    'price' => (float)$v['p']['price'], 'final' => final_price($v['p']), 'disc' => (float)$v['p']['discount_percent'],
], $variants);

$pageTitle = 'Venta en tienda física';
$bodyClass = 'pos-page';
require __DIR__ . '/partials/header.php';
?>
<?php if ($errors): ?>
  <div class="alert alert-danger rounded-4 border-0"><?= implode('<br>', array_map('e', $errors)) ?></div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-xl-7">
    <div class="panel p-3 mb-3">
      <div class="input-group">
        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
        <input type="search" id="posSearch" class="form-control" placeholder="Buscar producto por nombre, color, almacenamiento..." autofocus>
      </div>
    </div>
    <div class="row g-3" id="posGrid">
      <?php foreach ($variants as $v): $p = $v['p']; [$sText, $sClass] = stock_label($v['stock']); ?>
        <div class="col-sm-6 col-lg-4 pos-item" data-search="<?= e(mb_strtolower($v['name'] . ' ' . $p['brand'] . ' ' . $p['color'] . ' ' . $p['storage'] . ' ' . $p['cat_name'])) ?>">
          <div class="panel p-3 h-100 pos-product <?= $v['stock'] <= 0 ? 'disabled' : '' ?>" data-add="<?= e($v['key']) ?>">
            <div class="d-flex gap-2 align-items-center mb-2">
              <div class="tbl-thumb"><?= product_image($p) ?></div>
              <div class="small fw-bold lh-sm"><?= e($p['name']) ?><div class="text-muted fw-normal d-flex align-items-center gap-1"><?php if ($v['hex']): ?><span class="dot-c" style="background:<?= e($v['hex']) ?>"></span><?php endif; ?><?= e($v['sub']) ?></div></div>
            </div>
            <div class="d-flex justify-content-between align-items-end">
              <div>
                <div class="fw-bold"><?= money(final_price($p)) ?></div>
                <?php if ((float)$p['discount_percent'] > 0): ?><span class="badge badge-soft-danger">-<?= (float)$p['discount_percent'] ?>%</span><?php endif; ?>
              </div>
              <span class="stock <?= $sClass ?> small" data-stock-label="<?= e($v['key']) ?>"><?= $sText ?></span>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="col-xl-5">
    <form method="post" class="panel p-3 p-md-4 sticky-xl" id="posForm" style="scroll-margin-top:80px">
      <?= csrf_field() ?>
      <h6 class="fw-bold mb-3"><i class="bi bi-cart3 me-1"></i>Venta actual <span class="badge badge-soft-dark ms-1"><i class="bi bi-shop me-1"></i>Física</span></h6>
      <div id="posLines" class="mb-3"><div class="text-muted small text-center py-4" id="posEmpty">Toca un producto para agregarlo.</div></div>

      <div class="summary-row"><span class="text-muted">Subtotal</span><span id="posSub">—</span></div>
      <div class="summary-row text-danger"><span>Descuentos</span><span id="posDisc">—</span></div>
      <div class="summary-row summary-total"><span>Total</span><span id="posTotal">—</span></div>

      <div class="row g-2 mt-2">
        <div class="col-6">
          <label class="pay-option"><input type="radio" name="payment" value="efectivo" checked>
            <span class="box py-2"><i class="bi bi-cash-coin fs-4"></i><b class="small">Efectivo</b></span></label>
        </div>
        <div class="col-6">
          <label class="pay-option"><input type="radio" name="payment" value="transferencia">
            <span class="box py-2"><i class="bi bi-bank fs-4"></i><b class="small">Transferencia</b></span></label>
        </div>
      </div>
      <div id="cashCalc" class="row g-2 mt-1">
        <div class="col-6"><label class="form-label small mb-1">Recibido</label><input type="number" step="0.01" id="cashIn" class="form-control form-control-sm"></div>
        <div class="col-6"><label class="form-label small mb-1">Devuelta</label><div class="form-control form-control-sm bg-light fw-bold" id="cashOut">—</div></div>
      </div>
      <div id="refBox" class="mt-2" style="display:none"><input name="transfer_ref" class="form-control form-control-sm" placeholder="No. de referencia de la transferencia"></div>

      <div class="row g-2 mt-2">
        <div class="col-12 col-sm-7"><input name="customer_name" class="form-control form-control-sm" placeholder="Nombre del cliente (opcional)"></div>
        <div class="col-12 col-sm-5"><input name="customer_phone" class="form-control form-control-sm" placeholder="Teléfono"></div>
        <div class="col-12"><input name="notes" class="form-control form-control-sm" placeholder="Nota (opcional)"></div>
      </div>
      <button class="btn btn-brand btn-lg w-100 mt-3" id="posSubmit" disabled><i class="bi bi-check2-circle me-1"></i>Registrar venta</button>
    </form>
  </div>
</div>

<!-- Botón flotante (celular): lleva al resumen de la venta -->
<a href="#posForm" class="btn btn-brand pos-fab" id="posFab">
  <span><i class="bi bi-cart3 me-1"></i><span id="fabCount">0</span> producto(s)</span>
  <b id="fabTotal"><?= money(0) ?></b>
</a>

<script>
(() => {
  const catalog = Object.fromEntries(<?= json_encode($catalog, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>.map(p => [p.id, p]));
  const cur = <?= json_encode(setting('currency', 'Q')) ?>;
  const fmt = n => cur + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const cart = {};
  const lines = document.getElementById('posLines');
  let total = 0;

  const stockText = n => n <= 0 ? ['Agotado', 'stock-out'] : n === 1 ? ['¡Solo queda 1!', 'stock-last'] : n <= 5 ? [`Solo quedan ${n}`, 'stock-low'] : [`Disponible (${n} en stock)`, 'stock-ok'];

  function render() {
    lines.innerHTML = '';
    let sub = 0; total = 0;
    Object.entries(cart).forEach(([id, qty]) => {
      const p = catalog[id];
      sub += p.price * qty; total += p.final * qty;
      const row = document.createElement('div');
      row.className = 'd-flex align-items-center gap-2 py-2 border-bottom';
      row.innerHTML = `<div class="flex-grow-1 small"><b></b><div class="text-muted">${fmt(p.final)} c/u</div></div>
        <button type="button" class="btn btn-sm btn-dark-soft px-2 py-0" data-d="-1">−</button>
        <b style="min-width:22px" class="text-center">${qty}</b>
        <button type="button" class="btn btn-sm btn-dark-soft px-2 py-0" data-d="1" ${qty >= p.stock ? 'disabled' : ''}>+</button>
        <b class="small text-end" style="min-width:95px">${fmt(p.final * qty)}</b>
        <input type="hidden" name="items[${id}]" value="${qty}">`;
      row.querySelector('b').textContent = p.name;
      row.querySelectorAll('[data-d]').forEach(b => b.onclick = () => { change(id, +b.dataset.d); });
      lines.appendChild(row);
    });
    if (!Object.keys(cart).length) lines.innerHTML = '<div class="text-muted small text-center py-4">Toca un producto para agregarlo.</div>';
    document.getElementById('posSub').textContent = fmt(sub);
    document.getElementById('posDisc').textContent = '- ' + fmt(sub - total);
    document.getElementById('posTotal').textContent = fmt(total);
    document.getElementById('posSubmit').disabled = !Object.keys(cart).length;
    document.getElementById('fabCount').textContent = Object.values(cart).reduce((a, b) => a + b, 0);
    document.getElementById('fabTotal').textContent = fmt(total);
    // Stock restante en vivo
    Object.values(catalog).forEach(p => {
      const el = document.querySelector(`[data-stock-label="${p.id}"]`);
      if (!el) return;
      const [t, c] = stockText(p.stock - (cart[p.id] || 0));
      el.textContent = t; el.className = `stock ${c} small`;
    });
    calcChange();
  }
  function change(id, d) {
    const p = catalog[id];
    const n = (cart[id] || 0) + d;
    if (n <= 0) delete cart[id]; else if (n <= p.stock) cart[id] = n;
    render();
  }
  function calcChange() {
    const v = parseFloat(document.getElementById('cashIn').value);
    document.getElementById('cashOut').textContent = isNaN(v) ? '—' : fmt(Math.max(0, v - total));
  }
  document.querySelectorAll('[data-add]').forEach(el => el.addEventListener('click', () => change(el.dataset.add, 1)));
  document.getElementById('cashIn').addEventListener('input', calcChange);
  document.querySelectorAll('input[name=payment]').forEach(r => r.addEventListener('change', () => {
    const t = document.querySelector('input[name=payment]:checked').value === 'transferencia';
    document.getElementById('refBox').style.display = t ? '' : 'none';
    document.getElementById('cashCalc').style.display = t ? 'none' : '';
  }));
  document.getElementById('posSearch').addEventListener('input', e => {
    const q = e.target.value.trim().toLowerCase();
    document.querySelectorAll('.pos-item').forEach(it => it.style.display = it.dataset.search.includes(q) ? '' : 'none');
  });
  render();
})();
</script>
<?php require __DIR__ . '/partials/footer.php'; ?>
