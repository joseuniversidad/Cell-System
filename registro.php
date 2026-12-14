<?php
require __DIR__ . '/includes/bootstrap.php';
csrf_check();

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name  = trim((string)($_POST['name'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $pass  = (string)($_POST['password'] ?? '');

    if ($name === '') $errors[] = 'Escribe tu nombre.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Correo no válido.';
    if (strlen($pass) < 6) $errors[] = 'La contraseña debe tener al menos 6 caracteres.';
    if (!$errors) {
        $st = db()->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
        $st->execute([$email]);
        if ($st->fetchColumn()) $errors[] = 'Ese correo ya está registrado.';
    }
    if (!$errors) {
        db()->prepare("INSERT INTO users (name, email, phone, password, role) VALUES (?,?,?,?, 'cliente')")
            ->execute([$name, $email, $phone ?: null, password_hash($pass, PASSWORD_DEFAULT)]);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)db()->lastInsertId();
        flash('success', '¡Cuenta creada! Ya puedes comprar.');
        redirect(cart_count() ? 'checkout.php' : 'index.php');
    }
}

$pageTitle = 'Crear cuenta';
require __DIR__ . '/includes/header.php';
?>
<div class="container auth-wrap">
  <div class="panel p-4 p-md-5 auth-card">
    <div class="text-center mb-4">
      <h1 class="h4 fw-800">Crear cuenta</h1>
      <p class="text-muted small mb-0">Sigue tus pedidos y compra más rápido</p>
    </div>
    <?php if ($errors): ?><div class="alert alert-danger rounded-4 border-0 small"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>
    <form method="post" class="d-grid gap-3">
      <?= csrf_field() ?>
      <div><label class="form-label">Nombre completo</label><input name="name" class="form-control" required value="<?= old('name') ?>"></div>
      <div><label class="form-label">Correo</label><input type="email" name="email" class="form-control" required value="<?= old('email') ?>"></div>
      <div><label class="form-label">Teléfono / WhatsApp</label><input name="phone" class="form-control" value="<?= old('phone') ?>"></div>
      <div><label class="form-label">Contraseña</label><input type="password" name="password" class="form-control" minlength="6" required></div>
      <button class="btn btn-brand btn-lg">Crear cuenta</button>
    </form>
    <p class="text-center small text-muted mt-4 mb-0">¿Ya tienes cuenta? <a href="<?= url('login.php') ?>">Inicia sesión</a></p>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
