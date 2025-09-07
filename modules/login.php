<?php
require_once __DIR__.'/../config/database.php';
require_once __DIR__.'/../includes/auth.php';
if (isLoggedIn()) { header('Location: /modules/dashboard.php'); exit; }

$error=null;
if ($_SERVER['REQUEST_METHOD']==='POST') {
  $email = trim($_POST['email'] ?? '');
  $pass  = $_POST['password'] ?? '';
  if ($email && $pass) {
    $st = $conn->prepare("
      SELECT u.id,u.first_name,u.last_name_p,u.email_system,u.password_hash,r.code
      FROM users u JOIN roles r ON r.id=u.role_id
      WHERE u.email_system = :e AND u.active=1 LIMIT 1
    ");
    $st->execute([':e'=>$email]);
    $u = $st->fetch();
    if ($u && password_verify($pass,$u['password_hash'])) {
      loginUser($u);
      header('Location: /modules/dashboard.php'); exit;
    } else {
      $error='Credenciales incorrectas.';
    }
  } else { $error='Completa todos los campos.'; }
}
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Iniciar sesión</title>
  <!-- Tu hoja de estilos existente -->
  <link rel="stylesheet" href="/assets/css/app.css">
  <!-- Ajustes mínimos para centrar y mostrar el logo -->
  <style>
    .login-wrap{
      min-height:100vh;
      display:flex;
      align-items:center;
      justify-content:center;
      padding:24px;
    }
    .login-card{ width:100%; max-width:440px; }
    .auth-logo{
      display:flex;
      align-items:center;
      justify-content:center;
      margin-bottom:14px;
    }
    .auth-logo img{
      width:140px; /* ajusta tamaño si quieres */
      height:auto;
      filter: drop-shadow(0 8px 24px rgba(0,0,0,.35));
      user-select:none;
      -webkit-user-drag:none;
    }
  </style>
</head>
<body>
  <div class="login-wrap">
    <div class="card login-card">
      <!-- LOGO centrado arriba -->
      <div class="auth-logo">
        <!-- Cambia la ruta si tu logo está en otro sitio -->
        <img src="/assets/img/logo.png" alt="Logo">
      </div>

      <h2>Acceso al sistema</h2>

      <?php if ($error): ?>
        <div style="color:#fca5a5"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>

      <form method="post" autocomplete="off">
        <label>Correo del sistema</label>
        <input type="email" name="email" placeholder="usuario@zerccom.com" required>

        <label>Contraseña</label>
        <input type="password" name="password" placeholder="••••••••" required>

        <br>
        <button class="btn btn-primary" type="submit">Ingresar</button>
      </form>
    </div>
  </div>

  <!-- Burbuja decorativa que ya usabas -->
  <div class="logo-bubble"></div>
</body>
</html>
