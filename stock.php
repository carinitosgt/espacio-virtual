<?php
require __DIR__.'/config.php';
$title='Stock';

$q = trim($_GET['q'] ?? '');
$where=''; $params=[];
if ($q!=='') {
  $where = "WHERE p.codigo LIKE ? OR p.nombre LIKE ? OR IFNULL(c.nombre, p.categoria) LIKE ?";
  $needle="%$q%"; $params=[$needle,$needle,$needle];
}

$rows = db()->prepare("SELECT p.*, c.nombre AS categoria_nombre
                       FROM productos p
                       LEFT JOIN categorias c ON c.id=p.categoria_id
                       $where
                       ORDER BY p.nombre");
$rows->execute($params);

ob_start(); require __DIR__.'/layout.php';
?>
<h1 class="mb-3">Stock de productos</h1>
<form class="input-group mb-3">
  <input class="form-control" name="q" value="<?= h($q) ?>" placeholder="Buscar…">
  <button class="btn btn-outline-secondary">Buscar</button>
  <a class="btn btn-outline-dark" href="stock.php">Limpiar</a>
</form>

<div class="table-responsive">
<table class="table table-hover align-middle">
  <thead class="table-light"><tr>
    <th>Imagen</th><th>Código</th><th>Nombre</th><th>Categoría</th>
    <th class="text-end">Precio</th><th class="text-end">Stock</th>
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
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>

</div>
</body>
</html>
