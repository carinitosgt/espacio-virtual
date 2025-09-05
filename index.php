<?php
require __DIR__.'/config.php';

@mkdir(__DIR__.'/uploads', 0777, true); // carpeta para imágenes

function save_upload(string $field): ?string {
  if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return null;
  if ($_FILES[$field]['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Error al subir imagen');

  $tmp  = $_FILES[$field]['tmp_name'];
  $info = getimagesize($tmp);
  if ($info === false) throw new RuntimeException('Archivo no es imagen');

  // Extensión segura
  $ext = image_type_to_extension($info[2], false); // jpg|png|gif|webp
  $ext = in_array($ext, ['jpg','jpeg','png','gif','webp']) ? $ext : 'jpg';

  $name = bin2hex(random_bytes(8)).'.'.$ext;
  $dest = __DIR__.'/uploads/'.$name;

  if (!move_uploaded_file($tmp, $dest)) throw new RuntimeException('No se pudo mover la imagen');
  return $name;
}

// ========================= Acciones de productos ============================
$ok = $err = '';
$act = $_GET['act'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'producto') {
  $id       = (int)($_POST['id'] ?? 0);
  $codigo   = trim($_POST['codigo'] ?? '');
  $nombre   = trim($_POST['nombre'] ?? '');
  $categoria= trim($_POST['categoria'] ?? '');
  $precio   = (float)($_POST['precio'] ?? 0);
  $stock    = (int)($_POST['stock'] ?? 0);

  try {
    $imgName = save_upload('imagen'); // null si no hay

    if ($id > 0) {
      // actualizar
      if ($imgName) {
        $sql = "UPDATE productos SET codigo=?, nombre=?, categoria=?, precio=?, stock=?, imagen=? WHERE id=?";
        db()->prepare($sql)->execute([$codigo,$nombre,$categoria,$precio,$stock,$imgName,$id]);
      } else {
        $sql = "UPDATE productos SET codigo=?, nombre=?, categoria=?, precio=?, stock=? WHERE id=?";
        db()->prepare($sql)->execute([$codigo,$nombre,$categoria,$precio,$stock,$id]);
      }
      $ok = 'Producto actualizado';
    } else {
      // crear
      $sql = "INSERT INTO productos (codigo,nombre,categoria,precio,stock,imagen) VALUES (?,?,?,?,?,?)";
      db()->prepare($sql)->execute([$codigo,$nombre,$categoria,$precio,$stock,$imgName]);
      $ok = 'Producto creado';
    }
    header('Location: index.php?ok='.urlencode($ok));
    exit;
  } catch (Throwable $e) { $err = $e->getMessage(); }
}

if ($act === 'del' && isset($_GET['id'])) {
  db()->prepare("DELETE FROM productos WHERE id=?")->execute([(int)$_GET['id']]);
  header('Location: index.php?ok=Producto eliminado'); exit;
}

// ========================= Movimientos (ING/EGR) ============================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'mov') {
  $producto_id = (int)($_POST['producto_id'] ?? 0);
  $tipo        = $_POST['tipo'] === 'EGRESO' ? 'EGRESO' : 'INGRESO';
  $cantidad    = max(1, (int)($_POST['cantidad'] ?? 1));
  $nota        = trim($_POST['nota'] ?? '');

  try {
    db()->beginTransaction();

    // Leer stock actual con FOR UPDATE para bloquear la fila
    $st = db()->prepare("SELECT stock FROM productos WHERE id=? FOR UPDATE");
    $st->execute([$producto_id]);
    $row = $st->fetch();
    if (!$row) throw new RuntimeException('Producto no encontrado');

    $stock = (int)$row['stock'];
    $nuevo = ($tipo === 'INGRESO') ? ($stock + $cantidad) : ($stock - $cantidad);
    if ($nuevo < 0) throw new RuntimeException('Stock insuficiente para el egreso');

    // Actualizar stock
    db()->prepare("UPDATE productos SET stock=? WHERE id=?")->execute([$nuevo, $producto_id]);

    // Registrar movimiento
    db()->prepare("INSERT INTO movimientos (producto_id, tipo, cantidad, nota) VALUES (?,?,?,?)")
       ->execute([$producto_id, $tipo, $cantidad, $nota]);

    db()->commit();
    header('Location: index.php?ok=Movimiento registrado');
    exit;
  } catch (Throwable $e) {
    if (db()->inTransaction()) db()->rollBack();
    $err = $e->getMessage();
  }
}

// ========================= Consultas para la vista ==========================
$edit = null;
if ($act === 'edit' && isset($_GET['id'])) {
  $st = db()->prepare("SELECT * FROM productos WHERE id=?");
  $st->execute([(int)$_GET['id']]);
  $edit = $st->fetch();
}
$q = trim($_GET['q'] ?? '');
$where = $q ? "WHERE codigo LIKE ? OR nombre LIKE ? OR categoria LIKE ?" : '';
$params = $q ? ["%$q%","%$q%","%$q%"] : [];
$productos = db()->prepare("SELECT * FROM productos $where ORDER BY creado_en DESC, id DESC");
$productos->execute($params);

