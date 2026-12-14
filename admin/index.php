<?php
require __DIR__ . '/../includes/bootstrap.php';
require_admin();

$period = $_GET['p'] ?? 'mes';
$from = match ($period) {
    'hoy'    => date('Y-m-d 00:00:00'),
    'semana' => date('Y-m-d 00:00:00', strtotime('-6 days')),
    'todo'   => '2000-01-01 00:00:00',
    default  => date('Y-m-01 00:00:00'),
};

$st = db()->prepare("SELECT s.channel, COUNT(*) n, COALESCE(SUM(s.total),0) amount, COALESCE(SUM(u.units),0) units
                     FROM sales s LEFT JOIN (SELECT sale_id, SUM(qty) units FROM sale_items GROUP BY sale_id) u ON u.sale_id = s.id
                     WHERE s.status <> 'cancelado' AND s.created_at >= ? GROUP BY s.channel");
$st->execute([$from]);
$byChannel = ['online' => ['n' => 0, 'amount' => 0, 'units' => 0], 'fisico' => ['n' => 0, 'amount' => 0, 'units' => 0]];
foreach ($st as $r) $byChannel[$r['channel']] = $r;
$totalAmount = $byChannel['online']['amount'] + $byChannel['fisico']['amount'];
$totalCount  = $byChannel['online']['n'] + $byChannel['fisico']['n'];
$onlinePct   = $totalAmount > 0 ? round($byChannel['online']['amount'] / $totalAmount * 100) : 0;

$st = db()->prepare("SELECT payment_method, COALESCE(SUM(total),0) amount FROM sales WHERE status <> 'cancelado' AND created_at >= ? GROUP BY payment_method");
$st->execute([$from]);
$byPay = ['transferencia' => 0, 'efectivo' => 0];
foreach ($st as $r) $byPay[$r['payment_method']] = (float)$r['amount'];

$pending = db()->query("SELECT * FROM sales WHERE status = 'pendiente' ORDER BY created_at DESC LIMIT 6")->fetchAll();
$recent  = db()->query('SELECT * FROM sales ORDER BY created_at DESC LIMIT 8')->fetchAll();
$low     = db()->query('SELECT p.*, c.icon FROM products p JOIN categories c ON c.id = p.category_id
                        WHERE p.active = 1 AND p.stock <= 2 ORDER BY p.stock ASC, p.name LIMIT 8')->fetchAll();
$top     = db()->prepare("SELECT i.product_name, SUM(i.qty) units, SUM(i.qty * i.final_price) amount
                          FROM sale_items i JOIN sales s ON s.id = i.sale_id
                          WHERE s.status <> 'cancelado' AND s.created_at >= ? GROUP BY i.product_name ORDER BY units DESC LIMIT 5");
$top->execute([$from]);
$top = $top->fetchAll();
$stockTotal = (int)db()->query('SELECT COALESCE(SUM(stock),0) FROM products WHERE active = 1')->fetchColumn();

$pageTitle = 'Dashboard';
require __DIR__ . '/partials/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
  <div class="text-muted">Resumen de ventas</div>
  <div class="btn-group">
    <?php foreach (['hoy' => 'Hoy', 'semana' => '7 días', 'mes' => 'Este mes', 'todo' => 'Todo'] as $k => $l): ?>
      <a href="?p=<?= $k ?>" class="btn btn-sm <?= $period === $k ? 'btn-brand' : 'btn-dark-soft' ?>"><?= $l ?></a>
    <?php endforeach; ?>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3"><div class="stat-card">
    <div class="d-flex justify-content-between"><div><div class="text-muted small fw-semibold">Total vendido</div><div class="value"><?= money($totalAmount) ?></div></div><div class="icon ic-indigo"><i class="bi bi-graph-up-arrow"></i></div></div>
    <div class="small text-muted mt-2"><?= $totalCount ?> venta(s)</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card">
    <div class="d-flex justify-content-between"><div><div class="text-muted small fw-semibold">Ventas en línea</div><div class="value"><?= money($byChannel['online']['amount']) ?></div></div><div class="icon ic-cyan"><i class="bi bi-globe2"></i></div></div>
    <div class="small text-muted mt-2"><?= (int)$byChannel['online']['n'] ?> pedido(s) · <?= (int)$byChannel['online']['units'] ?> unidad(es)</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card">
    <div class="d-flex justify-content-between"><div><div class="text-muted small fw-semibold">Ventas en tienda física</div><div class="value"><?= money($byChannel['fisico']['amount']) ?></div></div><div class="icon ic-green"><i class="bi bi-shop"></i></div></div>
    <div class="small text-muted mt-2"><?= (int)$byChannel['fisico']['n'] ?> venta(s) · <?= (int)$byChannel['fisico']['units'] ?> unidad(es)</div></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card">
    <div class="d-flex justify-content-between"><div><div class="text-muted small fw-semibold">Pedidos pendientes</div><div class="value"><?= $pendingCount ?></div></div><div class="icon ic-amber"><i class="bi bi-hourglass-split"></i></div></div>
    <div class="small text-muted mt-2"><?= $stockTotal ?> unidades en inventario</div></div></div>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-6"><div class="panel p-4 h-100">
    <h6 class="fw-bold mb-3">En línea vs. tienda física</h6>
    <div class="split-bar mb-3">
      <div class="on" style="width:<?= $onlinePct ?>%"></div><div class="off" style="width:<?= $totalAmount > 0 ? 100 - $onlinePct : 0 ?>%"></div>
    </div>
    <div class="d-flex justify-content-between small">
      <span><span class="dot me-1" style="background:var(--brand)"></span>En línea <b><?= $onlinePct ?>%</b></span>
      <span><span class="dot me-1" style="background:#0f172a"></span>Física <b><?= $totalAmount > 0 ? 100 - $onlinePct : 0 ?>%</b></span>
    </div>
    <hr>
    <h6 class="fw-bold mb-3">Por método de pago</h6>
    <div class="summary-row"><span><?= payment_label('transferencia') ?></span><b><?= money($byPay['transferencia']) ?></b></div>
    <div class="summary-row"><span><?= payment_label('efectivo') ?></span><b><?= money($byPay['efectivo']) ?></b></div>
  </div></div>
  <div class="col-lg-6"><div class="panel p-4 h-100">
    <h6 class="fw-bold mb-3">Más vendidos</h6>
    <?php if (!$top): ?><div class="text-muted small">Aún no hay ventas en este periodo.</div><?php endif; ?>
    <?php $maxU = max(array_column($top, 'units') ?: [1]); foreach ($top as $t): ?>
      <div class="mb-3">
        <div class="d-flex justify-content-between small mb-1"><span class="fw-semibold"><?= e($t['product_name']) ?></span><span><?= (int)$t['units'] ?> u · <?= money($t['amount']) ?></span></div>
        <div class="progress" style="height:8px"><div class="progress-bar" style="width:<?= round($t['units'] / $maxU * 100) ?>%;background:linear-gradient(90deg,#4f46e5,#7c3aed)"></div></div>
      </div>
    <?php endforeach; ?>
  </div></div>
</div>

<div class="row g-3">
  <div class="col-xl-7">
    <div class="panel overflow-hidden h-100">
      <div class="d-flex justify-content-between align-items-center p-3 px-4"><h6 class="fw-bold mb-0">Últimas ventas</h6><a href="ventas.php" class="small">Ver todas</a></div>
      <div class="table-responsive">
        <table class="table table-modern table-stack">
          <thead><tr><th>Código</th><th>Cliente</th><th>Canal</th><th>Estado</th><th class="text-end">Total</th></tr></thead>
          <tbody>
          <?php foreach ($recent as $s): ?>
            <tr onclick="location.href='venta.php?id=<?= (int)$s['id'] ?>'" style="cursor:pointer">
              <td data-label="Código" class="fw-bold"><?= e($s['code']) ?><div class="small text-muted fw-normal"><?= date('d/m h:i A', strtotime($s['created_at'])) ?></div></td>
              <td data-label="Cliente"><?= e($s['customer_name']) ?></td>
              <td data-label="Canal"><?= channel_badge($s['channel']) ?></td>
              <td data-label="Estado"><?= status_badge($s['status']) ?></td>
              <td data-label="Total" class="text-end fw-bold"><?= money($s['total']) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$recent): ?><tr><td colspan="5" class="text-center text-muted py-4">Sin ventas todavía.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <div class="col-xl-5">
    <div class="panel p-4 mb-3">
      <h6 class="fw-bold mb-3"><i class="bi bi-exclamation-triangle text-warning me-1"></i>Stock bajo</h6>
      <?php if (!$low): ?><div class="text-muted small">Todo el inventario está bien.</div><?php endif; ?>
      <?php foreach ($low as $p): [$t, $c] = stock_label((int)$p['stock']); ?>
        <a href="producto-form.php?id=<?= (int)$p['id'] ?>" class="d-flex align-items-center gap-3 mb-2 text-dark">
          <div class="tbl-thumb"><?= product_image($p) ?></div>
          <div class="flex-grow-1 small fw-semibold"><?= e($p['name']) ?></div>
          <span class="stock <?= $c ?>"><?= $t ?></span>
        </a>
      <?php endforeach; ?>
    </div>
    <?php if ($pending): ?>
    <div class="panel p-4">
      <h6 class="fw-bold mb-3"><i class="bi bi-hourglass-split text-warning me-1"></i>Pedidos por atender</h6>
      <?php foreach ($pending as $s): ?>
        <a href="venta.php?id=<?= (int)$s['id'] ?>" class="d-flex justify-content-between align-items-center mb-2 text-dark small">
          <span><b><?= e($s['code']) ?></b> · <?= e($s['customer_name']) ?><br><span class="text-muted"><?= payment_label($s['payment_method']) ?><?= $s['receipt_file'] ? ' · <span class="text-success">comprobante ✓</span>' : '' ?></span></span>
          <b><?= money($s['total']) ?></b>
        </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
