<?php
require __DIR__.'/config.php';
$title='Egresos';
$error='';

if($_SERVER['REQUEST_METHOD']==='POST'){
  try{
    $producto_id = (int)$_POST['producto_id'];
    $cantidad    = max(1,(int)$_POST['cantidad']);
    $cliente_id  = isset($_POST['cliente_id']) && $_POST['cliente_id']!=='' ? (int)$_POST['cliente_id'] : null;
    $forma_pago  = $_POST['forma_pago']==='CREDITO' ? 'CREDITO' : 'CONTADO';
    $precio_venta= isset($_POST['precio_unit_venta']) ? (float)$_POST['precio_unit_venta'] : null;

    $tipoFac     = $_POST['factura_tipo'] ?? null;
    $numero      = $_POST['factura_numero'] ?? null;
    $fecha       = $_POST['factura_fecha'] ?: date('Y-m-d');
    $clienteNom  = trim($_POST['cliente_nom'] ?? ''); // opcional para documento
    $nota        = trim($_POST['nota'] ?? '');

    if ($forma_pago==='CREDITO' && !$cliente_id) {
      throw new RuntimeException('Seleccione un cliente para crédito');
    }

    aplicarMovimiento(
      $producto_id, 'EGRESO', $cantidad,
      $tipoFac, $numero, $fecha,
      $clienteNom, $nota,
      null,                 // costo_unit_ingreso (no aplica)
      $forma_pago,          // CONTADO | CREDITO
      $cliente_id,          // cliente
      $precio_venta         // precio de venta
    );

    header("Location: egreso.php?ok=Egreso registrado"); exit;
  }catch(Throwable $e){ $error=$e->getMessage(); }
}

$prods = db()->query("SELECT id,nombre,codigo,stock,precio FROM productos ORDER BY nombre")->fetchAll();
$clientes = db()->query("SELECT id,nombre FROM clientes ORDER BY nombre")->fetchAll();

$title='Egresos'; ob_start(); require __DIR__.'/layout.php';
?>
<h1 class="mb-3">Egresos por factura</h1>

<form method="post" class="row g-3">
  <div class="col-md-5">
    <label class="form-label">Producto</label>
    <select name="producto_id" id="selProducto" class="form-select" required>
      <option value="">Seleccione…</option>
      <?php foreach($prods as $p): ?>
        <option value="<?= $p['id'] ?>"
                data-precio="<?= htmlspecialchars($p['precio']) ?>">
          <?= h($p['nombre']) ?> (<?= h($p['codigo']) ?>) — Stock: <?= (int)$p['stock'] ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-2">
    <label class="form-label">Cantidad</label>
    <input type="number" name="cantidad" min="1" value="1" class="form-control" required>
  </div>
  <div class="col-md-2">
    <label class="form-label">Precio unit. venta (Q)</label>
    <input type="number" name="precio_unit_venta" id="precioVenta" step="0.01" min="0" class="form-control">
  </div>
  <div class="col-md-3">
    <label class="form-label">Forma de pago</label>
    <select name="forma_pago" id="formaPago" class="form-select" required>
      <option value="CONTADO">CONTADO</option>
      <option value="CREDITO">CRÉDITO</option>
    </select>
  </div>

  <div class="col-md-4">
    <label class="form-label">Cliente (si es crédito)</label>
    <select name="cliente_id" id="clienteId" class="form-select" disabled>
      <option value="">—</option>
      <?php foreach($clientes as $c): ?>
        <option value="<?= $c['id'] ?>"><?= h($c['nombre']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-4">
    <label class="form-label">Nombre en factura (opcional)</label>
    <input name="cliente_nom" class="form-control" placeholder="Para el documento">
  </div>

  <div class="col-md-2">
    <label class="form-label">Tipo factura</label>
    <select name="factura_tipo" class="form-select">
      <option value="">—</option>
      <option>FEL</option><option>TICKET</option><option>CCF</option><option>OTRO</option>
    </select>
  </div>
  <div class="col-md-2">
    <label class="form-label">Número</label>
    <input name="factura_numero" class="form-control">
  </div>
  <div class="col-md-2">
    <label class="form-label">Fecha</label>
    <input type="date" name="factura_fecha" class="form-control" value="<?= date('Y-m-d') ?>">
  </div>
  <div class="col-md-12">
    <label class="form-label">Nota</label>
    <input name="nota" class="form-control" placeholder="Opcional">
  </div>
  <div class="col-12">
    <button class="btn btn-danger">Registrar egreso</button>
    <a class="btn btn-outline-secondary" href="clientes.php" target="_blank">Gestionar clientes</a>
  </div>
</form>

<hr>
<h5>Últimos egresos</h5>
<table class="table table-sm">
  <thead class="table-light"><tr>
    <th>Fecha</th><th>Producto</th><th>Tipo</th><th class="text-end">Cant.</th>
    <th>Pago</th><th>Cliente</th><th class="text-end">Total</th><th class="text-end">Saldo</th>
  </tr></thead>
  <tbody>
  <?php
  $q = db()->query("SELECT m.*, p.nombre, p.codigo, c.nombre AS cli
                    FROM movimientos m
                    JOIN productos p ON p.id=m.producto_id
                    LEFT JOIN clientes c ON c.id=m.cliente_id
                    WHERE m.tipo='EGRESO' ORDER BY m.id DESC LIMIT 20");
  foreach($q as $r): ?>
    <tr>
      <td><?= h($r['creado_en']) ?></td>
      <td><?= h($r['nombre']) ?> (<?= h($r['codigo']) ?>)</td>
      <td><?= h($r['factura_tipo'].' '.$r['factura_numero']) ?></td>
      <td class="text-end"><?= (int)$r['cantidad'] ?></td>
      <td><?= h($r['forma_pago']) ?></td>
      <td><?= h($r['cli'] ?? '') ?></td>
      <td class="text-end"><?= $r['total_venta']!==null ? 'Q '.number_format((float)$r['total_venta'],2) : '' ?></td>
      <td class="text-end"><?= $r['saldo_venta']!==null ? 'Q '.number_format((float)$r['saldo_venta'],2) : '' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>

<script>
const selProducto = document.getElementById('selProducto');
const precioVenta = document.getElementById('precioVenta');
selProducto?.addEventListener('change', () => {
  const opt = selProducto.selectedOptions[0];
  const pv  = opt?.getAttribute('data-precio');
  precioVenta.value = pv ? parseFloat(pv).toFixed(2) : '';
});
const formaPago = document.getElementById('formaPago');
const clienteId = document.getElementById('clienteId');
formaPago?.addEventListener('change', () => {
  const esCredito = formaPago.value === 'CREDITO';
  clienteId.disabled = !esCredito;
  if (!esCredito) clienteId.value = '';
});
</script>


