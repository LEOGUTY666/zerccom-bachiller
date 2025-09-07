<?php
// modules/reportes.php
require_once __DIR__.'/../includes/guard.php';
require_once __DIR__.'/../includes/ui.php';
require_once __DIR__.'/../config/database.php';
guard(['GERENTE','ADMIN']);

/* ========= Conexión PDO (misma estrategia robusta que ya usamos) ========= */
$pdo = (isset($pdo) && $pdo instanceof PDO) ? $pdo : null;
if (!$pdo && function_exists('db'))       { $pdo = db(); }
if (!$pdo && function_exists('getPDO'))   { $pdo = getPDO(); }
if (!$pdo && function_exists('get_pdo'))  { $pdo = get_pdo(); }
if (!$pdo && function_exists('conexion')) { $pdo = conexion(); }
if (!$pdo) {
  foreach (['pdo','conn','con','db','dbh'] as $g) {
    if (isset($GLOBALS[$g]) && $GLOBALS[$g] instanceof PDO) { $pdo = $GLOBALS[$g]; break; }
  }
}
if (!$pdo && defined('DB_HOST') && defined('DB_NAME') && defined('DB_USER')) {
  $dsn  = 'mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4';
  $pass = defined('DB_PASS') ? DB_PASS : '';
  $pdo  = new PDO($dsn, DB_USER, $pass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ]);
}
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
function param($k,$d=null){ return isset($_GET[$k]) ? trim($_GET[$k]) : $d; }

/* ========= Filtros ========= */
$g_by     = param('g','proyecto');                 // proyecto | mes | estado
$f_sta    = param('sta','');                       // '', Pendiente, Facturado, Cobrado, Anulado
$f_pid    = param('pid','');                       // project_id
$f_from   = param('from','');                      // yyyy-mm-dd
$f_to     = param('to','');                        // yyyy-mm-dd
$dateExpr = "COALESCE(s.invoice_date, s.created_at)";

/* Carga proyectos para el select */
$projects = [];
try {
  $projects = $pdo->query("SELECT id, name FROM projects ORDER BY name ASC")->fetchAll();
} catch(Throwable $e){ /* si no existe projects, mostramos vacío */ }

/* ========= Construcción dinámica del WHERE ========= */
$where = [];
$args  = [];

if ($f_sta !== '') { $where[] = "s.status = ?"; $args[] = $f_sta; }
if ($f_pid !== '' && is_numeric($f_pid)) { $where[] = "s.project_id = ?"; $args[] = (int)$f_pid; }
if ($f_from !== '') { $where[] = "$dateExpr >= ?"; $args[] = $f_from; }
if ($f_to   !== '') { $where[] = "$dateExpr <= ?"; $args[] = $f_to; }

$whereSql = $where ? ('WHERE '.implode(' AND ', $where)) : '';

/* ========= Query según agrupación ========= */
switch ($g_by) {
  case 'mes':
    $selectGrp = "DATE_FORMAT($dateExpr, '%Y-%m') AS grp_label";
    $groupBy   = "grp_label";
    $orderBy   = "grp_label ASC";
    break;

  case 'estado':
    $selectGrp = "s.status AS grp_label";
    $groupBy   = "grp_label";
    $orderBy   = "grp_label ASC";
    break;

  case 'proyecto':
  default:
    $selectGrp = "s.project_id, p.name AS grp_label";
    $groupBy   = "s.project_id, p.name";
    $orderBy   = "profit DESC";
    break;
}

$sql = "
  SELECT
    $selectGrp,
    COUNT(*)                         AS ventas,
    SUM(s.contract_amount)           AS contrato,
    SUM(s.cost_materials)            AS c_mat,
    SUM(s.cost_labor)                AS c_lab,
    SUM(s.cost_other)                AS c_oth,
    SUM(s.contract_amount - (s.cost_materials + s.cost_labor + s.cost_other)) AS profit,
    MIN($dateExpr)                   AS f_min,
    MAX($dateExpr)                   AS f_max
  FROM sales s
  LEFT JOIN projects p ON p.id = s.project_id
  $whereSql
  GROUP BY $groupBy
  ORDER BY $orderBy
";

$st = $pdo->prepare($sql);
$st->execute($args);
$rows = $st->fetchAll();

$tot = ['ventas'=>0,'contrato'=>0,'c_mat'=>0,'c_lab'=>0,'c_oth'=>0,'profit'=>0];
foreach($rows as $r){
  $tot['ventas']   += (int)$r['ventas'];
  $tot['contrato'] += (float)$r['contrato'];
  $tot['c_mat']    += (float)$r['c_mat'];
  $tot['c_lab']    += (float)$r['c_lab'];
  $tot['c_oth']    += (float)$r['c_oth'];
  $tot['profit']   += (float)$r['profit'];
}

