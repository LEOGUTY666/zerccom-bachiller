<?php
// modules/users.php
require_once __DIR__.'/../includes/guard.php';
require_once __DIR__.'/../includes/ui.php';
require_once __DIR__.'/../config/database.php';

guard(['GERENTE','ADMIN']); // sólo gerente y admin

function log_audit($conn,$userId,$entity,$entityId,$action,$diff=null){
  $st = $conn->prepare("INSERT INTO audit_logs(user_id,entity,entity_id,action,diff) VALUES(:u,:e,:i,:a,:d)");
  $st->execute([
    ':u'=>currentUser()['id'] ?? null,
    ':e'=>$entity, ':i'=>$entityId, ':a'=>$action,
    ':d'=>$diff?json_encode($diff,JSON_UNESCAPED_UNICODE):null
  ]);
}

$errors = [];
$notice = null;

// ====== Validadores ======
function only_letters($s){ return preg_match('/^[A-Za-zÁÉÍÓÚáéíóúÑñ ]+$/u',$s); }
function only_digits_8_9($s){ return preg_match('/^\d{8,9}$/',$s); }
function strong_pass($s){ return preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^\w\s]).{8,}$/',$s); }
function valid_email($s){ return filter_var($s,FILTER_VALIDATE_EMAIL); }

