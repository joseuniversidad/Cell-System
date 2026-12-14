<?php
require __DIR__ . '/../includes/bootstrap.php';
require_admin();

$channel = (string)($_GET['canal'] ?? '');
$status  = (string)($_GET['estado'] ?? '');
$pay     = (string)($_GET['pago'] ?? '');
$q       = trim((string)($_GET['q'] ?? ''));
$from    = (string)($_GET['desde'] ?? '');
$to      = (string)($_GET['hasta'] ?? '');

$where = ['1=1'];
$params = [];
if (in_array($channel, ['online', 'fisico'], true)) { $where[] = 's.channel = ?'; $params[] = $channel; }
if (in_array($status, ['pendiente', 'pagado', 'entregado', 'cancelado'], true)) { $where[] = 's.status = ?'; $params[] = $status; }
if (in_array($pay, ['transferencia', 'efectivo'], true)) { $where[] = 's.payment_method = ?'; $params[] = $pay; }
if ($q !== '') { $where[] = '(s.code LIKE ? OR s.customer_name LIKE ? OR s.customer_phone LIKE ?)'; array_push($params, "%$q%", "%$q%", "%$q%"); }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $where[] = 's.created_at >= ?'; $params[] = "$from 00:00:00"; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))   { $where[] = 's.created_at <= ?'; $params[] = "$to 23:59:59"; }

$st = db()->prepare('SELECT s.*, u.name AS seller,
                       (SELECT GROUP_CONCAT(CONCAT(qty, "× ", product_name) SEPARATOR ", ") FROM sale_items WHERE sale_id = s.id) AS summary
                     FROM sales s LEFT JOIN users u ON u.id = s.created_by
                     WHERE ' . implode(' AND ', $where) . ' ORDER BY s.created_at DESC LIMIT 500');
$st->execute($params);
$sales = $st->fetchAll();
$sum = array_sum(array_map(fn($s) => $s['status'] !== 'cancelado' ? (float)$s['total'] : 0, $sales));

$pageTitle = 'Ventas y pedidos';
require __DIR__ . '/partials/header.php';
$tab = fn(string $v, string $label) => '<a href="?' . e(http_build_query(array_merge($_GET, ['canal' => $v]))) . '" class="btn btn-sm ' . ($channel === $v ? 'btn-brand' : 'btn-dark-soft') . '">' . $label . '</a>';
?>
<div class="d-flex flex-wrap gap-2 mb-3">
  <?= $tab('', 'Todas') ?>
  <?= $tab('online', '<i class="bi bi-globe2 me-1"></i>En línea') ?>
  <?= $tab('fisico', '<i class="bi bi-shop me-1"></i>Tienda física') ?>
</div>

<div class="panel p-3 mb-3">
  <form class="row g-2 align-items-end">
    <input type="hidden" name="canal" value="<?= e($channel) ?>">
    <div class="col-md-3"><label class="form-label small">Buscar</label><input type="search" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Código, cliente, teléfono"></div>
    <div class="col-6 col-md-2"><label class="form-label small">Estado</label>
      <select name="estado" class="form-select"><option value="">Todos</option>
        <?php foreach (['pendiente' => 'Pendiente', 'pagado' => 'Pagado', 'entregado' => 'Entregado', 'cancelado' => 'Cancelado'] as $k => $l): ?>
          <option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
      </select></div>
    <div class="col-6 col-md-2"><label class="form-label small">Pago</label>
      <select name="pago" class="form-select"><option value="">Todos</option>
        <option value="transferencia" <?= $pay === 'transferencia' ? 'selected' : '' ?>>Transferencia</option>
        <option value="efectivo" <?= $pay === 'efectivo' ? 'selected' : '' ?>>Efectivo</option>
      </select></div>
    <div class="col-6 col-md-2"><label class="form-label small">Desde</label><input type="date" name="desde" value="<?= e($from) ?>" class="form-control"></div>
    <div class="col-6 col-md-2"><label class="form-label small">Hasta</label><input type="date" name="hasta" value="<?= e($to) ?>" class="form-control"></div>
    <div class="col-md-1 d-grid"><button class="btn btn-brand"><i class="bi bi-funnel"></i></button></div>
  </form>
</div>

<div class="panel overflow-hidden">
  <div class="d-flex justify-content-between align-items-center p-3 px-4 border-bottom">
    <span class="small text-muted"><?= count($sales) ?> resultado(s)</span>
    <span class="small">Total (sin cancelados): <b><?= money($sum) ?></b></span>
  </div>
  <div class="table-responsive">
    <table class="table table-modern table-stack">
      <thead><tr><th>Código</th><th>Fecha</th><th>Cliente</th><th>Productos</th><th>Vendido en</th><th>Pago</th><th>Estado</th><th class="text-end">Total</th></tr></thead>
      <tbody>
      <?php foreach ($sales as $s): ?>
        <tr onclick="location.href='venta.php?id=<?= (int)$s['id'] ?>'" style="cursor:pointer">
          <td data-label="Código" class="fw-bold"><?= e($s['code']) ?></td>
          <td data-label="Fecha" class="small text-nowrap"><?= date('d/m/Y', strtotime($s['created_at'])) ?><div class="text-muted"><?= date('h:i A', strtotime($s['created_at'])) ?></div></td>
          <td data-label="Cliente"><?= e($s['customer_name']) ?><div class="small text-muted"><?= e($s['customer_phone']) ?></div></td>
          <td data-label="Productos" class="small" style="max-width:260px"><?= e($s['summary']) ?></td>
          <td data-label="Vendido en"><?= channel_badge($s['channel']) ?><?= $s['seller'] ? '<div class="small text-muted">por ' . e($s['seller']) . '</div>' : '' ?></td>
          <td data-label="Pago" class="small text-nowrap"><?= payment_label($s['payment_method']) ?><?= $s['receipt_file'] ? '<div class="text-success"><i class="bi bi-paperclip"></i> comprobante</div>' : '' ?></td>
          <td data-label="Estado"><?= status_badge($s['status']) ?></td>
          <td data-label="Total" class="text-end fw-bold text-nowrap"><?= money($s['total']) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$sales): ?><tr><td colspan="8" class="text-center text-muted py-5">No hay ventas con esos filtros.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
