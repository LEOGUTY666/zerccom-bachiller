<?php
// modules/persons.php
require_once __DIR__.'/../includes/guard.php';      // sesión + guard()
require_once __DIR__.'/../config/database.php';     // $conn (PDO)
require_once __DIR__.'/../includes/ui.php';         // ui_header/ui_footer

guard();                 // protege la ruta
ui_header('Personas');   // header + sidebar

// --- consulta
try {
  $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
  $sql = "SELECT
            p.id,
            p.first_name, p.last_name_p, p.last_name_m,
            p.doc_type, p.doc_number,
            p.personal_email, p.phone,
            u.id AS user_id, u.username, u.email_system
          FROM persons p
          LEFT JOIN users u ON u.person_id = p.id
          ORDER BY p.id DESC";
  $rows = $conn->query($sql)->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
  $rows = [];
}
?>

<div class="container">
  <h2>Personas</h2>

  <button id="btnNewPerson" class="btn btn-primary">+ Nueva persona</button>

  <div class="card mt-3">
    <div class="card-body">
      <table class="table table-dark table-striped">
        <thead>
          <tr>
            <th>ID</th>
            <th>Nombre</th>
            <th>Documento</th>
            <th>Correo personal</th>
            <th>Teléfono</th>
            <th>Usuario</th>
            <th>Acciones</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><?= (int)$r['id'] ?></td>
            <td><?= htmlspecialchars(trim("{$r['first_name']} {$r['last_name_p']} {$r['last_name_m']}")) ?></td>
            <td><?= htmlspecialchars($r['doc_type'].' - '.$r['doc_number']) ?></td>
            <td><?= htmlspecialchars($r['personal_email'] ?: '') ?></td>
            <td><?= htmlspecialchars($r['phone'] ?: '') ?></td>
            <td>
              <?php if ($r['user_id']): ?>
                <div>Sí</div>
                <div style="font-size:12px;opacity:.8">
                  <?= htmlspecialchars($r['username'] ?: '') ?><br>
                  <?= htmlspecialchars($r['email_system'] ?: '') ?>
                </div>
              <?php else: ?>
                No
              <?php endif; ?>
            </td>
            <td>
              <?php if (!$r['user_id']): ?>
                <a class="btn btn-sm" href="/actions/create_user_from_person.php?id=<?= (int)$r['id'] ?>">Crear usuario</a>
              <?php else: ?>
                <span style="opacity:.7">Usuario existente</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- ===== Modal con <dialog> ===== -->
<dialog id="dlgPerson">
  <form id="personForm" method="dialog" style="min-width: 680px; max-width: 90vw">
    <h3 style="margin-top:0">Nueva persona</h3>

    <div class="grid-2">
      <label>Nombre
        <input name="first_name" required>
      </label>
      <label>Apellido paterno
        <input name="last_name_p" required>
      </label>
      <label>Apellido materno
        <input name="last_name_m">
      </label>

      <label>Tipo doc.
        <select name="doc_type" required>
          <option value="DNI">DNI</option>
          <option value="CE">CE</option>
          <option value="PAS">PAS</option>
        </select>
      </label>
      <label>N° documento
        <input name="doc_number" required>
      </label>

      <label>Correo personal
        <input type="email" name="personal_email" placeholder="opcional">
      </label>
      <label>Teléfono
        <input name="phone" placeholder="opcional">
      </label>
    </div>

    <div id="personError" style="color:#ff8b8b;display:none;margin-top:.5rem"></div>

    <div style="display:flex; gap:.5rem; justify-content:flex-end; margin-top:1rem">
      <button type="button" id="btnCancel" class="btn">Cancelar</button>
      <button type="submit" id="btnSave" class="btn btn-primary">Guardar</button>
    </div>
  </form>
</dialog>

<style>
  /* Estilos cortos para el <dialog> y form */
  dialog::backdrop { background: rgba(0,0,0,.5); }
  dialog { border:none; border-radius: 14px; padding: 18px 20px; }
  .grid-2 { display:grid; grid-template-columns: 1fr 1fr; gap: .75rem; }
  .grid-2 label { display:flex; flex-direction:column; font-size:14px; gap:.35rem; }
  .grid-2 input, .grid-2 select { padding:.55rem .6rem; border-radius:10px; border:1px solid #2a2f3a; background:#0d1522; color:#e9eef7; }
  .btn { padding:.55rem .9rem; border-radius:10px; background:#223; color:#cfe; border:1px solid #334; cursor:pointer; }
  .btn-primary { background:#2053ff; border-color:#1c49de; color:white; }
  .btn[disabled] { opacity:.6; cursor:not-allowed; }
</style>

<script>
  const dlg = document.getElementById('dlgPerson');
  const btnNew = document.getElementById('btnNewPerson');
  const btnCancel = document.getElementById('btnCancel');
  const form = document.getElementById('personForm');
  const errBox = document.getElementById('personError');
  const btnSave = document.getElementById('btnSave');

  btnNew.addEventListener('click', () => dlg.showModal());
  btnCancel.addEventListener('click', () => dlg.close());

  form.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    errBox.style.display = 'none';
    btnSave.disabled = true;

    try {
      const fd = new FormData(form);
      const r  = await fetch('/actions/person_create.php', { method:'POST', body: fd, headers: { 'X-Requested-With': 'fetch' }});
      const j  = await r.json().catch(()=> ({}));

      if (!r.ok || !j.ok) {
        throw new Error((j && j.error) || 'No se pudo guardar.');
      }
      dlg.close();
      location.reload(); // recarga la tabla
    } catch (e) {
      errBox.textContent = e.message || 'Error inesperado.';
      errBox.style.display = 'block';
    } finally {
      btnSave.disabled = false;
    }
  });
</script>

<?php ui_footer(); ?>
