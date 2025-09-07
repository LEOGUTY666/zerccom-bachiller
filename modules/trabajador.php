<?php
// modules/trabajador.php
require_once __DIR__.'/../includes/guard.php';
require_once __DIR__.'/../includes/ui.php';
require_once __DIR__.'/../config/database.php';

// Solo trabajadores (si quieres que gerente/admin lo vean para pruebas, añade sus roles)
guard(['TRABAJADOR']);

/* ===== Conexión robusta ($conn o $pdo) ===== */
if (!isset($conn) || !($conn instanceof PDO)) {
  if (isset($pdo) && $pdo instanceof PDO) {
    $conn = $pdo;
  } else {
    // Fallback simple (ajústalo si usas constantes DB_HOST/DB_NAME/etc.)
    $host = getenv('DB_HOST') ?: 'zerccom_db';
    $name = getenv('DB_NAME') ?: 'zerccom';
    $user = getenv('DB_USER') ?: 'root';
    $pass = getenv('DB_PASS') ?: 'example';
    $conn = new PDO("mysql:host=$host;dbname=$name;charset=utf8mb4", $user, $pass, [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
  }
}

function log_audit($conn,$entity,$entityId,$action,$diff=null){
  $st=$conn->prepare("INSERT INTO audit_logs(user_id,entity,entity_id,action,diff) VALUES(:u,:e,:i,:a,:d)");
  $st->execute([
    ':u'=>currentUser()['id']??null, ':e'=>$entity, ':i'=>$entityId, ':a'=>$action,
    ':d'=>$diff?json_encode($diff,JSON_UNESCAPED_UNICODE):null
  ]);
}

$me = currentUser();           // ['id','role',...]
$myId = (int)$me['id'];
$errors=[]; $notice=null;

/* ===== Acciones (completar actividad / leer notificación) ===== */
if ($_SERVER['REQUEST_METHOD']==='POST'){
  $action = $_POST['__action'] ?? '';

  if ($action==='complete'){
    $idAct=(int)($_POST['id']??0);

    // verificación de propiedad
    $st=$conn->prepare("SELECT assigned_to FROM activities WHERE id=:id LIMIT 1");
    $st->execute([':id'=>$idAct]);
    $owner=(int)$st->fetchColumn();

    if (!$owner) $errors[]='Actividad no encontrada.';
    elseif ($owner!==$myId) $errors[]='No puedes completar actividades de otros.';
    else {
      $file=$_FILES['evidence']??null;
      $has=$file && $file['error']===UPLOAD_ERR_OK;
      try{
        $conn->beginTransaction();

        $conn->prepare("
          UPDATE activities
          SET status='Completada', completed=1, completed_at=NOW(), updated_at=NOW()
          WHERE id=:id
        ")->execute([':id'=>$idAct]);

        if ($has){
          $allowed=['image/png','image/jpeg','application/pdf'];
          if (!in_array($file['type'],$allowed)) throw new Exception('Formato no permitido (png/jpg/pdf)');
          if ($file['size']>16*1024*1024) throw new Exception('Archivo > 16MB');

          $sub='/uploads/activities/'.date('Y').'/'.date('m');
          $full=rtrim($_SERVER['DOCUMENT_ROOT'],'/').$sub;
          if (!is_dir($full)) mkdir($full,0775,true);
          $ext=pathinfo($file['name'],PATHINFO_EXTENSION);
          $name=bin2hex(random_bytes(8)).'.'.$ext;
          $dest=$full.'/'.$name;
          if (!move_uploaded_file($file['tmp_name'],$dest)) {
            throw new Exception('No se pudo guardar el archivo (permisos de carpeta).');
          }

          $stf=$conn->prepare("INSERT INTO attachments(entity,entity_id,file_path,mime_type,size_bytes,uploaded_by)
                               VALUES('activity',:id,:p,:m,:s,:u)");
          $stf->execute([':id'=>$idAct,':p'=>$sub.'/'.$name,':m'=>$file['type'],':s'=>$file['size'],':u'=>$myId]);
          log_audit($conn,'activities',$idAct,'UPLOAD',['file'=>$sub.'/'.$name]);
        }

        log_audit($conn,'activities',$idAct,'UPDATE',['status'=>'Completada']);
        $conn->commit();
        $notice='¡Actividad completada!';
      }catch(Exception $e){
        $conn->rollBack(); $errors[]=$e->getMessage();
      }
    }
  }

  if ($action==='notif_read'){
    $nid=(int)($_POST['id']??0);
    // solo puede marcar como leído si es para él
    $conn->prepare("
      UPDATE notifications
      SET status='Leído'
      WHERE id=:id AND (to_user=:u OR (to_user IS NULL AND project_id IN (
        SELECT DISTINCT a.project_id FROM activities a WHERE a.assigned_to=:u2
      )))
    ")->execute([':id'=>$nid, ':u'=>$myId, ':u2'=>$myId]);
  }
}

/* ===== Mis proyectos (IDs) por mis actividades, para broadcasts ===== */
$myProjects = $conn->prepare("SELECT DISTINCT project_id FROM activities WHERE assigned_to=:u");
$myProjects->execute([':u'=>$myId]);
$myProjects = array_map('intval', array_column($myProjects->fetchAll(), 'project_id'));
$inList = $myProjects ? implode(',', $myProjects) : 'NULL';

/* ===== Buscador / filtros ===== */
$q = trim($_GET['q'] ?? '');
$s = $_GET['s'] ?? 'Todos'; // Pendiente | En Progreso | Completada | Todos
$where = " WHERE a.assigned_to = :me ";
$params = [':me'=>$myId];

if ($s!=='Todos'){
  $where .= " AND a.status = :s ";
  $params[':s']=$s;
}
if ($q!==''){
  $where .= " AND (p.name LIKE :q1 OR a.title LIKE :q2 OR c.name LIKE :q3 OR c.ruc LIKE :q4 OR a.status LIKE :q5)";
  $like='%'.$q.'%';
  $params[':q1']=$like; $params[':q2']=$like; $params[':q3']=$like; $params[':q4']=$like; $params[':q5']=$like;
}

/* ===== Contadores ===== */
$cnt = $conn->prepare("
  SELECT
    SUM(a.status='Pendiente') AS pen,
    SUM(a.status='En Progreso') AS prog,
    SUM(a.status='Completada') AS comp,
    COUNT(*) AS total
  FROM activities a
  WHERE a.assigned_to=:u
");
$cnt->execute([':u'=>$myId]);
$stats=$cnt->fetch() ?: ['pen'=>0,'prog'=>0,'comp'=>0,'total'=>0];

/* ===== Listado de actividades ===== */
$sql = "
  SELECT
    a.id, a.project_id, a.title, a.weight, a.status, a.completed, a.completed_at,
    p.name AS project_name, IFNULL(pp.progress_pct,0) AS progress_pct,
    c.name AS client_name, c.ruc,
    (SELECT file_path FROM attachments t WHERE t.entity='activity' AND t.entity_id=a.id ORDER BY t.id DESC LIMIT 1) AS file_path
  FROM activities a
  JOIN projects p ON p.id=a.project_id
  LEFT JOIN project_progress pp ON pp.project_id=p.id
  LEFT JOIN clients c ON c.id=p.client_id
  $where
  ORDER BY FIELD(a.status,'Pendiente','En Progreso','Completada'), a.id DESC
";
$st=$conn->prepare($sql);
$st->execute($params);
$rows=$st->fetchAll();

/* ===== Notificaciones ===== */
$notifSql = "
  SELECT n.id, n.project_id, n.message, n.status, n.created_at,
         p.name AS project_name
  FROM notifications n
  LEFT JOIN projects p ON p.id=n.project_id
  WHERE (n.to_user = :me) ".($myProjects ? " OR (n.to_user IS NULL AND n.project_id IN ($inList)) " : "")."
  ORDER BY n.id DESC
";
$sn=$conn->prepare($notifSql);
$sn->execute([':me'=>$myId]);
$notifs=$sn->fetchAll();

/* ===== Progresos ===== */
$prog = $conn->prepare("
  SELECT p.id, p.name, IFNULL(pp.progress_pct,0) AS progress
  FROM projects p
  JOIN activities a ON a.project_id=p.id AND a.assigned_to=:u
  LEFT JOIN project_progress pp ON pp.project_id=p.id
  GROUP BY p.id, p.name, pp.progress_pct
  ORDER BY p.name
");
$prog->execute([':u'=>$myId]);
$myProg=$prog->fetchAll();

ui_header('Mis actividades');
?>
<div class="card">
  <h3>Mis actividades</h3>

  <div style="display:flex; gap:12px; flex-wrap:wrap; margin-bottom:12px">
    <div class="card" style="padding:10px 14px"><strong>Total:</strong> <?= (int)$stats['total'] ?></div>
    <div class="card" style="padding:10px 14px"><strong>Pendientes:</strong> <?= (int)$stats['pen'] ?></div>
    <div class="card" style="padding:10px 14px"><strong>En progreso:</strong> <?= (int)$stats['prog'] ?></div>
    <div class="card" style="padding:10px 14px"><strong>Completadas:</strong> <?= (int)$stats['comp'] ?></div>
  </div>

  <form method="get" style="display:flex; gap:10px; align-items:center; margin:10px 0; flex-wrap:wrap">
    <input name="q" class="input" placeholder="Buscar por proyecto, actividad, cliente, RUC o estado" value="<?= htmlspecialchars($q) ?>" style="min-width:320px">
    <select name="s" class="input">
      <?php foreach(['Todos','Pendiente','En Progreso','Completada'] as $opt): ?>
        <option <?= $s===$opt?'selected':''; ?>><?= $opt ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn btn-primary" type="submit">Filtrar</button>
    <?php if ($q!=='' || $s!=='Todos'): ?><a class="btn" href="/modules/trabajador.php">Limpiar</a><?php endif; ?>
  </form>

  <?php if ($notice): ?><div style="color:#86efac"><?= htmlspecialchars($notice) ?></div><?php endif; ?>
  <?php if ($errors): ?><div style="color:#fca5a5"><?php foreach($errors as $e){ echo '<div>'.htmlspecialchars($e).'</div>'; } ?></div><?php endif; ?>

  <table class="table">
    <thead>
      <tr>
        <th>ID</th>
        <th>Proyecto (% avance)</th>
        <th>Actividad</th>
        <th>Peso</th>
        <th>Estado</th>
        <th>Acciones</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach($rows as $r): ?>
      <tr
        data-id="<?= $r['id'] ?>"
        data-title="<?= htmlspecialchars($r['title']) ?>"
        data-file="<?= htmlspecialchars($r['file_path'] ?? '') ?>"
      >
        <td><?= $r['id'] ?></td>
        <td><?= htmlspecialchars($r['project_name']) ?> <small style="color:#94a3b8"> (<?= (int)$r['progress_pct'] ?>%)</small></td>
        <td><?= htmlspecialchars($r['title']) ?></td>
        <td><?= (int)$r['weight'] ?></td>
        <td><?= htmlspecialchars($r['status']) ?></td>
        <td style="display:flex; gap:.5rem; flex-wrap:wrap;">
          <button class="btn" type="button" onclick="openView(this)">VER IMAGEN</button>
          <?php if ($r['status']!=='Completada'): ?>
            <button class="btn btn-primary" type="button" onclick="openComplete(this)">COMPLETAR</button>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<!-- ===== Notificaciones ===== -->
<div class="card" style="margin-top:18px">
  <h3>Notificaciones</h3>
  <?php if (!$notifs): ?>
    <em>No tienes notificaciones.</em>
  <?php else: ?>
    <table class="table">
      <thead>
        <tr><th>ID</th><th>Proyecto</th><th>Mensaje</th><th>Fecha</th><th>Estado</th><th>Acción</th></tr>
      </thead>
      <tbody>
      <?php foreach($notifs as $n): ?>
        <tr>
          <td><?= (int)$n['id'] ?></td>
          <td><?= htmlspecialchars($n['project_name'] ?? '—') ?></td>
          <td><?= nl2br(htmlspecialchars($n['message'])) ?></td>
          <td><?= htmlspecialchars($n['created_at']) ?></td>
          <td><?= htmlspecialchars($n['status']) ?></td>
          <td>
            <?php if ($n['status']!=='Leído'): ?>
              <form method="post" style="display:inline">
                <input type="hidden" name="__action" value="notif_read">
                <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
                <button class="btn btn-primary">Marcar leído</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<!-- ===== Progresos ===== -->
<div class="card" style="margin-top:18px">
  <h3>Progreso de mis proyectos</h3>
  <?php if (!$myProg): ?>
    <em>Todavía no tienes proyectos asignados.</em>
  <?php else: ?>
    <table class="table">
      <thead><tr><th>ID</th><th>Proyecto</th><th>% Avance</th></tr></thead>
      <tbody>
        <?php foreach($myProg as $p): ?>
          <tr>
            <td><?= (int)$p['id'] ?></td>
            <td><?= htmlspecialchars($p['name']) ?></td>
            <td><?= (int)$p['progress'] ?>%</td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<!-- ===== Modales ===== -->
<div id="modal-view" class="modal hidden">
  <div class="modal-backdrop" onclick="closeModal('modal-view')"></div>
  <div class="modal-card">
    <h4>Evidencia</h4>
    <div id="view-content"></div>
    <div class="modal-actions">
      <button type="button" class="btn btn-primary" onclick="closeModal('modal-view')">Regresar</button>
    </div>
  </div>
</div>

<div id="modal-complete" class="modal hidden">
  <div class="modal-backdrop" onclick="closeModal('modal-complete')"></div>
  <div class="modal-card">
    <h4>Marcar actividad como completada</h4>
    <form method="post" enctype="multipart/form-data">
      <input type="hidden" name="__action" value="complete">
      <input type="hidden" name="id">
      <p>Puedes adjuntar una evidencia (png/jpg/pdf) opcional.</p>
      <input class="input" type="file" name="evidence" accept=".png,.jpg,.jpeg,.pdf">
      <div class="modal-actions">
        <button type="button" class="btn" onclick="closeModal('modal-complete')">Cancelar</button>
        <button class="btn btn-primary">Completar</button>
      </div>
    </form>
  </div>
</div>

<script>
function openModal(id){ document.getElementById(id).classList.remove('hidden'); }
function closeModal(id){ document.getElementById(id).classList.add('hidden'); }

function openView(btn){
  const tr = btn.closest('tr');
  const fp = tr.dataset.file;
  const box = document.getElementById('view-content');
  box.innerHTML = fp ? (
    fp.toLowerCase().endsWith('.pdf')
      ? `<iframe src="${fp}" style="width:100%;height:70vh;border:0"></iframe>`
      : `<img src="${fp}" style="max-width:100%;height:auto;border-radius:12px">`
  ) : '<em>Sin evidencia</em>';
  openModal('modal-view');
}

function openComplete(btn){
  const tr = btn.closest('tr');
  const m = document.getElementById('modal-complete');
  m.querySelector('input[name=id]').value = tr.dataset.id;
  openModal('modal-complete');
}
</script>
<?php ui_footer(); ?>
