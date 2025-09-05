<?php
require __DIR__.'/config.php';
$title='Categorías';
$error='';

if ($_SERVER['REQUEST_METHOD']==='POST') {
  try{
    $id = (int)($_POST['id'] ?? 0);
    $nombre = trim($_POST['nombre'] ?? '');
    $activa = isset($_POST['activa']) ? 1 : 0;
    if ($nombre==='') throw new RuntimeException('El nombre es obligatorio');

    if ($id>0){
      db()->prepare("UPDATE categorias SET nombre=?, activa=? WHERE id=?")
         ->execute([$nombre,$activa,$id]);
      header('Location: categorias.php?ok=Categoría actualizada'); exit;
    } else {
      db()->prepare("INSERT INTO categorias (nombre,activa) VALUES (?,?)")
         ->execute([$nombre,$activa]);
      header('Location: categorias.php?ok=Categoría creada'); exit;
    }
  }catch(Throwable $e){ $error=$e->getMessage(); }
}

if (($_GET['act'] ?? '')==='del' && isset($_GET['id'])) {
  // ON DELETE SET NULL en productos
  db()->prepare("DELETE FROM categorias WHERE id=?")->execute([(int)$_GET['id']]);
  header('Location: categorias.php?ok=Categoría eliminada'); exit;
}

$edit=null;
if (($_GET['act'] ?? '')==='edit' && isset($_GET['id'])) {
  $st=db()->prepare("SELECT * FROM categorias WHERE id=?");
  $st->execute([(int)$_GET['id']]);
  $edit=$st->fetch();
}

$rows = db()->query("SELECT * FROM categorias ORDER BY activa DESC, nombre ASC")->fetchAll();

ob_start(); require __DIR__.'/layout.php';
?>
<h1 class="mb-3">Categorías</h1>

<form method="post" class="row g-3 mb-4">
  <input type="hidden" name="id" value="<?= h($edit['id'] ?? 0) ?>">
  <div class="col-md-6">
    <label class="form-label">Nombre *</label>
    <input name="nombre" class="form-control" required value="<?= h($edit['nombre'] ?? '') ?>">
  </div>
  <div class="col-md-2 d-flex align-items-end">
    <div class="form-check">
      <input class="form-check-input" type="checkbox" name="activa" id="activa"
        <?= isset($edit['activa']) ? ($edit['activa'] ? 'checked' : '') : 'checked' ?>>
      <label class="form-check-label" for="activa">Activa</label>
    </div>
  </div>
  <div class="col-12">
    <button class="btn btn-primary"><?= $edit ? 'Actualizar' : 'Guardar' ?></button>
    <?php if ($edit): ?><a class="btn btn-secondary" href="categorias.php">Cancelar</a><?php endif; ?>
  </div>
</form>

<div class="table-responsive">
  <table class="table table-hover align-middle">
    <thead class="table-light">
      <tr><th>Nombre</th><th>Activa</th><th></th></tr>
    </thead>
    <tbody>
    <?php foreach($rows as $c): ?>
      <tr>
        <td><?= h($c['nombre']) ?></td>
        <td><?= $c['activa'] ? 'Sí' : 'No' ?></td>
        <td class="text-nowrap">
          <a class="btn btn-sm btn-outline-primary" href="categorias.php?act=edit&id=<?= $c['id'] ?>">Editar</a>
          <a class="btn btn-sm btn-outline-danger" href="categorias.php?act=del&id=<?= $c['id'] ?>"
             onclick="return confirm('¿Eliminar categoría? Los productos quedarán sin categoría.');">Eliminar</a>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

</div>
</body>
</html>
