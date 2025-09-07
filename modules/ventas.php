<?php
// modules/ventas.php
require_once __DIR__.'/../includes/guard.php';
require_once __DIR__.'/../includes/ui.php';
require_once __DIR__.'/../config/database.php';
guard(['GERENTE','ADMIN']);

function money($n){ return number_format((float)$n,2,'.',','); }
function posf($v){ return (float)($v ?? 0); }
function current_user_id(){ return currentUser()['id'] ?? null; }

function log_audit($conn,$entity,$entityId,$action,$diff=null){
  try{
    $st=$conn->prepare("INSERT INTO audit_logs(user_id,entity,entity_id,action,diff) VALUES(:u,:e,:i,:a,:d)");
    $st->execute([
      ':u'=>current_user_id(), ':e'=>$entity, ':i'=>$entityId, ':a'=>$action,
      ':d'=>$diff?json_encode($diff,JSON_UNESCAPED_UNICODE):null
    ]);
  }catch(Exception $e){/* noop */}
}

/* =========================
   COMBOS
========================= */
$projects = $conn->query("SELECT id, name FROM projects ORDER BY id DESC")
                 ->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   POST actions
========================= */
$errors=[]; $notice=null;

if ($_SERVER['REQUEST_METHOD']==='POST'){
  $act = $_POST['__action'] ?? '';

  // ---------- CREATE ----------
  if ($act==='create'){
    $project_id      = (int)($_POST['project_id'] ?? 0);
    $status          = trim($_POST['status'] ?? 'Pendiente');
    $contract_amount = posf($_POST['contract_amount'] ?? 0);
    $cost_materials  = posf($_POST['cost_materials'] ?? 0);
    $cost_labor      = posf($_POST['cost_labor'] ?? 0);
    $cost_other      = posf($_POST['cost_other'] ?? 0);
    $invoice_no      = trim($_POST['invoice_no'] ?? '');
    $invoice_date    = $_POST['invoice_date'] ?: null;
    $paid_date       = $_POST['paid_date'] ?: null;

    if ($project_id<=0) $errors[]='Selecciona un proyecto.';
    if ($contract_amount<0) $errors[]='Monto de contrato inválido.';
    if ($cost_materials<0 || $cost_labor<0 || $cost_other<0) $errors[]='Costos inválidos.';

    if (!$errors){
      try{
        $conn->beginTransaction();

        // Campos "legacy" para tu esquema actual
        $legacy_service   = '';
        $legacy_price     = $contract_amount;
        $legacy_sale_date = $invoice_date ?: date('Y-m-d');

        $sql = "INSERT INTO sales(
                  project_id, contract_amount, cost_materials, cost_labor, cost_other,
                  status, invoice_no, invoice_date, paid_date, created_by,
                  service, price, sale_date, client_id
                )
                VALUES(
                  :p,:ca,:cm,:cl,:co,
                  :st,:ino,:idate,:pdate,:u,
                  :svc,:prc,:saled,NULL
                )";
        $st=$conn->prepare($sql);
        $st->execute([
          ':p'=>$project_id, ':ca'=>$contract_amount, ':cm'=>$cost_materials, ':cl'=>$cost_labor, ':co'=>$cost_other,
          ':st'=>$status, ':ino'=>$invoice_no ?: null, ':idate'=>$invoice_date ?: null, ':pdate'=>$paid_date ?: null,
          ':u'=>current_user_id(),
          ':svc'=>$legacy_service, ':prc'=>$legacy_price, ':saled'=>$legacy_sale_date
        ]);
        $sid = (int)$conn->lastInsertId();

        // Evidencia opcional
        if (!empty($_FILES['attach']['name']) && $_FILES['attach']['error']===UPLOAD_ERR_OK){
          $file=$_FILES['attach'];
          $allowed=['image/png','image/jpeg','application/pdf'];
          if (!in_array($file['type'],$allowed)) throw new Exception('Formato no permitido (png/jpg/pdf).');
          if ($file['size']>20*1024*1024) throw new Exception('Archivo > 20MB.');

          $sub='/uploads/sales/'.date('Y').'/'.date('m');
          $full=rtrim($_SERVER['DOCUMENT_ROOT'],'/').$sub;
          if (!is_dir($full)) mkdir($full,0775,true);
          $ext=pathinfo($file['name'],PATHINFO_EXTENSION);
          $name=bin2hex(random_bytes(8)).'.'.$ext;
          $dest=$full.'/'.$name;
          move_uploaded_file($file['tmp_name'],$dest);

          $conn->prepare("INSERT INTO attachments(entity,entity_id,file_path,mime_type,size_bytes,uploaded_by)
                          VALUES('sale',:id,:p,:m,:s,:u)")
               ->execute([':id'=>$sid,':p'=>$sub.'/'.$name,':m'=>$file['type'],':s'=>$file['size'],':u'=>current_user_id()]);
          log_audit($conn,'sales',$sid,'UPLOAD',['file'=>$sub.'/'.$name]);
        }

        log_audit($conn,'sales',$sid,'CREATE',[
          'project_id'=>$project_id,'status'=>$status,'contract_amount'=>$contract_amount,
          'cost_materials'=>$cost_materials,'cost_labor'=>$cost_labor,'cost_other'=>$cost_other,
          'invoice_no'=>$invoice_no,'invoice_date'=>$invoice_date,'paid_date'=>$paid_date
        ]);

        $conn->commit();
        $notice='Venta guardada correctamente.';
      }catch(PDOException $e){
        $conn->rollBack();
        if (!empty($e->errorInfo[1]) && $e->errorInfo[1]==1062){
          $errors[]='Ya existe una venta registrada para ese proyecto.';
        }else{
          $errors[]=$e->getMessage();
        }
      }catch(Exception $e){
        $conn->rollBack(); $errors[]=$e->getMessage();
      }
    }
  }

  // ---------- EDIT ----------
  elseif ($act==='edit'){
    $id              = (int)($_POST['id'] ?? 0);
    $project_id      = (int)($_POST['project_id'] ?? 0);
    $status          = trim($_POST['status'] ?? 'Pendiente');
    $contract_amount = posf($_POST['contract_amount'] ?? 0);
    $cost_materials  = posf($_POST['cost_materials'] ?? 0);
    $cost_labor      = posf($_POST['cost_labor'] ?? 0);
    $cost_other      = posf($_POST['cost_other'] ?? 0);
    $invoice_no      = trim($_POST['invoice_no'] ?? '');
    $invoice_date    = $_POST['invoice_date'] ?: null;
    $paid_date       = $_POST['paid_date'] ?: null;

    if ($id<=0) $errors[]='ID inválido.';
    if ($project_id<=0) $errors[]='Selecciona un proyecto.';
    if ($contract_amount<0) $errors[]='Monto de contrato inválido.';
    if ($cost_materials<0 || $cost_labor<0 || $cost_other<0) $errors[]='Costos inválidos.';

    if (!$errors){
      try{
        $conn->beginTransaction();

        $st0=$conn->prepare("SELECT * FROM sales WHERE id=:id FOR UPDATE");
        $st0->execute([':id'=>$id]);
        $old=$st0->fetch(PDO::FETCH_ASSOC);
        if (!$old) throw new Exception('Venta no encontrada.');

        $sql="UPDATE sales SET
                project_id=:p,
                contract_amount=:ca,
                cost_materials=:cm,
                cost_labor=:cl,
                cost_other=:co,
                status=:st,
                invoice_no=:ino,
                invoice_date=:idate,
                paid_date=:pdate,
                price=:prc
              WHERE id=:id";
        $st=$conn->prepare($sql);
        $st->execute([
          ':p'=>$project_id, ':ca'=>$contract_amount, ':cm'=>$cost_materials, ':cl'=>$cost_labor, ':co'=>$cost_other,
          ':st'=>$status, ':ino'=>$invoice_no ?: null, ':idate'=>$invoice_date ?: null, ':pdate'=>$paid_date ?: null,
          ':prc'=>$contract_amount, ':id'=>$id
        ]);

        // Si subes nuevo archivo, reemplaza el anterior
        if (!empty($_FILES['attach_edit']['name']) && $_FILES['attach_edit']['error']===UPLOAD_ERR_OK){
          // borrar anteriores
          $fs=$conn->prepare("SELECT file_path FROM attachments WHERE entity='sale' AND entity_id=:id");
          $fs->execute([':id'=>$id]);
          foreach($fs->fetchAll(PDO::FETCH_ASSOC) as $f){
            $path=rtrim($_SERVER['DOCUMENT_ROOT'],'/').$f['file_path']; if (is_file($path)) @unlink($path);
          }
          $conn->prepare("DELETE FROM attachments WHERE entity='sale' AND entity_id=:id")->execute([':id'=>$id]);

          $file=$_FILES['attach_edit'];
          $allowed=['image/png','image/jpeg','application/pdf'];
          if (!in_array($file['type'],$allowed)) throw new Exception('Formato no permitido (png/jpg/pdf).');
          if ($file['size']>20*1024*1024) throw new Exception('Archivo > 20MB.');

          $sub='/uploads/sales/'.date('Y').'/'.date('m');
          $full=rtrim($_SERVER['DOCUMENT_ROOT'],'/').$sub;
          if (!is_dir($full)) mkdir($full,0775,true);
          $ext=pathinfo($file['name'],PATHINFO_EXTENSION);
          $name=bin2hex(random_bytes(8)).'.'.$ext;
          $dest=$full.'/'.$name;
          move_uploaded_file($file['tmp_name'],$dest);

          $conn->prepare("INSERT INTO attachments(entity,entity_id,file_path,mime_type,size_bytes,uploaded_by)
                          VALUES('sale',:id,:p,:m,:s,:u)")
               ->execute([':id'=>$id,':p'=>$sub.'/'.$name,':m'=>$file['type'],':s'=>$file['size'],':u'=>current_user_id()]);
          log_audit($conn,'sales',$id,'UPLOAD_REPLACE',['file'=>$sub.'/'.$name]);
        }

        log_audit($conn,'sales',$id,'EDIT',[
          'from'=>$old,
          'to'=>[
            'project_id'=>$project_id,'status'=>$status,'contract_amount'=>$contract_amount,
            'cost_materials'=>$cost_materials,'cost_labor'=>$cost_labor,'cost_other'=>$cost_other,
            'invoice_no'=>$invoice_no,'invoice_date'=>$invoice_date,'paid_date'=>$paid_date
          ]
        ]);

        $conn->commit();
        $notice='Venta actualizada correctamente.';
      }catch(PDOException $e){
        $conn->rollBack();
        if (!empty($e->errorInfo[1]) && $e->errorInfo[1]==1062){
          $errors[]='Ya existe una venta registrada para ese proyecto.';
        }else{
          $errors[]=$e->getMessage();
        }
      }catch(Exception $e){
        $conn->rollBack(); $errors[]=$e->getMessage();
      }
    }
  }

  // ---------- DELETE ----------
  elseif ($act==='delete'){
    $idDel = (int)($_POST['id'] ?? 0);
    try{
      $conn->beginTransaction();
      $st=$conn->prepare("SELECT status FROM sales WHERE id=:id FOR UPDATE");
      $st->execute([':id'=>$idDel]);
      $row=$st->fetch(PDO::FETCH_ASSOC);
      if (!$row) throw new Exception('Venta no encontrada.');
      if ($row['status']!=='Anulado') throw new Exception('Para eliminar, primero cambia el estado a "Anulado".');

      $fs=$conn->prepare("SELECT file_path FROM attachments WHERE entity='sale' AND entity_id=:id");
      $fs->execute([':id'=>$idDel]);
      foreach($fs->fetchAll(PDO::FETCH_ASSOC) as $f){
        $path=rtrim($_SERVER['DOCUMENT_ROOT'],'/').$f['file_path']; if (is_file($path)) @unlink($path);
      }
      $conn->prepare("DELETE FROM attachments WHERE entity='sale' AND entity_id=:id")->execute([':id'=>$idDel]);
      $conn->prepare("DELETE FROM sales WHERE id=:id")->execute([':id'=>$idDel]);
      log_audit($conn,'sales',$idDel,'DELETE',null);
      $conn->commit();
      $notice='Venta eliminada.';
    }catch(Exception $e){
      $conn->rollBack(); $errors[]=$e->getMessage();
    }
  }
}

/* =========================
   BUSCADOR + LISTADO
========================= */
$q = trim($_GET['q'] ?? '');
$where = " WHERE 1=1 ";
$params=[];
if ($q!==''){
  $where.=" AND (
    p.name LIKE :q1 OR s.status LIKE :q2 OR s.invoice_no LIKE :q3
    OR DATE_FORMAT(s.invoice_date,'%Y-%m-%d') LIKE :q4
    OR DATE_FORMAT(s.paid_date,'%Y-%m-%d') LIKE :q5
  )";
  $like = '%'.$q.'%';
  $params = [':q1'=>$like,':q2'=>$like,':q3'=>$like,':q4'=>$like,':q5'=>$like];
}