/* ========= CSV ========= */
if (isset($_GET['csv']) && $_GET['csv']=='1') {
  header('Content-Type: text/csv; charset=utf-8');
  header('Content-Disposition: attachment; filename=reporte_ventas.csv');
  $out = fopen('php://output', 'w');
  fputcsv($out, ['Grupo','Ventas','#','Contrato','Cost. Mat.','Cost. Lab.','Cost. Otros','Costo Total','Utilidad','Primera fecha','Última fecha']);

  foreach($rows as $r){
    $c_total = (float)$r['c_mat'] + (float)$r['c_lab'] + (float)$r['c_oth'];
    fputcsv($out, [
      $r['grp_label'],
      (int)$r['ventas'],
      '', // columna vacía para mantener formato anterior (#)
      number_format((float)$r['contrato'],2,'.',''),
      number_format((float)$r['c_mat'],2,'.',''),
      number_format((float)$r['c_lab'],2,'.',''),
      number_format((float)$r['c_oth'],2,'.',''),
      number_format($c_total,2,'.',''),
      number_format((float)$r['profit'],2,'.',''),
      $r['f_min'] ?: '',
      $r['f_max'] ?: '',
    ]);
  }
  // Totales
  fputcsv($out, []);
  fputcsv($out, [
    'TOTALES',
    $tot['ventas'],'',
    number_format($tot['contrato'],2,'.',''),
    number_format($tot['c_mat'],2,'.',''),
    number_format($tot['c_lab'],2,'.',''),
    number_format($tot['c_oth'],2,'.',''),
    number_format(($tot['c_mat']+$tot['c_lab']+$tot['c_oth']),2,'.',''),
    number_format($tot['profit'],2,'.',''),
    '', ''
  ]);
  fclose($out);
  exit;
}

/* ========= UI ========= */
ui_header('Reportes');
?>
<div class="card">
  <div class="card-body">
    <h2 class="card-title">Reporte de ventas y utilidad</h2>

    <form method="get" class="row" style="gap:.75rem; margin:.75rem 0 1rem 0;">
      <select name="g" class="input" style="max-width:200px">
        <option value="proyecto" <?= $g_by==='proyecto'?'selected':'' ?>>Agrupar por proyecto</option>
        <option value="mes"      <?= $g_by==='mes'?'selected':'' ?>>Agrupar por mes</option>
        <option value="estado"   <?= $g_by==='estado'?'selected':'' ?>>Agrupar por estado</option>
      </select>

      <select name="sta" class="input" style="max-width:200px">
        <option value="">Estado (todos)</option>
        <?php foreach(['Pendiente','Facturado','Cobrado','Anulado'] as $s): ?>
          <option value="<?= $s ?>" <?= $f_sta===$s?'selected':'' ?>><?= $s ?></option>
        <?php endforeach; ?>
      </select>

      <select name="pid" class="input" style="max-width:280px">
        <option value="">Proyecto (todos)</option>
        <?php foreach($projects as $p): ?>
          <option value="<?= (int)$p['id'] ?>" <?= ($f_pid!=='' && (int)$f_pid===(int)$p['id'])?'selected':'' ?>>
            [#<?= (int)$p['id'] ?>] <?= htmlspecialchars($p['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>

      <input type="date" name="from" value="<?= htmlspecialchars($f_from) ?>" class="input" style="max-width:170px">
      <input type="date" name="to"   value="<?= htmlspecialchars($f_to)   ?>" class="input" style="max-width:170px">

      <button class="btn" type="submit">Buscar</button>
      <button class="btn" type="button" onclick="location.href='reportes.php?<?= htmlspecialchars(http_build_query(array_merge($_GET,['csv'=>1]))) ?>'">CSV</button>
      <button class="btn" type="button" onclick="window.print()">Imprimir</button>
    </form>

    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Grupo</th>
            <th style="width:100px"># Ventas</th>
            <th style="width:160px">Contrato</th>
            <th style="width:160px">Cost. Mat.</th>
            <th style="width:160px">Cost. Lab.</th>
            <th style="width:160px">Cost. Otros</th>
            <th style="width:160px">Costo Total</th>
            <th style="width:160px">Utilidad</th>
            <th style="width:130px">Primera</th>
            <th style="width:130px">Última</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach($rows as $r):
          $c_total = (float)$r['c_mat'] + (float)$r['c_lab'] + (float)$r['c_oth'];
        ?>
          <tr>
            <td><?= htmlspecialchars($r['grp_label'] ?? '(sin dato)') ?></td>
            <td><?= (int)$r['ventas'] ?></td>
            <td><?= money($r['contrato']) ?></td>
            <td><?= money($r['c_mat']) ?></td>
            <td><?= money($r['c_lab']) ?></td>
            <td><?= money($r['c_oth']) ?></td>
            <td><?= money($c_total) ?></td>
            <td><?= money($r['profit']) ?></td>
            <td><?= $r['f_min'] ?: '-' ?></td>
            <td><?= $r['f_max'] ?: '-' ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
          <tr><td colspan="10"><em>Sin resultados para los filtros seleccionados.</em></td></tr>
        <?php endif; ?>
        </tbody>
        <tfoot>
          <tr>
            <th>TOTALES</th>
            <th><?= (int)$tot['ventas'] ?></th>
            <th><?= money($tot['contrato']) ?></th>
            <th><?= money($tot['c_mat']) ?></th>
            <th><?= money($tot['c_lab']) ?></th>
            <th><?= money($tot['c_oth']) ?></th>
            <th><?= money($tot['c_mat']+$tot['c_lab']+$tot['c_oth']) ?></th>
            <th><?= money($tot['profit']) ?></th>
            <th></th><th></th>
          </tr>
        </tfoot>
      </table>
    </div>
  </div>
</div>
<?php ui_footer(); ?>
