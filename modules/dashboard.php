<?php
// modules/dashboard.php
require_once __DIR__.'/../includes/guard.php';
require_once __DIR__.'/../includes/ui.php';
require_once __DIR__.'/../config/database.php';
guard(['GERENTE','ADMIN','TRABAJADOR']);

/* ====== Conexión PDO robusta (misma estrategia que ya usamos) ====== */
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

/* ====== Utils ====== */
function money($n){ return 'S/ ' . number_format((float)$n,2,'.',','); }
$u = currentUser();
ui_header('Dashboard');

/* ====== KPIs globales ====== */
$kpis = $pdo->query("
  SELECT
    COALESCE(SUM(contract_amount),0)                                         AS total_ventas,
    COALESCE(SUM(cost_materials + cost_labor + cost_other),0)                AS total_costos,
    COALESCE(SUM(contract_amount - (cost_materials + cost_labor + cost_other)),0) AS total_utilidad,
    COUNT(*) AS n_ventas
  FROM sales
")->fetch();

$projects = ['activos'=>0,'proceso'=>0,'total'=>0];
try{
  $rowP = $pdo->query("
    SELECT
      SUM(CASE WHEN status='Activo'     THEN 1 ELSE 0 END) AS activos,
      SUM(CASE WHEN status='En Proceso' THEN 1 ELSE 0 END) AS proceso,
      COUNT(*) AS total
    FROM projects
  ")->fetch();
  if ($rowP){ $projects = $rowP; }
}catch(Throwable $e){ /* si no hay tabla projects, lo dejamos en 0 */ }

/* ====== Ventas por estado ====== */
$estados = $pdo->query("
  SELECT status, COUNT(*) AS cnt,
         COALESCE(SUM(contract_amount),0) AS total
  FROM sales
  GROUP BY status
")->fetchAll();

/* ====== Serie mensual últimos 6 meses (ventas vs utilidad) ====== */
$serie = $pdo->query("
  SELECT DATE_FORMAT(COALESCE(invoice_date, created_at),'%Y-%m') AS ym,
         COALESCE(SUM(contract_amount),0) AS ventas,
         COALESCE(SUM(contract_amount - (cost_materials + cost_labor + cost_other)),0) AS utilidad
  FROM sales
  WHERE COALESCE(invoice_date, created_at) >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
  GROUP BY ym
  ORDER BY ym
")->fetchAll();

/* ====== Top 5 proyectos por utilidad ====== */
$top = [];
try{
  $top = $pdo->query("
    SELECT p.name AS proyecto,
           COALESCE(SUM(s.contract_amount),0) AS contrato,
           COALESCE(SUM(s.cost_materials + s.cost_labor + s.cost_other),0) AS costo,
           COALESCE(SUM(s.contract_amount - (s.cost_materials + s.cost_labor + s.cost_other)),0) AS utilidad
    FROM sales s
    LEFT JOIN projects p ON p.id = s.project_id
    GROUP BY p.id, p.name
    ORDER BY utilidad DESC
    LIMIT 5
  ")->fetchAll();
}catch(Throwable $e){}

/* ====== Datos JS ====== */
$labels = []; $ventas = []; $utilidad = [];
foreach($serie as $r){
  // Etiqueta bonita: 2025-08 => Ago-25
  [$y,$m] = explode('-', $r['ym']);
  $meses = ['01'=>'Ene','02'=>'Feb','03'=>'Mar','04'=>'Abr','05'=>'May','06'=>'Jun','07'=>'Jul','08'=>'Ago','09'=>'Sep','10'=>'Oct','11'=>'Nov','12'=>'Dic'];
  $labels[]   = ($meses[$m] ?? $r['ym']).'-'.substr($y,-2);
  $ventas[]   = (float)$r['ventas'];
  $utilidad[] = (float)$r['utilidad'];
}
$labels_js   = json_encode($labels);
$ventas_js   = json_encode($ventas);
$utilidad_js = json_encode($utilidad);

$est_lab = []; $est_cnt = [];
foreach($estados as $e){ $est_lab[] = $e['status']; $est_cnt[] = (int)$e['cnt']; }
$est_lab_js = json_encode($est_lab);
$est_cnt_js = json_encode($est_cnt);
?>

<div class="card">
  <div class="card-body">
    <h2 class="card-title">Bienvenido, <?= htmlspecialchars($u['name']) ?></h2>
    <p>Rol: <strong><?= htmlspecialchars($u['role']) ?></strong></p>
  </div>
</div>

<div class="card">
  <div class="card-body">
    <h3 class="card-title">Indicadores</h3>
    <div class="row" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:1rem;">
      <div class="card"><div class="card-body">
        <div style="opacity:.7">Ventas acumuladas</div>
        <div style="font-size:1.6rem;font-weight:700;"><?= money($kpis['total_ventas']) ?></div>
        <div style="opacity:.7"># ventas: <?= (int)$kpis['n_ventas'] ?></div>
      </div></div>

      <div class="card"><div class="card-body">
        <div style="opacity:.7">Costos acumulados</div>
        <div style="font-size:1.6rem;font-weight:700;"><?= money($kpis['total_costos']) ?></div>
      </div></div>

      <div class="card"><div class="card-body">
        <div style="opacity:.7">Utilidad acumulada</div>
        <div style="font-size:1.6rem;font-weight:700;"><?= money($kpis['total_utilidad']) ?></div>
      </div></div>

      <div class="card"><div class="card-body">
        <div style="opacity:.7">Proyectos</div>
        <div><strong>Activos:</strong> <?= (int)$projects['activos'] ?> &nbsp;|&nbsp; <strong>En proceso:</strong> <?= (int)$projects['proceso'] ?></div>
        <div style="opacity:.7">Total: <?= (int)$projects['total'] ?></div>
      </div></div>
    </div>
  </div>
</div>

<div class="row" style="display:grid;grid-template-columns:2fr 1fr;gap:1rem;">
  <div class="card">
    <div class="card-body">
      <h3 class="card-title">Ventas y utilidad (últimos 6 meses)</h3>
      <div id="chart-monthly" style="height:260px;"></div>
    </div>
  </div>

  <div class="card">
    <div class="card-body">
      <h3 class="card-title">Ventas por estado</h3>
      <div id="chart-status" style="height:260px;"></div>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-body">
    <h3 class="card-title">Top 5 proyectos por utilidad</h3>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Proyecto</th>
            <th style="width:160px">Contrato</th>
            <th style="width:160px">Costos</th>
            <th style="width:160px">Utilidad</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach($top as $r): ?>
            <tr>
              <td><?= htmlspecialchars($r['proyecto'] ?? '(Sin nombre)') ?></td>
              <td><?= money($r['contrato']) ?></td>
              <td><?= money($r['costo']) ?></td>
              <td><?= money($r['utilidad']) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if(!$top): ?>
            <tr><td colspan="4"><em>No hay datos suficientes.</em></td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <div style="margin-top:.75rem">
      <a class="btn" href="reportes.php">Ir a Reportes</a>
    </div>
  </div>
</div>

<script>
/* ====== Mini librería de charts (SVG sencillo, sin dependencias) ====== */
function barLineChart(el, labels, seriesA, seriesB){
  const wrap = typeof el==='string' ? document.getElementById(el) : el;
  wrap.innerHTML = '';
  const W = wrap.clientWidth || 640, H = wrap.clientHeight || 260, PAD = 36;

  const maxY = Math.max(1, Math.max(...seriesA, ...seriesB));
  const xStep = (W - PAD*2) / Math.max(1, labels.length-1);
  const yScale = (H - PAD*2) / maxY;

  const svg = document.createElementNS('http://www.w3.org/2000/svg','svg');
  svg.setAttribute('width', W);
  svg.setAttribute('height', H);
  svg.style.width = '100%';
  svg.style.height = '100%';
  svg.style.display = 'block';

  // grid
  for(let i=0;i<=4;i++){
    const y = PAD + (H-PAD*2) * i/4;
    const l = document.createElementNS(svg.namespaceURI,'line');
    l.setAttribute('x1', PAD); l.setAttribute('y1', y);
    l.setAttribute('x2', W-PAD); l.setAttribute('y2', y);
    l.setAttribute('stroke', 'rgba(255,255,255,.08)');
    svg.appendChild(l);
  }

  // bars (ventas)
  const barW = Math.min(32, xStep*0.5);
  labels.forEach((_,i)=>{
    const x = PAD + i*xStep - barW/2;
    const h = seriesA[i]*yScale;
    const r = document.createElementNS(svg.namespaceURI,'rect');
    r.setAttribute('x', x);
    r.setAttribute('y', H-PAD-h);
    r.setAttribute('width', barW);
    r.setAttribute('height', h);
    r.setAttribute('fill', 'rgba(92,176,255,.9)'); // azul
    svg.appendChild(r);
  });

  // line (utilidad)
  const pathPts = labels.map((_,i)=>{
    const x = PAD + i*xStep;
    const y = H - PAD - seriesB[i]*yScale;
    return (i===0?'M':'L')+x+','+y;
  }).join(' ');
  const path = document.createElementNS(svg.namespaceURI,'path');
  path.setAttribute('d', pathPts);
  path.setAttribute('fill','none');
  path.setAttribute('stroke','rgba(98,255,185,.95)'); // verde
  path.setAttribute('stroke-width','3');
  svg.appendChild(path);

  // labels X
  labels.forEach((lab,i)=>{
    const x = PAD + i*xStep;
    const t = document.createElementNS(svg.namespaceURI,'text');
    t.textContent = lab;
    t.setAttribute('x', x);
    t.setAttribute('y', H-8);
    t.setAttribute('text-anchor', 'middle');
    t.setAttribute('font-size', '12');
    t.setAttribute('fill', 'rgba(255,255,255,.6)');
    svg.appendChild(t);
  });

  wrap.appendChild(svg);
}

function stackedBars(el, labels, counts){
  const wrap = typeof el==='string' ? document.getElementById(el) : el;
  wrap.innerHTML = '';
  const total = counts.reduce((a,b)=>a+b,0) || 1;

  // barra apilada
  const bar = document.createElement('div');
  bar.style.display = 'flex';
  bar.style.height = '14px';
  bar.style.borderRadius = '999px';
  bar.style.overflow = 'hidden';
  bar.style.background = 'rgba(255,255,255,.06)';
  const colors = ['#5CB0FF','#62FFB9','#FFC85C','#FF6B6B','#B86BFF','#8BD17C'];

  counts.forEach((c,i)=>{
    const seg = document.createElement('div');
    seg.style.width = (c*100/total)+'%';
    seg.style.background = colors[i%colors.length];
    bar.appendChild(seg);
  });

  // leyenda
  const legend = document.createElement('div');
  legend.style.display = 'grid';
  legend.style.gridTemplateColumns = 'repeat(auto-fit,minmax(140px,1fr))';
  legend.style.gap = '.5rem';
  legend.style.marginTop = '.75rem';

  counts.forEach((c,i)=>{
    const row = document.createElement('div');
    row.style.display = 'flex'; row.style.alignItems='center'; row.style.gap='.5rem';
    const dot = document.createElement('span');
    dot.style.width='10px'; dot.style.height='10px'; dot.style.borderRadius='50%';
    dot.style.background = colors[i%colors.length];
    const lb = document.createElement('span');
    lb.textContent = `${labels[i]||'-'}: ${c}`;
    row.appendChild(dot); row.appendChild(lb); legend.appendChild(row);
  });

  wrap.appendChild(bar);
  wrap.appendChild(legend);
}

/* ====== Render ====== */
const L  = <?= $labels_js ?>;
const VA = <?= $ventas_js ?>;
const UB = <?= $utilidad_js ?>;
barLineChart('chart-monthly', L, VA, UB);

const EL = <?= $est_lab_js ?>;
const EC = <?= $est_cnt_js ?>;
stackedBars('chart-status', EL, EC);

// Redibuja al cambiar tamaño
addEventListener('resize', ()=>barLineChart('chart-monthly', L, VA, UB), {passive:true});
</script>

<?php ui_footer(); ?>