// ====== POST (create/update/delete) ======
if ($_SERVER['REQUEST_METHOD']==='POST') {
  $action = $_POST['__action'] ?? '';

  if ($action==='create' || $action==='update') {
    // Campos
    $first_name   = trim($_POST['first_name'] ?? '');
    $last_name_p  = trim($_POST['last_name_p'] ?? '');
    $last_name_m  = trim($_POST['last_name_m'] ?? '');
    $doc_type     = $_POST['doc_type'] ?? 'DNI';
    $doc_number   = trim($_POST['doc_number'] ?? '');
    $email_personal = trim($_POST['email_personal'] ?? '');
    $prefix       = strtolower(trim($_POST['email_prefix'] ?? ''));
    $email_system = $prefix ? ($prefix.'@zerccom.com') : '';
    $role_id      = (int)($_POST['role_id'] ?? 0);
    $job_title    = trim($_POST['job_title'] ?? '');
    $password     = $_POST['password'] ?? '';
    $idUpd        = (int)($_POST['id'] ?? 0);

    // Validaciones
    if (!only_letters($first_name))  $errors[]='Nombres: sólo letras y espacios.';
    if (!only_letters($last_name_p)) $errors[]='Apellido paterno: sólo letras y espacios.';
    if (!only_letters($last_name_m)) $errors[]='Apellido materno: sólo letras y espacios.';
    if (!only_digits_8_9($doc_number)) $errors[]='Documento: 8–9 dígitos.';
    if ($email_personal && !valid_email($email_personal)) $errors[]='Correo personal inválido.';
    if (!$prefix || !preg_match('/^[a-z0-9._-]+$/',$prefix)) $errors[]='Prefijo de correo debe ser [a-z0-9._-].';
    if (!$role_id) $errors[]='Selecciona un rol.';

    // Obtener code del rol para reglas particulares
    if ($role_id){
      $rc = $conn->prepare("SELECT code FROM roles WHERE id=:id");
      $rc->execute([':id'=>$role_id]);
      $role_code = $rc->fetchColumn() ?: '';
    } else { $role_code = ''; }

    // Cargo: obligatorio si TRABAJADOR, opcional en otros
    if ($role_code==='TRABAJADOR' && $job_title==='') $errors[]='El cargo es obligatorio para TRABAJADOR.';
    if ($job_title !== '' && !preg_match('/^[\p{L}0-9 .,#\/\-]{2,80}$/u',$job_title)) $errors[]='Cargo inválido (2–80 caracteres).';

    if ($action==='create' && !strong_pass($password)) $errors[]='Contraseña insegura (min 8, con mayúscula, minúscula, número y símbolo).';
    if ($action==='update' && $password && !strong_pass($password)) $errors[]='Contraseña nueva insegura.';

    // Archivo adjunto (opcional)
    $file    = $_FILES['attachment'] ?? null;
    $hasFile = $file && $file['error']===UPLOAD_ERR_OK;

    if (!$errors) {
      try{
        $conn->beginTransaction();

        // Validar unicidad de doc y correo (mensajes amigables)
        if ($action==='create'){
          $q = $conn->prepare("SELECT COUNT(*) FROM users WHERE email_system=:e");
          $q->execute([':e'=>$email_system]);
          if ($q->fetchColumn()) throw new Exception('El correo del sistema ya existe.');

          $q = $conn->prepare("SELECT COUNT(*) FROM users WHERE doc_type=:t AND doc_number=:n");
          $q->execute([':t'=>$doc_type, ':n'=>$doc_number]);
          if ($q->fetchColumn()) throw new Exception('Documento ya registrado.');

          // INSERT
          $st = $conn->prepare("
            INSERT INTO users(
              first_name,last_name_p,last_name_m,doc_type,doc_number,
              email_personal,email_system,password_hash,role_id,job_title,active
            ) VALUES(
              :fn,:lp,:lm,:dt,:dn,:ep,:es,:ph,:r,:jt,1
            )
          ");
          $st->execute([
            ':fn'=>$first_name, ':lp'=>$last_name_p, ':lm'=>$last_name_m,
            ':dt'=>$doc_type, ':dn'=>$doc_number, ':ep'=>$email_personal?:null,
            ':es'=>$email_system, ':ph'=>password_hash($password,PASSWORD_DEFAULT),
            ':r'=>$role_id, ':jt'=>$job_title?:null
          ]);
          $newId = (int)$conn->lastInsertId();

          log_audit($conn,currentUser()['id'],'users',$newId,'CREATE',[
            'first_name'=>$first_name,'last_name_p'=>$last_name_p,'last_name_m'=>$last_name_m,
            'doc'=>$doc_type.'-'.$doc_number,'email_system'=>$email_system,'role_id'=>$role_id,'job_title'=>$job_title
          ]);

          // Adjuntar archivo si llegó
          if ($hasFile){
            $allowed = ['image/png','image/jpeg','application/pdf'];
            if (!in_array($file['type'],$allowed)) throw new Exception('Formato no permitido (png/jpg/pdf).');
            if ($file['size'] > 8*1024*1024) throw new Exception('Archivo > 8MB.');

            $subdir = '/uploads/users/'.date('Y').'/'.date('m');
            $full   = rtrim($_SERVER['DOCUMENT_ROOT'],'/').$subdir;
            if (!is_dir($full)) mkdir($full,0775,true);
            $ext  = pathinfo($file['name'],PATHINFO_EXTENSION);
            $name = bin2hex(random_bytes(8)).'.'.$ext;
            $dest = $full.'/'.$name;
            move_uploaded_file($file['tmp_name'],$dest);

            $stf = $conn->prepare("INSERT INTO attachments(entity,entity_id,file_path,mime_type,size_bytes,uploaded_by) VALUES('user',:id,:p,:m,:s,:u)");
            $stf->execute([':id'=>$newId, ':p'=>$subdir.'/'.$name, ':m'=>$file['type'], ':s'=>$file['size'], ':u'=>currentUser()['id']]);
            log_audit($conn,currentUser()['id'],'users',$newId,'UPLOAD', ['file'=>$subdir.'/'.$name]);
          }

          $conn->commit();
          $notice = 'Usuario creado correctamente.';

        } else {
          // UPDATE
          // Correo único (excepto el propio)
          $q = $conn->prepare("SELECT COUNT(*) FROM users WHERE email_system=:e AND id<>:id");
          $q->execute([':e'=>$email_system, ':id'=>$idUpd]);
          if ($q->fetchColumn()) throw new Exception('El correo del sistema ya existe en otro usuario.');

          // Documento único (excepto el propio)
          $q = $conn->prepare("SELECT COUNT(*) FROM users WHERE doc_type=:t AND doc_number=:n AND id<>:id");
          $q->execute([':t'=>$doc_type, ':n'=>$doc_number, ':id'=>$idUpd]);
          if ($q->fetchColumn()) throw new Exception('Documento ya registrado en otro usuario.');

          $st = $conn->prepare("
            UPDATE users SET
              first_name=:fn,last_name_p=:lp,last_name_m=:lm,doc_type=:dt,doc_number=:dn,
              email_personal=:ep,email_system=:es,role_id=:r,job_title=:jt,updated_at=NOW()
            WHERE id=:id
          ");
          $st->execute([
            ':fn'=>$first_name, ':lp'=>$last_name_p, ':lm'=>$last_name_m,
            ':dt'=>$doc_type, ':dn'=>$doc_number, ':ep'=>$email_personal?:null,
            ':es'=>$email_system, ':r'=>$role_id, ':jt'=>$job_title?:null, ':id'=>$idUpd
          ]);

          if ($password){
            $stp = $conn->prepare("UPDATE users SET password_hash=:p WHERE id=:id");
            $stp->execute([':p'=>password_hash($password,PASSWORD_DEFAULT), ':id'=>$idUpd]);
          }

          log_audit($conn,currentUser()['id'],'users',$idUpd,'UPDATE',[
            'first_name'=>$first_name,'last_name_p'=>$last_name_p,'last_name_m'=>$last_name_m,
            'doc'=>$doc_type.'-'.$doc_number,'email_system'=>$email_system,'role_id'=>$role_id,'job_title'=>$job_title
          ]);

          if ($hasFile){
            $allowed = ['image/png','image/jpeg','application/pdf'];
            if (!in_array($file['type'],$allowed)) throw new Exception('Formato no permitido (png/jpg/pdf).');
            if ($file['size'] > 8*1024*1024) throw new Exception('Archivo > 8MB.');

            $subdir = '/uploads/users/'.date('Y').'/'.date('m');
            $full   = rtrim($_SERVER['DOCUMENT_ROOT'],'/').$subdir;
            if (!is_dir($full)) mkdir($full,0775,true);
            $ext  = pathinfo($file['name'],PATHINFO_EXTENSION);
            $name = bin2hex(random_bytes(8)).'.'.$ext;
            $dest = $full.'/'.$name;
            move_uploaded_file($file['tmp_name'],$dest);

            $stf = $conn->prepare("INSERT INTO attachments(entity,entity_id,file_path,mime_type,size_bytes,uploaded_by) VALUES('user',:id,:p,:m,:s,:u)");
            $stf->execute([':id'=>$idUpd, ':p'=>$subdir.'/'.$name, ':m'=>$file['type'], ':s'=>$file['size'], ':u'=>currentUser()['id']]);
            log_audit($conn,currentUser()['id'],'users',$idUpd,'UPLOAD', ['file'=>$subdir.'/'.$name]);
          }

          $conn->commit();
          $notice = 'Usuario actualizado.';
        }
      } catch(Exception $e){
        $conn->rollBack();
        $errors[] = $e->getMessage();
      }
    }

  } elseif ($action==='delete') {
    $idDel = (int)($_POST['id'] ?? 0);
    try{
      $conn->beginTransaction();
      // borrar adjuntos físicos
      $fs = $conn->prepare("SELECT file_path FROM attachments WHERE entity='user' AND entity_id=:id");
      $fs->execute([':id'=>$idDel]);
      foreach ($fs->fetchAll() as $f){
        $path = rtrim($_SERVER['DOCUMENT_ROOT'],'/').$f['file_path'];
        if (is_file($path)) @unlink($path);
      }
      $conn->prepare("DELETE FROM attachments WHERE entity='user' AND entity_id=:id")->execute([':id'=>$idDel]);
      $conn->prepare("DELETE FROM users WHERE id=:id")->execute([':id'=>$idDel]);
      log_audit($conn,currentUser()['id'],'users',$idDel,'DELETE',null);
      $conn->commit();
      $notice='Usuario eliminado.';
    } catch(Exception $e){
      $conn->rollBack();
      $errors[]=$e->getMessage();
    }
  }
}

// ====== Listado y combos ======
$rows = $conn->query("
  SELECT
    u.id,u.first_name,u.last_name_p,u.last_name_m,u.doc_type,u.doc_number,
    u.email_personal,u.email_system,u.active,u.job_title,u.role_id,
    r.name AS role_name, r.code AS role_code,
    (SELECT file_path FROM attachments a WHERE a.entity='user' AND a.entity_id=u.id ORDER BY a.id DESC LIMIT 1) AS file_path
  FROM users u
  JOIN roles r ON r.id=u.role_id
  ORDER BY u.id DESC
")->fetchAll();

$roles = $conn->query("SELECT id,code,name FROM roles ORDER BY FIELD(code,'GERENTE','ADMIN','TRABAJADOR')")->fetchAll();
$roleIdByCode = [];
foreach($roles as $ro){ $roleIdByCode[$ro['code']]=$ro['id']; }

ui_header('Usuarios');
?>
<div class="card">
  <h3>Usuarios</h3>

  <?php if ($notice): ?><div style="color:#86efac"><?= htmlspecialchars($notice) ?></div><?php endif; ?>
  <?php if ($errors): ?>
    <div style="color:#fca5a5"><?php foreach($errors as $e){ echo '<div>'.htmlspecialchars($e).'</div>'; } ?></div>
  <?php endif; ?>

  <button class="btn btn-primary" onclick="openModal('modal-create')">+ Nuevo usuario</button>
  <br><br>

  <table class="table">
    <thead>
      <tr>
        <th>ID</th><th>Nombre</th><th>Doc</th><th>Correo sistema</th><th>Rol</th><th>Cargo</th><th>Acciones</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach($rows as $r): ?>
      <tr
        data-id="<?= $r['id'] ?>"
        data-first="<?= htmlspecialchars($r['first_name']) ?>"
        data-lp="<?= htmlspecialchars($r['last_name_p']) ?>"
        data-lm="<?= htmlspecialchars($r['last_name_m']) ?>"
        data-dt="<?= $r['doc_type'] ?>"
        data-dn="<?= htmlspecialchars($r['doc_number']) ?>"
        data-ep="<?= htmlspecialchars($r['email_personal'] ?? '') ?>"
        data-es="<?= htmlspecialchars($r['email_system']) ?>"
        data-role="<?= htmlspecialchars($r['role_name']) ?>"
        data-roleid="<?= (int)$r['role_id'] ?>"
        data-rolecode="<?= htmlspecialchars($r['role_code']) ?>"
        data-cargo="<?= htmlspecialchars($r['job_title'] ?? '') ?>"
        data-file="<?= htmlspecialchars($r['file_path'] ?? '') ?>"
      >
        <td><?= $r['id'] ?></td>
        <td>
          <?= htmlspecialchars($r['first_name'].' '.$r['last_name_p'].' '.$r['last_name_m']) ?>
        </td>
        <td><?= $r['doc_type'] ?> - <?= htmlspecialchars($r['doc_number']) ?></td>
        <td><?= htmlspecialchars($r['email_system']) ?></td>
        <td><?= htmlspecialchars($r['role_name']) ?></td>
        <td><?= htmlspecialchars($r['job_title'] ?? '') ?></td>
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

<!-- ========= Modal: Crear ========= -->
<div id="modal-create" class="modal hidden">
  <div class="modal-backdrop" onclick="closeModal('modal-create')"></div>
  <div class="modal-card">
    <h4>Nuevo usuario</h4>
    <form method="post" enctype="multipart/form-data" onsubmit="return validateUser(this,true)">
      <input type="hidden" name="__action" value="create">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
        <div><label>Nombres</label><input name="first_name" required></div>
        <div><label>Apellido paterno</label><input name="last_name_p" required></div>
        <div><label>Apellido materno</label><input name="last_name_m" required></div>
        <div>
          <label>Tipo doc.</label>
          <select name="doc_type"><option value="DNI">DNI</option><option value="CE">CE</option></select>
        </div>
        <div><label>N° documento (8–9 dígitos)</label><input name="doc_number" required></div>
        <div><label>Correo personal (opcional)</label><input name="email_personal" type="email"></div>
        <div><label>Usuario (@zerccom.com)</label><input name="email_prefix" placeholder="p.ej. jgomez" required oninput="syncPrefix(this,'create')"></div>
        <div>
          <label>Rol</label>
          <select name="role_id" required onchange="toggleCargoRequired(this)">
            <?php foreach($roles as $ro): ?>
              <option value="<?= $ro['id'] ?>" data-code="<?= htmlspecialchars($ro['code']) ?>">
                <?= $ro['name'] ?> (<?= $ro['code'] ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label>Cargo (obligatorio si TRABAJADOR)</label>
          <input name="job_title" list="cargo-list" placeholder="p.ej. Técnico Electricista">
          <datalist id="cargo-list">
            <option>Técnico Electricista</option>
            <option>Supervisor</option>
            <option>Jefe de Cuadrilla</option>
            <option>Líder de Proyecto</option>
            <option>Operario</option>
            <option>Practicante</option>
          </datalist>
        </div>
        <div><label>Contraseña</label><input type="password" name="password" required></div>
        <div><label>Adjunto (png/jpg/pdf) opcional</label><input type="file" name="attachment" accept=".png,.jpg,.jpeg,.pdf"></div>
      </div>
      <small>Correo del sistema: <strong id="es-create">—</strong></small>
      <div class="modal-actions">
        <button type="button" class="btn" onclick="closeModal('modal-create')">Cancelar</button>
        <button class="btn btn-primary">Guardar</button>
      </div>
    </form>
  </div>
</div>

<!-- ========= Modal: Editar ========= -->
<div id="modal-edit" class="modal hidden">
  <div class="modal-backdrop" onclick="closeModal('modal-edit')"></div>
  <div class="modal-card">
    <h4>Editar usuario</h4>
    <form method="post" enctype="multipart/form-data" onsubmit="return validateUser(this,false)">
      <input type="hidden" name="__action" value="update">
      <input type="hidden" name="id">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
        <div><label>Nombres</label><input name="first_name" required></div>
        <div><label>Apellido paterno</label><input name="last_name_p" required></div>
        <div><label>Apellido materno</label><input name="last_name_m" required></div>
        <div><label>Tipo doc.</label><select name="doc_type"><option>DNI</option><option>CE</option></select></div>
        <div><label>N° documento</label><input name="doc_number" required></div>
        <div><label>Correo personal</label><input name="email_personal" type="email"></div>
        <div><label>Usuario (@zerccom.com)</label><input name="email_prefix" required oninput="syncPrefix(this,'edit')"></div>
        <div>
          <label>Rol</label>
          <select name="role_id" required onchange="toggleCargoRequired(this)">
            <?php foreach($roles as $ro): ?>
              <option value="<?= $ro['id'] ?>" data-code="<?= htmlspecialchars($ro['code']) ?>">
                <?= $ro['name'] ?> (<?= $ro['code'] ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div><label>Cargo (obligatorio si TRABAJADOR)</label><input name="job_title" list="cargo-list"></div>
        <div><label>Nueva contraseña (opcional)</label><input type="password" name="password"></div>
        <div><label>Reemplazar adjunto (opcional)</label><input type="file" name="attachment" accept=".png,.jpg,.jpeg,.pdf"></div>
      </div>
      <small>Correo del sistema: <strong id="es-edit">—</strong></small>
      <div class="modal-actions">
        <button type="button" class="btn" onclick="closeModal('modal-edit')">Cancelar</button>
        <button class="btn btn-primary">Guardar</button>
      </div>
    </form>
  </div>
</div>

<!-- ========= Modal: Eliminar ========= -->
<div id="modal-del" class="modal hidden">
  <div class="modal-backdrop" onclick="closeModal('modal-del')"></div>
  <div class="modal-card">
    <h4>Eliminar usuario</h4>
    <form method="post">
      <input type="hidden" name="__action" value="delete">
      <input type="hidden" name="id">
      <p>¿Estás seguro de borrar la información completa (incluyendo adjuntos)?</p>
      <div class="modal-actions">
        <button type="button" class="btn" onclick="closeModal('modal-del')">Cancelar</button>
        <button class="btn btn-primary">Aceptar</button>
      </div>
    </form>
  </div>
</div>

<!-- ========= Modal: Ver imagen ========= -->
<div id="modal-view" class="modal hidden">
  <div class="modal-backdrop" onclick="closeModal('modal-view')"></div>
  <div class="modal-card">
    <h4>Adjunto</h4>
    <div id="view-content"></div>
    <div class="modal-actions">
      <button type="button" class="btn btn-primary" onclick="closeModal('modal-view')">Regresar</button>
    </div>
  </div>
</div>

<script>
function openModal(id){ document.getElementById(id).classList.remove('hidden'); }
function closeModal(id){ document.getElementById(id).classList.add('hidden'); }

function syncPrefix(input,which){
  const es = document.getElementById(which==='create' ? 'es-create' : 'es-edit');
  es.textContent = (input.value ? input.value.toLowerCase() : '—') + '@zerccom.com';
}

function toggleCargoRequired(selectEl){
  const opt   = selectEl.options[selectEl.selectedIndex];
  const code  = opt.dataset.code || '';
  const cargo = selectEl.form.querySelector('input[name=job_title]');
  if (code === 'TRABAJADOR') cargo.setAttribute('required','required');
  else cargo.removeAttribute('required');
}

function openEdit(btn){
  const tr = btn.closest('tr');
  const m  = document.getElementById('modal-edit');
  m.querySelector('input[name=id]').value = tr.dataset.id;
  m.querySelector('input[name=first_name]').value = tr.dataset.first;
  m.querySelector('input[name=last_name_p]').value = tr.dataset.lp;
  m.querySelector('input[name=last_name_m]').value = tr.dataset.lm;
  m.querySelector('select[name=doc_type]').value = tr.dataset.dt;
  m.querySelector('input[name=doc_number]').value = tr.dataset.dn;
  m.querySelector('input[name=email_personal]').value = tr.dataset.ep;
  const pref = tr.dataset.es.replace('@zerccom.com','');
  m.querySelector('input[name=email_prefix]').value = pref;
  m.querySelector('select[name=role_id]').value = tr.dataset.roleid;
  m.querySelector('input[name=job_title]').value = tr.dataset.cargo || '';
  syncPrefix(m.querySelector('input[name=email_prefix]'),'edit');
  toggleCargoRequired(m.querySelector('select[name=role_id]'));
  openModal('modal-edit');
}

function openDelete(btn){
  const tr = btn.closest('tr');
  const m  = document.getElementById('modal-del');
  m.querySelector('input[name=id]').value = tr.dataset.id;
  openModal('modal-del');
}

function openView(btn){
  const tr  = btn.closest('tr');
  const fp  = tr.dataset.file;
  const box = document.getElementById('view-content');
  box.innerHTML = fp ? (
    fp.toLowerCase().endsWith('.pdf')
      ? `<iframe src="${fp}" style="width:100%;height:70vh;border:0"></iframe>`
      : `<img src="${fp}" style="max-width:100%;height:auto;border-radius:12px">`
  ) : '<em>Sin adjuntos</em>';
  openModal('modal-view');
}

// Validación en front (el servidor valida igual)
function validateUser(form,isCreate){
  const nameRe = /^[A-Za-zÁÉÍÓÚáéíóúÑñ ]+$/u;
  const docRe  = /^\d{8,9}$/;
  const preRe  = /^[a-z0-9._-]+$/;

  if (!nameRe.test(form.first_name.value))  { alert('Nombres: sólo letras y espacios.'); return false; }
  if (!nameRe.test(form.last_name_p.value)) { alert('Apellido paterno inválido.'); return false; }
  if (!nameRe.test(form.last_name_m.value)) { alert('Apellido materno inválido.'); return false; }
  if (!docRe.test(form.doc_number.value))   { alert('Documento: 8–9 dígitos.'); return false; }
  if (!preRe.test(form.email_prefix.value)) { alert('Prefijo de correo inválido.'); return false; }

  const roleSel = form.role_id;
  const code    = roleSel.options[roleSel.selectedIndex].dataset.code || '';
  if (code==='TRABAJADOR' && !form.job_title.value.trim()){
    alert('El cargo es obligatorio para TRABAJADOR.'); return false;
  }

  if (isCreate && !strongPass(form.password.value)) { alert('Contraseña insegura.'); return false; }
  if (!isCreate && form.password.value && !strongPass(form.password.value)) { alert('Contraseña nueva insegura.'); return false; }
  return true;
}
function strongPass(s){ return /^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^\w\s]).{8,}$/.test(s); }

// Estado inicial para requerimiento de cargo en ambos selects
document.querySelectorAll('select[name=role_id]').forEach(s=>toggleCargoRequired(s));
</script>
<?php ui_footer(); ?>