$sql = "
  SELECT
    s.id, s.project_id, p.name AS project_name,
    s.contract_amount, s.cost_materials, s.cost_labor, s.cost_other,
    (s.cost_materials + s.cost_labor + s.cost_other) AS total_costs,
    (s.contract_amount - (s.cost_materials + s.cost_labor + s.cost_other)) AS profit,
    s.status, s.invoice_no, s.invoice_date, s.paid_date,
    (SELECT file_path FROM attachments a WHERE a.entity='sale' AND a.entity_id=s.id ORDER BY a.id DESC LIMIT 1) AS file_path
  FROM sales s
  LEFT JOIN projects p ON p.id=s.project_id
  $where
  ORDER BY s.id DESC
";
$st=$conn->prepare($sql);
$st->execute($params);
$rows=$st->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   UI
========================= */
ui_header('Ventas');
?>
<div class="card">
  <h3>Ventas (servicios por proyecto)</h3>

  <form method="get" style="display:flex; gap:10px; align-items:center; margin:10px 0">
    <input name="q" placeholder="Buscar por proyecto, estado, factura o fecha" value="<?= htmlspecialchars($q) ?>">
    <button class="btn btn-primary">Buscar</button>
    <?php if ($q!==''): ?><a class="btn" href="/modules/ventas.php">Limpiar</a><?php endif; ?>
  </form>

  <?php if ($notice): ?><div style="color:#86efac"><?= htmlspecialchars($notice) ?></div><?php endif; ?>
  <?php if ($errors): ?><div style="color:#fca5a5"><?php foreach($errors as $e){ echo '<div>'.htmlspecialchars($e).'</div>'; } ?></div><?php endif; ?>

  <button class="btn btn-primary" onclick="openModal('modal-create')">+ Nueva venta</button>
  <br><br>

  <table class="table">
    <thead>
      <tr>
        <th>ID</th>
        <th>Proyecto</th>
        <th>Contrato (S/)</th>
        <th>Costos (Mat/Lab/Otros)</th>
        <th>Utilidad</th>
        <th>Estado</th>
        <th>Factura</th>
        <th>F. factura</th>
        <th>F. cobro</th>
        <th>Acciones</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="10" style="text-align:center;color:#94a3b8">No hay ventas registradas.</td></tr>
      <?php endif; ?>
      <?php foreach($rows as $r): ?>
        <tr
          data-id="<?= (int)$r['id'] ?>"
          data-project-id="<?= (int)$r['project_id'] ?>"
          data-status="<?= htmlspecialchars($r['status']) ?>"
          data-contract="<?= (float)$r['contract_amount'] ?>"
          data-cost-mat="<?= (float)$r['cost_materials'] ?>"
          data-cost-lab="<?= (float)$r['cost_labor'] ?>"
          data-cost-oth="<?= (float)$r['cost_other'] ?>"
          data-invoice-no="<?= htmlspecialchars($r['invoice_no'] ?? '') ?>"
          data-invoice-date="<?= htmlspecialchars($r['invoice_date'] ?? '') ?>"
          data-paid-date="<?= htmlspecialchars($r['paid_date'] ?? '') ?>"
          data-file="<?= htmlspecialchars($r['file_path'] ?? '') ?>"
        >
          <td><?= (int)$r['id'] ?></td>
          <td><?= htmlspecialchars($r['project_name'] ?? '—') ?></td>
          <td>S/ <?= money($r['contract_amount']) ?></td>
          <td>S/ <?= money($r['total_costs']) ?></td>
          <td><strong>S/ <?= money($r['profit']) ?></strong></td>
          <td><?= htmlspecialchars($r['status']) ?></td>
          <td><?= htmlspecialchars($r['invoice_no'] ?? '—') ?></td>
          <td><?= htmlspecialchars($r['invoice_date'] ?? '—') ?></td>
          <td><?= htmlspecialchars($r['paid_date'] ?? '—') ?></td>
          <td>
            <button class="btn" onclick="openView(this)">VER IMAGEN</button>
            <button class="btn" onclick="openEdit(this)">EDITAR</button>
            <button class="btn" onclick="openDelete(this)" <?= ($r['status']!=='Anulado'?'disabled':'') ?>>ELIMINAR</button>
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
    <h4>Nueva venta</h4>
    <form method="post" enctype="multipart/form-data" oninput="calcProfit(this)">
      <input type="hidden" name="__action" value="create">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">
        <div>
          <label>Proyecto</label>
          <select name="project_id" required>
            <option value="">— Seleccionar —</option>
            <?php foreach($projects as $p): ?>
              <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label>Estado</label>
          <select name="status">
            <option>Pendiente</option>
            <option>Facturado</option>
            <option>Cobrado</option>
            <option>Anulado</option>
          </select>
        </div>
        <div>
          <label>Monto de contrato (S/)</label>
          <input name="contract_amount" type="number" step="0.01" min="0" value="0.00" required>
        </div>
        <div>
          <label>Costo materiales (S/)</label>
          <input name="cost_materials" type="number" step="0.01" min="0" value="0.00">
        </div>
        <div>
          <label>Costo mano de obra (S/)</label>
          <input name="cost_labor" type="number" step="0.01" min="0" value="0.00">
        </div>
        <div>
          <label>Otros costos (S/)</label>
          <input name="cost_other" type="number" step="0.01" min="0" value="0.00">
        </div>
        <div>
          <label>N° factura/recibo</label>
          <input name="invoice_no" placeholder="Opcional">
        </div>
        <div>
          <label>Fecha factura</label>
          <input name="invoice_date" type="date">
        </div>
        <div>
          <label>Fecha cobro</label>
          <input name="paid_date" type="date">
        </div>
        <div style="grid-column:1/-1">
          <label>Evidencia (png/jpg/pdf) opcional</label>
          <input type="file" name="attach" accept=".png,.jpg,.jpeg,.pdf">
        </div>
        <div style="grid-column:1/-1">
          <div id="profit_create" class="badge">Utilidad estimada: S/ 0.00</div>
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
    <h4>Editar venta</h4>
    <form method="post" enctype="multipart/form-data" oninput="calcProfit(this)">
      <input type="hidden" name="__action" value="edit">
      <input type="hidden" name="id">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">
        <div>
          <label>Proyecto</label>
          <select name="project_id" required>
            <option value="">— Seleccionar —</option>
            <?php foreach($projects as $p): ?>
              <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label>Estado</label>
          <select name="status">
            <option>Pendiente</option>
            <option>Facturado</option>
            <option>Cobrado</option>
            <option>Anulado</option>
          </select>
        </div>
        <div>
          <label>Monto de contrato (S/)</label>
          <input name="contract_amount" type="number" step="0.01" min="0" required>
        </div>
        <div>
          <label>Costo materiales (S/)</label>
          <input name="cost_materials" type="number" step="0.01" min="0">
        </div>
        <div>
          <label>Costo mano de obra (S/)</label>
          <input name="cost_labor" type="number" step="0.01" min="0">
        </div>
        <div>
          <label>Otros costos (S/)</label>
          <input name="cost_other" type="number" step="0.01" min="0">
        </div>
        <div>
          <label>N° factura/recibo</label>
          <input name="invoice_no">
        </div>
        <div>
          <label>Fecha factura</label>
          <input name="invoice_date" type="date">
        </div>
        <div>
          <label>Fecha cobro</label>
          <input name="paid_date" type="date">
        </div>
        <div style="grid-column:1/-1">
          <label>Reemplazar evidencia (png/jpg/pdf) opcional</label>
          <input type="file" name="attach_edit" accept=".png,.jpg,.jpeg,.pdf">
        </div>
        <div style="grid-column:1/-1">
          <div id="profit_edit" class="badge">Utilidad estimada: S/ 0.00</div>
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
    <h4>Eliminar venta</h4>
    <form method="post">
      <input type="hidden" name="__action" value="delete">
      <input type="hidden" name="id">
      <p>¿Seguro de borrar la venta? (Debe estar en estado <strong>Anulado</strong>)</p>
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

