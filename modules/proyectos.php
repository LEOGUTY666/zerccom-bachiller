<?php
require_once __DIR__.'/../includes/guard.php';
require_once __DIR__.'/../includes/ui.php';
require_once __DIR__.'/../config/database.php';
guard(['GERENTE','ADMIN']);

function log_audit($conn,$entity,$entityId,$action,$diff=null){
  $st=$conn->prepare("INSERT INTO audit_logs(user_id,entity,entity_id,action,diff) VALUES(:u,:e,:i,:a,:d)");
  $st->execute([
    ':u'=>currentUser()['id']??null, ':e'=>$entity, ':i'=>$entityId, ':a'=>$action,
    ':d'=>$diff?json_encode($diff,JSON_UNESCAPED_UNICODE):null
  ]);
}

$errors=[]; $notice=null;

// ===== Helpers =====
function valid_ruc($s){ return preg_match('/^\d{11}$/',$s); }
function date_or_null($s){ $s=trim($s??''); return $s?:null; }

// ===== POST =====
if ($_SERVER['REQUEST_METHOD']==='POST'){
  $action = $_POST['__action'] ?? '';

  if ($action==='create' || $action==='update'){
    $pname    = trim($_POST['project_name'] ?? '');
    $cliSel   = (int)($_POST['client_select'] ?? 0); // 0 => nuevo
    $cliName  = trim($_POST['client_name'] ?? '');
    $cliRuc   = trim($_POST['client_ruc'] ?? '');
    $respId   = (int)($_POST['responsible_id'] ?? 0);
    $start    = date_or_null($_POST['start_date'] ?? '');
    $end      = date_or_null($_POST['end_date'] ?? '');
    $idUpd    = (int)($_POST['id'] ?? 0);

    // Estado (sólo en update). "Terminado" -> 'Cerrado'
    $status   = 'En Proceso';
    if ($action==='update'){
      $statusIn = $_POST['status'] ?? 'En Proceso';
      $status = ($statusIn==='Terminado') ? 'Cerrado' : $statusIn;
    }

    // Validaciones
    if ($pname==='') $errors[]='Ingresa el nombre del proyecto.';
    if ($respId<=0) $errors[]='Selecciona el responsable.';
    if ($cliSel===0){ // nuevo cliente
      if ($cliName==='') $errors[]='Ingresa el nombre del cliente.';
      if (!valid_ruc($cliRuc)) $errors[]='RUC inválido (11 dígitos).';
    }
    if ($start && $end && $end < $start) $errors[]='La fecha fin no puede ser menor a la de inicio.';

    // Archivo
    $file = $_FILES['contract_file'] ?? null;
    $hasFile = $file && $file['error']===UPLOAD_ERR_OK;

    if (!$errors){
      try{
        $conn->beginTransaction();

        // Resolver cliente
        if ($cliSel>0){
          $client_id = $cliSel;
        } else {
          // Si existe por RUC, reutiliza; si no, crea
          $q = $conn->prepare("SELECT id FROM clients WHERE ruc=:r LIMIT 1");
          $q->execute([':r'=>$cliRuc]);
          $client_id = (int)($q->fetchColumn() ?: 0);
          if (!$client_id){
            $ins = $conn->prepare("INSERT INTO clients(name,ruc) VALUES(:n,:r)");
            $ins->execute([':n'=>$cliName, ':r'=>$cliRuc]);
            $client_id = (int)$conn->lastInsertId();
          } else {
            // opcional: sincroniza nombre si viene distinto
            if ($cliName!==''){
              $upd = $conn->prepare("UPDATE clients SET name=:n WHERE id=:id");
              $upd->execute([':n'=>$cliName, ':id'=>$client_id]);
            }
          }
        }

        if ($action==='create'){
          // Crear proyecto (estado fijo "En Proceso")
          $uid = currentUser()['id'] ?? null;
            $st = $conn->prepare("
            INSERT INTO projects(name, client_id, start_date, end_date, status, created_by, updated_by)
            VALUES(:n,:c,:sd,:ed,'En Proceso',:u1,:u2)
            ");
            $st->execute([
            ':n'=>$pname, ':c'=>$client_id, ':sd'=>$start, ':ed'=>$end,
            ':u1'=>$uid, ':u2'=>$uid
            ]);

          $pid = (int)$conn->lastInsertId();

          // Responsable (1 líder)
          $stl = $conn->prepare("INSERT INTO project_leaders(project_id,user_id) VALUES(:p,:u)");
          $stl->execute([':p'=>$pid, ':u'=>$respId]);

          // Evidencia (opcional)
          if ($hasFile){
            $allowed = ['image/png','image/jpeg','application/pdf'];
            if (!in_array($file['type'],$allowed)) throw new Exception('Formato de evidencia no permitido (png/jpg/pdf).');
            if ($file['size']>16*1024*1024) throw new Exception('Evidencia > 16MB.');
            $subdir = '/uploads/projects/'.date('Y').'/'.date('m'); $full=rtrim($_SERVER['DOCUMENT_ROOT'],'/').$subdir;
            if (!is_dir($full)) mkdir($full,0775,true);
            $ext=pathinfo($file['name'],PATHINFO_EXTENSION); $name=bin2hex(random_bytes(8)).'.'.$ext; $dest=$full.'/'.$name;
            move_uploaded_file($file['tmp_name'],$dest);
            $stf=$conn->prepare("INSERT INTO attachments(entity,entity_id,file_path,mime_type,size_bytes,uploaded_by) VALUES('project',:i,:p,:m,:s,:u)");
            $stf->execute([':i'=>$pid,':p'=>$subdir.'/'.$name,':m'=>$file['type'],':s'=>$file['size'],':u'=>currentUser()['id']??null]);
          }

          log_audit($conn,'projects',$pid,'CREATE',[
            'name'=>$pname, 'client_id'=>$client_id, 'responsible_id'=>$respId,
            'start'=>$start,'end'=>$end,'status'=>'En Proceso'
          ]);
          $notice='Proyecto creado en estado "En Proceso".';

        } else {
          // Update proyecto
          $st = $conn->prepare("
            UPDATE projects SET name=:n, client_id=:c, start_date=:sd, end_date=:ed,
              status=:s, updated_by=:u, updated_at=NOW() WHERE id=:id
          ");
          $st->execute([
            ':n'=>$pname, ':c'=>$client_id, ':sd'=>$start, ':ed'=>$end,
            ':s'=>$status, ':u'=>currentUser()['id']??null, ':id'=>$idUpd
          ]);

          // Cambiar responsable: dejamos 1
          $conn->prepare("DELETE FROM project_leaders WHERE project_id=:p")->execute([':p'=>$idUpd]);
          $stl = $conn->prepare("INSERT INTO project_leaders(project_id,user_id) VALUES(:p,:u)");
          $stl->execute([':p'=>$idUpd, ':u'=>$respId]);

          if ($hasFile){
            $allowed=['image/png','image/jpeg','application/pdf'];
            if (!in_array($file['type'],$allowed)) throw new Exception('Formato de evidencia no permitido (png/jpg/pdf).');
            if ($file['size']>16*1024*1024) throw new Exception('Evidencia > 16MB.');
            $subdir='/uploads/projects/'.date('Y').'/'.date('m'); $full=rtrim($_SERVER['DOCUMENT_ROOT'],'/').$subdir;
            if (!is_dir($full)) mkdir($full,0775,true);
            $ext=pathinfo($file['name'],PATHINFO_EXTENSION); $name=bin2hex(random_bytes(8)).'.'.$ext; $dest=$full.'/'.$name;
            move_uploaded_file($file['tmp_name'],$dest);
            $stf=$conn->prepare("INSERT INTO attachments(entity,entity_id,file_path,mime_type,size_bytes,uploaded_by) VALUES('project',:i,:p,:m,:s,:u)");
            $stf->execute([':i'=>$idUpd,':p'=>$subdir.'/'.$name,':m'=>$file['type'],':s'=>$file['size'],':u'=>currentUser()['id']??null]);
          }

          log_audit($conn,'projects',$idUpd,'UPDATE',[
            'name'=>$pname,'client_id'=>$client_id,'responsible_id'=>$respId,
            'start'=>$start,'end'=>$end,'status'=>$status
          ]);
          $notice='Proyecto actualizado.';
        }

        $conn->commit();
      } catch(Exception $e){
        $conn->rollBack();
        $errors[]=$e->getMessage();
      }
    }
  }
  elseif ($action==='delete'){
    $idDel=(int)($_POST['id']??0);
    try{
      $conn->beginTransaction();
      // borrar adjuntos físicos
      $fs=$conn->prepare("SELECT file_path FROM attachments WHERE entity='project' AND entity_id=:id");
      $fs->execute([':id'=>$idDel]);
      foreach($fs->fetchAll() as $f){
        $path=rtrim($_SERVER['DOCUMENT_ROOT'],'/').$f['file_path']; if (is_file($path)) @unlink($path);
      }
      $conn->prepare("DELETE FROM attachments WHERE entity='project' AND entity_id=:id")->execute([':id'=>$idDel]);
      $conn->prepare("DELETE FROM project_leaders WHERE project_id=:p")->execute([':p'=>$idDel]);
      $conn->prepare("DELETE FROM projects WHERE id=:id")->execute([':id'=>$idDel]);
      log_audit($conn,'projects',$idDel,'DELETE',null);
      $conn->commit();
      $notice='Proyecto eliminado.';
    } catch(Exception $e){
      $conn->rollBack();
      $errors[]=$e->getMessage();
    }
  }
}

// ===== Datos para combos =====
$clients = $conn->query("SELECT id,name,ruc FROM clients ORDER BY name")->fetchAll();
$users   = $conn->query("
  SELECT id, first_name, last_name_p, last_name_m, job_title
  FROM users WHERE active=1 ORDER BY first_name, last_name_p
")->fetchAll();

// ===== Búsqueda =====
$q = trim($_GET['q'] ?? '');
$where = " WHERE 1=1 ";
$params = [];
if ($q !== '') {
  $where .= " AND (
    p.name LIKE :q1
    OR c.name LIKE :q2
    OR c.ruc LIKE :q3
    OR CONCAT(u.first_name,' ',u.last_name_p,' ',u.last_name_m) LIKE :q4
    OR (CASE WHEN p.status='Cerrado' THEN 'Terminado' ELSE p.status END) LIKE :q5
  )";
  $like = '%'.$q.'%';
  $params = [
    ':q1'=>$like, ':q2'=>$like, ':q3'=>$like, ':q4'=>$like, ':q5'=>$like
  ];
}


// ===== Listado =====
$sql = "
  SELECT
    p.id, p.name, p.client_id, p.start_date, p.end_date, p.status,
    c.name AS client_name, c.ruc,
    u.id AS resp_id,
    CONCAT(u.first_name,' ',u.last_name_p,' ',u.last_name_m) AS responsible_name,
    (SELECT file_path FROM attachments a WHERE a.entity='project' AND a.entity_id=p.id ORDER BY a.id DESC LIMIT 1) AS file_path
  FROM projects p
  LEFT JOIN clients c ON c.id=p.client_id
  LEFT JOIN project_leaders pl ON pl.project_id=p.id
  LEFT JOIN users u ON u.id=pl.user_id
  $where
  ORDER BY p.id DESC
";
$st=$conn->prepare($sql); $st->execute($params); $rows=$st->fetchAll();

ui_header('Proyectos');
?>
<div class="card">
  <h3>Proyectos</h3>

  <form method="get" style="display:flex; gap:10px; align-items:center; margin:10px 0">
    <input name="q" placeholder="Buscar por proyecto, cliente, RUC, responsable o estado" value="<?= htmlspecialchars($q) ?>">
    <button class="btn btn-primary">Buscar</button>
    <?php if ($q!==''): ?><a class="btn" href="/modules/proyectos.php">Limpiar</a><?php endif; ?>
  </form>

  <?php if ($notice): ?><div style="color:#86efac"><?= htmlspecialchars($notice) ?></div><?php endif; ?>
  <?php if ($errors): ?><div style="color:#fca5a5"><?php foreach($errors as $e){ echo '<div>'.htmlspecialchars($e).'</div>'; } ?></div><?php endif; ?>

  <button class="btn btn-primary" onclick="openModal('modal-create')">+ Nuevo proyecto</button>
  <br><br>

  <table class="table">
    <thead>
      <tr>
        <th>ID</th><th>Proyecto</th><th>Cliente</th><th>RUC</th>
        <th>Responsable</th><th>Inicio</th><th>Fin</th><th>Estado</th><th>Acciones</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach($rows as $r):
        $statusLabel = ($r['status']==='Cerrado') ? 'Terminado' : $r['status']; ?>
        <tr
          data-id="<?= $r['id'] ?>"
          data-name="<?= htmlspecialchars($r['name']) ?>"
          data-clientid="<?= (int)($r['client_id'] ?? 0) ?>"
          data-client="<?= htmlspecialchars($r['client_name'] ?? '') ?>"
          data-ruc="<?= htmlspecialchars($r['ruc'] ?? '') ?>"
          data-resp="<?= (int)($r['resp_id'] ?? 0) ?>"
          data-start="<?= htmlspecialchars($r['start_date'] ?? '') ?>"
          data-end="<?= htmlspecialchars($r['end_date'] ?? '') ?>"
          data-status="<?= htmlspecialchars($statusLabel) ?>"
          data-file="<?= htmlspecialchars($r['file_path'] ?? '') ?>"
        >
          <td><?= $r['id'] ?></td>
          <td><?= htmlspecialchars($r['name']) ?></td>
          <td><?= htmlspecialchars($r['client_name'] ?? '') ?></td>
          <td><?= htmlspecialchars($r['ruc'] ?? '') ?></td>
          <td><?= htmlspecialchars($r['responsible_name'] ?? '') ?></td>
          <td><?= htmlspecialchars($r['start_date'] ?? '') ?></td>
          <td><?= htmlspecialchars($r['end_date'] ?? '') ?></td>
          <td><?= $statusLabel ?></td>
          <td>
            <button class="btn" onclick="openView(this)">VER IMAGEN</button>
            <button class="btn" onclick="openEdit(this)">EDITAR</button>
            <button class="btn" onclick="openDelete(this)">ELIMINAR</button>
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
    <h4>Nuevo proyecto</h4>
    <form method="post" enctype="multipart/form-data" onsubmit="return validateProject(this,true)">
      <input type="hidden" name="__action" value="create">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
        <div><label>Nombre del proyecto</label><input name="project_name" required></div>

        <div>
          <label>Cliente común</label>
          <select name="client_select" onchange="onClientSelectChange(this)">
            <option value="0">— Nuevo cliente —</option>
            <?php foreach($clients as $c): ?>
              <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name'].' — RUC '.$c['ruc']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div><label>Nombre del cliente</label><input name="client_name" placeholder="Si es nuevo"></div>
        <div><label>RUC</label><input name="client_ruc" placeholder="11 dígitos"></div>

        <div>
          <label>Responsable</label>
          <select name="responsible_id" required>
            <option value="">— Seleccionar —</option>
            <?php foreach($users as $u): $nm=$u['first_name'].' '.$u['last_name_p'].' '.$u['last_name_m']; ?>
              <option value="<?= $u['id'] ?>"><?= htmlspecialchars($nm.($u['job_title']?' — '.$u['job_title']:'')) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div><label>Fecha de inicio</label><input type="date" name="start_date"></div>
        <div><label>Fecha de fin</label><input type="date" name="end_date"></div>

        <div style="grid-column:1/-1">
          <label>Evidencia del contrato (png/jpg/pdf)</label>
          <input type="file" name="contract_file" accept=".png,.jpg,.jpeg,.pdf">
        </div>
      </div>
      <small>Al guardar quedará en estado <strong>En Proceso</strong>.</small>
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
    <h4>Editar proyecto</h4>
    <form method="post" enctype="multipart/form-data" onsubmit="return validateProject(this,false)">
      <input type="hidden" name="__action" value="update">
      <input type="hidden" name="id">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
        <div><label>Nombre del proyecto</label><input name="project_name" required></div>

        <div>
          <label>Cliente común</label>
          <select name="client_select" onchange="onClientSelectChange(this)">
            <option value="0">— Nuevo cliente —</option>
            <?php foreach($clients as $c): ?>
              <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name'].' — RUC '.$c['ruc']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div><label>Nombre del cliente</label><input name="client_name" placeholder="Si es nuevo"></div>
        <div><label>RUC</label><input name="client_ruc" placeholder="11 dígitos"></div>

        <div>
          <label>Responsable</label>
          <select name="responsible_id" required>
            <option value="">— Seleccionar —</option>
            <?php foreach($users as $u): $nm=$u['first_name'].' '.$u['last_name_p'].' '.$u['last_name_m']; ?>
              <option value="<?= $u['id'] ?>"><?= htmlspecialchars($nm.($u['job_title']?' — '.$u['job_title']:'')) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div><label>Fecha de inicio</label><input type="date" name="start_date"></div>
        <div><label>Fecha de fin</label><input type="date" name="end_date"></div>

        <div>
          <label>Estado</label>
          <select name="status">
            <option>En Proceso</option>
            <option>Activo</option>
            <option>Terminado</option>
          </select>
        </div>

        <div style="grid-column:1/-1">
          <label>Reemplazar/añadir evidencia (png/jpg/pdf)</label>
          <input type="file" name="contract_file" accept=".png,.jpg,.jpeg,.pdf">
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
    <h4>Eliminar proyecto</h4>
    <form method="post">
      <input type="hidden" name="__action" value="delete">
      <input type="hidden" name="id">
      <p>¿Seguro que deseas borrar el proyecto completo (incluyendo evidencias)?</p>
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
    <h4>Evidencia de contrato</h4>
    <div id="view-content"></div>
    <div class="modal-actions">
      <button type="button" class="btn btn-primary" onclick="closeModal('modal-view')">Regresar</button>
    </div>
  </div>
</div>

<script>
function openModal(id){ document.getElementById(id).classList.remove('hidden'); }
function closeModal(id){ document.getElementById(id).classList.add('hidden'); }

function onClientSelectChange(select){
  const form = select.form;
  const isNew = (select.value==='0');
  const name = form.querySelector('input[name=client_name]');
  const ruc  = form.querySelector('input[name=client_ruc]');
  if (isNew){
    name.value=''; ruc.value='';
    name.removeAttribute('disabled'); ruc.removeAttribute('disabled');
    name.setAttribute('required','required'); ruc.setAttribute('required','required');
  } else {
    // poner los valores que están en el option (texto "Nombre — RUC 123...")
    const txt = select.options[select.selectedIndex].text;
    const parts = txt.split(' — RUC ');
    name.value = parts[0] || '';
    ruc.value  = parts[1] || '';
    name.setAttribute('disabled','disabled');
    ruc.setAttribute('disabled','disabled');
    name.removeAttribute('required');
    ruc.removeAttribute('required');
  }
}

function openEdit(btn){
  const tr = btn.closest('tr'), m = document.getElementById('modal-edit');
  m.querySelector('input[name=id]').value = tr.dataset.id;
  m.querySelector('input[name=project_name]').value = tr.dataset.name;

  // cliente
  const sel = m.querySelector('select[name=client_select]');
  const cid = tr.dataset.clientid;
  sel.value = cid && cid!=='0' ? cid : '0';
  onClientSelectChange(sel);
  m.querySelector('input[name=client_name]').value = tr.dataset.client || '';
  m.querySelector('input[name=client_ruc]').value  = tr.dataset.ruc || '';

  // responsable
  m.querySelector('select[name=responsible_id]').value = tr.dataset.resp || '';

  // fechas
  m.querySelector('input[name=start_date]').value = tr.dataset.start || '';
  m.querySelector('input[name=end_date]').value   = tr.dataset.end || '';

  // estado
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

function validateProject(form,isCreate){
  if (!form.project_name.value.trim()){ alert('Ingresa el nombre del proyecto.'); return false; }
  if (!form.responsible_id.value){ alert('Selecciona el responsable.'); return false; }

  const isNew = form.client_select.value==='0';
  if (isNew){
    if (!form.client_name.value.trim()){ alert('Ingresa el nombre del cliente.'); return false; }
    if (!/^\d{11}$/.test(form.client_ruc.value)){ alert('RUC inválido (11 dígitos).'); return false; }
  }
  if (form.start_date.value && form.end_date.value && form.end_date.value < form.start_date.value){
    alert('La fecha fin no puede ser menor a la de inicio.'); return false;
  }
  // Estado en creación es fijo, no validamos.
  return true;
}

// Estado inicial de selects cliente
document.querySelectorAll('select[name=client_select]').forEach(onClientSelectChange);
</script>
<?php ui_footer(); ?>
