<?php
// modules/compras.php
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
function pos_int($x){ return (int)max(0,(int)$x); }
function money($n){ return number_format((float)$n,2,'.',','); }
function only_digits($s){ return preg_replace('/\D+/','',$s??''); }

// ===== Combos (catálogo) =====
$items = $conn->query("SELECT id, name, unit FROM items ORDER BY name")->fetchAll();
$suppliers = $conn->query("SELECT id, name, ruc FROM suppliers ORDER BY name")->fetchAll();

// ===== POST actions =====
$errors=[]; $notice=null;
if ($_SERVER['REQUEST_METHOD']==='POST'){
  $act = $_POST['__action'] ?? '';

  // ---------- CREATE / UPDATE ----------
  if ($act==='create' || $act==='update'){
    $idUpd        = (int)($_POST['id'] ?? 0);

    // Selección / alta de ítem y proveedor
    $item_id      = (int)($_POST['item_id'] ?? 0);
    $item_new     = trim($_POST['item_new'] ?? '');
    $unit_new     = trim($_POST['unit_new'] ?? 'und');   // <- readonly, siempre viaja

    $supplier_id  = (int)($_POST['supplier_id'] ?? 0);
    $supplier_new = trim($_POST['supplier_new'] ?? '');
    $ruc_new      = only_digits($_POST['ruc_new'] ?? '');

    // Renombrados (sólo en UPDATE si vienen con texto)
    $rename_item_name   = trim($_POST['rename_item_name']   ?? '');
    $rename_item_unit   = trim($_POST['rename_item_unit']   ?? '');
    $rename_sup_name    = trim($_POST['rename_supplier_name'] ?? '');
    $rename_sup_ruc     = only_digits($_POST['rename_supplier_ruc'] ?? '');

    // Datos de la compra
    $qty          = pos_int($_POST['quantity'] ?? 0);
    $unit_cost    = (float)($_POST['unit_cost'] ?? 0);
    $date         = $_POST['purchase_date'] ?? date('Y-m-d');
    $available    = (int)($_POST['available'] ?? 1);

    // Validaciones
    if ($item_id<=0 && $item_new==='')          $errors[]='Selecciona o escribe un ítem.';
    if ($supplier_id<=0 && $supplier_new==='')   $errors[]='Selecciona o escribe un proveedor.';
    if ($supplier_id<=0 && $supplier_new!=='' && strlen($ruc_new)!==11) $errors[]='RUC del proveedor debe tener 11 dígitos.';
    if ($rename_sup_ruc!=='' && strlen($rename_sup_ruc)!==11) $errors[]='RUC (renombrar) debe tener 11 dígitos.';
    if ($qty<=0)                                 $errors[]='Cantidad inválida.';
    if ($unit_cost<0)                            $errors[]='Costo unitario inválido.';

    if (!$errors){
      try{
        $conn->beginTransaction();

        // ===== crear ítem si es nuevo =====
        if ($item_id<=0 && $item_new!==''){
          $st=$conn->prepare("INSERT INTO items(name,unit) VALUES(:n,:u)");
          $st->execute([':n'=>$item_new,':u'=>$unit_new ?: 'und']);
          $item_id=(int)$conn->lastInsertId();
        }

        // ===== crear proveedor si es nuevo =====
        if ($supplier_id<=0 && $supplier_new!==''){
          $st=$conn->prepare("INSERT INTO suppliers(name,ruc) VALUES(:n,:r)");
          $st->execute([':n'=>$supplier_new,':r'=>$ruc_new]);
          $supplier_id=(int)$conn->lastInsertId();
        }

        // ===== asegurar inventario para ítem =====
        $conn->prepare("
          INSERT INTO inventory(item_id,quantity,last_updated,status)
          VALUES(:i,0,NOW(),'Disponible')
          ON DUPLICATE KEY UPDATE item_id=item_id
        ")->execute([':i'=>$item_id]);

        if ($act==='create'){
          // INSERT purchase
          $st=$conn->prepare("
            INSERT INTO purchases(item_id,supplier_id,quantity,unit_cost,purchase_date,available,created_by)
            VALUES(:i,:s,:q,:c,:d,:av,:u)
          ");
          $st->execute([
            ':i'=>$item_id, ':s'=>$supplier_id, ':q'=>$qty, ':c'=>$unit_cost,
            ':d'=>$date, ':av'=>$available, ':u'=>currentUser()['id']??null
          ]);
          $pid=(int)$conn->lastInsertId();

          // evidencia (opcional)
          if (!empty($_FILES['attach']['name']) && $_FILES['attach']['error']===UPLOAD_ERR_OK){
            $file=$_FILES['attach'];
            $allowed=['image/png','image/jpeg','application/pdf'];
            if (!in_array($file['type'],$allowed)) throw new Exception('Formato no permitido (png/jpg/pdf).');
            if ($file['size']>20*1024*1024) throw new Exception('Archivo > 20MB.');
            $sub='/uploads/purchases/'.date('Y').'/'.date('m'); $full=rtrim($_SERVER['DOCUMENT_ROOT'],'/').$sub;
            if (!is_dir($full)) mkdir($full,0775,true);
            $ext=pathinfo($file['name'],PATHINFO_EXTENSION);
            $name=bin2hex(random_bytes(8)).'.'.$ext;
            $dest=$full.'/'.$name;
            move_uploaded_file($file['tmp_name'],$dest);
            $conn->prepare("INSERT INTO attachments(entity,entity_id,file_path,mime_type,size_bytes,uploaded_by)
                            VALUES('purchase',:id,:p,:m,:s,:u)")
                 ->execute([':id'=>$pid,':p'=>$sub.'/'.$name,':m'=>$file['type'],':s'=>$file['size'],':u'=>currentUser()['id']??null]);
            log_audit($conn,'purchases',$pid,'UPLOAD',['file'=>$sub.'/'.$name]);
          }

          // INVENTARIO: ingreso
          $conn->prepare("UPDATE inventory SET quantity=quantity+:q, last_updated=NOW(), status='Disponible' WHERE item_id=:i")
               ->execute([':q'=>$qty, ':i'=>$item_id]);
          $conn->prepare("INSERT INTO inventory_movements(item_id,type,quantity,movement_date,project_id,created_by)
                          VALUES(:i,'Ingreso',:q,:d,NULL,:u)")
               ->execute([':i'=>$item_id,':q'=>$qty,':d'=>$date,':u'=>currentUser()['id']??null]);

          log_audit($conn,'purchases',$pid,'CREATE',[
            'item_id'=>$item_id,'supplier_id'=>$supplier_id,'quantity'=>$qty,'unit_cost'=>$unit_cost,'purchase_date'=>$date,'available'=>$available
          ]);
          $notice='Compra registrada y stock actualizado.';

        } else {
          // ===== UPDATE =====
          $st=$conn->prepare("SELECT item_id, quantity, purchase_date FROM purchases WHERE id=:id FOR UPDATE");
          $st->execute([':id'=>$idUpd]);
          $old=$st->fetch();
          if (!$old) throw new Exception('Compra no encontrada.');

          // Renombrar ítem (si mandaste algo)
          if ($rename_item_name !== '' || $rename_item_unit !== ''){
            $sql = "UPDATE items SET ";
            $set = []; $args = [':id'=>$item_id];
            if ($rename_item_name !== ''){ $set[]="name=:n"; $args[':n']=$rename_item_name; }
            if ($rename_item_unit !== ''){ $set[]="unit=:u"; $args[':u']=$rename_item_unit; }
            $sql .= implode(', ', $set) . " WHERE id=:id";
            try{
              $conn->prepare($sql)->execute($args);
            } catch(PDOException $ex){
              if (!empty($ex->errorInfo[1]) && $ex->errorInfo[1]==1062){
                throw new Exception('Ya existe un ítem con ese nombre.');
              }
              throw $ex;
            }
          }

          // Renombrar proveedor (si mandaste algo)
          if ($rename_sup_name !== '' || $rename_sup_ruc !== ''){
            if ($rename_sup_ruc !== '' && strlen($rename_sup_ruc)!==11){
              throw new Exception('RUC debe tener 11 dígitos.');
            }
            $sql = "UPDATE suppliers SET ";
            $set = []; $args = [':id'=>$supplier_id];
            if ($rename_sup_name !== ''){ $set[]="name=:n"; $args[':n']=$rename_sup_name; }
            if ($rename_sup_ruc  !== ''){ $set[]="ruc=:r";  $args[':r']=$rename_sup_ruc; }
            $sql .= implode(', ', $set) . " WHERE id=:id";
            try{
              $conn->prepare($sql)->execute($args);
            } catch(PDOException $ex){
              if (!empty($ex->errorInfo[1]) && $ex->errorInfo[1]==1062){
                throw new Exception('Ese RUC ya está registrado en otro proveedor.');
              }
              throw $ex;
            }
          }

          // Actualizar compra
          $conn->prepare("
            UPDATE purchases SET
              item_id=:i, supplier_id=:s, quantity=:q, unit_cost=:c, purchase_date=:d, available=:av
            WHERE id=:id
          ")->execute([
            ':i'=>$item_id, ':s'=>$supplier_id, ':q'=>$qty, ':c'=>$unit_cost,
            ':d'=>$date, ':av'=>$available, ':id'=>$idUpd
          ]);

          // Ajuste de inventario
          if ((int)$old['item_id'] === $item_id){
            $delta = $qty - (int)$old['quantity'];
            if ($delta !== 0){
              if ($delta>0){
                $conn->prepare("UPDATE inventory SET quantity=quantity+:q, last_updated=NOW() WHERE item_id=:i")
                     ->execute([':q'=>$delta, ':i'=>$item_id]);
                $conn->prepare("INSERT INTO inventory_movements(item_id,type,quantity,movement_date,project_id,created_by)
                                VALUES(:i,'Ingreso',:q,:d,NULL,:u)")
                     ->execute([':i'=>$item_id,':q'=>$delta,':d'=>$date,':u'=>currentUser()['id']??null]);
              } else {
                $delta = abs($delta);
                $conn->prepare("UPDATE inventory SET quantity=GREATEST(quantity-:q,0), last_updated=NOW() WHERE item_id=:i")
                     ->execute([':q'=>$delta, ':i'=>$item_id]);
                $conn->prepare("INSERT INTO inventory_movements(item_id,type,quantity,movement_date,project_id,created_by)
                                VALUES(:i,'Salida',:q,:d,NULL,:u)")
                     ->execute([':i'=>$item_id,':q'=>$delta,':d'=>$date,':u'=>currentUser()['id']??null]);
              }
            }
          } else {
            // Cambió de ítem
            $oldQty = (int)$old['quantity'];
            $conn->prepare("UPDATE inventory SET quantity=GREATEST(quantity-:q,0), last_updated=NOW() WHERE item_id=:i")
                 ->execute([':q'=>$oldQty, ':i'=>$old['item_id']]);
            $conn->prepare("INSERT INTO inventory_movements(item_id,type,quantity,movement_date,project_id,created_by)
                            VALUES(:i,'Salida',:q,:d,NULL,:u)")
                 ->execute([':i'=>$old['item_id'],':q'=>$oldQty,':d'=>$date,':u'=>currentUser()['id']??null]);

            $conn->prepare("INSERT INTO inventory(item_id,quantity,last_updated,status)
                            VALUES(:i,0,NOW(),'Disponible')
                            ON DUPLICATE KEY UPDATE item_id=item_id")->execute([':i'=>$item_id]);
            $conn->prepare("UPDATE inventory SET quantity=quantity+:q, last_updated=NOW(), status='Disponible' WHERE item_id=:i")
                 ->execute([':q'=>$qty, ':i'=>$item_id]);
            $conn->prepare("INSERT INTO inventory_movements(item_id,type,quantity,movement_date,project_id,created_by)
                            VALUES(:i,'Ingreso',:q,:d,NULL,:u)")
                 ->execute([':i'=>$item_id,':q'=>$qty,':d'=>$date,':u'=>currentUser()['id']??null]);
          }

          log_audit($conn,'purchases',$idUpd,'UPDATE',[
            'item_id'=>$item_id,'supplier_id'=>$supplier_id,'quantity'=>$qty,'unit_cost'=>$unit_cost,'purchase_date'=>$date,'available'=>$available
          ]);
          $notice='Compra actualizada y stock ajustado.';
        }

        $conn->commit();
      } catch(Exception $e){
        $conn->rollBack(); $errors[]=$e->getMessage();
      }
    }
  }
  // ---------- DELETE ----------
  elseif ($act==='delete'){
    $idDel=(int)($_POST['id']??0);
    try{
      $conn->beginTransaction();
      $st=$conn->prepare("SELECT item_id, quantity, purchase_date FROM purchases WHERE id=:id FOR UPDATE");
      $st->execute([':id'=>$idDel]);
      $row=$st->fetch();
      if (!$row) throw new Exception('Compra no encontrada.');

      $fs=$conn->prepare("SELECT file_path FROM attachments WHERE entity='purchase' AND entity_id=:id");
      $fs->execute([':id'=>$idDel]);
      foreach($fs->fetchAll() as $f){
        $path=rtrim($_SERVER['DOCUMENT_ROOT'],'/').$f['file_path']; if (is_file($path)) @unlink($path);
      }
      $conn->prepare("DELETE FROM attachments WHERE entity='purchase' AND entity_id=:id")->execute([':id'=>$idDel]);

      $conn->prepare("UPDATE inventory SET quantity=GREATEST(quantity-:q,0), last_updated=NOW() WHERE item_id=:i")
           ->execute([':q'=>$row['quantity'], ':i'=>$row['item_id']]);
      $conn->prepare("INSERT INTO inventory_movements(item_id,type,quantity,movement_date,project_id,created_by)
                      VALUES(:i,'Salida',:q,:d,NULL,:u)")
           ->execute([':i'=>$row['item_id'],':q'=>$row['quantity'],':d'=>$row['purchase_date'],':u'=>currentUser()['id']??null]);

      $conn->prepare("DELETE FROM purchases WHERE id=:id")->execute([':id'=>$idDel]);
      log_audit($conn,'purchases',$idDel,'DELETE',null);

      $conn->commit();
      $notice='Compra eliminada y stock revertido.';
    } catch(Exception $e){
      $conn->rollBack(); $errors[]=$e->getMessage();
    }
  }
}

// ===== BUSCADOR =====
$q = trim($_GET['q'] ?? '');
$where=" WHERE 1=1 ";
$params=[];
if ($q!==''){
  $where.=" AND (
    i.name LIKE :q1 OR s.name LIKE :q2 OR s.ruc LIKE :q3
    OR DATE_FORMAT(p.purchase_date,'%Y-%m-%d') LIKE :q4
    OR (CASE WHEN p.available=1 THEN 'Disponible' ELSE 'No disponible' END) LIKE :q5
  )";
  $like='%'.$q.'%';
  $params=[':q1'=>$like,':q2'=>$like,':q3'=>$like,':q4'=>$like,':q5'=>$like];
}

// ===== LISTADO =====
$sql="
  SELECT
    p.id, p.item_id, p.supplier_id, p.quantity, p.unit_cost, p.purchase_date, p.available,
    i.name AS item_name, i.unit,
    s.name AS supplier_name, s.ruc AS supplier_ruc,
    (SELECT file_path FROM attachments t WHERE t.entity='purchase' AND t.entity_id=p.id ORDER BY t.id DESC LIMIT 1) AS file_path
  FROM purchases p
  JOIN items i ON i.id=p.item_id
  LEFT JOIN suppliers s ON s.id=p.supplier_id
  $where
  ORDER BY p.id DESC
";
$st=$conn->prepare($sql);
$st->execute($params);
$rows=$st->fetchAll();

ui_header('Compras');
?>
<div class="card">
  <h3>Compras</h3>

  <form method="get" style="display:flex; gap:10px; align-items:center; margin:10px 0">
    <input name="q" placeholder="Buscar por ítem, unidad, proveedor, RUC, fecha o disponible" value="<?= htmlspecialchars($q) ?>">
    <button class="btn btn-primary">Buscar</button>
    <?php if ($q!==''): ?><a class="btn" href="/modules/compras.php">Limpiar</a><?php endif; ?>
  </form>

  <?php if ($notice): ?><div style="color:#86efac"><?= htmlspecialchars($notice) ?></div><?php endif; ?>
  <?php if ($errors): ?><div style="color:#fca5a5"><?php foreach($errors as $e){ echo '<div>'.htmlspecialchars($e).'</div>'; } ?></div><?php endif; ?>

  <button class="btn btn-primary" onclick="openCreatePurchase()">+ Nueva compra</button>
  <br><br>

  <table class="table">
    <thead>
      <tr>
        <th>ID</th>
        <th>Ítem</th>
        <th>Proveedor</th>
        <th>RUC</th>
        <th>Cantidad</th>
        <th>Costo unit.</th>
        <th>Total</th>
        <th>Fecha</th>
        <th>Disponible</th>
        <th>Acciones</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach($rows as $r):
        $total = (float)$r['unit_cost'] * (int)$r['quantity'];
      ?>
        <tr
          data-id="<?= $r['id'] ?>"
          data-item="<?= (int)$r['item_id'] ?>"
          data-supplier="<?= (int)$r['supplier_id'] ?>"
          data-sruc="<?= htmlspecialchars($r['supplier_ruc'] ?? '') ?>"
          data-qty="<?= (int)$r['quantity'] ?>"
          data-cost="<?= htmlspecialchars($r['unit_cost']) ?>"
          data-date="<?= htmlspecialchars($r['purchase_date']) ?>"
          data-av="<?= (int)$r['available'] ?>"
          data-file="<?= htmlspecialchars($r['file_path'] ?? '') ?>"
        >
          <td><?= $r['id'] ?></td>
          <td><?= htmlspecialchars($r['item_name']) ?></td>
          <td><?= htmlspecialchars($r['supplier_name'] ?? '—') ?></td>
          <td><?= htmlspecialchars($r['supplier_ruc'] ?? '—') ?></td>
          <td><?= (int)$r['quantity'] . ' ' . htmlspecialchars($r['unit']) . '.' ?></td>
          <td>S/ <?= money($r['unit_cost']) ?></td>
          <td><strong>S/ <?= money($total) ?></strong></td>
          <td><?= htmlspecialchars($r['purchase_date']) ?></td>
          <td><?= $r['available'] ? 'Disponible' : 'No disponible' ?></td>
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
    <h4>Nueva compra</h4>
    <form method="post" enctype="multipart/form-data" onsubmit="return validateForm(this)">
      <input type="hidden" name="__action" value="create">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:18px">
        <!-- Ítem -->
        <div>
          <label>Ítem</label>
          <select name="item_id" id="item_id_create">
            <option value="">— Seleccionar —</option>
            <?php foreach($items as $i): ?>
              <option value="<?= $i['id'] ?>" data-unit="<?= htmlspecialchars($i['unit']) ?>">
                <?= htmlspecialchars($i['name'].' ('.$i['unit'].')') ?>
              </option>
            <?php endforeach; ?>
          </select>

          <small style="color:#94a3b8;display:block;margin:10px 0 6px">¿Nuevo ítem? escribe abajo</small>
          <input name="item_new" id="item_new" placeholder="Nombre del ítem (si es nuevo)">

          <div style="display:flex;align-items:center;gap:10px;margin-top:8px">
            <input id="unit_new" name="unit_new" value="und" style="width:120px" readonly>
            <button type="button" class="btn" style="padding:8px 12px" onclick="toggleUnit(this)">Editar unidad</button>
          </div>
        </div>

        <!-- Proveedor -->
        <div>
          <label>Proveedor</label>
          <select name="supplier_id" id="supplier_id">
            <option value="">— Seleccionar —</option>
            <?php foreach($suppliers as $s): ?>
              <option value="<?= $s['id'] ?>" data-ruc="<?= htmlspecialchars($s['ruc'] ?? '') ?>">
                <?= htmlspecialchars($s['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>

          <small style="color:#94a3b8;display:block;margin:10px 0 6px">¿Nuevo proveedor? escribe abajo</small>
          <input name="supplier_new" placeholder="Nombre del proveedor (si es nuevo)" style="margin-bottom:8px">
          <input name="ruc_new" id="ruc_new" placeholder="RUC (11 dígitos)" inputmode="numeric" pattern="[0-9]{11}" style="margin-bottom:10px">

          <small style="color:#94a3b8;display:block;margin-bottom:6px">Si seleccionas un proveedor, su RUC aparece abajo.</small>
          <input id="supplier_ruc_view" placeholder="RUC seleccionado" disabled>
        </div>

        <div>
          <label>Cantidad <small id="qty_unit_create" style="opacity:.7">(und)</small></label>
          <input name="quantity" type="number" min="1" value="1" required>
        </div>

        <div>
          <label>Costo unitario (S/.)</label>
          <input name="unit_cost" type="number" step="0.01" min="0" value="0.00" required>
        </div>

        <div>
          <label>Fecha de compra</label>
          <input name="purchase_date" type="date" value="<?= date('Y-m-d') ?>">
        </div>

        <div style="display:flex;align-items:center;gap:10px;margin-top:30px">
          <input type="hidden" name="available" id="available_create" value="1">
          <button type="button" class="btn btn-primary" id="btn_available_create" onclick="toggleAvailable('create')">Disponible</button>
        </div>

        <div style="grid-column:1/-1">
          <label>Adjunto (png/jpg/pdf) opcional</label>
          <input type="file" name="attach" accept=".png,.jpg,.jpeg,.pdf">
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
    <h4>Editar compra</h4>
    <form method="post" onsubmit="return validateForm(this)">
      <input type="hidden" name="__action" value="update">
      <input type="hidden" name="id">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">
        <div>
          <label>Ítem</label>
          <select name="item_id" id="item_id_edit" required>
            <option value="">— Seleccionar —</option>
            <?php foreach($items as $i): ?>
              <option value="<?= $i['id'] ?>" data-unit="<?= htmlspecialchars($i['unit']) ?>">
                <?= htmlspecialchars($i['name'].' ('.$i['unit'].')') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div>
          <label>Proveedor</label>
          <select name="supplier_id" id="supplier_id_edit" required>
            <option value="">— Seleccionar —</option>
            <?php foreach($suppliers as $s): ?>
              <option value="<?= $s['id'] ?>" data-ruc="<?= htmlspecialchars($s['ruc'] ?? '') ?>">
                <?= htmlspecialchars($s['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <input id="supplier_ruc_view_edit" placeholder="RUC del proveedor" disabled style="margin-top:8px">
        </div>

        <div>
          <label>Cantidad <small id="qty_unit_edit" style="opacity:.7"></small></label>
          <input name="quantity" type="number" min="1" required>
        </div>

        <div>
          <label>Costo unitario (S/.)</label>
          <input name="unit_cost" type="number" step="0.01" min="0" required>
        </div>

        <div>
          <label>Fecha de compra</label>
          <input name="purchase_date" type="date" required>
        </div>

        <div style="display:flex;align-items:center;gap:10px;margin-top:28px">
          <input type="hidden" name="available" id="available_edit" value="0">
          <button type="button" class="btn" id="btn_available_edit" onclick="toggleAvailable('edit')">No disponible</button>
        </div>

        <!-- Renombrado de catálogo -->
        <div style="grid-column:1/-1">
          <button type="button" class="btn" id="btn_toggle_rename" onclick="toggleRename()">Mostrar renombrado</button>
        </div>

        <div id="rename_block" style="grid-column:1/-1; display:none; gap:16px">
          <div>
            <label>Nuevo nombre del ítem</label>
            <input name="rename_item_name" placeholder="p. ej. Cable eléctrico 1.5mm²">
          </div>
          <div>
            <label>Nueva unidad</label>
            <input name="rename_item_unit" placeholder="p. ej. metros">
          </div>
          <div>
            <label>Nuevo nombre del proveedor</label>
            <input name="rename_supplier_name" placeholder="p. ej. Distribuidora Eléctrica S.A.C.">
          </div>
          <div>
            <label>Nuevo RUC</label>
            <input name="rename_supplier_ruc" placeholder="11 dígitos" inputmode="numeric" pattern="[0-9]{11}">
          </div>
          <small style="opacity:.7">Nota: si dejas estos campos vacíos, no se cambiará el catálogo.</small>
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
    <h4>Eliminar compra</h4>
    <form method="post">
      <input type="hidden" name="__action" value="delete">
      <input type="hidden" name="id">
      <p>¿Seguro de borrar la compra (incluyendo evidencia) y revertir el stock?</p>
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

// ===== Toggle de la unidad (readonly para que SI se envíe) =====
function toggleUnit(btn){
  const unit = document.getElementById('unit_new');
  unit.readOnly = !unit.readOnly;
  btn.textContent = unit.readOnly ? 'Editar unidad' : 'Bloquear unidad';
  if (!unit.readOnly) unit.focus();
}

// ===== Toggle Disponible (crear/editar) =====
function setAvailableUI(scope, on){
  const hidden = document.getElementById(scope === 'create' ? 'available_create' : 'available_edit');
  const btn    = document.getElementById(scope === 'create' ? 'btn_available_create' : 'btn_available_edit');
  hidden.value = on ? '1' : '0';
  btn.textContent = on ? 'Disponible' : 'No disponible';
  btn.classList.toggle('btn-primary', on);
}
function toggleAvailable(scope){
  const hidden = document.getElementById(scope === 'create' ? 'available_create' : 'available_edit');
  setAvailableUI(scope, hidden.value !== '1');
}

// ===== Mostrar/ocultar renombrado =====
function toggleRename(){
  const blk = document.getElementById('rename_block');
  const btn = document.getElementById('btn_toggle_rename');
  const show = blk.style.display==='none';
  blk.style.display = show ? 'grid' : 'none';
  btn.textContent = show ? 'Ocultar renombrado' : 'Mostrar renombrado';
}

// ===== Set select por valor =====
function setSelectByValue(sel, val){
  const sval = String(val ?? '');
  let found = false;
  for (let i=0; i<sel.options.length; i++){
    if (String(sel.options[i].value) === sval){
      sel.selectedIndex = i;
      found = true;
      break;
    }
  }
  if (!found) sel.selectedIndex = 0;
}

// ===== Hook RUC (crear/editar) y unidad en cantidad =====
(function hooks(){
  // Crear: proveedor -> RUC
  const selC = document.getElementById('supplier_id');
  const viewC = document.getElementById('supplier_ruc_view');
  if (selC && viewC){
    selC.addEventListener('change', ()=>{
      viewC.value = selC.options[selC.selectedIndex]?.dataset?.ruc || '';
    });
  }
  // Editar: proveedor -> RUC
  const selE = document.getElementById('supplier_id_edit');
  const viewE = document.getElementById('supplier_ruc_view_edit');
  if (selE && viewE){
    selE.addEventListener('change', ()=>{
      viewE.value = selE.options[selE.selectedIndex]?.dataset?.ruc || '';
    });
  }
  // Crear: ítem -> unidad en unit_new + etiqueta cantidad
  const itemCreate = document.getElementById('item_id_create');
  const unitNew    = document.getElementById('unit_new');
  const qtyUnitC   = document.getElementById('qty_unit_create');
  if (itemCreate && unitNew && qtyUnitC){
    itemCreate.addEventListener('change', ()=>{
      const unit = itemCreate.options[itemCreate.selectedIndex]?.dataset?.unit || unitNew.value || 'und';
      unitNew.value = unit;
      qtyUnitC.textContent = '('+unit+')';
    });
  }
  // Editar: ítem -> unidad en etiqueta cantidad
  const itemEdit = document.getElementById('item_id_edit');
  const qtyUnitE = document.getElementById('qty_unit_edit');
  if (itemEdit && qtyUnitE){
    itemEdit.addEventListener('change', ()=>{
      const unit = itemEdit.options[itemEdit.selectedIndex]?.dataset?.unit || '';
      qtyUnitE.textContent = unit ? '('+unit+')' : '';
    });
  }
})();

// ===== Abrir CREAR con estado por defecto =====
function openCreatePurchase(){
  setAvailableUI('create', true);
  // Reset etiqueta cantidad
  const u = document.getElementById('qty_unit_create'); if (u) u.textContent='(und)';
  openModal('modal-create');
}

// ===== Abrir EDITAR =====
function openEdit(btn){
  const tr = btn.closest('tr'), m = document.getElementById('modal-edit');
  m.querySelector('input[name=id]').value = tr.dataset.id;
  m.querySelector('input[name=quantity]').value   = tr.dataset.qty;
  m.querySelector('input[name=unit_cost]').value  = tr.dataset.cost;
  m.querySelector('input[name=purchase_date]').value = tr.dataset.date;

  // Selects
  const selItem = m.querySelector('#item_id_edit');
  const selSup  = m.querySelector('#supplier_id_edit');
  setSelectByValue(selItem, tr.dataset.item);
  setSelectByValue(selSup,  tr.dataset.supplier || '');
  // Dispara change para actualizar unidad y RUC visibles
  selItem.dispatchEvent(new Event('change', {bubbles:true}));
  selSup.dispatchEvent(new Event('change', {bubbles:true}));

  // Disponible
  setAvailableUI('edit', (tr.dataset.av === '1'));

  // Oculta bloque de renombrado por defecto
  const blk = document.getElementById('rename_block');
  const btnT = document.getElementById('btn_toggle_rename');
  if (blk && btnT){ blk.style.display='none'; btnT.textContent='Mostrar renombrado'; }

  openModal('modal-edit');
}

// ===== Eliminar / Ver =====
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

// ===== Validaciones =====
function validateForm(f){
  if (f.__action.value === 'create'){
    if (!f.item_id.value && !f.item_new.value.trim()){ alert('Selecciona o escribe un ítem.'); return false; }
    if (!f.supplier_id.value && !f.supplier_new.value.trim()){ alert('Selecciona o escribe un proveedor.'); return false; }
    if (!f.supplier_id.value && f.supplier_new.value.trim()){
      const ruc = (f.ruc_new.value || '').replace(/\D/g,'');
      if (ruc.length !== 11){ alert('RUC debe tener 11 dígitos.'); f.ruc_new.focus(); return false; }
    }
  }
  if (!f.quantity.value || parseInt(f.quantity.value)<=0){ alert('Cantidad inválida'); return false; }
  if (!f.unit_cost.value || parseFloat(f.unit_cost.value)<0){ alert('Costo inválido'); return false; }
  return true;
}
</script>
<?php ui_footer(); ?>
