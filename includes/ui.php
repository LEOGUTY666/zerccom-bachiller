<?php
require_once __DIR__.'/auth.php';
function ui_header(string $title=''): void { ?>
<!doctype html><html lang="es"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= htmlspecialchars($title?:'ZERCCOM') ?></title>
<link rel="stylesheet" href="/assets/css/app.css">
<script defer src="/assets/js/app.js"></script>
</head><body>
<aside class="sidebar">
  <div class="brand">
    <img src="/assets/img/logo.png" alt="ZERCCOM">
  </div>
    <nav>
    <a href="/modules/dashboard.php">Dashboard</a>

    <?php if (isLoggedIn()): $role = currentUser()['role']; ?>

      <?php if (in_array($role, ['GERENTE','ADMIN'])): ?>
        <a href="/modules/users.php">Usuarios</a>
        <a href="/modules/proyectos.php">Proyectos</a>
        <a href="/modules/actividades.php">Actividades</a>
        <a href="/modules/compras.php">Compras</a>
        <a href="/modules/ventas.php">Ventas</a>
        <a href="/modules/inventario.php">Inventario</a>
        <a href="/modules/reportes.php">Reportes</a>
      <?php elseif ($role === 'TRABAJADOR'): ?>
        <a href="/modules/trabajador.php">Mis actividades</a>
      <?php endif; ?>

    <?php endif; ?>

    <a href="/modules/logout.php">Cerrar sesión</a>
  </nav>

</aside>
<div class="main">
<?php }

function ui_footer(): void { ?>
</div>
<div class="logo-bubble" title="ZERCCOM"></div>
</body></html>
<?php }
