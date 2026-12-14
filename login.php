<?php
require __DIR__ . '/includes/bootstrap.php';
csrf_check();

$next = (string)($_GET['next'] ?? $_POST['next'] ?? '');
if (!str_starts_with($next, '/') || str_starts_with($next, '//')) {
    $next = '';
}
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string)($_POST['email'] ?? ''));
    $st = db()->prepare('SELECT * FROM users WHERE email = ?');
    $st->execute([$email]);
    $u = $st->fetch();
    if ($u && password_verify((string)($_POST['password'] ?? ''), $u['password'])) {
        session_regenerate_id(true);
        $_SESSION['uid'] = $u['id'];
        // Vincular pedidos hechos como invitado en esta sesión
        if (!empty($_SESSION['my_orders'])) {
            $in = implode(',', array_fill(0, count($_SESSION['my_orders']), '?'));
            db()->prepare("UPDATE sales SET user_id = ? WHERE user_id IS NULL AND code IN ($in)")
                ->execute(array_merge([$u['id']], $_SESSION['my_orders']));
        }
        flash('success', '¡Bienvenido, ' . explode(' ', $u['name'])[0] . '!');
        redirect($next ?: ($u['role'] === 'admin' ? 'admin/' : 'index.php'));
    }
    $error = 'Correo o contraseña incorrectos.';
}

$pageTitle = 'Iniciar sesión';
require __DIR__ . '/includes/header.php';
?>
<div class="container auth-wrap">
  <div class="panel p-4 p-md-5 auth-card">
    <div class="text-center mb-4">
      <span class="logo-mark mx-auto mb-3 d-inline-grid" style="width:56px;height:56px;border-radius:16px;font-size:1.5rem"><i class="bi bi-person"></i></span>
      <h1 class="h4 fw-800">Iniciar sesión</h1>
      <p class="text-muted small mb-0">Clientes y administradores</p>
    </div>
    <?php if ($error): ?><div class="alert alert-danger rounded-4 border-0 small"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="d-grid gap-3">
      <?= csrf_field() ?>
      <input type="hidden" name="next" value="<?= e($next) ?>">
      <div><label class="form-label">Correo</label><input type="email" name="email" class="form-control" required autofocus value="<?= old('email') ?>"></div>
      <div><label class="form-label">Contraseña</label><input type="password" name="password" class="form-control" required></div>
      <button class="btn btn-brand btn-lg">Entrar</button>
    </form>
    <p class="text-center small text-muted mt-4 mb-0">¿No tienes cuenta? <a href="<?= url('registro.php') ?>">Regístrate</a></p>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
