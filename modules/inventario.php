<?php
// modules/inventario.php
require_once __DIR__.'/../includes/guard.php';
require_once __DIR__.'/../includes/ui.php';
require_once __DIR__.'/../config/database.php';
guard(['GERENTE','ADMIN']);

/* ========= Conexión PDO robusta (mismos patrones que ya usamos) ========= */
$pdo = (isset($pdo) && $pdo instanceof PDO) ? $pdo : null;

// 1) funciones comunes en tu proyecto
if (!$pdo && function_exists('db'))       { $pdo = db(); }
if (!$pdo && function_exists('getPDO'))   { $pdo = getPDO(); }
if (!$pdo && function_exists('get_pdo'))  { $pdo = get_pdo(); }
if (!$pdo && function_exists('conexion')) { $pdo = conexion(); }

// 2) variables globales típicas
if (!$pdo) {
  foreach (['pdo','conn','con','db','dbh'] as $g) {
    if (isset($GLOBALS[$g]) && $GLOBALS[$g] instanceof PDO) { $pdo = $GLOBALS[$g]; break; }
  }
}

// 3) constantes de config/database.php (si existen)
if (!$pdo && defined('DB_HOST') && defined('DB_NAME') && defined('DB_USER')) {
  $dsn  = 'mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4';
  $pass = defined('DB_PASS') ? DB_PASS : '';
  $pdo  = new PDO($dsn, DB_USER, $pass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ]);
}

// 4) Fallback con los valores de tu docker-compose
if (!$pdo) {
  $host = getenv('DB_HOST') ?: 'zerccom_db';
  $name = getenv('DB_NAME') ?: 'zerccom';
  $user = getenv('DB_USER') ?: 'root';
  $pass = getenv('DB_PASS') ?: 'example';
  $pdo  = new PDO("mysql:host=$host;dbname=$name;charset=utf8mb4", $user, $pass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ]);
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

/* ========= Utils ========= */
function money($n){ return 'S/ ' . number_format((float)$n, 2, '.', ','); }

/* Detección segura de la tabla de catálogo (sin SHOW TABLES LIKE ?) */
function detectCatalogTable(PDO $pdo, array $candidates){
  $sql  = "SELECT TABLE_NAME
           FROM information_schema.TABLES
           WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?";
  $st = $pdo->prepare($sql);
  foreach ($candidates as $t) {
    $st->execute([$t]);
    if ($st->fetchColumn()) return $t;
  }
  return null;
}

ui_header('Inventario');

/* ========= Datos ========= */
$catalog = detectCatalogTable($pdo, ['items','catalog','inventory_items','inventory','insumos','materiales','productos']);
if (!$catalog){
  ui_alert('No se encontró la tabla de catálogo de ítems (ej. "items"). Ajusta la lista de candidatos en inventario.php.', 'error');
  ui_footer(); exit;
}

$sql = "
  SELECT
    i.id,
    i.name  AS item_name,
    i.unit  AS unit,
    COALESCE(SUM(CASE WHEN m.type='Ingreso' THEN m.quantity
                      WHEN m.type='Salida'  THEN -m.quantity END),0) AS stock,
    COALESCE(
      SUM(CASE WHEN m.type='Ingreso' THEN (m.quantity * IFNULL(m.unit_cost,0)) END)
      / NULLIF(SUM(CASE WHEN m.type='Ingreso' THEN m.quantity END),0)
    ,0) AS avg_cost
  FROM {$catalog} i
  LEFT JOIN inventory_movements m ON m.item_id = i.id
  GROUP BY i.id, i.name, i.unit
  ORDER BY i.id DESC
";
$rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="card">
  <div class="card-body">
    <h2 class="card-title">Inventario</h2>

    <div class="row" style="gap:.75rem; margin:.75rem 0 1rem 0;">
      <input id="inv-search" class="input" style="flex:1" placeholder="Buscar por ítem, unidad o ID" autocomplete="off">
      <button id="inv-search-btn" class="btn">Buscar</button>
      <button class="btn" onclick="location.href='inventario_mov.php'">+ Nuevo movimiento</button>
    </div>

    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th style="width:70px">ID</th>
            <th>Ítem</th>
            <th style="width:140px">Unidad</th>
            <th style="width:120px">Stock</th>
            <th style="width:160px">Costo prom. (S/)</th>
            <th style="width:160px">Valor (S/)</th>
            <th style="width:260px">Acciones</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach($rows as $r):
          $id      = (int)$r['id'];
          $stock   = (float)($r['stock'] ?? 0);
          $avgCost = (float)($r['avg_cost'] ?? 0);
          $value   = $stock * $avgCost;
        ?>
          <tr data-row>
            <td><?= $id ?></td>
            <td><?= htmlspecialchars($r['item_name']) ?></td>
            <td><?= htmlspecialchars($r['unit']) ?></td>
            <td><?= number_format($stock, 0, '.', ',') ?></td>
            <td><?= money($avgCost) ?></td>
            <td><?= money($value) ?></td>
            <td>
              <div class="row" style="gap:.5rem; flex-wrap:wrap;">
                <button class="btn" title="Ver historial"
                        onclick="location.href='movimientos.php?item_id=<?= $id ?>'">Movimientos</button>

                <button class="btn" title="Registrar ingreso"
                        onclick="location.href='inventario_mov.php?op=ingreso&item_id=<?= $id ?>'">Ingreso</button>

                <button class="btn" title="Registrar salida"
                        <?= $stock <= 0 ? 'disabled' : '' ?>
                        onclick="location.href='inventario_mov.php?op=salida&item_id=<?= $id ?>'">Salida</button>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
          <tr><td colspan="7"><em>Sin ítems en inventario.</em></td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
(function(){
  const q  = document.getElementById('inv-search');
  const b  = document.getElementById('inv-search-btn');
  const rs = Array.from(document.querySelectorAll('tbody tr[data-row]'));
  rs.forEach(tr => tr.dataset.searchable = tr.textContent.toLowerCase());
  function go(){
    const s = (q.value||'').trim().toLowerCase();
    rs.forEach(tr => tr.style.display = (!s || tr.dataset.searchable.includes(s)) ? '' : 'none');
  }
  q?.addEventListener('input', go);
  b?.addEventListener('click', go);
})();
</script>

<?php ui_footer(); ?>
