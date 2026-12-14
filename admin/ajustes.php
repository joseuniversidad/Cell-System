<?php
require __DIR__ . '/../includes/bootstrap.php';
$admin = require_admin();
csrf_check();

$fields = [
    'Tienda' => [
        'store_name' => 'Nombre de la tienda', 'store_slogan' => 'Eslogan', 'currency' => 'Símbolo de moneda',
        'phone' => 'Teléfono', 'whatsapp' => 'WhatsApp (con código 502, ej. 50255551234)', 'address' => 'Dirección',
    ],
    'Datos bancarios (para transferencias)' => [
        'bank_name' => 'Banco', 'bank_type' => 'Tipo de cuenta', 'bank_account' => 'Número de cuenta',
        'bank_holder' => 'Titular', 'bank_id' => 'NIT',
    ],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['form'] ?? '') === 'password') {
        $st = db()->prepare('SELECT password FROM users WHERE id = ?');
        $st->execute([$admin['id']]);
        $new = (string)($_POST['new_password'] ?? '');
        if (!password_verify((string)($_POST['current_password'] ?? ''), (string)$st->fetchColumn())) {
            flash('danger', 'La contraseña actual no es correcta.');
        } elseif (strlen($new) < 6) {
            flash('danger', 'La nueva contraseña debe tener al menos 6 caracteres.');
        } else {
            db()->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $admin['id']]);
            flash('success', 'Contraseña actualizada.');
        }
    } else {
        $st = db()->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)');
        foreach ($fields as $group) {
            foreach ($group as $k => $_) {
                $st->execute([$k, trim((string)($_POST[$k] ?? ''))]);
            }
        }
        flash('success', 'Ajustes guardados.');
    }
    redirect('admin/ajustes.php');
}

$pageTitle = 'Ajustes';
require __DIR__ . '/partials/header.php';
?>
<div class="row g-4">
  <div class="col-xl-8">
    <form method="post">
      <?= csrf_field() ?>
      <?php foreach ($fields as $title => $group): ?>
        <div class="panel p-4 mb-4">
          <h6 class="fw-bold mb-3"><?= e($title) ?></h6>
          <div class="row g-3">
            <?php foreach ($group as $k => $label): ?>
              <div class="col-md-6"><label class="form-label"><?= e($label) ?></label><input name="<?= $k ?>" class="form-control" value="<?= e(setting($k)) ?>"></div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>
      <button class="btn btn-brand btn-lg"><i class="bi bi-check2 me-1"></i>Guardar ajustes</button>
    </form>
  </div>
  <div class="col-xl-4">
    <form method="post" class="panel p-4">
      <?= csrf_field() ?>
      <input type="hidden" name="form" value="password">
      <h6 class="fw-bold mb-3"><i class="bi bi-shield-lock me-1"></i>Cambiar mi contraseña</h6>
      <div class="mb-3"><label class="form-label">Contraseña actual</label><input type="password" name="current_password" class="form-control" required></div>
      <div class="mb-3"><label class="form-label">Nueva contraseña</label><input type="password" name="new_password" class="form-control" minlength="6" required></div>
      <button class="btn btn-soft w-100">Actualizar contraseña</button>
    </form>
  </div>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
