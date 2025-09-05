<?php
require __DIR__.'/config.php';
$title='Clientes';
$error='';

if($_SERVER['REQUEST_METHOD']==='POST'){
  try{
    $id = (int)($_POST['id']??0);
    $nombre = trim($_POST['nombre']??'');
    $nit = trim($_POST['nit']??'');
    $telefono = trim($_POST['telefono']??'');
    $direccion = trim($_POST['direccion']??'');
    if($nombre==='') throw new RuntimeException('Nombre es obligatorio');
    if($id>0){
      db()->prepare("UPDATE clientes SET nombre=?, nit=?, telefono=?, direccion=? WHERE id=?")
         ->execute([$nombre,$nit,$telefono,$direccion,$id]);
      header('Location: clientes.php?ok=Cliente actualizado'); exit;
    }else{
      db()->prepare("INSERT INTO clientes (nombre,nit,telefono,direccion) VALUES (?,?,?,?)")
         ->execute([$nombre,$nit,$telefono,$direccion]);
      header('Location: clientes.php?ok=Cliente creado'); exit;
    }
  }catch(Throwable $e){ $error=$e->getMessage(); }
}

if(($_GET['act']??'')==='del' && isset($_GET['id'])){
  db()->prepare("DELETE FROM clientes WHERE id=?")->execute([(int)$_GET['id']]);
  header('Location: clientes.php?ok=Cliente eliminado'); exit;
}

$edit=null;
if(($_GET['act']??'')==='edit' && isset($_GET['id'])){
  $st=db()->prepare("SELECT * FROM clientes WHERE id=?"); $st->execute([(int)$_GET['id']]); $edit=$st->fetch();
}

$rows = db()->query("SELECT * FROM clientes ORDER BY nombre")->fetchAll();

$title='Clientes'; ob_start(); require __DIR__.'/layout.php';
?>
<h1 class="mb-3">Clientes</h1>

<form method="post" class="row g-3 mb-4">
  <input type="hidden" name="id" value="<?= htmlspecialchars($edit['id']??0) ?>">
  <div class="col-md-4"><label class="form-label">Nombre*</label>
    <input name="nombre" class="form-control" required value="<?= h($edit['nombre']??'') ?>"></div>
  <div class="col-md-2"><label class="form-label">NIT</label>
    <input name="nit" class="form-control" value="<?= h($edit['nit']??'') ?>"></div>
  <div class="col-md-3"><label class="form-label">Teléfono</label>
    <input name="telefono" class="form-control" value="<?= h($edit['telefono']??'') ?>"></div>
  <div class="col-md-3"><label class="form-label">Dirección</label>
    <input name="direccion" class="form-control" value="<?= h($edit['direccion']??'') ?>"></div>
  <div class="col-12">
    <button class="btn btn-primary"><?= $edit?'Actualizar':'Guardar' ?></button>
    <?php if($edit): ?><a class="btn btn-secondary" href="clientes.php">Cancelar</a><?php endif; ?>
  </div>
</form>

<div class="table-responsive">
<table class="table table-hover align-middle">
  <thead class="table-light"><tr><th>Nombre</th><th>NIT</th><th>Teléfono</th><th>Dirección</th><th></th></tr></thead>
  <tbody>
    <?php foreach($rows as $c): ?>
      <tr>
        <td><?= h($c['nombre']) ?></td>
        <td><?= h($c['nit']) ?></td>
        <td><?= h($c['telefono']) ?></td>
        <td><?= h($c['direccion']) ?></td>
        <td class="text-nowrap">
          <a class="btn btn-sm btn-outline-primary" href="clientes.php?act=edit&id=<?= $c['id'] ?>">Editar</a>
          <a class="btn btn-sm btn-outline-danger" href="clientes.php?act=del&id=<?= $c['id'] ?>" onclick="return confirm('¿Eliminar cliente?')">Eliminar</a>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>