// últimos movimientos
$movs = db()->query("SELECT m.*, p.nombre, p.codigo
                     FROM movimientos m JOIN productos p ON p.id=m.producto_id
                     ORDER BY m.id DESC LIMIT 20")->fetchAll();
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <title>Tienda – Inventario y Movimientos</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    .img-thumb{width:64px;height:64px;object-fit:cover;border-radius:6px;border:1px solid #ddd;background:#fff}
  </style>
</head>
<body class="bg-light">
<div class="container py-4">
  <h1 class="mb-3">Inventario de Tienda</h1>

  <?php if (!empty($_GET['ok'])): ?>
    <div class="alert alert-success"><?= h($_GET['ok']) ?></div>
  <?php endif ?>
  <?php if (!empty($err)): ?>
    <div class="alert alert-danger"><?= h($err) ?></div>
  <?php endif ?>

  <!-- Form Producto -->
  <div class="card mb-4">
    <div class="card-header"><?= $edit ? 'Editar producto' : 'Nuevo producto' ?></div>
    <div class="card-body">
      <form method="post" enctype="multipart/form-data" class="row g-3">
        <input type="hidden" name="form" value="producto">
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
          <input name="categoria" class="form-control" value="<?= h($edit['categoria'] ?? '') ?>">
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
          <label class="form-label">Imagen (jpg/png/webp)</label>
          <input type="file" name="imagen" accept="image/*" class="form-control">
          <?php if (!empty($edit['imagen'])): ?>
            <div class="mt-2">
              <img class="img-thumb" src="uploads/<?= h($edit['imagen']) ?>" alt="">
            </div>
          <?php endif ?>
        </div>
        <div class="col-12">
          <button class="btn btn-primary"><?= $edit ? 'Actualizar' : 'Guardar' ?></button>
          <?php if ($edit): ?><a class="btn btn-secondary" href="index.php">Cancelar</a><?php endif ?>
        </div>
      </form>
    </div>
  </div>

  <!-- Movimientos -->
  <div class="card mb-4">
    <div class="card-header">Registrar movimiento (Ingreso / Egreso)</div>
    <div class="card-body">
      <form method="post" class="row g-3">
        <input type="hidden" name="form" value="mov">
        <div class="col-md-4">
          <label class="form-label">Producto</label>
          <select class="form-select" name="producto_id" required>
            <option value="">Seleccione…</option>
            <?php
            $all = db()->query("SELECT id,codigo,nombre,stock FROM productos ORDER BY nombre")->fetchAll();
            foreach ($all as $p) {
              echo '<option value="'.$p['id'].'">'.h($p['nombre']).' ('.h($p['codigo']).') - Stock: '.$p['stock'].'</option>';
            }
            ?>
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label">Tipo</label>
          <select class="form-select" name="tipo" required>
            <option value="INGRESO">INGRESO</option>
            <option value="EGRESO">EGRESO</option>
          </select>
        </div>
        <div class="col-md-2">
          <label class="form-label">Cantidad</label>
          <input type="number" name="cantidad" min="1" value="1" class="form-control" required>
        </div>
        <div class="col-md-3">
          <label class="form-label">Nota</label>
          <input type="text" name="nota" class="form-control" placeholder="Opcional">
        </div>
        <div class="col-12">
          <button class="btn btn-success">Registrar movimiento</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Buscador -->
  <form class="input-group mb-3" method="get">
    <input name="q" class="form-control" placeholder="Buscar por código, nombre o categoría…" value="<?= h($q) ?>">
    <button class="btn btn-outline-secondary">Buscar</button>
    <a class="btn btn-outline-dark" href="index.php">Limpiar</a>
  </form>

  <!-- Tabla de productos -->
  <div class="card mb-4">
    <div class="card-header">Productos</div>
    <div class="card-body p-0">
      <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>Img</th><th>Código</th><th>Nombre</th><th>Cat.</th>
            <th class="text-end">Precio</th><th class="text-end">Stock</th><th>Acciones</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($productos as $p): ?>
          <tr>
            <td><?php if ($p['imagen']): ?><img class="img-thumb" src="uploads/<?= h($p['imagen']) ?>"><?php endif; ?></td>
            <td><?= h($p['codigo']) ?></td>
            <td><?= h($p['nombre']) ?></td>
            <td><?= h($p['categoria']) ?></td>
            <td class="text-end">Q <?= number_format((float)$p['precio'], 2) ?></td>
            <td class="text-end"><?= h($p['stock']) ?></td>
            <td class="text-nowrap">
              <a class="btn btn-sm btn-outline-primary" href="index.php?act=edit&id=<?= $p['id'] ?>">Editar</a>
              <a class="btn btn-sm btn-outline-danger" href="index.php?act=del&id=<?= $p['id'] ?>"
                 onclick="return confirm('¿Eliminar producto?');">Eliminar</a>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    </div>
  </div>

  <!-- Últimos movimientos -->
  <div class="card">
    <div class="card-header">Últimos movimientos</div>
    <div class="card-body p-0">
      <table class="table table-sm mb-0">
        <thead class="table-light"><tr>
          <th>#</th><th>Fecha</th><th>Producto</th><th>Tipo</th><th class="text-end">Cant.</th><th>Nota</th>
        </tr></thead>
        <tbody>
        <?php foreach ($movs as $m): ?>
          <tr>
            <td><?= $m['id'] ?></td>
            <td><?= h($m['creado_en']) ?></td>
            <td><?= h($m['nombre']).' ('.h($m['codigo']).')' ?></td>
            <td><?= h($m['tipo']) ?></td>
            <td class="text-end"><?= h($m['cantidad']) ?></td>
            <td><?= h($m['nota']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

</div>
</body>
</html>
