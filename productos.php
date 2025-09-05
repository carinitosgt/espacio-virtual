<?php
require __DIR__.'/config.php';
$title='Productos';
$error='';

ob_start(); require __DIR__.'/layout.php';

$act = $_GET['act'] ?? '';

/* Cargar categorías activas para el select */
$cats = db()->query("SELECT id, nombre FROM categorias WHERE activa=1 ORDER BY nombre")->fetchAll();

if ($_SERVER['REQUEST_METHOD']==='POST') {
  $id = (int)($_POST['id'] ?? 0);
  $codigo = trim($_POST['codigo'] ?? '');
  $nombre = trim($_POST['nombre'] ?? '');
  $categoria_id = isset($_POST['categoria_id']) && $_POST['categoria_id']!=='' ? (int)$_POST['categoria_id'] : null;
  $precio = (float)($_POST['precio'] ?? 0);
  $stock = (int)($_POST['stock'] ?? 0);

  try{
    // Obtener nombre de la categoría seleccionada (para mantener columna texto 'categoria' en sincronía)
    $categoria_txt = null;
    if ($categoria_id) {
      $st = db()->prepare("SELECT nombre FROM categorias WHERE id=?");
      $st->execute([$categoria_id]);
      $categoria_txt = $st->fetchColumn() ?: null;
    }

    $img = save_upload('imagen'); // puede ser null

    if ($id>0){
      if($img){
        db()->prepare("UPDATE productos SET codigo=?, nombre=?, categoria_id=?, categoria=?, precio=?, stock=?, imagen=? WHERE id=?")
           ->execute([$codigo,$nombre,$categoria_id,$categoria_txt,$precio,$stock,$img,$id]);
      }else{
        db()->prepare("UPDATE productos SET codigo=?, nombre=?, categoria_id=?, categoria=?, precio=?, stock=? WHERE id=?")
           ->execute([$codigo,$nombre,$categoria_id,$categoria_txt,$precio,$stock,$id]);
      }
      header("Location: productos.php?ok=Producto actualizado"); exit;
    }else{
      db()->prepare("INSERT INTO productos (codigo,nombre,categoria_id,categoria,precio,stock,imagen) VALUES (?,?,?,?,?,?,?)")
         ->execute([$codigo,$nombre,$categoria_id,$categoria_txt,$precio,$stock,$img]);
      header("Location: productos.php?ok=Producto creado"); exit;
    }
  }catch(Throwable $e){ $error=$e->getMessage(); }
}

if ($act==='del' && isset($_GET['id'])){
  db()->prepare("DELETE FROM productos WHERE id=?")->execute([(int)$_GET['id']]);
  header("Location: productos.php?ok=Producto eliminado"); exit;
}

$edit=null;
if ($act==='edit' && isset($_GET['id'])){
  $st=db()->prepare("SELECT * FROM productos WHERE id=?"); $st->execute([(int)$_GET['id']]); $edit=$st->fetch();
}

/* Búsqueda */
$q=trim($_GET['q'] ?? '');
$where=''; $params=[];
if ($q!=='') {
  $where = "WHERE p.codigo LIKE ? OR p.nombre LIKE ? OR IFNULL(c.nombre, p.categoria) LIKE ?";
  $needle = "%$q%"; $params = [$needle,$needle,$needle];
}

$sql = "SELECT p.*, c.nombre AS categoria_nombre
        FROM productos p
        LEFT JOIN categorias c ON c.id = p.categoria_id
        $where
        ORDER BY p.id DESC";
$rows = db()->prepare($sql); $rows->execute($params);
?>
<h1 class="mb-3">Productos</h1>

<form method="post" enctype="multipart/form-data" class="row g-3 mb-4">
  <input type="hidden" name="id" value="<?= h($edit['id'] ?? 0) ?>">

  <div class="col-md-3">
    <label class="form-label">Código *</label>
    <input name="codigo" class="form-control" required value="<?= h($edit['codigo'] ?? '') ?>">
  </div>

  <div class="col-md-5">
    <label class="form-label">Nombre *</label>
    <input name="nombre" class="form-control" required value="<?= h($edit['nombre'] ?? '') ?>">
  </div>

  <div class="col-md-4">
    <label class="form-label">Categoría</label>
    <div class="input-group">
      <select name="categoria_id" class="form-select">
        <option value="">— Sin categoría —</option>
        <?php foreach($cats as $c): ?>
          <option value="<?= $c['id'] ?>"
            <?= (isset($edit['categoria_id']) && (int)$edit['categoria_id']===(int)$c['id']) ? 'selected' : '' ?>>
            <?= h($c['nombre']) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <a class="btn btn-outline-secondary" href="categorias.php" target="_blank">+</a>
    </div>
  </div>

  <div class="col-md-3">
    <label class="form-label">Precio</label>
    <input type="number" step="0.01" min="0" name="precio" class="form-control"
           value="<?= h($edit['precio'] ?? '0.00') ?>">
  </div>

  <div class="col-md-3">
    <label class="form-label">Stock inicial</label>
    <input type="number" min="0" name="stock" class="form-control"
           value="<?= h($edit['stock'] ?? '0') ?>">
  </div>

  <div class="col-md-6">
    <label class="form-label">Imagen</label>
    <input type="file" name="imagen" accept="image/*" class="form-control">
    <?php if(!empty($edit['imagen'])): ?>
      <img class="img-thumb mt-2" src="uploads/<?= h($edit['imagen']) ?>">
    <?php endif; ?>
  </div>

  <div class="col-12">
    <button class="btn btn-primary"><?= $edit? 'Actualizar':'Guardar' ?></button>
    <?php if($edit): ?><a class="btn btn-secondary" href="productos.php">Cancelar</a><?php endif; ?>
  </div>
</form>

<form class="input-group mb-3">
  <input class="form-control" name="q" value="<?= h($q) ?>" placeholder="Buscar por código, nombre o categoría…">
  <button class="btn btn-outline-secondary">Buscar</button>
  <a class="btn btn-outline-dark" href="productos.php">Limpiar</a>
</form>

<div class="table-responsive">
<table class="table table-hover align-middle">
  <thead class="table-light"><tr>
    <th>Img</th><th>Código</th><th>Nombre</th><th>Categoría</th>
    <th class="text-end">Precio</th><th class="text-end">Stock</th><th></th>
  </tr></thead>
  <tbody>
  <?php foreach($rows as $p): ?>
    <tr>
      <td><?php if($p['imagen']): ?><img class="img-thumb" src="uploads/<?= h($p['imagen']) ?>"><?php endif; ?></td>
      <td><?= h($p['codigo']) ?></td>
      <td><?= h($p['nombre']) ?></td>
      <td><?= h($p['categoria_nombre'] ?? $p['categoria'] ?? '') ?></td>
      <td class="text-end">Q <?= number_format((float)$p['precio'],2) ?></td>
      <td class="text-end"><?= (int)$p['stock'] ?></td>
      <td class="text-nowrap">
        <a class="btn btn-sm btn-outline-primary" href="productos.php?act=edit&id=<?= $p['id'] ?>">Editar</a>
        <a class="btn btn-sm btn-outline-danger" href="productos.php?act=del&id=<?= $p['id'] ?>"
           onclick="return confirm('¿Eliminar producto?');">Eliminar</a>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>

</div>
</body>
</html>