<script>
function openModal(id){ document.getElementById(id).classList.remove('hidden'); }
function closeModal(id){ document.getElementById(id).classList.add('hidden'); }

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

function openEdit(btn){
  const tr = btn.closest('tr');
  const m = document.getElementById('modal-edit');
  m.querySelector('input[name=id]').value = tr.dataset.id;
  m.querySelector('select[name=project_id]').value = tr.dataset.projectId || '';
  m.querySelector('select[name=status]').value = tr.dataset.status || 'Pendiente';
  m.querySelector('input[name=contract_amount]').value = tr.dataset.contract || 0;
  m.querySelector('input[name=cost_materials]').value = tr.dataset.costMat || 0;
  m.querySelector('input[name=cost_labor]').value = tr.dataset.costLab || 0;
  m.querySelector('input[name=cost_other]').value = tr.dataset.costOth || 0;
  m.querySelector('input[name=invoice_no]').value = tr.dataset.invoiceNo || '';
  m.querySelector('input[name=invoice_date]').value = tr.dataset.invoiceDate || '';
  m.querySelector('input[name=paid_date]').value = tr.dataset.paidDate || '';
  calcProfit(m); // pinta utilidad
  openModal('modal-edit');
}

// utilidad en vivo
function fmt(n){ return 'S/ ' + (Number(n||0).toFixed(2)); }
function calcProfit(scope){
  const get = (name)=> Number(scope.querySelector(`[name="${name}"]`)?.value || 0);
  const util = get('contract_amount') - (get('cost_materials') + get('cost_labor') + get('cost_other'));
  const span = scope.querySelector('#profit_create') || scope.querySelector('#profit_edit');
  if (span) span.textContent = 'Utilidad estimada: ' + fmt(util);
}
</script>
<?php ui_footer(); ?>
