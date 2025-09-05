<?php
require __DIR__.'/config.php';
$title='Ingresos';
$error='';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    $producto_id = (int)($_POST['producto_id'] ?? 0);
    $cantidad    = max(1, (int)($_POST['cantidad'] ?? 0));
    $nota        = trim($_POST['nota'] ?? '');
    $proveedor   = trim($_POST['tercero'] ?? '');
    $docTipo     = $_POST['doc_tipo'] ?? null;      // opcional
    $docNumero   = $_POST['doc_numero'] ?? null;
    $docFecha    = $_POST['doc_fecha'] ?? null;

    $costo_unit  = isset($_POST['costo_unit']) ? (float)$_POST['costo_unit'] : null;

    aplicarMovimiento(
      $producto_id, 'INGRESO', $cantidad,
      $docTipo, $docNumero, $docFecha,
      $proveedor, $nota,
      $costo_unit                 // <-- nuevo parámetro
    );

    // Éxito: evitar reenvío del formulario al refrescar
    header('Location: ingreso.php?ok=Ingreso registrado');
    exit;

  } catch (Throwable $e) {
    // Muestra el error en un alert de layout.php
    $error = $e->getMessage();
  }
}

$prods = db()->query("SELECT id,nombre,codigo,stock FROM productos ORDER BY nombre")->fetchAll();

$title='Ingresos'; ob_start(); require __DIR__.'/layout.php';
?>

<h1 class="mb-3">Ingresos al inventario</h1>

<form method="post" class="row g-3">
  <div class="col-md-6">
    <label class="form-label">Producto</label>
    <select name="producto_id" class="form-select" required>
      <option value="">Seleccione…</option>
      <?php foreach($prods as $p): ?>
        <option value="<?= $p['id'] ?>"><?= h($p['nombre']) ?> (<?= h($p['codigo']) ?>) — Stock: <?= $p['stock'] ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-2">
    <label class="form-label">Cantidad</label>
    <input type="number" name="cantidad" min="1" value="1" class="form-control" required>
  </div>
  <div class="col-md-4">
    <label class="form-label">Proveedor (opcional)</label>
    <input name="tercero" class="form-control" placeholder="Nombre del proveedor">
  </div>
  <div class="col-md-3">
    <label class="form-label">Tipo doc. (opcional)</label>
    <select name="doc_tipo" class="form-select">
      <option value="">—</option>
      <option>FEL</option><option>TICKET</option><option>CCF</option><option>OTRO</option>
    </select>
  </div>
  <div class="col-md-3">
    <label class="form-label">Número</label>
    <input name="doc_numero" class="form-control">
  </div>
  <div class="col-md-3">
    <label class="form-label">Fecha</label>
    <input type="date" name="doc_fecha" class="form-control" value="<?= date('Y-m-d') ?>">
  </div>
  <div class="col-md-3">
    <label class="form-label">Nota</label>
    <input name="nota" class="form-control" placeholder="Opcional">
  </div>
  <div class="col-md-2">
  <label class="form-label">Costo unitario (Q)</label>
  <input type="number" step="0.0001" min="0" name="costo_unit" class="form-control" required>
</div>

  <div class="col-12">
    <button class="btn btn-success">Registrar ingreso</button>
  </div>
</form>

<hr>
<h5>Últimos ingresos</h5>
<table class="table table-sm">
  <thead class="table-light"><tr><th>Fecha</th><th>Producto</th><th class="text-end">Cant.</th><th>Doc</th><th>Proveedor</th><th>Nota</th></tr></thead>
  <tbody>
  <?php
  $q = db()->query("SELECT m.*, p.nombre, p.codigo FROM movimientos m
                    JOIN productos p ON p.id=m.producto_id
                    WHERE m.tipo='INGRESO' ORDER BY m.id DESC LIMIT 20");
  foreach($q as $r): ?>
    <tr>
      <td><?= h($r['creado_en']) ?></td>
      <td><?= h($r['nombre']) ?> (<?= h($r['codigo']) ?>)</td>
      <td class="text-end"><?= h($r['cantidad']) ?></td>
      <td><?= h($r['factura_tipo'].' '.$r['factura_numero']) ?></td>
      <td><?= h($r['tercero']) ?></td>
      <td><?= h($r['nota']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>

</div>
</body>
</html>