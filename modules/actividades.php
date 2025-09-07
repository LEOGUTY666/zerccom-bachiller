<?php
require_once __DIR__.'/../includes/guard.php';
require_once __DIR__.'/../includes/ui.php';
require_once __DIR__.'/../config/database.php';
guard(['GERENTE','ADMIN','TRABAJADOR']);

function log_audit($conn,$entity,$entityId,$action,$diff=null){
  $st=$conn->prepare("INSERT INTO audit_logs(user_id,entity,entity_id,action,diff) VALUES(:u,:e,:i,:a,:d)");
  $st->execute([
    ':u'=>currentUser()['id']??null, ':e'=>$entity, ':i'=>$entityId, ':a'=>$action,
    ':d'=>$diff?json_encode($diff,JSON_UNESCAPED_UNICODE):null
  ]);
}

$me = currentUser();
$role = $me['role'];
$isAdmin = in_array($role,['GERENTE','ADMIN']);
$isTrab  = ($role==='TRABAJADOR');

// ====== Qué proyectos lidero (para mostrar/avisar) ======
$leaderOf = [];
$stL = $conn->prepare("SELECT project_id FROM project_leaders WHERE user_id=:u");
$stL->execute([':u'=>$me['id']]);
$leaderOf = array_column($stL->fetchAll(), 'project_id');
$isLeaderOfAny = !empty($leaderOf);

// ====== Helpers ======
function pos_int($x){ return (int)max(1,(int)$x); }
function date_or_null($s){ $s=trim($s??''); return $s?:null; }

// ====== POST actions ======
$errors=[]; $notice=null;

