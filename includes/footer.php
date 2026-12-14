</main>

<section class="container mt-5">
  <div class="footer-help">
    <h3 class="mb-2">¿Necesitas ayuda para elegir?</h3>
    <p class="text-muted mb-3">Escríbenos y te enviamos fotos y videos reales del equipo antes de comprar.</p>
    <?php if ($wa = whatsapp_link('Hola, quiero información sobre un celular')): ?>
      <a href="<?= e($wa) ?>" target="_blank" rel="noopener" class="btn btn-brand"><i class="bi bi-whatsapp me-1"></i>Escribir por WhatsApp</a>
    <?php endif; ?>
  </div>
</section>

<footer class="site-footer pt-5 pb-4 mt-5">
  <div class="container">
    <div class="row g-4">
      <div class="col-6 col-lg-3">
        <h6>Celulares</h6>
        <ul class="list-unstyled d-grid gap-2">
          <li><a href="<?= url('index.php?cat=iphone#catalogo') ?>">iPhone</a></li>
          <li><a href="<?= url('index.php?cat=samsung#catalogo') ?>">Samsung Galaxy</a></li>
          <li><a href="<?= url('index.php?cat=ofertas#catalogo') ?>">Ofertas</a></li>
        </ul>
      </div>
      <div class="col-6 col-lg-3">
        <h6>Accesorios</h6>
        <ul class="list-unstyled d-grid gap-2">
          <li><a href="<?= url('index.php?cat=auriculares#catalogo') ?>">Audífonos</a></li>
          <li><a href="<?= url('index.php?cat=cargadores#catalogo') ?>">Cubos y cargadores</a></li>
          <li><a href="<?= url('index.php?cat=cables#catalogo') ?>">Cables</a></li>
        </ul>
      </div>
      <div class="col-6 col-lg-3">
        <h6>Formas de pago</h6>
        <ul class="list-unstyled d-grid gap-2">
          <li>Transferencia bancaria</li>
          <li>Efectivo al recibir o retirar</li>
        </ul>
      </div>
      <div class="col-6 col-lg-3">
        <h6>Contacto</h6>
        <ul class="list-unstyled d-grid gap-2">
          <li><?= e(setting('address')) ?></li>
          <li><?= e(setting('phone')) ?></li>
          <?php if ($wa = whatsapp_link()): ?><li><a href="<?= e($wa) ?>" target="_blank" rel="noopener">WhatsApp</a></li><?php endif; ?>
        </ul>
      </div>
    </div>
    <hr class="my-4" style="border-color:var(--line)">
    <div class="d-flex flex-wrap justify-content-between gap-2">
      <span>Copyright © <?= date('Y') ?> <?= e(setting('store_name', 'CellStore')) ?>. Todos los derechos reservados.</span>
      <a href="<?= url('creditos.php') ?>">Créditos de fotografías</a>
    </div>
  </div>
</footer>

<?php if ($wa = whatsapp_link('Hola, vi su tienda en línea y tengo una consulta')): ?>
  <a href="<?= e($wa) ?>" class="wa-float" target="_blank" rel="noopener" aria-label="Escríbenos por WhatsApp"><i class="bi bi-whatsapp"></i></a>
<?php endif; ?>

<?php
  $script = basename($_SERVER['SCRIPT_NAME']);
  $cat = $_GET['cat'] ?? '';
  $bn = [
      ['', 'bi-house', 'bi-house-fill', 'Inicio'],
      ['celulares', 'bi-phone', 'bi-phone-fill', 'Celulares'],
      ['accesorios', 'bi-earbuds', 'bi-earbuds', 'Accesorios'],
      ['ofertas', 'bi-tag', 'bi-tag-fill', 'Ofertas'],
  ];
?>
<nav class="bottom-nav d-lg-none">
  <?php foreach ($bn as [$c, $icon, $iconOn, $label]):
    $on = $script === 'index.php' && $cat === $c && empty($_GET['q']); ?>
    <a href="<?= url('index.php' . ($c ? '?cat=' . $c . '#catalogo' : '')) ?>" class="<?= $on ? 'active' : '' ?>">
      <i class="bi <?= $on ? $iconOn : $icon ?>"></i><span><?= $label ?></span>
    </a>
  <?php endforeach; ?>
  <a href="<?= url('carrito.php') ?>" class="<?= in_array($script, ['carrito.php', 'checkout.php'], true) ? 'active' : '' ?>">
    <span class="position-relative"><i class="bi bi-bag"></i><?php if (cart_count()): ?><span class="cart-count"><?= cart_count() ?></span><?php endif; ?></span><span>Carrito</span>
  </a>
</nav>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= url('assets/js/app.js') ?>?v=7"></script>
</body>
</html>