if ($_SERVER['REQUEST_METHOD']==='POST'){
  $act = $_POST['__action'] ?? '';

  // ===== CREATE / UPDATE (sólo admin/ger) =====
  if (($act==='create' || $act==='update') && $isAdmin){
    $idUpd      = (int)($_POST['id'] ?? 0);
    $project_id = (int)($_POST['project_id'] ?? 0);
    $title      = trim($_POST['title'] ?? '');
    $assigned   = (int)($_POST['assigned_to'] ?? 0);
    $weight     = pos_int($_POST['weight'] ?? 1);
    $status     = $_POST['status'] ?? 'Pendiente';
    $start      = date_or_null($_POST['start_date'] ?? '');
    $end        = date_or_null($_POST['end_date'] ?? '');

    if ($project_id<=0) $errors[]='Selecciona el proyecto.';
    if ($title==='')    $errors[]='Ingresa el título de la actividad.';
    if ($assigned<=0)   $errors[]='Selecciona el asignado.';
    if (!in_array($status,['Pendiente','En Progreso','Completada'])) $errors[]='Estado inválido.';

    if (!$errors){
      try{
        $conn->beginTransaction();

        if ($act==='create'){
          $st = $conn->prepare("
            INSERT INTO activities(project_id,title,assigned_to,weight,status,completed,completed_at,created_at,updated_at)
            VALUES(:p,:t,:a,:w,:s,:c,:ca,NOW(),NULL)
          ");
          $completed = ($status==='Completada')?1:0;
          $ca = ($status==='Completada')?date('Y-m-d H:i:s'):null;
          $st->execute([
            ':p'=>$project_id, ':t'=>$title, ':a'=>$assigned, ':w'=>$weight,
            ':s'=>$status, ':c'=>$completed, ':ca'=>$ca
          ]);
          $newId = (int)$conn->lastInsertId();
          log_audit($conn,'activities',$newId,'CREATE',[
            'project_id'=>$project_id,'title'=>$title,'assigned_to'=>$assigned,'weight'=>$weight,'status'=>$status
          ]);
          $notice='Actividad creada.';
        } else {
          // si pasa a completada marcamos flags; si sale de completada, limpiamos
          $completed = ($status === 'Completada') ? 1 : 0;

          $st = $conn->prepare("
            UPDATE activities SET
              project_id = :p,
              title = :t,
              assigned_to = :a,
              weight = :w,
              status = :s,
              completed = :c1,
              completed_at = IF(:c2 = 1, IFNULL(completed_at, NOW()), NULL),
              updated_at = NOW()
            WHERE id = :id
          ");

          $st->execute([
            ':p'  => $project_id,
            ':t'  => $title,
            ':a'  => $assigned,
            ':w'  => $weight,
            ':s'  => $status,
            ':c1' => $completed,   // para la columna completed
            ':c2' => $completed,   // para el IF(:c2 = 1, ...)
            ':id' => $idUpd
          ]);

          log_audit($conn,'activities',$idUpd,'UPDATE',[
            'project_id'=>$project_id,'title'=>$title,'assigned_to'=>$assigned,'weight'=>$weight,'status'=>$status
          ]);
          $notice='Actividad actualizada.';
        }

        $conn->commit();
      } catch(Exception $e){
        $conn->rollBack(); $errors[]=$e->getMessage();
      }
    }
  }

  // ===== DELETE (sólo admin/ger) =====
  elseif ($act==='delete' && $isAdmin){
    $idDel=(int)($_POST['id']??0);
    try{
      $conn->beginTransaction();
      // Borrar evidencias físicas
      $fs=$conn->prepare("SELECT file_path FROM attachments WHERE entity='activity' AND entity_id=:id");
      $fs->execute([':id'=>$idDel]);
      foreach ($fs->fetchAll() as $f){
        $path=rtrim($_SERVER['DOCUMENT_ROOT'],'/').$f['file_path']; if (is_file($path)) @unlink($path);
      }
      $conn->prepare("DELETE FROM attachments WHERE entity='activity' AND entity_id=:id")->execute([':id'=>$idDel]);
      $conn->prepare("DELETE FROM activities WHERE id=:id")->execute([':id'=>$idDel]);
      log_audit($conn,'activities',$idDel,'DELETE',null);
      $conn->commit(); $notice='Actividad eliminada.';
    } catch(Exception $e){
      $conn->rollBack(); $errors[]=$e->getMessage();
    }
  }

  // ===== COMPLETE (trabajador asignado) =====
  elseif ($act==='complete'){
    $idAct=(int)($_POST['id']??0);
    // sólo si soy el asignado o soy admin
    $stChk=$conn->prepare("SELECT assigned_to FROM activities WHERE id=:id LIMIT 1");
    $stChk->execute([':id'=>$idAct]);
    $owner=(int)$stChk->fetchColumn();
    if (!$owner) { $errors[]='Actividad no encontrada.'; }
    elseif (!$isAdmin && $owner!==$me['id']) { $errors[]='No puedes completar actividades de otros.'; }
    else {
      // archivo evidencia (opcional)
      $file=$_FILES['evidence'] ?? null;
      $has= $file && $file['error']===UPLOAD_ERR_OK;
      try{
        $conn->beginTransaction();
        $conn->prepare("
          UPDATE activities SET status='Completada', completed=1, completed_at=NOW(), updated_at=NOW()
          WHERE id=:id
        ")->execute([':id'=>$idAct]);

        if ($has){
          $allowed=['image/png','image/jpeg','application/pdf'];
          if (!in_array($file['type'],$allowed)) throw new Exception('Formato no permitido (png/jpg/pdf).');
          if ($file['size']>16*1024*1024) throw new Exception('Archivo > 16MB.');
          $sub='/uploads/activities/'.date('Y').'/'.date('m'); $full=rtrim($_SERVER['DOCUMENT_ROOT'],'/').$sub;
          if (!is_dir($full)) mkdir($full,0775,true);
          $ext=pathinfo($file['name'],PATHINFO_EXTENSION); $name=bin2hex(random_bytes(8)).'.'.$ext; $dest=$full.'/'.$name;
          move_uploaded_file($file['tmp_name'],$dest);
          $stf=$conn->prepare("INSERT INTO attachments(entity,entity_id,file_path,mime_type,size_bytes,uploaded_by) VALUES('activity',:id,:p,:m,:s,:u)");
          $stf->execute([':id'=>$idAct,':p'=>$sub.'/'.$name,':m'=>$file['type'],':s'=>$file['size'],':u'=>$me['id']??null]);
          log_audit($conn,'activities',$idAct,'UPLOAD',['file'=>$sub.'/'.$name]);
        }

        log_audit($conn,'activities',$idAct,'UPDATE',['status'=>'Completada']);
        $conn->commit(); $notice='Actividad marcada como completada.';
      } catch(Exception $e){
        $conn->rollBack(); $errors[]=$e->getMessage();
      }
    }
  }

  // ===== NOTIFY (líder/admin) =====
  elseif ($act==='notify'){
    $idAct=(int)($_POST['id']??0);
    $msg=trim($_POST['message']??'');
    // datos de actividad para conocer proyecto y asignado
    $stX=$conn->prepare("
      SELECT a.assigned_to, p.id AS project_id
      FROM activities a JOIN projects p ON p.id=a.project_id
      WHERE a.id=:id
    ");
    $stX->execute([':id'=>$idAct]);
    $row=$stX->fetch();
    if (!$row){ $errors[]='Actividad no encontrada.'; }
    else{
      $isLeader = in_array((int)$row['project_id'],$leaderOf);
      if (!($isAdmin || $isLeader)) $errors[]='No puedes enviar avisos en este proyecto.';
      elseif ($msg==='') $errors[]='Escribe un mensaje.';
      else {
        $stN=$conn->prepare("INSERT INTO notifications(project_id,from_user,to_user,message,status) VALUES(:p,:f,:t,:m,'Enviado')");
        $stN->execute([
          ':p'=>$row['project_id'], ':f'=>$me['id'], ':t'=>$row['assigned_to'], ':m'=>$msg
        ]);
        $notice='Aviso enviado.';
      }
    }
  }
}

// ===== Combos =====
$projects = $conn->query("
  SELECT p.id, p.name, c.name AS client, IFNULL(pp.progress_pct,0) AS progress
  FROM projects p
  LEFT JOIN clients c ON c.id=p.client_id
  LEFT JOIN project_progress pp ON pp.project_id=p.id
  ORDER BY p.name
")->fetchAll();

$workers = $conn->query("
  SELECT id, first_name, last_name_p, last_name_m, job_title, role_id
  FROM users
  WHERE active=1
  ORDER BY first_name, last_name_p
")->fetchAll();

// ===== BÚSQUEDA =====
$q = trim($_GET['q'] ?? '');
$where = "";
$params = [];
$scoped = ""; // alcance por rol
if ($isTrab){
  // ver propias y, si soy líder, todas las del/los proyecto(s) que lidero
  if ($isLeaderOfAny){
    // propias OR del conjunto de proyectos
    $in = implode(',', array_map('intval',$leaderOf));
    $scoped = " (a.assigned_to = :me OR a.project_id IN ($in)) ";
    $params[':me'] = $me['id'];
  } else {
    $scoped = " a.assigned_to = :me ";
    $params[':me'] = $me['id'];
  }
  $where = " WHERE $scoped ";
} else {
  $where = " WHERE 1=1 ";
}

if ($q!==''){
  $where .= " AND (
    p.name LIKE :q1
    OR a.title LIKE :q2
    OR CONCAT(u.first_name,' ',u.last_name_p,' ',u.last_name_m) LIKE :q3
    OR c.name LIKE :q4
    OR c.ruc LIKE :q5
    OR a.status LIKE :q6
  )";
  $like='%'.$q.'%';
  $params[':q1']=$like; $params[':q2']=$like; $params[':q3']=$like;
  $params[':q4']=$like; $params[':q5']=$like; $params[':q6']=$like;
}

// ===== LISTADO =====
$sql = "
  SELECT
    a.id, a.project_id, a.title, a.assigned_to, a.weight, a.status, a.completed, a.completed_at,
    p.name AS project_name, IFNULL(pp.progress_pct,0) AS progress_pct,
    c.name AS client_name, c.ruc,
    CONCAT(u.first_name,' ',u.last_name_p,' ',u.last_name_m) AS assigned_name,
    u.job_title,
    (SELECT file_path FROM attachments t WHERE t.entity='activity' AND t.entity_id=a.id ORDER BY t.id DESC LIMIT 1) AS file_path
  FROM activities a
  JOIN projects p ON p.id=a.project_id
  LEFT JOIN project_progress pp ON pp.project_id=p.id
  LEFT JOIN clients c ON c.id=p.client_id
  JOIN users u ON u.id=a.assigned_to
  $where
  ORDER BY a.id DESC
";
$st=$conn->prepare($sql);
$st->execute($params);
$rows=$st->fetchAll();

ui_header('Actividades');
?>
<div class="card">
  <h3>Actividades</h3>

  <form method="get" style="display:flex; gap:10px; align-items:center; margin:10px 0">
    <input name="q" placeholder="Buscar por proyecto, actividad, asignado, cliente, RUC o estado" value="<?= htmlspecialchars($q) ?>">
    <button class="btn btn-primary">Buscar</button>
    <?php if ($q!==''): ?><a class="btn" href="/modules/actividades.php">Limpiar</a><?php endif; ?>
  </form>

  <?php if ($notice): ?><div style="color:#86efac"><?= htmlspecialchars($notice) ?></div><?php endif; ?>
  <?php if ($errors): ?><div style="color:#fca5a5"><?php foreach($errors as $e){ echo '<div>'.htmlspecialchars($e).'</div>'; } ?></div><?php endif; ?>

  <?php if ($isAdmin): ?>
    <button class="btn btn-primary" onclick="openModal('modal-create')">+ Nueva actividad</button>
    <br><br>
  <?php endif; ?>

  <table class="table">
    <thead>
      <tr>
        <th>ID</th>
        <th>Proyecto (% avance)</th>
        <th>Actividad</th>
        <th>Asignado</th>
        <th>Peso</th>
        <th>Estado</th>
        <th>Acciones</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach($rows as $r): 
      $canComplete = $isAdmin || ($r['assigned_to']==$me['id']);
      $canEdit = $isAdmin;
      $canDelete = $isAdmin;
      $canNotify = $isAdmin || in_array((int)$r['project_id'],$leaderOf);
    ?>
      <tr
        data-id="<?= $r['id'] ?>"
        data-project="<?= (int)$r['project_id'] ?>"
        data-projectname="<?= htmlspecialchars($r['project_name']) ?>"
        data-title="<?= htmlspecialchars($r['title']) ?>"
        data-assigned="<?= (int)$r['assigned_to'] ?>"
        data-weight="<?= (int)$r['weight'] ?>"
        data-status="<?= htmlspecialchars($r['status']) ?>"
        data-file="<?= htmlspecialchars($r['file_path'] ?? '') ?>"
      >
        <td><?= $r['id'] ?></td>
        <td><?= htmlspecialchars($r['project_name']) ?> <small style="color:#94a3b8"> (<?= (int)$r['progress_pct'] ?>%)</small></td>
        <td><?= htmlspecialchars($r['title']) ?></td>
        <td><?= htmlspecialchars($r['assigned_name'].($r['job_title']?' — '.$r['job_title']:'')) ?></td>
        <td><?= (int)$r['weight'] ?></td>
        <td><?= htmlspecialchars($r['status']) ?></td>
        <td>
          <button class="btn" onclick="openView(this)">VER IMAGEN</button>
          <?php if ($canEdit): ?><button class="btn" onclick="openEdit(this)">EDITAR</button><?php endif; ?>
          <?php if ($canDelete): ?><button class="btn" onclick="openDelete(this)">ELIMINAR</button><?php endif; ?>
          <?php if ($canComplete && $r['status']!=='Completada'): ?><button class="btn" onclick="openComplete(this)">COMPLETAR</button><?php endif; ?>
          <?php if ($canNotify): ?><button class="btn" onclick="openNotify(this)">AVISAR</button><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<!-- ===== Modal CREAR ===== -->
<div id="modal-create" class="modal hidden">
  <div class="modal-backdrop" onclick="closeModal('modal-create')"></div>
  <div class="modal-card">
    <h4>Nueva actividad</h4>
    <form method="post" onsubmit="return validateAct(this,true)">
      <input type="hidden" name="__action" value="create">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
        <div>
          <label>Proyecto</label>
          <select name="project_id" required>
            <option value="">— Seleccionar —</option>
            <?php foreach($projects as $p): ?>
              <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name'].' — '.$p['client'].' ('.$p['progress'].'%)') ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div><label>Título</label><input name="title" required></div>
        <div>
          <label>Asignado a</label>
          <select name="assigned_to" required>
            <option value="">— Seleccionar —</option>
            <?php foreach($workers as $u): $nm=$u['first_name'].' '.$u['last_name_p'].' '.$u['last_name_m']; ?>
              <option value="<?= $u['id'] ?>"><?= htmlspecialchars($nm.($u['job_title']?' — '.$u['job_title']:'')) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div><label>Peso</label><input name="weight" type="number" min="1" value="1" required></div>
        <div>
          <label>Estado</label>
          <select name="status">
            <option>Pendiente</option>
            <option>En Progreso</option>
            <option>Completada</option>
          </select>
        </div>
      </div>
      <div class="modal-actions">
        <button type="button" class="btn" onclick="closeModal('modal-create')">Cancelar</button>
        <button class="btn btn-primary">Guardar</button>
      </div>
    </form>
  </div>
</div>

<!-- ===== Modal EDITAR ===== -->
<div id="modal-edit" class="modal hidden">
  <div class="modal-backdrop" onclick="closeModal('modal-edit')"></div>
  <div class="modal-card">
    <h4>Editar actividad</h4>
    <form method="post" onsubmit="return validateAct(this,false)">
      <input type="hidden" name="__action" value="update">
      <input type="hidden" name="id">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
        <div>
          <label>Proyecto</label>
          <select name="project_id" required>
            <option value="">— Seleccionar —</option>
            <?php foreach($projects as $p): ?>
              <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name'].' — '.$p['client'].' ('.$p['progress'].'%)') ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div><label>Título</label><input name="title" required></div>
        <div>
          <label>Asignado a</label>
          <select name="assigned_to" required>
            <option value="">— Seleccionar —</option>
            <?php foreach($workers as $u): $nm=$u['first_name'].' '.$u['last_name_p'].' '.$u['last_name_m']; ?>
              <option value="<?= $u['id'] ?>"><?= htmlspecialchars($nm.($u['job_title']?' — '.$u['job_title']:'')) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div><label>Peso</label><input name="weight" type="number" min="1" required></div>
        <div>
          <label>Estado</label>
          <select name="status">
            <option>Pendiente</option>
            <option>En Progreso</option>
            <option>Completada</option>
          </select>
        </div>
      </div>
      <div class="modal-actions">
        <button type="button" class="btn" onclick="closeModal('modal-edit')">Cancelar</button>
        <button class="btn btn-primary">Guardar</button>
      </div>
    </form>
  </div>
</div>

<!-- ===== Modal ELIMINAR ===== -->
<div id="modal-del" class="modal hidden">
  <div class="modal-backdrop" onclick="closeModal('modal-del')"></div>
  <div class="modal-card">
    <h4>Eliminar actividad</h4>
    <form method="post">
      <input type="hidden" name="__action" value="delete">
      <input type="hidden" name="id">
      <p>¿Seguro de borrar la actividad (incluyendo evidencias)?</p>
      <div class="modal-actions">
        <button type="button" class="btn" onclick="closeModal('modal-del')">Cancelar</button>
        <button class="btn btn-primary">Aceptar</button>
      </div>
    </form>
  </div>
</div>

<!-- ===== Modal VER ===== -->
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

<!-- ===== Modal COMPLETAR ===== -->
<div id="modal-complete" class="modal hidden">
  <div class="modal-backdrop" onclick="closeModal('modal-complete')"></div>
  <div class="modal-card">
    <h4>Marcar actividad como completada</h4>
    <form method="post" enctype="multipart/form-data">
      <input type="hidden" name="__action" value="complete">
      <input type="hidden" name="id">
      <p>Puedes adjuntar una evidencia (png/jpg/pdf) opcional.</p>
      <input type="file" name="evidence" accept=".png,.jpg,.jpeg,.pdf">
      <div class="modal-actions">
        <button type="button" class="btn" onclick="closeModal('modal-complete')">Cancelar</button>
        <button class="btn btn-primary">Completar</button>
      </div>
    </form>
  </div>
</div>

<!-- ===== Modal AVISAR ===== -->
<div id="modal-notify" class="modal hidden">
  <div class="modal-backdrop" onclick="closeModal('modal-notify')"></div>
  <div class="modal-card">
    <h4>Enviar aviso al asignado</h4>
    <form method="post">
      <input type="hidden" name="__action" value="notify">
      <input type="hidden" name="id">
      <textarea name="message" rows="4" placeholder="Escribe el mensaje..." required></textarea>
      <div class="modal-actions">
        <button type="button" class="btn" onclick="closeModal('modal-notify')">Cancelar</button>
        <button class="btn btn-primary">Enviar</button>
      </div>
    </form>
  </div>
</div>

<script>
function openModal(id){ document.getElementById(id).classList.remove('hidden'); }
function closeModal(id){ document.getElementById(id).classList.add('hidden'); }

function openEdit(btn){
  const tr = btn.closest('tr'), m = document.getElementById('modal-edit');
  m.querySelector('input[name=id]').value = tr.dataset.id;
  m.querySelector('select[name=project_id]').value = tr.dataset.project;
  m.querySelector('input[name=title]').value = tr.dataset.title;
  m.querySelector('select[name=assigned_to]').value = tr.dataset.assigned;
  m.querySelector('input[name=weight]').value = tr.dataset.weight;
  m.querySelector('select[name=status]').value = tr.dataset.status;
  openModal('modal-edit');
}
function openDelete(btn){
  const tr = btn.closest('tr'), m = document.getElementById('modal-del');
  m.querySelector('input[name=id]').value = tr.dataset.id;
  openModal('modal-del');
}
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
  const tr = btn.closest('tr'), m = document.getElementById('modal-complete');
  m.querySelector('input[name=id]').value = tr.dataset.id;
  openModal('modal-complete');
}
function openNotify(btn){
  const tr = btn.closest('tr'), m = document.getElementById('modal-notify');
  m.querySelector('input[name=id]').value = tr.dataset.id;
  openModal('modal-notify');
}
function validateAct(form,isCreate){
  if (!form.project_id.value){ alert('Selecciona el proyecto.'); return false; }
  if (!form.title.value.trim()){ alert('Ingresa el título.'); return false; }
  if (!form.assigned_to.value){ alert('Selecciona el asignado.'); return false; }
  if (!form.weight.value || parseInt(form.weight.value)<1){ alert('Peso inválido.'); return false; }
  return true;
}
</script>
<?php ui_footer(); ?>
